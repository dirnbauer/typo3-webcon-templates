# Template forms (EXT:form, TYPO3 14.3)

Every form on a template site is an EXT:form YAML definition shipped with the
extension. Nothing is mailed, stored or uploaded: the sites are demos of
fictional businesses, so every form ends in a Confirmation finisher.

## Where things go

| What | Where | Owner |
|---|---|---|
| Definitions | `Resources/Private/Forms/<Theme>/<name>.form.yaml` | theme |
| Folder registration | `Configuration/Form/Template<Theme>/config.yaml` (already there for all ten themes) | theme |
| Shared config | `Configuration/Form/WebconTemplates/config.yaml` | runtime slice |
| Renderer object | `Configuration/Form/WebconTemplates/renderer.typoscript` → `lib.webconTemplatesForm` | runtime slice |
| Theme markup | `Resources/Private/Themes/<Theme>/Form/{Templates,Partials,Layouts}/` | theme |
| Markup switch | theme set `settings.yaml`, `form.templates.*` (below) | theme |
| This pattern | `Resources/Private/Forms/_shared/` (example + reference partial; **not registered**) | runtime slice |
| Form guard | `Configuration/page.tsconfig` hides every definition; the theme set's `page.tsconfig` offers its own again | integrator + theme |

EXT:form (14.2, #109412) auto-discovers every `Configuration/Form/<Dir>/config.yaml`
of an active extension, so each theme has its own file and parallel work never
edits a shared one. A definition loads only when **its own folder** is listed in
`persistenceManager.allowedExtensionPaths`; sub folders are not covered. That is
why each theme registers `Forms/<Theme>/` itself, under its root page uid as key
(7000, 7010, … 7090), so keys never collide. This folder (`_shared/`) is documentation
and stays unregistered: copy the example into `Forms/<Theme>/` instead.

`allowedExtensionPaths` is install-wide, so a registered definition would be offered in the
Form element of **every** site (camino included), and a demo form drops real enquiries. Every
new definition therefore gets a line in the global guard and is offered again by its theme
set (`check-consistency.php` enforces both):

```
# Configuration/page.tsconfig (integrator)
TCEFORM.tt_content.pi_flexform.form_formframework.sDEF {
  settings\.persistenceIdentifier.removeItems := addToList(EXT:webcon_templates/Resources/Private/Forms/Odera/booking.form.yaml)
}
# Configuration/Sets/TemplateOdera/page.tsconfig (theme)
TCEFORM.tt_content.pi_flexform.form_formframework.sDEF {
  settings\.persistenceIdentifier.removeItems := removeFromList(EXT:webcon_templates/Resources/Private/Forms/Odera/booking.form.yaml)
  settings\.persistenceIdentifier.keepItems = EXT:webcon_templates/Resources/Private/Forms/Odera/booking.form.yaml
}
```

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
- Exactly one finisher, `Confirmation`, with a `message` (plain text, sanitised
  on output) or `contentElementUid` for a richer thank-you element. No
  `EmailToReceiver`, `EmailToSender`, `SaveToDatabase`, `Redirect`, no
  `FileUpload`/`ImageUpload` elements.
- A `StaticText` note that the demo form sends nothing.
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
