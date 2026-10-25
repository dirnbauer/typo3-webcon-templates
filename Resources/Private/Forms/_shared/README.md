# Template forms (EXT:form, TYPO3 14.3)

Every form on a template site is a real EXT:form form: it **stores** each
submission as a `webcon_templates_submission` record in the template's "Form
data" sysfolder (7920–7929), **mails** it (placeholder addresses the site
settings replace) and shows a theme confirmation. Stored submissions are deleted
after 3 months (scheduler task "Delete old form submissions",
`webcon-templates:forms:cleanup`), and every form says so in a privacy note.
Decision record: `Documentation/Developer/Architecture.md` §3, forms storage.

The definitions are **database records** (TYPO3 14.2 `form_definition`,
DatabaseStorageAdapter) in the same Form data folder, so editors change them in
the Forms module. The YAML files here are their **seed source**:
`webcon-templates:site:seed` writes them through core's form persistence and
skips a record an editor saved in the Forms module (unless `--force`).

## Where things go

| What | Where | Owner |
|---|---|---|
| Seed source of the definitions | `Resources/Private/Forms/<Theme>/<name>.form.yaml` | theme |
| Definitions (live) | `form_definition` records in the template's Form data folder, `ReservedBlocks::formDataUid()` | seeder |
| Form element → definition | site JSON `flexform.sDEF.settings.persistenceIdentifier: '{{form:<name>}}'` (the record uid) | theme |
| Form set | `Configuration/Form/Template<Theme>/config.yaml` (registers no folder; room for theme-only form config) | theme |
| Shared config | `Configuration/Form/WebconTemplates/config.yaml` (StoreSubmission finisher + form editor config) | runtime slice |
| Renderer object | `Configuration/Form/WebconTemplates/renderer.typoscript` → `lib.webconTemplatesForm` | runtime slice |
| Theme markup | `Resources/Private/Themes/<Theme>/Form/{Templates,Partials,Layouts}/` | theme |
| Markup switch | theme set `settings.yaml`, `form.templates.*` (below) | theme |
| E-mail | placeholders in the definition; site settings `webconTemplates.forms.*` | integrator |
| This pattern | `Resources/Private/Forms/_shared/` (example + reference partial; **not registered**) | runtime slice |
| Form guard | `Classes/Form/EventListener/TemplateFormGuard.php` | runtime slice |

No folder of this extension is listed in `persistenceManager.allowedExtensionPaths`
any more: a registered YAML file and its seeded record would both appear in the
Forms module (same identifier, "duplicate"). `allowedExtensionPaths` is install-wide
anyway, and so is the database storage: the Form element of every site would offer
every definition. `TemplateFormGuard` filters the Form element's select instead: a
template site offers the definitions in its own Form data folder (plus the one an
element already uses), every other site everything except template definitions.
TSconfig cannot do it (the values are record uids, different per installation), and
a `keepItems` with file paths would hide the records (`check-consistency.php` fails
on any `settings\.persistenceIdentifier.keepItems/removeItems` in the extension).

## Rendering a form in a skin

Content Blocks renders with a cached `FLUIDTEMPLATE` without an Extbase request.
`<formvh:render>` therefore **does not work** in a skin: it throws
`RenderingException #1791965474` ("can only be used in an Extbase context"), and
even with an Extbase request a cached element would answer every POST from the
page cache. Use the form plugin through the shared object instead:

```html
<f:cObject typoscriptObjectPath="lib.webconTemplatesForm"
    data="{uid: data.uid, pid: data.pid, pi_flexform: {settings: {persistenceIdentifier: 'EXT:webcon_templates/Resources/Private/Forms/Odera/contact.form.yaml'}}}"/>
```

- In practice every skin hands over the Form element's raw row (`data="{form}"
  table="tt_content"`) and never names a definition; with database storage the
  element's `settings.persistenceIdentifier` is the record uid (`{{form:<name>}}` in the
  site JSON).
- `lib.webconTemplatesForm` is `EXTBASEPLUGIN` Form/Formframework (the form CE's
  plugin). The first step renders with the cached page; the submit targets the
  non-cacheable `perform` action, which Extbase converts to a `USER_INT`, so
  validation, the honeypot, the signed `__state` and the finishers run on every POST.
- `pi_flexform.settings.persistenceIdentifier` picks the definition: Extbase
  merges a parsed FlexForm array from the content object's data over the plugin
  settings, exactly as for the form CE.
- `uid` makes the HTML ids unique (`<identifier>-<uid>`); pass the element uid.
- The base set must `@import 'EXT:webcon_templates/Configuration/Form/WebconTemplates/renderer.typoscript'`
  and depend on the `typo3/form` site set (plugin TypoScript + the settings below).
- Wrap the call in a theme molecule (e.g. `<odera:molecule.form identifier="…" uid="{data.uid}"/>`)
  so skins stay small. Editors can still add a normal "Form" element
  (`form_formframework`) on a template site; it gets the same theme markup.

Verified on 2026-10-24 in the lab (throwaway page + Content Blocks element,
deleted afterwards): the form rendered inside a cached element (identical render
stamp on repeated GETs); a valid POST showed the confirmation, twice in a row;
a filled honeypot showed the form again without confirmation; an invalid e-mail
showed "You must enter a valid email address."; a tampered `__state` returned
HTTP 400; `<formvh:render>` in the skin failed with #1791965474.

## Theme markup: site settings, not prototypes

Each theme set points the four EXT:form site settings (from the `typo3/form`
set, 14.2) at its own folders in its `settings.yaml`:

```yaml
form.templates.templateRootPath: 'EXT:webcon_templates/Resources/Private/Themes/Odera/Form/Templates/'
form.templates.partialRootPath: 'EXT:webcon_templates/Resources/Private/Themes/Odera/Form/Partials/'
form.templates.layoutRootPath: 'EXT:webcon_templates/Resources/Private/Themes/Odera/Form/Layouts/'
form.translation.translationFile: 'EXT:webcon_templates/Resources/Private/Language/Themes/odera.xlf'
```

EXT:form adds them at key 20 of the `standard` prototype's Form rendering
options, on top of the core paths at key 10 (checked in ddev with the real
configuration manager). Fluid falls back per file, so a theme copies only the
templates and partials it changes. Leave out a setting whose folder you do not
ship (an empty folder is harmless, a wrong path is not).

**No prototype per theme.** The `standard` prototype is ~287 KB serialized; ten
copies would put ~2.9 MB more into the form configuration that every form
render loads, for no gain, because markup and labels already switch per site.
If a theme really needs its own element type, add it in the theme's own
`Configuration/Form/Template<Theme>/config.yaml` as a namespaced element
(`prototypes.standard.formElementsDefinition.<Theme><Name>`), copying a core
element with `imports` + a `%prototypes.standard.formElementsDefinition.Text%`
placeholder (core changelog 14.0, Deprecation-97857). Never change core
element definitions there: those apply to every site in the installation.

Should a theme ever need a whole prototype anyway, the same mechanism copies
one, in the theme's own folder only (checked in ddev; the copy is the core base
prototype, without what other extensions add to `standard`):

```yaml
# Configuration/Form/TemplateOdera/PrototypeCopy.yaml
imports:
  - { resource: 'EXT:form/Configuration/Form/Base/config.yaml' }
prototypes:
  odera: '%prototypes.standard%'
```

```yaml
# Configuration/Form/TemplateOdera/config.yaml (append)
imports:
  - { resource: 'EXT:webcon_templates/Configuration/Form/TemplateOdera/PrototypeCopy.yaml' }
prototypes:
  odera:
    formElementsDefinition:
      Form:
        renderingOptions:
          partialRootPaths:
            20: 'EXT:webcon_templates/Resources/Private/Themes/Odera/Form/Partials/'
```

The definitions then say `prototypeName: odera`. Expect the cost above.

## The definition pattern

Start from [`example-contact.form.yaml`](example-contact.form.yaml):

- `identifier`: unique per installation, theme prefix + purpose, e.g.
  `oderaContact`, `ocraWorkshopBooking`.
- `prototypeName: standard`.
- `renderingOptions.honeypot.enable: true` (the core default, stated so nobody
  turns it off by accident). The honeypot field name is random per form step
  and stored in the HMAC-signed `__state`, so it works on cached pages; all
  visitors of a cached page share the name, which core accepts (Important-101562).
- Three finishers, in this order:
  1. `StoreSubmission` with `options.storagePid: <the template's Form data folder>`
     (`ReservedBlocks::formDataUid()`; the seeder refuses any other value);
  2. `EmailToReceiver` with `recipients: {forms@example.com: '<Brand> (demo …)'}`,
     `senderAddress: no-reply@example.com`, `replyToRecipients: {'{email}': '{name}'}`,
     `addHtmlPart: true`, `attachUploads: false`: only example.com placeholders in the
     repository; the site settings `webconTemplates.forms.receiverAddress/-Name` and
     `senderAddress/-Name` replace them (`ConfigureTemplateFormEmail`);
  3. `Confirmation` with a `message` (plain text, sanitised on output) in the template's
     voice that stays honest: the business is fictional, the submission is stored for
     3 months, nobody answers.
  No `SaveToDatabase`, `Redirect`, `EmailToSender`; no `FileUpload`/`ImageUpload` elements.
- A `StaticText` privacy note (`privacy-note`): what is stored, "for 3 months, then
  deleted", and `<a href="t3://page?uid=101">Privacy policy</a>` (the lab operator's
  page). Inline HTML: the theme `StaticText` partials sanitise it, resolve `t3://` links
  and drop block tags.
- `NotEmpty` + `fluidAdditionalAttributes.required: required` on required
  fields; `autocomplete` tokens on personal fields; `maxlength` that matches the
  `StringLength` validator.
- Copy and labels: English as written by the upstream template, `@example.com`
  addresses only in examples. Never the upstream form service's endpoint,
  access key or hidden fields; `Build/Scripts/check-banned.php` fails on them
  (patterns in `Build/Data/banned.json`).
- Multi-step forms (Ocra's booking): one `Page` per step, optional
  `SummaryPage`; the steps work because every POST is uncached.
- Preselect a radio from a link such as `/contact?topic=implants` with the JS
  module `topic`: wrap the form in `<div data-tpl-topic="topic">` and list
  `topic` in `data-tpl-modules` (see Documentation/Developer/JavaScript.md).

## Honeypot markup and CSP

The core honeypot partial hides the trap field with an inline `style`
attribute. A theme that wants a CSP without inline styles copies
[`Partials/Honeypot.fluid.html`](Partials/Honeypot.fluid.html) into its own
`Form/Partials/` and adds one rule to its CSS:

```css
.tpl-honeypot { position: absolute; inset-inline-start: -999em; }
```

Keep `tabindex="-1"` and `aria-hidden="true"`; do not use `hidden` or
`display: none` (simple bots skip those fields).
