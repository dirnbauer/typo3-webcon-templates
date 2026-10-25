# webcon_templates — architecture contract

This file is the binding contract for everyone (human or agent) working on the
extension. Change it only together with the code that changes the contract, and
say so in the commit message.

Research behind the decisions: `Build/Research/` (local only, git-ignored) and the
contact sheets in `Build/Research/contact-sheets/`.

## 1. What this is

One TYPO3 14.3 extension (`webconsulting/webcon-templates`, key `webcon_templates`,
namespace `Webconsulting\WebconTemplates`, GPL-2.0-or-later, repo
`github.com/dirnbauer/typo3-webcon-templates`, GitLab mirror
`extensions/typo3-webcon-templates`) that ships **ten MIT-licensed site templates**,
rebuilt as Fluid 5.3 components + PAGEVIEW page templates + re-skinned Content
Blocks, and seeds **ten demo websites** in the lab, one per template, with the
templates' own text and images.

It is standalone: it does **not** depend on `webconsulting/desiderio` or Astryx. It
copies Desiderio's *structure* (component taxonomy, sets, Content Blocks
conventions, XLIFF 2.0 + ICU, small own JS), not its CSS or site set. No Desiderio
or Astryx CSS, components (`d:`/`a:`/`g:`) or TypoScript is used on template sites.

**Second round of 2026-10-25, where it is decided:** the element library (Visual Editor "+" panel,
folders 7900–7909, preview page type, `Library/<snake>.xlf`, label caches) in §7; forms as
`form_definition` records in the Form data folders 7920–7929, the `StoreSubmission` finisher and
table, retention with scheduler task and commands in §3; Visual Editor conventions (editable
fields, edit-mode-only CSS, the "+" clearance) in §4; the core text variant "Note" and the
thank-you on every home in §5; root page titles, the "Templates" divider 7910 and the second
reserved range in §7; the lab overview page on the Desiderio site in §7; the integrator steps in
§12. Optional at runtime: Desiderio 4.25+ (the panel) and EXT:scheduler (the task); the extension
still installs and renders without either.

## 2. The ten templates

Ranked by a three-judge visual panel (see contact sheets). All MIT; image notes are
binding.

| # | Theme (UpperCamel) | slug | snake | prefix | root uid | Upstream (pin the commit you import, record it) | Vertical |
|---|---|---|---|---|---|---|---|
| 1 | Odera | odera | odera | odera | 7000 | github.com/formgong/odera-template (v1.1.0; odera-astro.zip release asset has content.json + fonts) | esthetic dental studio |
| 2 | Ombra | ombra | ombra | ombra | 7010 | github.com/xocothemes/ombra | fine-dining restaurant |
| 3 | Quell | quell | quell | quell | 7020 | github.com/formgong/quell-template | architect / engineer portfolio |
| 4 | Fernlow | fernlow | fernlow | fernlow | 7030 | github.com/formgong/fernlow-template | therapy practice |
| 5 | AtelierKo | atelier-ko | atelier_ko | atelierko | 7040 | github.com/xocothemes/atelier-ko (v2.0.0) | furniture workshop / catalogue |
| 6 | Parley | parley | parley | parley | 7050 | github.com/agnilem/parley-astro (@50a9056) | SaaS / AI agent |
| 7 | Ocra | ocra | ocra | ocra | 7060 | github.com/formgong/ocra-template | ceramics studio + workshops |
| 8 | Halftone | halftone | halftone | halftone | 7070 | github.com/ondelva/astro-theme-halftone (v1.1.2, FREE repo only — never copy Halftone Pro) | photo-led news magazine |
| 9 | QuietPages | quiet-pages | quiet_pages | quietpages | 7080 | github.com/xocothemes/quietpages (v3.0.1) | independent journal |
| 10 | YogaFitness | yoga-fitness | yoga_fitness | yogafitness | 7090 | github.com/Scintillaweb/Yoga-Fitness | yoga studio |

Bench (only if one of the ten fails): Kavelle (formgong, MIT incl. images), Masthead
free (ondelva), Shoal (formgong; caveat: measured copy of an unnamed reference design).
Dropped: Marby (none of its ~97 images is redistributable), Solenne (copy lifted from a
real hotel site), Lexington paid themes (licence forbids redistribution; the free
Swissfolio is GPL-3.0-only and lost on beauty).

**Image rules per template** (from licence verification):
- Odera, Quell, Fernlow, Ocra, Atelier Kō: keep the bundled MIT images (AI-made by the
  authors; credit as such).
- Ombra: keep chef/concept/detail/interior/wine; REPLACE hero and menu photo (stock
  matches: Shutterstock/Vecteezy) with generated images; DROP michelin-stars.svg, any
  Michelin/real-restaurant/real-chef names, preview/og images.
- Parley: keep the painterly art, avatars, mockups; replace the 8 real brand logos with
  fictional wordmarks; regenerate blog covers; Lottie → static frames.
- Halftone: Wikimedia photos (CC BY/CC0/PD) with full visible credits; drop the Astro
  favicon.
- Quiet Pages: Unsplash covers OK with credits (add the missing Dane Deaner credit);
  REPLACE hero-mist.jpg and the 3 Pexels real-person portraits (generated images).
- Yoga Fitness: CC0 pxhere photos OK; REPLACE the 5 identifiable-face images (coaches,
  avatars) with generated portraits; re-export soft photos from the CC0 originals if
  needed.
- Every shipped image has a row in `Build/Templates/<slug>/assets.yaml` (sha256, role,
  origin, author, licence, licenceUrl, modifications, aiGenerated, alt, decision).
- Generate images with `ddev typo3 sitepackage:llm:generate-image` (lab command; keys
  stay in the vault). Prompts go into `Build/Templates/<slug>/image-prompts.json`, one
  art-direction preamble per template so each set reads as one shoot.
- **Decision (integration, 2026-10-24) — generated additions.** Inner pages may get pictures
  of their own beyond the replacements: they ship as assets.yaml rows with a
  `derived/<name>.webp` source (bytes in `Build/Templates/<slug>/derived/`, `licence:
  generated`, `aiGenerated: true`), referenced from the mapping by fixture path. Result: 250
  AI-generated content images in nine templates after the finishing round (2026-10-25),
  replacements included (Halftone has none on its pages: its five, added the same day, illustrate
  only the element library's special issue about a fictional island, which no photograph can show);
  every one is on its site's credits page and in the notices. No pictured person is real;
  portraits show fictional people.

**Identity/contact data:** every site is a *fictional* business. Keep the template's
fictional names; scrub anything real (real restaurants, chefs, brands, real phone
numbers, real e-mails). Phones: fictional/drama ranges (e.g. +1 555-01xx, UK 020 7946
0xxx), e-mails `@example.com`, invented streets. The footer additionally links the
lab operator's real legal pages cross-site: Imprint `t3://page?uid=102`, Privacy
`t3://page?uid=101` (Camino site, real webconsulting.at data).

All template sites render `<meta name="robots" content="noindex, follow">` (they
reproduce upstream demo copy).

## 3. Directory layout (Desiderio structure)

```
ext_localconf.php                    registers the extension as a Desiderio element library host (§7), only when desiderio is loaded
Classes/
  Command/ImportCommand.php          webcon-templates:import  (mini importer, in ddev)
  Command/SeedSiteCommand.php        webcon-templates:site:seed
  Command/CleanupFormSubmissionsCommand.php   webcon-templates:forms:cleanup (retention, §3 forms storage)
  Command/ScheduleCleanupTaskCommand.php      webcon-templates:forms:schedule-cleanup (provisions the scheduler task)
  Command/RefreshLibraryLabelsCommand.php     webcon-templates:library:refresh (flushes l10n + desiderio_library, §7)
  Command/SeedOverviewCommand.php, Overview/  webcon-templates:overview:seed (lab overview page on the Desiderio site, §7)
  Command/PurgeFilesCommand.php, Seeding/UnusedFilePurger.php   webcon-templates:files:purge (unused files of the FAL folders, §7)
  Command/WarmLibraryInternalCommand.php, Frontend/LibraryPreviewUrl.php   webcon-templates:library:warm-internal (§7)
  Form/Finisher/StoreSubmissionFinisher.php   form finisher StoreSubmission → webcon_templates_submission
  Form/Finisher/ReceiverEmailFinisher.php     EmailToReceiver: skipped on a template site without a real recipient (§3 forms, E-mail)
  Form/Storage/FormDataFolderStorageAdapter.php   decorates core's database storage: the Form data folders as wizard locations
  Form/EventListener/                 TemplateFormGuard (Form element select), ConfigureTemplateFormEmail (placeholders → site settings)
  Form/Retention/SubmissionCleanupService.php, Form/Model/ (RetentionPeriod, StoragePidList, ReceiverAddress, …), Form/SubmissionSerializer.php
  Task/DeleteOldFormSubmissionsTask.php       native TCA scheduler task (only with EXT:scheduler; not a DI service)
  Seeding/FormDefinitionSeeder.php    Forms/<Theme>/*.form.yaml → form_definition records in the Form data folder
  Frontend/PreviewHeaderData.php     USER: the theme's page.headerData on the element library preview page (§7)
  Components/<Theme>/ComponentCollection.php   one Fluid 5.3 collection per theme
  Components/<Theme>/ViewHelpers/    theme-local ViewHelpers (Halftone, Yoga Fitness: reading time)
  DataProcessing/…                   only if a skin needs data core cannot give
  Importer/…                         filters + emitters (PHP 8.5 Dom\HTMLDocument)
  Seeding/…                          site.json loader, DataHandler map builder, FAL importer, identity map
  ViewHelpers/Format/{Accent,Lines,Plain}ViewHelper.php   tpl: namespace (global)
Configuration/
  Fluid/Namespaces.php               global `tpl` → Webconsulting\WebconTemplates\ViewHelpers (14.1 file;
                                     TYPO3_CONF_VARS fluid namespaces are deprecated, #108524)
  Icons.php
  BackendLayouts/<Theme>/*.tsconfig  backend layouts Webcon<Theme><Name>, imported only by that theme's set (§11)
  page.tsconfig                      global leak guard (hide our CTypes and form definitions on non-template sites)
  TCA/Overrides/tt_content.php       wizard group 'webcon_templates'
  TCA/webcon_templates_submission.php stored form submissions (read-only; ext_tables.sql adds the retention index)
  TCA/Overrides/form_definition.php  rootLevel -1: form definitions may live in the Form data folders;
                                     versioningWS_alwaysAllowLiveEdit: saved from a workspace, live at once
  TCA/Overrides/tx_scheduler_task_webcon_templates.php   task type "Delete old form submissions" + its columns
  Form/WebconTemplates/config.yaml   EXT:form set: StoreSubmission finisher + its form editor config, registers no folder (+ renderer.typoscript → lib.webconTemplatesForm)
  Form/Template<Theme>/config.yaml   EXT:form set per theme: registers no folder since the definitions are records (room for theme-only form config)
  Sets/WebconTemplates/              hidden base set (PAGE, PAGEVIEW engine, menus, core CE rendering, robots)
  Sets/Template<Theme>/              visible set "Template: <Name>" — one per theme: config.yaml
                                     (name webconsulting/webcon-templates-<slug>, depends on the base set),
                                     settings.yaml (webconTemplates.theme.*, jsModules, brand, form.*),
                                     page.tsconfig (CTypes, variants, tones, backend layouts), setup.typoscript
ContentBlocks/
  ContentElements/<archetype>/       18 archetypes (see §5): config.yaml, templates/frontend.fluid.html
                                     (neutral fallback), templates/backend-preview.fluid.html,
                                     language/labels.xlf, assets/icon.svg, library.json (neutral demo
                                     payload of Desiderio's library contract; our seeder does not read it)
  RecordTypes/item/, RecordTypes/fact/   child tables (see §5)
Resources/Private/
  Fallback/PageView/{Pages,Layouts}/  neutral page shell of the base set (PAGEVIEW paths.0)
  Fallback/Content/{Templates,Partials,Layouts}/   neutral core CE templates (lib.contentElement .10)
  Themes/<Theme>/
    Components/{Atom,Molecule,Organism,Layout}/<Name>/<Name>.fluid.html
    Templates/{Pages,Layouts,Partials}/                  PAGEVIEW paths.10: Pages/<backend layout id>.fluid.html
                                                         (e.g. Pages/WebconOderaHome.fluid.html), Layouts/<Theme>.fluid.html
    ContentElements/<archetype>/frontend.fluid.html      skins (CB templateName is "frontend")
    Partials/                                            partials shared by all archetype skins (partialRootPaths.30)
    CoreContent/{Templates,Partials,Layouts}/            skins for core CTypes: Text, Textmedia, Image, Header,
                                                         Shortcut, Generic (= form_formframework), Note (text layout 90, §5)
    Css/upstream.generated.css, Css/overrides.css        CSS parts (§9); Css/tailwind.css for Tailwind themes
    Form/{Templates,Partials,Layouts}/                   EXT:form markup for this theme
  Forms/<Theme>/*.form.yaml           seed source of the form_definition records (StoreSubmission, EmailToReceiver, Confirmation, honeypot, privacy note)
  Forms/_shared/                      pattern README, example definition, reference Honeypot partial (documentation; not registered)
  Fixtures/<Theme>/*.webp             content images (FAL-imported by the seeder, never public)
  Data/Sites/<slug>.json              site definition consumed by the seeder (§7), incl. its element `library`
  Language/labels.xlf, Themes/<snake>.xlf (+ de.*)    XLIFF 2.0 + ICU (§8)
  Language/library_short.xlf, library_keywords.xlf (+ de.*)   element library card blurbs / keyword chips per CType (§7)
  Language/Library/<snake>.xlf (+ de.*)                a template's own picker labels (elementLibrary.labels, §7)
  Fallback/Preview/{Templates,Partials}/               element library preview page (base set elementLibraryPreview, §7)
Resources/Public/
  Themes/<Theme>/Css/theme.css        built CSS (committed; see §9)
  Js/boot.js, Js/theme-boot.js, Js/modules/*.js   shared runtime (see §10, Documentation/Developer/JavaScript.md)
  Themes/<Theme>/Js/*.js              theme-only ES modules, same contract (see §10)
  Themes/<Theme>/{Fonts,Images,Icons}/  chrome only (wordmarks, sprites, favicons, fonts + OFL texts)
  Icons/Extension.svg
Build/
  Data/field-library.json            every prefixFields:false tt_content identifier in the lab (CB type + DB type)
  Data/archetypes.json               the 18 archetypes: fields, item subsets, labels, stable variant ints (§5)
  Importer/harvest.mjs               host-side fetch/build of a pinned upstream (§6)
  Templates/<slug>/                  upstream.json (pin), upstream.lock.json, LICENSE.upstream, mapping.yaml,
                                     assets.yaml, image-prompts.json, import.lock.json,
                                     snapshot/ (built HTML/CSS/JSON; NO node_modules)
  Scripts/                           build-css.mjs, apply-schema.php, build-notices.php, check-banned.php,
                                     check-consistency.php (one truth for names, below)
  phpunit/UnitTests.xml, phpunit/bootstrap.php, phpstan/extensions.php   test + analysis config
  Research/                          local-only research (git-ignored)
  .cache/                            throwaway scripts and tool caches (git-ignored)
Tests/{Unit,JavaScript,Functional}/   Unit: plain PHPUnit; JavaScript: node --test; Functional: fixtures only
phpstan.neon                         level 8, no baseline (standalone and in the lab)
Documentation/                       Templates.md (one section per template), Developer/{Architecture,Importer,JavaScript,AddingATemplate}.md
THIRD_PARTY_NOTICES.md               per template: repo@commit + full MIT text; fonts OFL; photo credits
```

**Decision (forms, 2026-10-24; storage part superseded 2026-10-25).** EXT:form 14.2 auto-discovers
every `Configuration/Form/<Dir>/config.yaml`. Each theme has its own set
`Configuration/Form/Template<Theme>/config.yaml` (pre-created for all ten) for theme-only form
configuration; since the definitions became records (forms storage, below) none of them registers a
folder, and `_shared/` is documentation only. There are **no per-theme prototypes**: the `standard`
prototype is ~287 KB serialized and ten copies would load with every form; markup switches per site
through the 14.2 site settings `form.templates.{templateRootPath,partialRootPath,layoutRootPath}`
and `form.translation.translationFile` in the theme set's `settings.yaml` (key 20 over core key 10,
verified with the real configuration manager). `<formvh:render>` cannot be used in a Content Blocks
skin (no Extbase request → #1791965474; a cached element would also answer POSTs from the page
cache); skins render the site's Form element through `lib.webconTemplatesForm` (EXTBASEPLUGIN
Form/Formframework: first step cached, submit via the non-cacheable perform action; next decision).
Verified: cached render, POST → confirmation, honeypot → rejected, invalid e-mail → error, tampered
`__state` → 400. The base set depends on `typo3/form` and `@import`s
`EXT:webcon_templates/Configuration/Form/WebconTemplates/renderer.typoscript`. Pattern:
`Resources/Private/Forms/_shared/README.md`.

**Decision (Odera pilot, 2026-10-24) — a booking section and its form.** The form is an
ordinary `form_formframework` element in the site's data folder (root+2, never rendered on its
own); the contact section points at it through `records`, so editors can swap or edit it. The skin
renders it with `<f:cObject typoscriptObjectPath="lib.webconTemplatesForm" data="{form}"
table="tt_content"/>`: f:cObject hands the plugin the record's **raw row**, and the plugin reads
`settings.persistenceIdentifier` from the FlexForm XML itself. Reading `{form.pi_flexform}` through
the Record API instead throws `RecordPropertyException` #1725892139 in the frontend (EXT:form's
FlexForm data-structure event, `FlexFormTools::parseDataStructureByIdentifier`), so skins never touch
it. The theme's thank-you markup is set per definition (`finishers[Confirmation].options.
templateRootPaths.20`), because the `form.templates.*` site settings cover only the form itself.
`Configuration/Form/Template<Theme>/config.yaml` is an EXT:form configuration set, not a site set:
it must not appear in a theme set's `dependencies`. Verified on Odera: cached render on three
pages, invalid e-mail → error, valid POST → confirmation with the visitor's name, `?topic=Implants`
→ chip preselected, honeypot field present without inline style.

**Decision (review round, 2026-10-24) — form guard; superseded 2026-10-25.** File definitions
registered through `allowedExtensionPaths` are install-wide: every site's Form element offered
Odera's demo booking form, whose confirmation says nothing was sent, so a real enquiry would have
been dropped. The TSconfig guard of that round (`persistenceIdentifier.removeItems` per file,
re-added per theme set) is gone: the definitions are records and `TemplateFormGuard` filters the
select (forms storage, below). The lesson stays: a template form must never be offered on another
site, and `check-consistency.php` fails on any `persistenceIdentifier.keepItems`/`removeItems` in a
theme set.

**Decision (owner, 2026-10-25) — forms storage: database storage, as TYPO3 14.2 recommends; YAML
stays the seed source.** The forms of the ten templates are real forms: each submission is stored,
mailed and confirmed. Where things live:

- *Definitions* are `form_definition` records (Feature #108653, DatabaseStorageAdapter; file-mount
  storage is deprecated, #108653) in the template's **"Form data" sysfolder** 7920–7929
  (`ReservedBlocks::formDataUid()`, §2 order: odera 7920 … yoga-fitness 7929), next to the
  submissions they store, so editors change them in the Forms module. This was the owner's choice
  ("records on a sysfolder per template where the data reside"). Versioned extension YAML would
  have been read-only in the Forms module (`allowSaveToExtensionPaths: false`) and the simpler
  deployment; the database wins on editability and on the per-template folder. Core keeps
  database definitions at the root level (TCA `rootLevel 1`, every new form at pid 0);
  `Configuration/TCA/Overrides/form_definition.php` sets `rootLevel -1`, so a record may live in a
  page as well. Core still creates new forms at pid 0. Side effect, wanted: for non-admins core's
  `DatabasePermissionChecker` checks the record's *page*, so an editor's page mounts decide which
  template's forms the Forms module shows (core has no isolation for pid-0 forms yet).
- *Seed source:* `Resources/Private/Forms/<Theme>/<name>.form.yaml`. `FormDefinitionSeeder` (a
  pass of `webcon-templates:site:seed`, after the pages, before the records) writes them through
  core's own persistence (FormPersistenceManager → DatabaseStorageAdapter → DataHandler with core's
  one-time `FormDefinitionPersistenceGuard` grant: core rejects every other DataHandler write to the
  table) and moves a new record from pid 0 into the folder with a DataHandler `move` command (not
  guarded). Identity map: `sys_registry` `webcon_templates.seed.forms` / `<slug>`, per definition the
  uid, a fixture hash (YAML + folder) and a record hash read back after writing: pid, label,
  identifier and the **decoded** configuration JSON in canonical form (object member order and
  whitespace do not count, list order does; option order too, because core stores options with an
  explicit order list, `JsonObjectKeyOrderPreserver`). A record saved in the Forms module since the
  last run is skipped and reported, one deleted there is re-created only with `--force`. A
  definition must name the template's folder as `StoreSubmission.storagePid` (else the seeder and
  `check-consistency.php` fail). The pass seeds a site's forms only once its site definition points
  a Form element at `{{form:<name>}}`. Production gets the same records through its seed run.
- *Form elements* point at a record: site JSON `flexform.sDEF.settings.persistenceIdentifier:
  '{{form:<name>}}'` resolves to the bare uid, DatabaseStorageAdapter's persistence identifier.
- *No folder registered:* `Configuration/Form/Template<Theme>/config.yaml` lists no
  `allowedExtensionPaths` any more (a registered file and its record would both appear in the
  Forms module, flagged as duplicates). The sets stay for theme-only form configuration.
- *Form guard:* `Classes/Form/EventListener/TemplateFormGuard.php` (after core's
  `form-framework/modify-data-structure` listener): a template site's Form element offers the
  records in its own folder, every other site everything except template records; the value an
  element already has always stays. The site travels in the flexform data structure identifier
  (`webcon-templates-form-folder`). TSconfig cannot list record uids (they differ per installation),
  and a `keepItems` with file paths would hide the records; `check-consistency.php` fails on either.
  A new form lands in a template's folder when the editor picks it in the create wizard (*New
  forms*, below); one created at the root level is moved there with the List module (cut, paste).
- *New forms (2026-10-25):* core's `DatabaseStorageAdapter` (14.3) offers one storage location, the
  root level, and writes every new record to pid 0, although the create and duplicate wizards render
  a "Location" select for every location an adapter lists and `FormPersistenceManager::save()` hands
  the chosen one to the adapter (`StorageContext::$pid`). `BeforeFormIsCreatedEvent` cannot place a
  record (it fires before the record exists and carries no pid), and guessing "the template the editor
  last worked on" would silently hide a form meant for another site (a non-template site's Form element
  offers no template record). So `Classes/Form/Storage/FormDataFolderStorageAdapter.php` decorates
  core's adapter (Symfony `#[AsDecorator]`: same type `database`, same priority, it takes core's place
  in the adapter chain, the adapter chain being EXT:form's extension point for storages, Feature
  #108653) and delegates every call, except: `getFormManagerOptions()` lists core's location first
  (the wizard's default stays the root level) and then each Form data folder that exists and that
  the editor may write to (core's `DatabasePermissionChecker`: table access, web mount, page),
  labelled "<root page title> › Form data", e.g. "Template: Odera (dental studio) › Form data";
  `isAllowedStorageLocation()` accepts those folders; `write()` of a NEW form with a folder as
  location lets core create the record (persistence guard included) and then moves it with a
  DataHandler `move` command, as the seeder does. If the move fails, the form stays at the root level
  (logged). The interface and the adapter are `@internal` in 14.3: re-check this class on every core
  update, and drop it when core honours `StorageContext::$pid`. Verified: the wizard (owner's session,
  read-only, not finished) shows the eleven locations; a create through the persistence manager with
  location 7923 wrote the record into 7923, from workspace 4.
- *Workspaces (2026-10-25):* `form_definition` is not workspace-versioned, and DataHandler refused
  every save of it from a workspace ("Editing live record is not allowed"; sys_log 466336, the
  owner's session in "AI Review Test", 12:14). `Configuration/TCA/Overrides/form_definition.php`
  sets `versioningWS_alwaysAllowLiveEdit`, the flag core gives `be_users`, `sys_filemounts` or
  `sys_webhook`: a workspace member edits the live record, so a form saved from a workspace is live
  at once (forms are configuration, as before). Verified with the CLI admin in a temporary
  workspace 4 (`setTemporaryWorkspace`, nothing written to `be_users`), through the persistence
  manager the Forms module uses: create (location 7923), update (form editor save path) and delete
  (form manager path) succeeded, no sys_log error; the throwaway record was removed.
- *Submissions:* table `webcon_templates_submission` (plain TCA, `Configuration/TCA/`; no Content
  Blocks: one flat, read-only table needs none of its features): form identifier and label, site
  identifier, page uid, the submitted values as labelled JSON (`[{identifier, label, type, value,
  display?}]`, every element in form order, `display` = the option label a visitor saw), name and
  e-mail for the list view (from the autocomplete tokens, then type/identifier), crdate/tstamp,
  soft delete. No workspace versioning, no language, no relations. Every column is read-only, the
  new-record wizard denies the table (`mod.web_list.deniedNewTables`); editors may delete a record
  (an erasure request), the cleanup purges it. Written by the **StoreSubmission** finisher
  (`Configuration/Form/WebconTemplates/config.yaml`: `finishersDefinition` + form editor
  configuration, so editors can add and configure it in the Forms module; auto-discovered EXT:form
  set, #109412) with a plain insert, as core's SaveToDatabase finisher does: there is no backend
  user in the frontend. Finishers run only after validation, so a filled honeypot never reaches it;
  it checks once more and stores nothing then. A missing or non-numeric `storagePid` stops the form
  with the finisher error (the mail is not sent either).
- *E-mail:* `EmailToReceiver` with example.com placeholders only (`forms@example.com`,
  `no-reply@example.com`). The lab's pattern (Desiderio: `desiderio.forms.receiverAddress` etc. and a
  `BeforeEmailFinisherInitializedEvent` listener; the lab's site configs set none, so Desiderio mails
  go to `hello@example.com`; Powermail's real route lives in its tt_content records): site settings
  `webconTemplates.forms.receiverAddress/-Name`, `senderAddress/-Name` (base set), applied by
  `ConfigureTemplateFormEmail` on template sites, replacing only the placeholders (an address an
  editor typed in the Forms module stays). Empty sender setting → `MAIL defaultMailFromAddress`.
- **Decision (2026-10-25) — mail only with a real recipient.** A template site without a receiver
  sends nothing; the stored submission is the copy that counts. `EmailToReceiver`'s implementation
  is `Classes/Form/Finisher/ReceiverEmailFinisher.php` (core's `EmailFinisher`, registered in
  `Configuration/Form/WebconTemplates/config.yaml`), whose `isEnabled()` — core's own switch,
  asked by `AbstractFinisher::execute()` before anything runs — applies the site settings exactly as
  `ConfigureTemplateFormEmail` will, resolves the recipients as core does (`{field}` placeholders,
  invalid entries dropped) and answers false when none reaches a person (`Form/Model/ReceiverAddress`:
  example.com/.net/.org and sub-domains, `.example`, `.test`, `.invalid`, `.localhost` never do).
  StoreSubmission before it has stored the record, Confirmation after it still runs; the forms log
  says "EmailToReceiver skipped" (counts only). Every other site gets core's finisher unchanged; an
  address an editor typed counts as real; when a mail goes out, the listener also drops reserved
  recipients next to the real ones. Why not an event: `BeforeEmailFinisherInitializedEvent` fires
  inside the finisher, after the enable check, and cannot skip it; `AfterFormIsBuiltEvent` has no
  request (no site); and finisher objects expose no options to a listener. Unit test:
  `Tests/Unit/Form/ReceiverDecisionTest.php`. **To enable mails on a site:** set
  `webconTemplates.forms.receiverAddress` (and `-Name`, best also `senderAddress`, else
  `MAIL defaultMailFromAddress`, else the `no-reply@example.com` placeholder stays the From) in
  `config/sites/template-<slug>/settings.yaml`, e.g. `'%env(TEMPLATE_FORMS_RECEIVER)%'`, then flush the
  system caches (site settings are cached in `cache.core` under a key that does not change with
  `settings.yaml`) or deploy. Verified in the lab (Fernlow /book, Mailpit API): without the setting,
  record stored, confirmation shown, no mail; with a temporary `settings.yaml`
  (`forms-check@webconsulting-typo3-lab.ddev.site`), one mail to it, Reply-To the visitor; after
  removing it, no mail again. The four test records and the test mail were deleted.
- *Friendly Captcha: not added.* The keys are a Free plan (1,000 requests a month, one domain,
  non-commercial) shared with the live Desiderio and camp forms; the widget brings its own look into
  ten designs; every template site config would need the `%env()%` keys. The honeypot, the
  3-month retention and a placeholder recipient keep spam harmless on demo sites. To add it later:
  a `Friendlycaptcha` element + validator per definition (as Desiderio's) and the four
  `friendlycaptcha_*` keys in `config/sites/template-<slug>/config.yaml`.
- *Privacy note:* every definition ends with a `StaticText` in the template's voice: what is stored,
  "for 3 months, then deleted", and a link to the lab operator's privacy page (`t3://page?uid=101`).
  The theme StaticText partials render inline HTML (sanitised, `t3://` resolved, block tags dropped,
  as core's partial since 14.2). Confirmations stay honest: fictional business, stored for 3
  months, nobody answers.

*Workspaces (superseded 2026-10-25, see "Workspaces" above):* until the TCA flag, the Forms module
saved a database definition only in the Live workspace.

*Verified 2026-10-25 (lab, TYPO3 14.3.10):* 21 records seeded into 7920–7926/7928/7929 (Halftone
has no forms), every Form element points at its record, the Forms module lists each form once
("Database", one reference each); the Form element offers Odera exactly `oderaBooking`, Ocra its
eight, a Desiderio element only the Desiderio YAML forms. Edit through core's storage adapter (the
module's save path): the frontend showed the new submit label, the seeder's dry run skipped
`form:booking` as "changed in the Forms module"; after the revert it reported it unchanged.
Playwright submitted 14 forms (one or more per template) with "Test Person / test@example.com":
14 records in the right folders (labelled JSON, name, e-mail, site, page), 14 mails in Mailpit (before the "mail only with a real recipient" decision)
(to the placeholder, Reply-To the visitor), every theme's confirmation; a filled honeypot (Odera,
Parley waitlist) stored and mailed nothing. Cleanup: dry run counted 14 expired + 1 editor-deleted,
the scheduler task (`scheduler:execute --task=11`) deleted all 15, a second run deleted 0.

**Decision (2026-10-25) — retention: 3 months, hard delete, one service.**
`SubmissionCleanupService` deletes, for good and with plain SQL, every submission in the given
folders created before the cutoff, plus younger rows an editor already deleted (DataHandler would
only copy each deleted row into `sys_history`, i.e. keep the data the deletion removes); it logs
the counts and is idempotent. Cutoff: calendar arithmetic, a missing day clamps to the month's last
day (31 May − 3 months = 28/29 Feb; PHP's own `-3 months` would give 3 March). Two entry points:

- Scheduler task **"Delete old form submissions"** (native TCA task type, TYPO3 14 #107526; fields
  are `tx_scheduler_task` columns: `webcon_templates_storage_pids` — comma-separated page uids,
  validated as whole numbers in `validateTaskParameters()` —, `webcon_templates_retention_amount` +
  `_unit` — a number and days/weeks/months/years, the clearest editor UX, default 3 months —,
  `webcon_templates_dry_run` — count only). Registered only when EXT:scheduler is installed (it is a
  `suggest`, not a dependency); the task class is excluded from DI.
- `webcon-templates:forms:cleanup [--pids=7920,…] [--older-than="3 months"|90d|12w|1y|P3M] [--dry-run]`.

`webcon-templates:forms:schedule-cleanup` provisions the task once (group "Privacy & retention",
the ten folders, 3 months, cron `30 3 * * *`, no parallel runs) through DataHandler, so core's
scheduler hook builds the execution exactly as the module's form; an existing task (also a
disabled one) is left alone. **A schedule is not a runner:** neither the lab's DDEV (no cron
add-on) nor the Coolify container (no cron daemon; its entrypoint runs other cleanups at start
instead) calls `scheduler:run`. Until someone decides on a runner, the task runs only by hand
(`typo3 scheduler:execute --task=<uid>`, or the command). Infrastructure was left unchanged.

**Decision (review round) — the booking section's `records` field.** Content Blocks lists a
Relation field's `allowed` as non-overridable per type (`TcaGenerator::getNonOverridableOptions`:
the column is shared, here with core's shortcut), so `allowed: tt_content` cannot be set on the
contact/cta archetype. Instead: the field's description says it takes the site's Form element, a
theme set points the record browser at its data folder
(`TCEFORM.tt_content.records.types.webcon_templates_contact.config.elementBrowserEntryPoints._default
= <root+2>`, verified: `data-entry-point="7002"`), and skins pick only a `form_formframework`
record (anything else renders the section without a form, in the info layout).

**Decision (integration, 2026-10-24) — one truth for names.** Templates (slug, theme, root
uid) come from `Classes/Seeding/ReservedBlocks.php` `BLOCKS`; archetypes, item subsets,
variant ints, tones, child tables and collection columns from `Build/Data/archetypes.json`.
Fixed names: CTypes `webcon_templates_<archetype>`, Content Blocks `webcon-templates/<x>`,
child tables `webcon_templates_item` / `webcon_templates_fact`, tt_content collection columns
`webcon_items` (→ item) / `webcon_facts` (→ fact), item collections `facts` / `links` /
`features` (→ fact), theme set `webconsulting/webcon-templates-<slug>` in
`Configuration/Sets/Template<Theme>/`, form set `webconsulting/webcon-templates-forms-<slug>`,
site `template-<slug>`, XLIFF domain `webcon_templates.themes.<snake>`.
`Build/Scripts/check-consistency.php` checks every other place against these two sources: the
§2 table, `_meta.templates`, `upstream.json`, every Content Block's fields/collections/item
subset/files, variant labels, the base set's skin paths and TSconfig, the leak guard, the form
sets, theme sets (when present), each site JSON (unknown archetype/variant/tone/collection =
error; an item field outside the archetype's item form = warning, because editors cannot see
it) and the lab's `config/sites` (only `template-<slug>` may claim a reserved root). The
importer warns about item fields outside the item form as well (the Odera FAQ answers were
mapped to `text`, which the FAQ form does not show; they are `content` now).

## 4. Fluid 5.3 components

- One collection per theme, exactly like Desiderio:
  `Classes/Components/<Theme>/ComponentCollection.php extends AbstractComponentCollection`,
  template path `EXT:webcon_templates/Resources/Private/Themes/<Theme>/Components/`.
  Templates declare it per file:
  `xmlns:odera="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/Odera/ComponentCollection"`
  (prefix = the theme prefix from §2). Calls: `<odera:molecule.sectionHeader …>`.
- Taxonomy Atom → Molecule → Organism (+ Layout), top-down: fix atoms first, CE skins
  only compose atoms/molecules of their own theme; page layouts may use organisms.
- Typed `<f:argument>` at the top of every component; undeclared arguments throw in
  Fluid 5 — new arguments must be optional. `class` + `attributes` (array) arguments
  for extra classes/data-*/aria-*. Default `<f:slot/>` and named slots where useful.
- Keep upstream class names and DOM nesting exactly — beauty comes from the
  template's own markup + CSS. Astro scoped attributes `data-astro-cid-*` are renamed
  to stable `data-tpl-<component>` in HTML and CSS.
- Plain text fields: `{data -> f:render.text(field: 'header')}` style (Visual Editor
  inline editing); RTE: `f:format.html`. A Content Blocks `Link` field is an object:
  test `{x.link.url}`, never `{x.link}`.
- Accent headlines: editors type `*word*` (emphasis) and `|` (line break) in plain
  header fields; `tpl:format.accent` / `tpl:format.lines` render them (escape first).
  Both return `UnsafeHTML`, so they chain in either order
  (`{data.header -> tpl:format.accent() -> tpl:format.lines()}`) and survive being passed
  on as a component argument typed `string|TYPO3Fluid\Fluid\Core\Parser\UnsafeHTML`.
  Arguments: accent `tag` (em|i|strong|b|mark|span|small|u, default em), `class` (default
  `accent`); lines `wrap` (same tags; one element per line instead of `<br>`), `class`
  (default `line`), `inner` (a second, class-less element inside each line: `<span
  class="ln"><span>…</span></span>`), `classes` (comma list cycled over the lines, e.g. `c,l,r,c`).
  Wrapped lines are joined with one space, so headings read "Book a visit" (not "Booka visit") in
  accessible names, reader mode and snippets; skins use these arguments instead of `f:split` loops,
  which would ignore `\|`. `\*` / `\|` are literal. `tpl:format.plain` drops the markers for
  attributes, `aria-label`, meta and sr-only h1s (normal Fluid escaping). In the Visual
  Editor the raw field must stay editable, so headlines use
  `<f:editMode><f:then>{data -> f:render.text(field: 'header')}</f:then><f:else>{data.header
  -> tpl:format.accent() -> tpl:format.lines()}</f:else></f:editMode>` (the neutral CB
  templates do).
- **Decision (Visual Editor check, 2026-10-25) — every printed field is editable in place.** Verified
  end to end on all ten sites (edit frame, hit test of every editable, one save round trip each):
  - Any field a skin prints is printed through `f:render.text` (its frontend output is the escaped
    value, so pages stay byte-identical); a field split at `|` (badges, details, periods, labels of a
    switch) or shown only as a loop of words is printed raw and whole in `f:editMode`.
  - A component that takes such a value as a string argument gets a slot for the editable
    alternative (Odera Frame/PageHead `badge`, Quell Photo and Fernlow/Ocra PageHead `caption`,
    Halftone DeskBar, Kicker/PlateHead `kicker`, Author role, Quiet Pages HeadRow `lead`/`label`);
    the caller passes `<f:editMode>{data -> f:render.text(field: …)}</f:editMode>`.
  - Text the editing view would not show — screen-reader-only headings, the parts of pinned scenes
    and tickers, a ring of SVG text, the labels of a switch — is shown while editing, styled in the
    theme's `overrides.css` "Visual Editor" section and scoped with `:has(ve-editable-text)`, so
    only the editing view changes (not reduced motion, not the element library's previews, which
    set `html.tpl-edit` too). Tickers stand still and wrap; a functional control (tab, pill,
    switch) stays a plain control and its label is edited beside the panel it opens.
  - The element library's floating "+" (`ve-element-library-button`: fixed in the editing frame,
    44 px, 18 px from the right, 14 px from the top) must not cover the header's right-hand
    control: every theme clears it in its "Visual Editor" CSS section, scoped with
    `html.tpl-edit:not(.tpl-preview)` (`boot.js` sets `tpl-edit` when `window.veInfo` exists and on
    previews, which add `tpl-preview` and have no header): the header row gets 72–80 px right
    padding (Fernlow's inset bar 56 px, Quell's floating menu button `right: 72px`). Verified on all
    ten at 1440, 1024 and 390 px with a 4 px margin around the button (2026-10-25).
  - `ve-editable-text { text-transform: none !important; }` in every theme: the editor stores the
    editable's `innerText`, which carries CSS `text-transform`, so an uppercase label edited in
    place was saved in capitals (found on Halftone's desk heading).
  - (QA round, 2026-10-25) Headlines are edited raw, so a line marker joins two words into one
    ("Porcelain|*veneers*"), and the editor's contenteditable breaks a word that does not fit
    anywhere: `overflow-wrap: break-word` sits on the span inside `ve-editable-text`'s shadow root,
    which page CSS cannot reach (Odera's page bands and FAQ heads broke mid-word at 1280 and 1680
    px). Each theme's "Visual Editor" section therefore sizes an editable headline with markers
    (`:is(h1, h2, h3) > ve-editable-text:is([value*="|"], [value*="*"])`) to `min(1em, N cqi)` of
    its heading (`container-type: inline-size` on the heading, while editing only), N = 100 / (the
    widest raw headline word in em × 1.04): Odera per kind of heading (page bands 10.2, booking heads
    11.8, section heads 12, opening 14.2, team 15.2, banner 16.7), Yoga Fitness 11, Ombra 11.8,
    Fernlow 14.2, Ocra 15.1, Quell 16, Atelier Kō 17.6, Halftone 18.2 (canvas `measureText` of every
    header word, markers kept, in the heading's font). A heading that sizes to its content (a flex
    or grid item without a definite width) is left out by class: as a size container it collapses
    to nothing (probed on every live page at 1440, 1024 and 768 px). Parley and Quiet Pages have only
    such display headings and no rule; their widest raw words fit every heading column. Only the
    editing view changes; a headline whose raw word is wider than its kind's widest needs a smaller N.
  - Not editable inline by design: menus and listing cards of other pages (titles, abstracts,
    authors of the pages they link), values that only feed attributes or links (`alt`, `#topic=`
    keys), and site settings (brand, footer description).
- Component attributes are public API: a value printed into a tag through a raw string is escaped
  inside it (`{f:if(condition: id, then: ' id="{id -> f:format.htmlspecialchars()}"') ->
  f:format.raw()}`), and an attribute is printed only when it has a value (no `class=""`/`id=""`).
  A section keeps upstream's id (`#book`, `#treatments` …) through the layout component's `anchor`
  argument; TYPO3's own `#c<uid>` target then sits on an empty `.tpl-anchor` inside it.
- Fluid 5 traps: braces in static text/inline CSS/JSON must be escaped or moved out of
  templates; `f:translate extensionName=` reads locallang.xlf — always use the full
  `LLL:EXT:…` path or a translation domain key; `{g:present}`-style inline VH output in
  tag attributes arrives as a string.

## 5. Content elements: 18 shared archetypes, re-skinned per site

Why: tt_content has 940 of 1017 possible columns and the TcaSchema cache is ~267 MB
(each CType ≈ +0.7 MB). 10 × ~12 per-template CTypes would add ~100 MB; 18 shared
archetypes add ~13 MB and **zero** new scalar columns.

CTypes (`typeName: webcon_templates_<x>`, Content Blocks name `webcon-templates/<x>`,
`prefixFields: false`, group `webcon_templates`):

`hero, marquee, statement, split, itemlist, cards, banner, team, testimonials, faq,
pricing, facts, logos, contact, cta, posts, gallery, tabs`

"Content elements for these templates only" is enforced per site:
1. Each theme set's `page.tsconfig` sets `TCEFORM.tt_content.CType.keepItems` to the
   archetypes that theme uses + `text, textmedia, image, header, form_formframework,
   shortcut` and renames them (`mod.wizards.newContentElement.wizardItems…`,
   `TCEFORM.tt_content.CType.altLabels`) in the template's own words ("Tasting menu").
2. Content Blocks site-set restriction (the theme set lists exactly its archetype CB sets
   if CB provides them).
3. Global `Configuration/page.tsconfig` removes all `webcon_templates_*` CTypes; theme
   sets re-add theirs. Verify on camino/blogs/desiderio that none appear.

**Fields.** Only existing `prefixFields:false` tt_content identifiers with their
existing type (header, header_layout, subheader, bodytext, eyebrow, lead, note,
caption, badge_text, cta_label, cta_link, secondary_label, secondary_link, quote_text,
author, role, address, image, images, period_label, … — verify every identifier and
its type against the existing Content Blocks before use; single-line text =
`Textarea rows: 1`, never `Text`). No new Select/Radio/Checkbox on tt_content.
Exactly **two** new tt_content columns (INT, collection pointers), added with
`Build/Scripts/apply-schema.php` (innodb_strict_mode off; copy from astryx):
- `webcon_items` → table `webcon_templates_item`
- `webcon_facts` → table `webcon_templates_fact`
(shared across archetypes via overrideType/columnsOverrides; if Content Blocks cannot
share one collection column across blocks, fall back to `prefixField: true` per
archetype and record the decision + column count here.)

`webcon_templates_item` fields: kicker, title, accent, text (Textarea), content (RTE),
value, unit, price, period, badge, link (Link), link_label, category (all single-line
= Textarea rows 1), image (File max 1), images (File max 12), placement (select),
tone (select), featured (checkbox), nested collections `facts`, `links`, `features` →
`webcon_templates_fact`. `webcon_templates_fact`: label, value, detail, link.

**Variants** = core `layout` field (int), relabelled per CType and site:
`TCEFORM.tt_content.layout.types.webcon_templates_<x> { disabled = 0, keepItems = …,
addItems.<int> = LLL:…, altLabels… }`. Stable global ints per archetype variant live in
`Build/Data/archetypes.json` (≥ 10). **Tone** = core `frame_class` relabelled per theme
(default / tone-muted / tone-inverse / tone-accent). Media side = `imageorient`.
Skins branch with `f:switch` on `{data.layout}`.

**Skin resolution.** Content Blocks renders with `templateRootPaths.20` and
templateName `frontend`. Each theme set adds
`tt_content.webcon_templates_<x>.templateRootPaths.30 =
EXT:webcon_templates/Resources/Private/Themes/<Theme>/ContentElements/<x>/` (+ partials).
Core CTypes: `lib.contentElement.{template,partial,layout}RootPaths.30 = …/Themes/<Theme>/CoreContent/…`.

**Decision (core, 2026-10-24) — collection model: ONE shared column works.** Spiked for real
with Content Blocks 2.4.10 (18 blocks): every archetype declares `webcon_items` /
`webcon_facts` (`type: Collection`, `foreign_table`, `shareAcrossTables`,
`shareAcrossFields`, block-level `prefixFields: false`, no `prefixField`). CB compiles it to
one tt_content column whose TCA holds only the non-overridable relation keys
(`foreign_table`, `foreign_field: foreign_table_parent_uid`, `foreign_table_field: tablenames`,
`foreign_match_fields.fieldname`); label, `maxitems` and the archetype's child form
(`overrideType` → `overrideChildTca.types.1.{showitem,columnsOverrides}`) live in each
CType's `columnsOverrides`. Verified: FormEngine compiles **and renders** a new record of all
18 types and the edit form of existing ones with children (CLI, `TcaDatabaseRecord` group +
`NodeFactory`); the inline child form of each archetype shows only its field subset with its
labels (faq: Question/Answer/Group); DataHandler writes nested children (items → facts /
links / features) through the one column with correct `tablenames`/`fieldname`/parent uid;
the frontend record transformation exposes `{data.webcon_items}`, `{item.facts}`,
`{item.links}`, `{item.features}`, `{data.records}`, `{data.pages}` and files. **tt_content
940 → 942 columns** (only `webcon_items`, `webcon_facts`, applied with
`Build/Scripts/apply-schema.php --apply`, which by default touches only this extension's
statements). A fully populated hero row (every field it shows, lead 2.2 KB, note 1 KB, three
file references, two items, two facts) was written without "Row size too large".
Child fields in `overrideType` repeat `type` + `useExistingField: true` (the item table is
not base TCA) and their rows/required/richtext. **Seeder trap (also found by the seeder):**
DataHandler NEW ids in inline/group values must not contain `_` (RelationHandler reads
`<table>_<uid>` out of them → children silently not attached); use `NEW` + alnum.

**Decision (integration, 2026-10-24) — `testimonials` shows `lead`.** Odera (and most
review bands) set an intro paragraph under the heading; `lead` is an existing tt_content
column, so the archetype gained the field (archetypes.json, config.yaml, labels, both
templates) without a schema change. Changing an archetype's fields is always that recipe plus
one full cache flush; a field that does not exist in `Build/Data/field-library.json` with the
same type would be a new column and is not allowed.

**Decision (core) — cost, measured.** TcaSchema `267,011,792 → 288,085,229 B` (+21.1 MB,
≈ 1.17 MB per CType: more than the 0.7 MB estimate because each type carries the
`overrideChildTca` of its item form); `ContentBlocks_Compiled.php` 11,955,260 → 12,459,829 B;
`tca_base` 5,976,274 → 6,143,578 B. With all ten templates: see §14 (the ten themes added
+0.2 MB, only through new fields and variants).

**Decision (integration, 2026-10-24) — variants and fields from ten templates.** Reuse an
existing int with the theme's `altLabels` first (Halftone and Ocra needed no new int). New ints
were appended from a range per template so parallel work never collides: `100 + 10 × (§2 rank −
1)` (Quell 120–129, Parley 150–159, Halftone 170–179, Quiet Pages 180–189; Odera's later
expansion 200–209). In use: hero 150, tabs 151, cards 152, pricing 153, statement 154 (Parley),
itemlist 120 (Quell), posts 180–184 (Quiet Pages; Halftone reuses 180). A variant's `templates`
list names every template whose site JSON uses it. Fields added the §5 way (existing columns):
`logos.lead`, `cta.images`, `cta.note`.

**Decision (integration) — a theme without forms drops the Form element.** The form guard hides
only this extension's definitions; other extensions' (Desiderio's eleven, with real recipients)
are offered on every site that keeps `form_formframework`. Halftone has no forms, so its
`CType.keepItems` leaves the Form element out (verified: 7070/7073 offer 9 types, none a form).

**Verified (integration, 2026-10-24, FormEngine + wizard, `Build/.cache/final/cross-site.php`).**
camino 99 (553 CTypes), blog 15, desiderio 505 and astryx 1290: no `webcon_templates_*` CType, no
wizard element, no template form definition. Each template root and one inner page: exactly the
archetypes its set lists (4 Halftone … 14 Parley) + the six core types (five on Halftone), the
wizard the same, the Form element exactly the theme's own definitions (1–8), nothing foreign.

**Decision (core) — variants, tones, proven on a throwaway site.** FormEngine applies
`keepItems` *before* `addItems` and `removeItems` after (TcaSelectItems), so `keepItems`
only filters core's own items. The base set therefore sets, per archetype,
`layout.types.<ctype>.keepItems = 0` (drops core's Layout 1–3) and relabels 0 as
"Standard"; a theme set adds exactly its variants with `addItems.<int> = LLL:…` (+ `altLabels`)
— proven: `keepItems = 0` + `addItems.10/11` + `altLabels.0` gave exactly {0, 10, 11} with
the site's labels on that site and the untouched core list elsewhere. Tones: the base set
keeps `default` and adds `tone-muted|tone-inverse|tone-accent` per archetype; theme sets
rename with `frame_class.types.<ctype>.altLabels.<tone>` or drop with `removeItems` (both
proven). `imageorient` on split: `keepItems = 25,26` (beside right/left). `sectionIndex`
sits in the Appearance tab after the frames palette (`useExistingField`), no TYPO3/Links.

**Decision (Odera pilot) — layer 2 proven.** `Configuration/Sets/TemplateOdera/config.yaml` lists
the nine Content Blocks sets it skins plus `webcon-templates/item` and `webcon-templates/fact`; with
layers 1 and 3 the Odera wizard (`NewContentElementController::getWizards` + the CB event) and
the CType select both show exactly the nine archetypes in Odera's words + the six core types (15),
variants and tones carry Odera's labels, and camino (99) and desiderio (505) still show no
`webcon_templates_*` element.

**Decision (review round) — core content elements on template sites.** The neutral and theme core
skins read `frame_class` as the tone and ignore core's Layout 1–3 and frames. The base set therefore
gives text, textmedia, image, header, shortcut and form_formframework `layout keepItems = 0`
("Standard") and `frame_class keepItems = default` + the three tones; theme sets rename the tones
for these six types like for the archetypes (Odera: Ivory/Sand/Charcoal/Ultramarine, verified on
7004; camino unchanged).

**Decision (2026-10-25) — core text variant "Note" (layout 90), the thank-you on every home.** The
owner asked to thank each template's author on its home page, quietly and in the template's look.
A core `text` element with `layout: 90` renders the template "Note" instead of "Text" (base set
`tt_content.text.templateName` CASE on `layout`; TSconfig `layout.types.text.addItems.90`, label
`variant.note`): each theme's `CoreContent/Templates/Note.fluid.html` draws one or two lines in the
footer's small print, in the theme's own band (Odera on the charcoal of the booking section with
the same-tone seam, Ombra in the reservation's dark floor, Quell in the two-thirds column, Fernlow
as one more paper sheet, Atelier Kō/Halftone/Yoga Fitness ruled, Parley centred, Ocra at the gutter,
Quiet Pages in the shell after the subscribe box); the neutral fallback is
`Fallback/Content/Templates/Note.fluid.html`. No layout wrapper, no heading (the header is never
printed, so the one-h1 rule and the outline hold), `id="c<uid>"` as every element, the text
editable in place. Content (mapping `content:` key `thanks`, last on the home): "Thank you,
<Author>. This site is <Template> by <Author>, shared under the MIT licence [link to the LICENSE at
the pinned tag or commit] and rebuilt for TYPO3 v14 in the lab. Original on GitHub" + "© <year>
<holder> · MIT · Image credits and licences". Authors: Formgong (Odera, Quell, Fernlow, Ocra),
Andrei Alba / xocothemes (Ombra, Atelier Kō, Quiet Pages), Alex Prokhorov / Startfrom (Parley),
ondelva (Halftone), Scintillaweb (Yoga Fitness). A new layout int was chosen over a marker class in
the RTE text so editors can pick the variant like any other and no existing text element changes.

**Decision (core) — CType restriction, proven.** Global guard
`CType.removeItems := addToList(webcon_templates_<x>)` (Camino pattern); a theme set
re-adds with `:= removeFromList(…)` and narrows with `CType.keepItems`. On the spike site the
CType select listed exactly the kept archetypes + six core types (tabs excluded by
keepItems; `CType.altLabels` and the wizard's `…wizardItems.webcon_templates.header` /
`elements.<ctype>.title` applied); the real wizard (`NewContentElementController::getWizards`
+ `ModifyNewContentElementWizardItemsEvent`) showed the same 17. On camino (99), blog (15)
and desiderio (505) neither the CType select (camino: 554 types) nor the wizard contains any
`webcon_templates_*` item (the empty group is dropped by the wizard). The base set includes no
Content Blocks virtual set (that would hide every other block on the site). The virtual sets
exist as `webcon-templates/<x>` (+ `webcon-templates/item`, `webcon-templates/fact`,
`webcontemplates/content-blocks-bundle`); a theme set that lists its archetypes there (plus
item and fact) also hides every Desiderio/Astryx block on its site (layer 2 above).

**Decision (core) — skin paths come from one setting.** The base set derives every theme
path from `webconTemplates.theme.name` (UpperCamel folder, set in the theme set's
`settings.yaml`): PAGEVIEW `paths.10`, `tt_content.webcon_templates_<x>.templateRootPaths.30
= …/Themes/<Theme>/ContentElements/<x>/` for all 18, one shared
`partialRootPaths.30 = …/Themes/<Theme>/Partials/` for all archetype skins, and
`lib.contentElement.{template,partial,layout}RootPaths.30 = …/Themes/<Theme>/CoreContent/…`.
A missing file falls back to the key below, so a theme set needs no path TypoScript (it may
still set the keys explicitly). Proven: a spike set's `.30` skin replaced the faq archetype on
its site only.

## 6. Mini importer

Two steps, deliberately small:

1. **harvest** (host, `node Build/Importer/harvest.mjs <slug>`): clone the pinned upstream
   into `~/.cache/webcon-templates/<slug>/src` (outside the lab tree and Mutagen); plain
   HTML templates need no build; Astro templates build in a throwaway container
   (`docker run --rm -v …:/src node:22 sh -c "npm ci --ignore-scripts && npm run build"`,
   no lab mounts). Copy the built output's HTML, CSS, fonts, images and content JSON
   (no node_modules, no JS bundles beyond what is needed for reference) into
   `Build/Templates/<slug>/snapshot/`; write `upstream.lock.json` (repo, commit, licence,
   copyright line, tool versions) and `LICENSE.upstream`.
2. **import** (ddev, `ddev typo3 webcon-templates:import <slug> [--filter=…] [--dry-run]
   [--write-templates]`): reads the snapshot + `mapping.yaml` and runs an ordered,
   idempotent filter chain:
   - `strip`: remove framework runtime (astro islands, ClientRouter, prefetch, analytics,
     third-party form endpoints/keys, Google Fonts links)
   - `scope`: `data-astro-cid-*` → `data-tpl-<component>` (HTML + CSS)
   - `assets`: images → WebP (≤ 2400 px, ≤ 350 KB) into `Resources/Private/Fixtures/<Theme>/`
     as `<slug>-<role>-<sha8>.webp`; chrome art/fonts → `Resources/Public/Themes/<Theme>/`;
     rewrite `url()`/`src`; enforce `assets.yaml` (unknown licence or denylisted file = fail)
   - `links`: internal routes → `{{page:<key>}}` placeholders; mailto/tel kept
   - `text`: section texts → `Resources/Private/Data/Sites/<slug>.json` fields; chrome UI
     strings → XLIFF units (`Themes/<snake>.xlf`), ICU placeholders; text rules from
     mapping.yaml (curly quotes, identity scrub)
   - `css`: upstream CSS (+ filters) → `Resources/Public/Themes/<Theme>/Css/theme.css`
     (Tailwind themes: compile with `@tailwindcss/cli` and `@source` over the theme's
     Fluid files + site.json)
   - `fluid`: escape `{`/`}` in static text, drop comments, emit section fragments as
     **first-draft** Fluid skins/components only with `--write-templates` and only where
     the target file does not exist (hand-refined templates are never overwritten).
   "Basic filter updates" = `ddev typo3 webcon-templates:import <slug> --filter=text,assets,css,labels`
   re-runs the data filters on the frozen snapshot in seconds.

Schemas of `upstream.json`, `mapping.yaml` and `assets.yaml`, the snapshot layout and every
option: `Documentation/Developer/Importer.md`.

**Decision (importer, 2026-10-24):**
- `labels` is its own filter (the XLIFF half of `text`), so the documented
  `--filter=text,assets,css,labels` works; canonical order
  `strip,scope,assets,links,text,labels,css,fluid`. Labels read the pristine page (section
  drops never take a label away) and merge into the XLIFF file (units the mapping does not
  own are kept).
- Formgong release zips are not GitHub assets: `upstream.json` `extras` pins
  `downloads.formgong.com/…/<slug>-astro.zip` (v1.0.0) by sha256 for the self-hosted fonts,
  `site.css` @font-face and `content.json`; the HTML repo (Odera v1.1.0) stays the markup.
- Snapshot = `pages/` (byte-exact HTML per route), `assets/` (only referenced images, fonts,
  CSS, mirroring site paths), `extras/`, `content/`, `licences/`, plus `routes.json`,
  `assets.json` (sha256 + `aliases`: smaller srcset candidates and Astro derivatives of the
  same source point at the one kept file) and `scripts.json` (JS names only). Social
  preview images are not harvested. Halftone builds with network (Astro fonts API).
- Only images claimed by a `files:` rule become fixtures; other section images are
  reported, never shipped. `sha8` is the first 8 hex of the shipped source bytes; a WebP
  already within budget ships byte-identical, re-encoded ones lose their metadata.
- `Build/Templates/<slug>/import.lock.json` records the sha256 of every generated file:
  a file edited since the last import (or written by someone else) is skipped and
  reported unless `--force`; any error blocks every write. The site JSON is validated
  against `Resources/Private/Data/Sites/_schema.json`. A field an archetype's form does not
  show is a warning (the column exists), an unknown child-table field an error.
- Review round: the text extractor writes a literal `*` (accent mode) / `|` (lines mode) of
  upstream text as `\*` / `\|`, and RTE links keep only http(s), mailto, tel, relative, fragment
  and `{{…}}` targets (anything else unwraps to its words; `TextExtractorTest`). A collection item
  field may read `parallel: true`: the n-th match of its selector in the collection's parent feeds
  the n-th item (Odera's treatment index labels live beside the items). Pages take literal
  `fields:` (e.g. `link` of a doktype 3 menu entry, link placeholders resolved). `generate:
  imageCredits` states the credit most images share once and adds a differing credit to the image's
  own line; on a `textmedia` entry it also writes every image as a captioned thumbnail
  (`files.assets`, alt "" because the caption describes it); `none (…)` modifications read
  "unmodified (…)".
- Drafts (`--write-templates`) go to `Themes/<Theme>/ContentElements/<archetype>/frontend.fluid.html`
  (one `f:switch` case per variant) and `Themes/<Theme>/Components/Organism/{SiteHeader,SiteMenu,SiteFooter}/`.

**Decision (integration, 2026-10-24) — what the ten templates added.**
- `derived/…` asset rows ship (and are credited) without a File rule: generated additions, a
  hand-written `@font-face` file that dedupes upstream's identical font files (Ocra's
  `derived/fonts.css`, referenced from `css.fontFaces`), static frames of Lottie animations
  (Parley). The import never overwrites a file it did not write (a hand-placed fixture is
  skipped as unknown), so delete such a fixture before its row moves to `derived/`.
- Pages take `files:` (a rule read from the page's route, or literal fixtures; an article's
  `media`) and `fields:` with core's camelCase columns (`lastUpdated`). Literal content entries
  may be records of other tables (`table: sys_category`). File rules take `link:` (→
  `sys_file_reference.link`; Quiet Pages links "Photo by … on Unsplash").
- The credits generator lists a file once (two upstream files replaced by one fixture) and names
  a decorative picture by its credit. It states only the **largest** group of identical credits
  once; give all generated rows of a template one generator/modifications string, worded true
  for the whole group, or half the thumbnails repeat a long line (known limitation: stating
  every sizeable group would be better).
- Known limitation: `curlyQuotes` also curls quotes inside `<pre>`/`<code>` (Quiet Pages' code
  sample); write `&#39;` in the mapping until the rule skips code.
- The labels filter merges and never drops a unit: to prune one, delete the theme XLIFF and
  re-run `--filter=labels`.

## 7. Sites and seeding

- Site identifier `template-<slug>`, `config/sites/template-<slug>/config.yaml` in the lab
  repo: `base: 'https://webconsulting-typo3-lab.ddev.site/templates/<slug>/'`,
  baseVariant for `applicationContext == "Production"`:
  `https://typo3-lab.webconsulting.at/templates/<slug>/`; `rootPageId` from §2;
  `dependencies: [webconsulting/webcon-templates-<slug>]`; one language (id 0, `en-US`
  or `en-GB` as the copy is written); errorHandling 404 → `t3://page?uid=<root+1>`.
- Reserved uids: root = `<root>`, 404 page = `<root+1>`, Forms/data sysfolder = `<root+2>`,
  `<root+3..+9>` reserved. A second range (2026-10-25, decision below): element library folder
  `7900 + rank − 1`, page tree divider `7910`, form data folder `7920 + rank − 1`. **Before any ordinary page is created, the seeder reserves all
  ten blocks in one pass** (create every root/404/folder with explicit uids via DataHandler
  `suggestedInsertUids`, highest last) so AUTO_INCREMENT jumps past 7099 and ordinary pages
  never land inside a block. A guard (QueryBuilder with `removeAll()` restrictions)
  refuses to run if a reserved uid is held by a foreign page (also deleted/hidden ones).
- `ddev typo3 webcon-templates:site:seed --template=<slug>|--all|--scratch|--reserve-only [--dry-run] [--force]
  [--remove [--purge]] [--allow-production]` (`-v` lists every planned write):
  DataHandler only (datamap/cmdmap, NEW ids), workspace 0, refuses Production unless
  `--allow-production`; takes an exclusive lock so two seed runs never overlap. Upsert by
  identity map in `sys_registry` (namespace `webcon_templates.seed`: key → uid + hash of
  seeded values); a record whose current values differ from the stored hash was edited
  by someone → skip and report (unless `--force`); removed keys → soft delete (filter
  `t3ver_wsid = 0`). Files: copy fixture to temp, `addFile` into
  `fileadmin/webcon-templates/<slug>/`, set `sys_file_metadata` alt/title; references via
  DataHandler NEW `sys_file_reference`. Then `referenceindex:update`-equivalent and a page
  cache flush for that site. Two runs in a row = 0 changes.
- `Resources/Private/Data/Sites/<slug>.json` schema (keys are stable identities):

```json
{
  "slug": "odera", "theme": "Odera", "set": "webconsulting/webcon-templates-odera",
  "rootUid": 7000, "locale": "en-US", "websiteTitle": "Odera",
  "pages": [
    { "key": "home", "title": "Odera", "slug": "/", "backendLayout": "WebconOderaHome",
      "backendLayoutNextLevel": "WebconOderaPage", "navTitle": "", "navHide": false,
      "description": "…", "subtitle": "", "abstract": "", "author": "", "media": [],
      "content": [
        { "key": "hero", "ctype": "webcon_templates_hero", "colPos": 0, "layout": 10,
          "frame_class": "default", "header_layout": 1,
          "fields": { "header": "Smiles, planned *by hand*", "eyebrow": "…",
                      "cta_label": "Book a visit", "cta_link": "{{page:book}}" },
          "files": { "image": [ { "src": "EXT:webcon_templates/Resources/Private/Fixtures/Odera/odera-hero-ab12cd34.webp",
                                  "alt": "…", "title": "", "description": "" } ] },
          "collections": { "webcon_items": [
              { "fields": { "title": "…" }, "files": {}, "collections": { "facts": [ { "fields": { "label": "Visits", "value": "2" } } ] } } ] } }
      ],
      "children": [ { "key": "treatments", "title": "Treatments", "slug": "/treatments", "…": "…" } ] },
    { "key": "404", "uid": 7001, "title": "Page not found", "slug": "/404", "navHide": true, "content": [] }
  ]
}
```
  Link placeholders: `{{page:<key>}}` (this site), `{{site:<identifier>}}`/`{{uid:<n>}}`;
  `{{pageuid:<key>}}` is the bare uid of a page of this site for page *relations* (the posts
  `pages` field): `{{page:}}` yields `t3://page?uid=N`, which DataHandler silently drops in a
  group field.

**Decision (seeder, 2026-10-24):** built as `Classes/Seeding/` + `SeedSiteCommand`; schema
`Resources/Private/Data/Sites/_schema.json` (draft 2020-12, checked by our own
`JsonSchemaValidator`, which implements only the keywords the schema uses and throws on any
other, so no new Composer dependency). Where reality forced a choice:
- **Reservation = 31 pages:** root, 404 and data folder of every block **plus a hidden
  sentinel sysfolder at 7099** (pid 0), created ascending in one DataHandler pass with
  `suggestedInsertUids`. Without the sentinel the highest uid would be 7092 and
  AUTO_INCREMENT would stop inside block 7090. Placeholders are hidden, appended to the end
  of the page tree, listed in sys_registry `@reserved`; `--reserve-only` runs just this step.
  Seeding a template *adopts* its three placeholders; `--remove` turns them back into
  placeholders and never deletes them. The reservation exists in the lab since 2026-10-24.
- **Identity map:** one sys_registry row per site (`webcon_templates.seed` / `<slug>`), whose
  value maps identity key → `{table, uid, fixtureHash, recordHash, columns, fileColumns,
  placement, parentKey}` (keys such as `rec:home/hero/webcon_items/0/facts/1` outgrow the
  128-char `entry_key`). Keys: `page:<key>`, `rec:<pageKey>/<key>`,
  `<parent>/<collection field>/<item key or position>`. **Two hashes:** `fixtureHash` (fixture
  input, file sha1s, placement, child keys, resolved link targets) decides unchanged vs.
  update; `recordHash` (seeded columns + `pid` + file references, read back *after*
  DataHandler wrote them, so RTE/slug transformations cannot cause false alarms) decides
  "edited by someone" → skip + report. tstamp is never used. A record an editor deleted is
  reported and only re-created with `--force`; children of a skipped parent are neither
  created nor deleted; a removed key whose record was edited is kept (report) unless `--force`.
- **JSON additions** (all optional): pages `doktype`, `hidden`, `fields`, `files`; content
  `table` (records other than tt_content, e.g. sys_category in the data folder),
  `imageorient`, `hidden`, `flexform` (`{sheet: {field: value}}` → pi_flexform, e.g. the form
  CE's `settings.persistenceIdentifier`); collection items `key`, `hidden`; file references
  `crop` (QA round, 2026-10-25: `sys_file_reference.crop` in the image editor's format, e.g.
  `{default: {cropArea: {x: 0.12, y: 0, width: 0.88, height: 0.84}}}`, the image's focus for that
  reference only; compared as data, and a file without `crop` keeps its fixture hash and leaves
  the crop alone; first use: Ombra's library banner, whose candle sat behind the caption). The one page with
  slug `/` is the root; other top-level pages become its children (after its own). A missing
  404 page (root+1) or data folder (root+2) is added with defaults. New placeholder
  `{{record:<pageKey>/<recordKey>}}` → bare uid (relation fields, e.g. a shortcut's `records`).
  The child table of a collection comes from the field's TCA (`foreign_table`), so the
  seeder follows whatever ContentBlocks defines.
- **Passes:** 1 pages, 2 records + collection children (each parent's list = fixture children
  in order, then editor-added children), 3 values that link to records created in passes 1/2,
  moves, file references, deletes. Created rows are written to the identity map after each
  pass, so an aborted run never duplicates records.
- **DataHandler traps found:** NEW ids must not contain `_` (the remap stack reads
  `<table>_<uid>` out of them, and inline children/file references are silently not
  attached), so ids are `NEW` + 24 hex chars. `_cli_` starts in workspace -99:
  `setTemporaryWorkspace(0)` before writing. `deleteAction()` hard deletes (also core's
  `cleanup:deletedrecords`) skip the reference index, so `--purge` soft-deletes through the
  cmdmap first and then hard-deletes.
- **No autogenerated site configs (integration, 2026-10-24):** core's
  `CreateSiteConfiguration` hook writes `config/sites/autogenerated-<uid>-<md5>/` for every new
  root-level page a DataHandler creates; the reservation (ten roots + sentinel) and the scratch
  site produced twelve of them in the lab, each claiming a reserved root and able to shadow the
  later `template-<slug>` site. The seeder's DataHandler instances now set `isImporting = true`
  (a bulk import; the flag only switches off interactive hooks: autogenerated sites, sudo mode,
  file-mount checks, password policy — DataHandler itself does not read it). The twelve lab
  folders were deleted; a scratch run with a new root page 7100 proved none is written any more;
  `check-consistency.php` fails if one reappears.
- **Files:** reuse a file with the same sha1 inside `1:/webcon-templates/<slug>/`, else copy to
  `var/transient` and `addFile(…, removeOriginal: false)`; metadata alternative/title only
  when the file is first added (editors may change it). A JSON `alt` that is absent leaves the
  reference's alternative NULL (inherits the metadata); `""` writes an empty one (decorative).
- **Unused files (2026-10-25): `webcon-templates:files:purge --template=<slug>|--all [--dry-run]
  [--allow-production]`** (`Classes/Command/PurgeFilesCommand.php`, `Classes/Seeding/UnusedFilePurger.php`).
  A reseed never deletes the file a changed fixture replaced (the new one gets a new content-addressed
  name), so superseded files pile up in `fileadmin/webcon-templates/<slug>/`. The command deletes,
  through FAL (`ResourceStorage::deleteFile`: file, `sys_file`, metadata, processed files), every file
  of those folders that nothing uses: no `sys_file_reference` with `deleted = 0` in any workspace (a
  draft keeps its files; an orphan reference is kept rather than guessed about; deleted references do
  not count) and no soft reference in `sys_refindex` from another table (`t3://file` links). It
  re-checks each file just before deleting it, reports files, size, unused, unused size and deleted
  per template (`-v` lists the files), takes the seeder's lock (`SeedSiteCommand::LOCK_ID`) so it never
  runs while a seed imports files it has not referenced yet, and deletes nothing in the Production
  context without `--allow-production` (a dry run needs no flag). `overview/` (the overview seeder's)
  and other folders are never scanned. Same logic as the lab's hand purge (`Build/.cache/final/fal-purge.php`,
  which it replaces). Verified in the lab: `--all --dry-run` 465 files, 49.6 MB, 0 unused (purged by
  hand earlier); a copied probe in quiet-pages/ was reported (1, 190 KB), the hand script agreed, the
  command deleted it (row and file gone); the Production guard refused the delete and allowed the dry run.
- **Dropped values (review round):** a column or file field the previous run seeded and the site
  definition no longer sets goes back to its TCA default / loses its references (the fixture is the
  truth: Odera's Team band kept the lounge photo and frame label after they left the JSON). Columns
  and files the seeder never set are untouched. Verified on the scratch site: subheader and file
  reference removed, next run 0 changes. Records seeded before this fix may still hold such stale
  values; check them once after removing a field.
- **File metadata is the FAL exception:** `sys_file` and `sys_file_metadata` (alternative, title on
  first import) are written through FAL's own API (`ResourceStorage::addFile`,
  `MetaDataAspect::add()->save()`), which owns those tables; every record and every file
  *reference* goes through DataHandler.
- **Fixed inner pages (Odera pilot):** a page with `uid` root+3 … root+9 is created with exactly
  that uid (`suggestedInsertUids`), so a theme set can name pages in `settings.yaml` before they
  exist: Odera's Book (7003) is `navigation.ctaPage`, `footerPages` is `7004,7005,7006,7003,7007`.
- **Integration (2026-10-24):**
  - Never put a page and its own children in one group relation: core's
    `GreedyDatabaseBackend` can answer the whole relation from the runtime cache of one parent
    and lose records (Halftone's desk + articles lost the desk). Link the parent through
    `cta_link`, pick the children in `pages`.
  - A seed run killed mid-write (ddev restart, DB crash, disk full) leaves records whose stored
    `recordHash` no longer matches, and file references the identity map does not know: the
    next run reports them as "changed by an editor" and skips them. In the lab nobody edits the
    demo sites, so compare the record with the JSON, then `--template=<slug> --force` (Ombra's
    chef page; Yoga Fitness' credits element carried 63 live references for 41 assets). Check
    afterwards that live `sys_file_reference` rows equal each record's counter column.
  - The lock queue is roughly FIFO and the JSON is read after the lock is taken: queue the
    idempotence run right after your own, and to change the JSON while a run *waits*, kill that
    waiting process (it holds nothing), never the holder. Killing the host `ddev` client does not
    stop the PHP process in the container.
  - EXT:solr's garbage collection runs on every DataHandler delete; with the Solr container down
    each call waits ~3 s for a connect timeout, and seeds take 15–45 min instead of 1–4.
- **Scratch site:** `--scratch` seeds `_scratch.json` (core header/text/shortcut + cms-styleguide
  inline 1:n:n tables for nested collections) without the reservation; it needs a free
  `rootUid` outside the blocks (7099 was used for the first idempotence proof, before the
  reservation made it the sentinel; the file now uses 7100). `--scratch --remove --purge
  --force` leaves nothing behind.

**Decision (element library, 2026-10-25) — the Visual Editor "+" panel on template sites.** The panel
is Desiderio's element library: its middleware (`?elementLibrary=1`) serves every site, lists the
catalog of the registered *hosts* and maps each CType to one demo record in the folder
`elementLibrary.storagePid`; the record is shown through a cHash-signed preview URL
(`?type=<elementLibrary.previewTypeNum>&elPreview=<uid>`, Desiderio's `PreviewUrlBuilder`) and copied
into the page (DataHandler `copy`, children and file references included) when the editor drops it.
This extension stays standalone: it plugs in without depending on Desiderio.
- **Host.** `ext_localconf.php` appends `webcon_templates` to
  `$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['desiderio']['libraryHostExtensions']` (and our
  RecordTypes to `recordTypePaths`) only when desiderio is loaded. Per-element contract: explicit
  `typeName` (all 18 have it), `assets/icon.svg`, `language/labels.xlf` title + description
  ("Renders … Use it for: … Prefer '…' for …", kept in step with `archetypes.json` and `config.yaml`),
  a neutral `library.json`; host-level `Resources/Private/Language/library_short.xlf` (card blurb with
  `**bold**`) and `library_keywords.xlf` (10 ranked keywords `||` 20 synonyms, ` | ` separated), each
  with a German twin, unit id = CType. All Desiderio sites restrict `elementLibrary.hosts` to
  `desiderio,innesto,core` (Astryx: `astryx_typo3,core`), so none of them lists our archetypes; a
  fresh `desiderio:library:seed` without `--hosts` would (Desiderio seeds every registered host into
  a new folder), so always pass `--hosts`.
- **Site settings** (base set `settings.definitions.yaml`, category Element library): `elementLibrary.
  storagePid`, `previewTypeNum` (1777200001), `hosts`, `onlySeeded`, `labels`. Template sites load no
  Desiderio set, so the definitions do not collide. Each theme set sets `storagePid` = its library
  folder, `hosts: webcon_templates`, `onlySeeded: true` (only CTypes with a record are listed) and
  `labels: EXT:webcon_templates/Resources/Private/Language/Library/<snake>.xlf` (units
  `<cType>.title|description|short|keywords|group` + `de.` twin: the template's own names, groups and
  words). `onlySeeded` and `labels` are read since Desiderio 4.25.0 (German from the `de.` twin, falling back to the site
  file's English; list sorted by the site titles, categories from the site groups, search index keyed
  by the labels file); with 4.24.4 the panel listed all 18 archetypes with the shared labels and raw
  group `webcon_templates`, previews only for the seeded ones.
  `check-consistency.php` enforces the four values per theme set and the label units per library CType.
- **Preview page** (base set `elementLibraryPreview`, typeNum from the setting): CONTENT with
  `pidInList = storagePid`, `uidInList = GP:elPreview` (intval, max 1), so only a library record
  renders, through the theme's own skin; shared template `Fallback/Preview/Templates/ElementPreview`
  with the theme's assets from the partial `PreviewAssets` (neutral: `Themes/<Theme>/Css/theme.css`,
  `boot.js`, `theme-boot.js` when `jsModules` has a `theme` module; a theme may override it in
  `Themes/<Theme>/Templates/Partials/PreviewAssets.fluid.html`), the base set's body tag
  (`data-tpl-template`, `data-tpl-modules`) and the theme's `page.headerData` (USER
  `Frontend/PreviewHeaderData`: a copy in the base set would only see the base set's TypoScript,
  which comes before the theme's). No header, footer or navigation; `noindex, nofollow`;
  `<html class="tpl-preview">` makes `boot.js` set `html.tpl-edit`, so previews show the still state
  the Visual Editor shows (no pinned scenes, reveals shown); `addPageCacheTags = pageId_<storagePid>`
  so a seed run or an editor's change in the folder clears the cached previews.
- **Folders.** One "Element library" sysfolder per template at `7900 + rank − 1` (odera 7900 …
  yoga-fitness 7909, `ReservedBlocks::libraryUid()`), a doktype 254 child of the root, `nav_hide`,
  last below the root. The seeder adds it to every template definition (key `element-library`,
  title "Element library", slug `/element-library`), so it exists, empty, even before a template has a
  library. Same for "Form data" (`7920 + rank − 1`, `ReservedBlocks::formDataUid()`, key `form-data`),
  where a template's form submissions are stored as records; the seeder never writes into it.
  The page tree divider `7910` is a visible root-level spacer (doktype 199) titled "Templates",
  sorted directly before the first template root; it is never adopted. Sysfolders and spacers never
  appear in HMENU (excluded doktypes); Odera's directory footer also lists 7900 in `excludeUidList`.
- **Reservation of the second range.** The pass that adds missing placeholders writes the highest
  uid first (when its parent exists) and then ascending: a concurrent seeder took 7901 between our
  inserts of 7900 and 7901 on 2026-10-25 when the pass still wrote ascending. Inserting 7929 first
  moves AUTO_INCREMENT past the whole range before any lower uid is written. The guard covers
  7000–7099 and 7900–7929; a row that is exactly its placeholder (uid, pid, title) but missing from
  the stored list (a pass that stopped early) is completed, not called foreign.
- **Content.** The site JSON's `library` list (schema `$defs/libraryEntry`: ctype, layout,
  frame_class, header_layout, imageorient, hidden, fields, files, collections, flexform; key defaults
  to the archetype name) is seeded in order into the folder, at most one record per CType (factory,
  importer and check-consistency refuse a second). It comes from `mapping.yaml` `library:` (content
  refs like a page's: literal entries or a `section` with `as:` overrides), written by the importer's
  `text` filter like every other site content. Records are complete, specific examples in the
  template's voice that no page shows (AddingATemplate step 11a). Library images are ordinary
  assets.yaml rows (generated ones as `derived/library-*.webp`), so they are credited on the site's
  credits page and in the notices.

- **Verified on Odera (2026-10-25).** Seeded twice (second run `0 change(s)`); the 11 previews
  answer 200 with Odera's CSS, body tag and head entries and look like the sections on Odera's pages
  (`Build/Scripts/shoot-library.mjs`, captures in `Build/.cache/odera/library/`);
  `desiderio:library:warm --site=template-odera` warmed 11 of 11. Live in the Visual Editor (Odera
  7004, Desiderio 4.25.0): `?elementLibrary=1` answers 403 without the editor's request token and
  200 with it, 11 elements, Odera's names, blurbs, 10 + 20 keywords and groups (Behandlungen, Besuch
  buchen, Einstiege, Journal, Patienten, Studio for a German editor), each with a preview URL; the panel
  shows "11 / 11" and the previews; `?elementLibrarySearch=` ranks by Odera's words ("bleaching" →
  itemlist, faq, pricing; "termin buchen" → contact; "zahnarzt" → team; the typo "bleching" → did you
  mean "bleaching"). Under 4.24.4 the same panel listed all 18 archetypes (shared labels, raw group). Desiderio sites keep their picker through `elementLibrary.hosts` (checked in
  their settings, not in a live panel).
- **Verified on all ten (integration, 2026-10-25).** 98 records (Odera 11, Ombra 8, Quell 11,
  Fernlow 11, Atelier Kō 11, Parley 14, Ocra 9, Halftone 4, Quiet Pages 6, Yoga Fitness 13), one
  per CType of each theme set's `keepItems`. From inside each site's edit frame (root page, German
  editor, read-only) `?elementLibrary=1` listed exactly the theme set's CTypes, titles and groups
  equal to `Library/de.<snake>.xlf`, every element with a preview URL that answers 200 with the
  site's `data-tpl-template`; `shoot-library.mjs` 98 of 98 ok; `desiderio:library:warm` 98 warmed,
  0 failed. Contact sheet: `Build/.cache/final/libraries.jpg` (lab, git-ignored).
- **Decision (2026-10-25, later) — Halftone's library grows from 4 to 8, from the free edition only.**
  A news magazine's editors need more than a page head, stories, figures and bylines, so Halftone
  skins four more archetypes, each built only from parts the FREE repo (v1.1.2) already has: the
  label box (`.kicker`, `--spot`), the plate head's upper-case grotesque, upstream's mono
  figcaption (caption + credit), 2px rules and hairlines, `.article-body`, the byline card
  (`Molecule/Author`). Nothing from Halftone Pro (no series, tag or contributor pages, search,
  pull quotes, callouts). Shared ints with Halftone's words, no new int: **banner 12** "The
  picture" (one photograph across the page, caption and credit under it, notes; no type on the
  photo, so no scrim), **gallery 11** "Photo essay" (numbered pictures, one across the measure then
  two side by side, `.ht-essay__plates`), **statement 10** "Editor's note" (label box, standfirst,
  the letter in `.article-body`, signed by its first note as a byline card) and **contact 15** "Tip
  line" (ways to reach the desk as masthead rows, the post address; Halftone has no forms, so the
  theme set disables `records` for this type and the skin never renders one). The theme set lists
  their Content Blocks sets (layer 2), keeps them, names variants and tones; `archetypes.json`
  names Halftone in the variants' `templates`. Library records 102 (Halftone 8, in the same special
  issue about the fictional island of Ennerholm). The picture and the photo essay need pictures of
  a place that does not exist, so they are generated (5, `image-prompts.json`, `derived/library-*`),
  credited as "Generated image (GPT Image 2.5), not a photograph" beside each and listed in the
  colophon's picture credits; Halftone's pages keep only the real Wikimedia photographs. No page
  uses the new elements (upstream parity). Verified: seed twice (24 changes, then 0), the list
  endpoint from the colophon's edit frame lists 8 with Halftone's German labels and four groups
  (Bildredaktion, Impressum, Newsdesk, Schlussredaktion), `shoot-library.mjs` 8 of 8, axe 0
  serious/critical on all 8 previews in light and dark at 1280 and 390, FormEngine and wizard on
  7070/7073: 8 archetypes + 5 core types, no form.
- **Labels and caches.** Edited picker labels need `webcon-templates:library:refresh`
  (`Classes/Command/RefreshLibraryLabelsCommand.php`): it flushes exactly TYPO3's `l10n` cache
  (keyed by file, language and domain, not by mtime) and then Desiderio's `desiderio_library`
  index (keyed by the labels file's mtime, but built from the l10n texts, so it would keep the
  stale texts under the new key); both are in the group "system". Then `desiderio:library:warm`.
  Trap index: AddingATemplate.md §14.
- **Decision (2026-10-25) — warming in production: `webcon-templates:library:warm-internal`.**
  `desiderio:library:warm` requests the public preview URLs, and in production basic auth answers
  401, also from inside the container through Apache. `Classes/Command/WarmLibraryInternalCommand.php`
  starts PHP's built-in server on 127.0.0.1 (default port 8099; document root `public/`; a router it
  writes to `var/transient/` for the run marks every request HTTPS and requires `public/index.php`),
  requests each live record of each template site's library folder at the URL the "+" panel loads
  (`Classes/Frontend/LibraryPreviewUrl.php`, a copy of Desiderio's `PreviewUrlBuilder`: type,
  elPreview, cHash) with the site's own Host header, stops the server and prints per site the records,
  warmed, failed, time and the page cache entries tagged `pageId_<folder>`. Options: `--site`,
  `--port`, `--php`, `--memory-limit` (1G), `--timeout` (300 s per preview). The child server gets
  the command's `TYPO3_CONTEXT`.
  *Shared cache entries, checked before choosing it:* TYPO3 14.3 keys the page cache by project path,
  page id, page type, frontend groups, mount point, site identifier, the **configured** language base
  (`siteBase`, so the base variant, not the request's scheme or host), static and cHash-relevant
  dynamic arguments, sys_template rows and the TypoScript condition results
  (`PrepareTypoScriptFrontendRendering::createPageCacheIdentifier()`). A built-in-server request
  with the same host, HTTPS and query, in the same context, computes the same identifier as Apache,
  so the in-process alternative (a frontend sub-request from CLI) was not needed. Verified in the lab
  (2026-10-25, Fernlow, folder 7903): the two URL builders agree for all 11 records; entries tagged
  `pageId_7903` flushed, `warm-internal` wrote 11 (28.5 s, the first 7.3 s), 11 requests through
  ddev-router and Apache afterwards left the identifier/expiry list byte-identical (no new entry, no
  re-render; 1.4–1.7 s each under qemu against 3.1 s cold); the HTML Apache served from those entries
  equals a cold Apache render byte for byte (no `127.0.0.1`, no port, https base). The same check on
  Yoga Fitness (13): identical. All ten: 102 of 102 warmed. Run it as the web server's user (files the
  first render writes to `var/cache/` must stay writable for Apache) and with the container's
  environment; a run that overlaps someone's cache flush loses the entries written before the flush
  (seen once on a busy lab: 3 of 13 left).

**Decision (2026-10-25) — self-explaining root page titles.** The page tree shows each root as
"Template: <Name> (<vertical>)" (`pages.title`); the frontend does not change: the visible root name
stays in `nav_title` (menus and breadcrumbs read `nav_title // title`, Halftone's `ht:pageTitle` reads
`nav_title` first) and the home `<title>` comes from `seo_title` (EXT:seo's page title provider,
before the record provider), set to the former title, e.g. "Odera: Esthetic dental studio". Both come
from the root page's `title` and `fields.seo_title` in `mapping.yaml`.

**Decision (lab overview, 2026-10-25) — the Templates page on the Desiderio site.** The lab presents
the ten sites on `/templates/` of its main site (Desiderio, root 505), below Features after Astryx.
It is seeded from this extension, like webcon_jev seeds its section of the Powermail Lab, not from
a site_package payload: the copy states this extension's facts, its screenshots show this
extension's sites, and both change with it. `webcon-templates:overview:seed`
(`Classes/Command/SeedOverviewCommand.php`, `Classes/Overview/`) reads
`Resources/Private/Data/Overview/overview.json` and writes Desiderio content elements (the only
place this extension names Desiderio CTypes; template sites never use them). Screenshots live in
`Resources/Private/Fixtures/Overview/` as `templates-<name>-<sha8>.webp` (16:10, 2304 × 1440;
the hero contact sheet 2880 × 1800) and are FAL-imported into `fileadmin/webcon-templates/overview/`.
The film pipeline writes `Fixtures/Overview/film/film.json` (mp4, poster, vtt, duration, alt) and
its hashed files; until then the film element is left out, and the next run adds it. Entries
with `"slot": true` (the element-library screenshot) wait for their file the same way. The page
and its elements are found by slug and by a marker in `rowDescription`, never by uid: the seeder
sets no uid, so it stays out of reserved ranges. A second run reports 0 changes; edits made in
the backend are set back. Translations (de, zh, hu) come from the lab's site_package translation
memories through `sitepackage:content:translate`. Order: the lab's `docs/content/seeding.md`.

## 8. Labels — XLIFF 2.0 + ICU MessageFormat

TYPO3 14.3 parses XLIFF 2.x with the 2.0 parser and formats ICU MessageFormat (MF1, PHP
intl `MessageFormatter`, feature #104546 in 14.2) when `f:translate` gets **named**
arguments. There is no "ICU 2.1" (XLIFF 2.1 exists but adds nothing TYPO3 reads; Unicode
MessageFormat 2 is not supported). Files: `version="2.0"`,
`xmlns="urn:oasis:names:tc:xliff:document:2.0"`, `srcLang="en"`; German `de.*.xlf` with
`trgLang="de"` and `state="final"`. One segment per unit. Stable ids
`<component>.<role>`. Theme chrome → `Resources/Private/Language/Themes/<snake>.xlf`
(domain `webcon_templates.themes.<snake>`). Examples:
`{count, plural, one {# course} other {# courses}}`, `© {year} {siteName}`,
`{current} of {total}`. Content text lives in the database (seeded), not in XLIFF.

**Decision (core, 2026-10-24):** archetype field labels live only in
`ContentBlocks/…/language/labels.xlf` (+ `de.labels.xlf`), keys `<field>.label`,
`<field>.description`, `<collection>.<childField>.label` (the archetype's item form),
`palettes.<palette>.label`; `config.yaml` carries only title/description as fallback.
Shared labels (`Resources/Private/Language/labels.xlf`): `variant.<archetype>.<int>` (neutral
variant names theme sets may reuse), `variant.default`, `tone.<frame_class>`,
`contentElementGroup.webcon_templates`, `page.*` (fallback shell). All generated from
`Build/Data/archetypes.json`.

## 9. CSS

Each theme keeps its upstream CSS verbatim (tokens, fonts, class names), filtered by the
importer, built to `Resources/Public/Themes/<Theme>/Css/theme.css` (committed) and
loaded by the theme's page layout with `f:asset.css` — **no lab Vite build**, no
Desiderio CSS. Tailwind themes (Atelier Kō, Halftone, Quiet Pages) compile with the
extension's own `npm run build:css -- <slug>` (`@tailwindcss/cli`, `@import "tailwindcss"
source(none)` + explicit `@source`). Hand fixes go to
`Resources/Private/Themes/<Theme>/Css/overrides.css`, appended last, unlayered.
Fonts self-hosted woff2 with their OFL texts; no Google Fonts requests.

**Decision (CSS build, 2026-10-24):** the css filter writes
`Resources/Private/Themes/<Theme>/Css/upstream.generated.css` (upstream CSS, @font-face from
`css.fontFaces` first, url()s → `../Fonts|../Images`, scope renamed). `theme.css` =
`[compiled tailwind.css] + upstream.generated.css + other *.css by name + overrides.css`, each
part under a `/* <name> */` line; for plain themes the importer writes the same bytes as
`npm run build:css -- <slug>` (`npm run check:css` is the drift gate). Tailwind themes
(`css.mode: tailwind`): the bundle keeps its theme/base/components layers verbatim and loses
only `@layer utilities`; the generated entry `tailwind.css` imports `tailwindcss/theme.css` +
`tailwindcss/utilities.css … source(none)`, `@source "../**/*.html"` + the site JSON, and the
upstream `@theme`/`@custom-variant`/`@utility`/`@plugin` rules, so utilities come only from
what the TYPO3 templates and seeded content use. Tailwind CLI 4.3.3, host only.

**Decision (Odera pilot) — upstream runtime hooks.** Upstream CSS often styles states its own
script sets (`html.js`, `.menu-open`, `[data-rv].in`). The importer's `css.replace` renames them to
the shared runtime (`html.tpl-js`, `.tpl-menu-open`, `[data-tpl-reveal-state]`), specific rules
first, and arms hidden states only when a module has set its attribute, so a failed module never
hides text. Upstream's static state (phones, reduced motion, JS off) is the design: `overrides.css`
fixes only what is broken there, scoped `html:not(.pin)` where the pinned layout must not inherit
it, and only at the widths where it breaks (Odera's banner headline overlaps the photo from 768 px
as upstream; only phones move it below). Upstream's pinned choreography is rebuilt, not dropped
(review round): the theme module sets `html.pin` and the CSS variables upstream's own pinned rules
read (§10), values its inline styles carried become CSS (`.vs-card:nth-child(n) { --i }`, the
track height from `--n`), and simple effects stay CSS scroll-driven animations under `@supports
(animation-timeline: view())` + `prefers-reduced-motion: no-preference` (Odera: banner drift and
line drift, treatment photos settling on unpinned rows, portraits rising). Compared step by step
with the original at 1440 × 900, motion on (`steps.mjs` + `pairs.py`): identical scenes.

**Decision (review round) — same-tone seams.** Two sections of one tone in a row (ivory + ivory on
inner pages, or two charcoal bands) would stack both paddings into an empty band (331 px on
Odera's Team page). Theme CSS keeps one gap and marks the seam with a hairline and the eyebrow's
accent dot; a title band and the section it introduces stay one unit, two text elements one flow.
Display headings get `text-wrap: balance` (no orphan word).

**Decision (integration, 2026-10-24) — CSS patterns the ten templates share.**
- Upstream fit-to-width scripts (giant wordmarks, names) become container query units:
  `container-type: inline-size` on the wrapper and a font size in `cqi` measured once on the
  original (Fernlow `27.45cqi`, Ocra `36cqi`, Quell `calc(100cqi / 5.45)`).
- Upstream scroll scripts become CSS scroll-driven animations under `@supports
  (animation-timeline: …)` + `prefers-reduced-motion: no-preference` (`scroll(root)` for
  header and name effects, named `view-timeline`s for progress lines and mid-screen highlights);
  animate the individual `translate`/`scale` properties so upstream's own `transform` keeps
  working. Upstream's reduced-motion reset (`* { animation: none !important }`) also stops
  scroll-driven animations, so a state that is not motion (a menu button that appears after
  scrolling) needs a small module.
- Upstream palettes often miss AA (Formgong muted greys at 3.6:1, white or orange on orange at
  2.8:1). Fix the tokens with the smallest change (Ocra: a darker muted grey, burnt orange for
  orange text, ink on the orange band) and name it as a departure in `Documentation/Templates.md`.
  Focus rings need the contrast too: a ring in the accent colour vanishes on a section of that
  colour (Fernlow's berry ring on berry; give toned sections their own `--focus`).
- Motion that runs longer than 5 s next to content (marquees, tickers, spinning badges) gets a
  pause: on hover/focus, and a control that works without JS (a checkbox with `:has()`), hidden
  under reduced motion.
- Tailwind themes: preflight has `[hidden] { display: none !important }`, so toggle with a parent
  attribute instead of `hidden`; classes written only in EXT:form YAML or upstream inline styles
  are not seen by `@source` (write them literally in Fluid, or into `overrides.css`).
- (2026-10-25) Rows follow their item count: a team of one or two keeps no empty columns
  (Odera centres the cards under its centred headline, Yoga Fitness turns one or two coaches into
  portrait-and-text cards on a subgrid, Parley sizes the authors' row; Fernlow and Quell had count
  classes already). CSS only, with `:has()` and `:only-child` / `:first-child:nth-last-child(2)`,
  so full rows render byte-identically.
- (2026-10-25) A form card on a toned surface is styled for every tone the CType offers: upstream's
  form tokens (`--fgk-muted`, `--fgk-accent`, `--fgk-line`) switch to ink on Ocra's orange card.
- (2026-10-25) Punctuation glued to an inline-block phrase (Fernlow's underlined words) stays in
  the flow inside a `nowrap` wrapper; the line can only break after an inline-block when their
  common parent allows it.
- (QA round, 2026-10-25) **Every variant in every tone the backend offers is drawn.** The ten
  sites were rendered with a copy of a seeded record for each layout int × frame_class × media
  side the theme set's TSconfig offers (1,054 combinations, "Standard" 0 included; throwaway pages
  in a scratch folder, removed afterwards) at 1440, 1024, 768 and 390 px, and checked for hidden
  or zero images, content beyond the viewport, text on text, empty grid tracks, text below 3:1
  (pixels behind the text, the text hidden) and focus rings against their ground. The breaks were
  all in combinations no page uses: a section drawn for one ground and offered on another (Odera:
  booking form, visit cards, treatments and reviews on ivory or sand, team, prices, posts and
  notes on ultramarine and charcoal; Quell's opening and note on paper and sage; Ocra's
  floating-label form on the sand card; Parley's grey heading italics on the sand band), a row
  that does not follow its count (Quell's single person on tablets, Parley's lone Form element,
  Halftone's desk index in a narrow column) and focus rings in the ground's colour (Odera posts,
  Fernlow's sun sheet, Ocra's ink card, Yoga Fitness' featured plan and event photos, Parley's
  painted stage). Each fix sits in the theme's `overrides.css` and is scoped to the combination
  (a tone class, `:not(.dark, .blue)`, a count), so the live pages look the same at rest (home
  captures at 1440 and 390 compared pixel by pixel before and after); only focus rings that were
  invisible on a live section changed (Ocra, Yoga Fitness, Parley). A section that keeps its own ground on
  every tone (Odera's visit cards, Quell's opening photo) sets its own text colour instead of
  inheriting the tone's.

## 10. JavaScript

Static HTML first; every page must read completely with JS disabled. No framework, no
upstream runtime (no Lottie, Lenis, Swiper, astro islands, analytics). Prefer native
`<details>`, `<dialog>`, popover, CSS scroll-snap, CSS keyframe marquees, `:has()`,
scroll-driven animations inside `@supports (animation-timeline: view())` with a designed
static fallback and `prefers-reduced-motion` off. Remaining behaviours are tiny
`data-tpl-*` ES modules in `Resources/Public/Themes/<Theme>/Js/` (or a shared
`Resources/Public/Js/modules/`), ≤ 3 KB gzip per site, idempotent `init(root)`, loaded
with `f:asset.script type="module"` (no inline scripts). Modules: reveal, menu, slider,
tabs, filter, lightbox, theme, toggle.

**Decision (runtime, 2026-10-24):** one loader, `Resources/Public/Js/boot.js`
(`f:asset.script type="module"`), sets `html.tpl-js` (+ `html.tpl-edit` in the Visual
Editor) and imports the modules named in `<body data-tpl-modules="menu reveal Odera/x">`
(`name` = `Js/modules/name.js`, `Theme/name` = `Themes/<Theme>/Js/name.js`, other tokens
ignored); every `init(root)` re-runs on the Visual Editor's `ve_reloadFrames` message, on a
`tpl:init` document event and via `window.tplInit`. Shared modules: reveal, menu, slider,
tabs, filter, sort (split from filter), lightbox, theme (+ classic `theme-boot.js` in
`<head>`, no inline script), toggle, topic (`#topic=` form preselect), copy, share, and the
helper `icu.js` (flat ICU plurals via `Intl.PluralRules` for live labels). Modules ship
readable and unminified (no JS build step): each file ≤ 1 KB gzip and each site bundle ≤ 6 KB
gzip, enforced by `Tests/JavaScript/budget.test.mjs` (it reads `data-tpl-modules="…"` /
`jsModules: '…'` from the theme config). The 3 KB per site above holds for most sites; the
largest planned sets are Atelier Kō ≈ 4.4 KB and Quiet Pages ≈ 5.8 KB (≈ 3 KB / 3.9 KB if a
minifier is ever added). Markup contracts: `Documentation/Developer/JavaScript.md`.
**Decision (review round) — motion loads on demand.** The site bundle (≤ 6 KB gzip, enforced) is
what *every* visitor downloads. Motion-only behaviour may load later through a theme gate module
that imports its parts with `import()` once `matchMedia` allows it (never in the Visual Editor):
those parts keep the ≤ 1 KB per-file limit, are not part of the site bundle and have their own
budget of ≤ 5 KB gzip on top (`Tests/JavaScript/odera.test.mjs`). The per-file limit is now tested
for theme modules as well (`budget.test.mjs`). Odera: site bundle `menu slider topic Odera/header
Odera/dots Odera/motion` = 5.6 KB; `Odera/motion` loads `reveal` + `Odera/fill` (word fill) when
motion is allowed and `Odera/pin` (+ `pin-hero`, `pin-track`, `pin-cards`: hero seam and run,
treatment photo track with index and counter, stacking visit cards) from 1024 px = 4.4 KB. A phone
or reduced-motion visitor never downloads the pinned scenes; upstream's single inline script was
3.5 KB gzip (minified, one file), the readable modular rebuild costs 9.9 KB on a desktop with motion.

**Decision (review round) — `topic` reads the fragment.** `?topic=` takes part in the cHash on this
install (`cacheHash.enforceValidation`), so a hand-written `/book?topic=Implants` answered 404 and
every value cached its own copy of the page. Skins append `#topic=<value>` to the booking link
(no cHash, one cache entry); the module preselects from `location.hash`, scrolls the form's section
into view, and keeps a `#topic=` link on the current page when that page has the form (upstream's
in-page booking on the one-pager; without JS the link opens the booking page). The other
templates use the same pattern with their own keys (`#piece=`, `#slot=`, `#card=`, `#project=`,
`#material=`, `#category=`, `#q=`, `#tag=`); values are option keys without spaces, mapped to
labels in the form definition.

**Measured (integration, 2026-10-24) — site bundles** (loader + listed modules + their imports,
gzip -9, what every visitor downloads; re-measured 2026-10-25): Halftone 1.8 KB, Ombra 3.5 (now
with `topic`), Quell 3.7, Parley 3.9, Fernlow 4.8, Ocra 5.2, Odera 5.4, Atelier Kō 5.4, Quiet Pages
5.9, Yoga Fitness 5.9 — all within 6 KB; motion parts and dialogs (Odera's pinned scenes, Fernlow's card stack, Quiet Pages' search)
load on demand on top. Known difference: the shared `reveal` fires on the first visible pixel,
upstream observers used a negative `rootMargin`, so sections rise slightly earlier than in the
originals.

**Decision (2026-10-25, contrast round) — motion states meet AA too; Odera's two axe items.**
A scroll-linked state is a reading state: a visitor can stop scrolling anywhere, and the words of
a sentence that inks as it scrolls are read before they are inked.
- *Word fill (Odera statement 10, `Odera/fill`): a real failure, fixed.* Upstream greys the words
  still to come at 20 % ink (1.5:1 on ivory), so with motion allowed the sentence failed axe until
  it was fully inked; reduced motion showed it inked. The words now fill from the theme's muted
  grey to the text colour (`overrides.css`, "Word fill"), every state 4.5:1 or more although WCAG
  asks 3:1 at 34 px and up (ivory 5.2 → 15.6, sand 4.6 → 13.6, charcoal 6.6 → 15.6, ultramarine
  4.6 → 7.4; the em words 5.2 → 6.4 on ivory, 5.5 → 8.8 on charcoal), and the fill still reads as a
  fill. Each pair interpolates without a lighter midpoint (channels move one way, or the lightest
  end is an end point), so no transition step drops below its start. Verified with axe on the
  section at three scroll states (to come, half, inked) in all four tones, motion allowed and
  reduced, 1440 and 390: 0 findings (the "+4" disc of the faces, sand in every tone, keeps an ink
  number now).
- *Hero address (pinned hero from 1024 px): a false positive at rest, plus a small real overlap,
  fixed.* axe ignores `clip-path`, so it measured the address against the photo's `#2e2924` box,
  which the clip keeps on the right half: at rest the address sits on ivory (5.2:1 label, 15.6:1
  lines). The static state already painted that ivory under the address; the pinned scene now does
  too. Real: while the seam opened, upstream's fade (over the first 20 % of the pin) still showed
  the address at up to 35 % while the photo slid under it (about 100 px of scroll at 1440 × 900).
  (QA round, 2026-10-25) The address is now wiped at the seam as the ink headline is, never
  faded: `Odera/pin-hero` sets `--seam-x` (the photo's edge in px) and `.hero-where` clips its
  right side there (`clip-path: inset(… calc(100% + var(--pad) - var(--seam-x)) …)`, the address
  starts at the hero's `--pad`), at full opacity. So at every scroll position each letter is drawn
  in full ink on its painted ivory or not at all, and the painted ivory never lies on the photo.
  Verified with motion allowed at 1440 × 900: axe colour contrast in the hero at scroll 0, 60, 120
  and 200 px, 0 findings each, and the stills (whole address, whole, whole, wiped at the seam).

## 11. Page templates

Base set: `page = PAGE`, `page.10 = PAGEVIEW` with `paths.10 =
EXT:webcon_templates/Resources/Private/Themes/<Theme>/Templates/` set by the theme set
(one theme per site), data processing for `mainMenu` (2 levels), `footerMenu`,
`breadcrumb`, `site`/`settings`; `bodyTagCObject` `<body data-tpl-template="<slug>">`;
robots noindex; favicon per theme. Backend layouts per theme in
`Configuration/BackendLayouts/<Theme>/*.tsconfig`, imported only by that theme's set,
ids `Webcon<Theme><Name>` (e.g. `WebconOderaHome`, `WebconOderaPage`), column `main`
colPos 0 (+ `rail` colPos 1 where needed). Layout renders: skip link, header organism,
`<main id="main-content">` with `<f:render.contentArea contentArea="{content.main}"/>`,
footer organism (brand facts from site settings + cross-site legal links). Exactly one
`h1` per page (hero/cover with `header_layout = 1`, else the page title).

**Decision (core, 2026-10-24) — base set `webconsulting/webcon-templates`.** Depends only on
`typo3/form` (imports the forms slice's `renderer.typoscript`); no fluid_styled_content, no
Desiderio, no Content Blocks virtual set. Settings (`settings.definitions.yaml`, labels in
the set's XLIFF 2.0 `labels.xlf` + de): `webconTemplates.theme.{name,slug}`,
`webconTemplates.jsModules` (→ `<body data-tpl-template="<slug>" data-tpl-modules="…">`),
`webconTemplates.brand.{name,tagline,description,email,phone,address,hours,mapUrl,founded}`,
`webconTemplates.social.{instagram,facebook,linkedin,x,youtube,pinterest,github}`,
`webconTemplates.navigation.{footerPages (uid list),ctaPage}`,
`webconTemplates.legal.{imprintPage = 102, privacyPage = 101}` (type `page`). PAGEVIEW
variables: `mainMenu` (2 levels, `nav_title // title`), `footerMenu` (only if
`footerPages` is set — an empty `special = list` would list the current page),
`legalMenu` (the two legal pages; cross-site links resolve to absolute camino URLs),
`breadcrumb` (rootline, items carry `record`), `site`, `settings`, `content.<column>`.
`paths.0` is a neutral shell (`Resources/Private/Fallback/PageView/`, template `Default`):
skip link, header + menu, `<main id="main-content">`, footer with brand facts and legal
links, and the h1 rule (page title only when no element in `content.main` has
`header_layout = 1`). Core CEs are rendered Camino-style: `lib.contentElement = FLUIDTEMPLATE`,
template name = CType in UpperCamelCase, `record-transformation`, neutral templates at `.10`
(Text, Textmedia, Image, Header, Shortcut via `f:render.record`, Generic for
form_formframework), theme skins at `.30`. `posts` additionally gets `{directory}`
(MenuProcessor `special = directory` over `pages`, each entry with `record`); with no
subpages the skin falls back to `{data.pages}`. `meta.robots = noindex, follow`.
Verified on the throwaway site: 200, one h1, all 18 neutral fallbacks, nested data, embedded
record, legal links, breadcrumb on an inner page, no log entries.

One-page templates (Odera, Ombra, Quell, Fernlow, Ocra) keep the home page in source
order; inner pages are composed only from the same theme's skins.

**Decision (review round) — inner pages of a one-pager go deeper, they do not repeat.** Each inner
page opens with a title band whose facts are new, then the home section it is about, then content
home does not have (Odera: what every price includes and a treatment FAQ; what to bring, access
and paying; longer bios with credentials), and ends with a next step (the booking form or a closing
band with the Book button). A band never repeats a sentence of the section below it, and never
reuses a photo home shows full-bleed (a text-only band is fine). Upstream's in-page nav entries
that live only on the one-pager (Odera: Reviews, FAQ) are link pages (doktype 3, `link =
{{page:home}}#reviews`), so the header keeps upstream's five entries; the menu renders `#reviews`
on home and `/templates/odera/#reviews` elsewhere. The header's booking button scrolls to the
page's booking form when the page has one (`#book`), else opens the booking page, where it is
marked `aria-current="page"` and drawn quiet. One label per intent: every link to the booking form
says "Book a visit" (upstream's treatments CTA keeps "Book a consultation", the form's default
topic). The root page's title is not the brand (`<title>` = websiteTitle: seo_title → "Odera:
Esthetic dental studio"; nav title "Home"; the page tree title "Template: Odera (dental studio)", §7).

**Decision (Odera pilot, 2026-10-24) — PAGEVIEW variables.** `{settings}` of PAGEVIEW are the
TypoScript constants, which keep only the first line of a multi-line site setting (brand address,
hours). Theme layouts and the neutral fallback layout read brand, social and navigation settings
from the site object, `{site.settings.all.webconTemplates.…}` (fallback fixed in the review round).
Inner pages of a one-pager open with the hero archetype's `page` variant (14), which is the page's
h1 whatever `header_layout` says (except 100 = hidden); without one the theme's
`Templates/Partials/PageTitle` prints the page title as the same band. The h1 rule counts an
element only when its header is not empty (`header_layout == 1`, or a hero page band), and looks
into the elements a shortcut shows. A page template signals the layout through an optional section (Odera:
`HeaderMode` = `top` → transparent header over the split hero; other pages get `main.pg-main`
padded below the fixed header).

Magazine templates (Halftone, Quiet Pages): articles are ordinary pages (doktype 1)
with subtitle/abstract/media/author/lastUpdated/categories, listed by the `posts`
archetype (MenuProcessor). No EXT:blog.

**Decision (integration, 2026-10-24) — article pages, footers, link pages.** Six templates
have articles (Odera, Atelier Kō, Ocra journals; Parley, Yoga Fitness blogs; Halftone and Quiet
Pages). The verified pattern:
- PAGEVIEW has no `data` variable, and `record-transformation` on `page.10` throws ("Missing
  typeField doktype"). An article head takes its page record from the breadcrumb entry whose
  `data.uid` equals `page.id`. The base set's breadcrumb (`page.10.dataProcessing.40`) has
  `includeNotInMenu = 1` since the integration round: rootline menus drop nav-hidden pages, and an
  article an editor hides in menus lost its head and h1 (found on Halftone; Odera, Atelier Kō and
  Yoga Fitness read the head the same way). Verified: no rendered page changed, a nav-hidden Odera
  article keeps its h1.
  `f:render.text` accepts such page records, so heads stay inline-editable.
- `starttime`, `crdate` and `tstamp` are Record API system properties
  (`{record.systemProperties.publishAt}`), not fields. Reading time comes from theme-local
  ViewHelpers (Halftone, Yoga Fitness; candidates for the shared `tpl:` namespace).
- `posts` reads `{directory}` (subpages of the page in `pages`) and falls back to `{data.pages}`
  in the given order when the picked pages have no subpages (curated cards). `special =
  directory` with an empty value lists the *current* page's subpages: guard every link-driven
  menu processor with `if.isTrue.field`. Theme TypoScript may extend the archetype's data
  processing (Atelier Kō adds a `product` database query and a `picked` menu so product data
  lives once, on the product page).
- A footer that lists pages without fixed uids: `levels = 2` on the base set's footer menu and
  subpages under the footer pages (Atelier Kō); fixed `root+3…+9` uids otherwise.
- Link pages (doktype 3) to a one-pager's sections render the target page at their own URL
  (200, canonical to the target); menus print the anchor (Halftone Picture credits; Ombra's
  Concept answers through a `sys_redirect` row with 307). Fernlow's FAQ and Yoga Fitness'
  Schedule, About and FAQ became real pages in the finishing round (2026-10-25): a page that
  replaces a link page on the same slug needs two seed runs (AddingATemplate step 11).
- The header renders a dropdown for every menu entry with subpages; a theme whose blog has many
  posts limits it (Parley shows workflows, not posts).

## 12. Quality gates (per template)

- Renders 200 on every seeded URL, one `h1`, 404 works, no PHP/Fluid warnings in the log.
- Visual review: original vs TYPO3 side by side at 1440 and 390 (Playwright from
  `packages/desiderio` node_modules; the in-app browser pane blocks ddev assets), plus
  the user's design preferences: no empty areas/orphans, muted captions, quiet repeated
  buttons.
- JS off: all text visible. Reduced motion: no motion. Keyboard: menus/dialogs/tabs.
- axe: 0 serious/critical. Contrast AA on text.
- Licence: every asset in assets.yaml; THIRD_PARTY_NOTICES.md complete; no
  denylisted string (Michelin, real brands, Formgong endpoints/keys).
- Seeder idempotent (second run = 0 changes).

Commands (all must pass before a template counts as done; `composer check` runs the PHP ones
in a standalone checkout):

```
ddev exec vendor/bin/phpunit -c packages/webcon_templates/Build/phpunit/UnitTests.xml
ddev exec vendor/bin/phpstan analyse -c packages/webcon_templates/phpstan.neon --memory-limit=2G
ddev exec php packages/webcon_templates/Build/Scripts/check-consistency.php
ddev exec php packages/webcon_templates/Build/Scripts/build-notices.php --check
ddev exec php packages/webcon_templates/Build/Scripts/check-banned.php
(cd packages/webcon_templates && npm run test:js && npm run check:css)       # host, Node >= 22
ddev typo3 content-blocks:lint ; ddev typo3 fluid:analyze --json
```

The per-template recipe with every known trap: `Documentation/Developer/AddingATemplate.md`.

**Integrator round (whole extension, all ten sites)** — run after merging template work;
throwaway scripts in `Build/.cache/final/` (git-ignored; copy the method, not the files):
1. `ddev mutagen sync`, **one** full `cache:flush`, `site:seed --all`, then `--all` again → every
   site `0 change(s)`, nothing skipped. A skip after a killed run: §7 integration notes.
2. Crawl every page of every site JSON (`crawl.py`): 200, exactly one `<h1`, `noindex, follow`,
   the theme's `data-tpl-template`, no exception code in the visible HTML; `/does-not-exist`
   → 404 with the theme's error page; link pages answer 200 with the target or 3xx; the other
   lab sites still 200.
3. FormEngine and wizard on camino, blog, desiderio, astryx and on each template root + one
   inner page (`cross-site.php`, §5 "Verified"). Count only wizard *elements*: group headers
   (`webcon_templates`, `camino_hero` …) stay in the wizard array even when empty.
4. The PHP and JS gates above, `fluid:analyze` filtered on the vendor path
   `webcon-templates` (with a hyphen), `content-blocks:lint` filtered on this package.
5. `build-notices.php` (regenerate) then `--check`.
6. axe on every home at 1440 and 390, reduced motion and motion allowed, 2.5 s settle after
   scrolling (mid-reveal colours are not findings).
7. Contact sheets: home fold at 1440 and 390 next to the upstream demo (`upstream.json`
   `demoUrl`), and a thumbnail of every page (`shoot.mjs`, `sheets.py`) — look at them.
8. Element library on all ten (`library-check.mjs`, from each root's edit frame with the stored
   backend session; read-only, no workspace or language switch): the list lists exactly the theme
   set's CTypes with the site's labels and a working preview each; `shoot-library.mjs` per site;
   `desiderio:library:warm` per site (`webcon-templates:library:warm-internal` where the public URL
   is behind basic auth); a contact sheet of 3–4 previews per template (`libraries.jpg`).
9. Forms: one submission on two templates (`form-submit.mjs`, "Test Person", test@example.com)
   lands in the right Form data folder, with no mail in Mailpit while the site sets no
   `webconTemplates.forms.receiverAddress` (one mail to it with a temporary `settings.yaml`, flush the
   system caches before and after); delete the records as an editor would, then
   `webcon-templates:forms:cleanup` removes them; the scheduler task "Delete old form submissions"
   lists the ten folders and 3 months.
10. Files: `webcon-templates:files:purge --all --dry-run`, then without `--dry-run` (§7, unused
    files), deletes superseded fixtures in `fileadmin/webcon-templates/<slug>/` that no live
    reference uses; a seed dry run afterwards still plans 0 changes. The overview folder belongs to
    the overview seeder.

**Integration, 2026-10-25 (second round).** Steps 1–2, 4–5 and 8–10 passed: `site:seed --all` twice
(0 changes on all ten, a dry run after the purge too); 249 template URLs (237 pages, 2 link pages,
ten 404 probes) and `/templates/` in en/de/zh/hu as expected, ten other lab sites 200; phpunit 227,
PHPStan level 8, consistency, denylist, notices (0 licence gaps), `test:js` 106, `check:css` ten,
`fluid:analyze` 0 errors in 554 files, `content-blocks:lint` no finding of ours; library 98 of 98;
submissions on Odera (7920) and Quiet Pages (7928) stored, mailed and cleaned up; 22 superseded
files (2.6 MB) purged.

## 13. Lab rules that apply

- Edit in `packages/webcon_templates` (linked into vendor by `Build/Scripts/lab-link.sh`).
  Never `composer install/update` in the lab while working; never two seeders at once.
- Throwaway scripts under `packages/webcon_templates/Build/.cache/` (git-ignored; var/ is not
  synced into ddev).
- After template/TypoScript changes: `ddev typo3 cache:flush` (avoid tight loops — every
  full flush rebuilds a 267 MB schema cache); page-only changes: `cache:flush -g pages`.
- Mutagen: after big file writes run `ddev mutagen sync` before testing in the container.
- Naming: never `wc_`; use `webcon_`.
- Commit with explicit paths, never `-a`; other sessions may commit in the lab repo.
- Lab under load (lessons of the ten-template round, 2026-10-24): the web container runs under
  qemu; `ddev typo3 …` can hang behind a Mutagen scan, while `docker exec -w /var/www/html
  ddev-webconsulting-typo3-lab-web php vendor/bin/typo3 …` starts at once. Check `ddev exec df -h
  /var/www` before a full flush: several workers writing their own 288 MB TcaSchema temp copy
  filled the disk (every site 500, "cache file could not be written"; later MariaDB crashed with
  OS error 28). Never `ddev restart` or upgrade DDEV while parallel agents run; poll a
  restarting container with `docker inspect`, not with `ddev exec` (it auto-starts the project).
  `pgrep -f <pattern>` in a wait loop matches its own shell: wait on a PID or a log marker.
- Parallel template work: run lab `ddev` commands with `< /dev/null`, batch mapping/label/CSS
  changes into one import, warm URLs with `curl -m 290` before Playwright (30 s default timeouts
  fail on a cold render), and refresh XLIFF without the schema rebuild by deleting
  `var/cache/data/l10n/*` (+ `cache:flush -g pages`; `-g l10n` is not a group).

## 14. Footprint

### Re-measured 2026-10-25, 21:46–22:10 (after the second round)

Lab, TYPO3 14.3.10, PHP 8.5, after a full flush (system caches rebuilt by the first request at
21:46); files in `var/cache/code/`:

| Cache | 2026-10-25, 21:46 | 2026-10-25, before the second round | Note |
|---|---|---|---|
| `core/TcaSchema_*.php` | 289,806,839 B | 288,275,845 B | **this extension's share: 13,859,506 B (13.2 MiB)** — the schema built in memory from the loaded TCA is 289,806,837 B with the extension and 275,947,331 B without its 3 tables (item, fact, submission), 19 types (18 CTypes + the scheduler task type), its CType items and the 6 columns only it uses (`webcon_items`, `webcon_facts`, 4 `tx_scheduler_task` columns) |
| `core/ContentBlocks_Compiled.php` | 12,467,598 B | 12,461,881 B | |
| `core/tca_base_*.php` | 6,165,165 B | 6,146,421 B | |
| `typoscript/` per template site | 5.82–5.91 MB | 5.76–5.86 MB | 13 files: include tree `site-template-setup-template-<slug>.php` 4,302,073 B (quell) – 4,355,636 B (quiet-pages), resolved setup 1.49–1.52 MB, constants 0.07 MB (was 0.05: the element library and forms settings); the first site after a flush also writes the shared files |
| `typoscript/` other sites | desiderio 8.70 MB, camino 6.48 MB, astryx 8.49 MB | 8.69, 6.48, 8.48 MB | `/templates/` is a Desiderio page, so it writes Desiderio's 22 files |

The earlier "+21.3 MB" compared two lab states taken at different times (other packages changed
in between); the in-place share above is the number to quote. Method:
`Build/.cache/final/schema-share.php` (two `TcaSchemaBuilder::buildFromStructure()` runs, `var_export`
as `TcaSchemaFactory::load()` writes it; peak 610 MB, 11–13 s each).

Per page-cache-cold request (after `cache:flush -g pages`, system caches warm; PHP-FPM "last request
memory"; median of three runs):

| Page | Memory | Time (median) |
|---|---|---|
| template homes (odera, ombra, quell, fernlow, atelier-ko, ocra, halftone, quiet-pages, yoga-fitness) | 61–62 MB | 5.7–10.5 s |
| parley home | 50 MB | 4.5 s |
| `/templates/` (overview, Desiderio site) | 71 MB | 11.7 s |
| camino / desiderio home / astryx | 65 / 63 / 70 MB | 4.3 / 5.2 / 5.0 s |

Memory is unchanged for nine homes (61 MB before; Parley went from 61 to 50 MB in all three
runs and in an isolated `php -S` run). The times are not comparable with the earlier 2.2–3.7 s: two
other sessions drove Playwright and Visual Editor traffic in the same qemu container during the runs
(single requests varied by 2–5×); compare times only within one run. Method:
`Build/.cache/final/measure.php`, now with `/templates/`, and — the FPM pool is shared — the worker
is the one whose request counter moved and whose request duration is closest to curl's total time;
a run where another site's files landed in the window (odera +27 files once) or a value of 0/32 MB
was attributed to the wrong worker, hence the median. Raw runs: `measure3.txt`, `measure-run1.txt`,
`measure-run2.txt` (lab, git-ignored).

### Measured 2026-10-25, before the second round (all ten templates finished, 237 pages)

Lab, TYPO3 14.3, after one full flush; files in `var/cache/code/`:

| Cache | Size | Before the extension | Note |
|---|---|---|---|
| `core/TcaSchema_*.php` | 288,275,845 B | 267,011,792 B | +21.3 MB: 18 CTypes + 2 child tables (§5); the ten themes added 0.2 MB (fields, variants); the finishing round (51 more pages, no new field or variant int) added nothing |
| `core/ContentBlocks_Compiled.php` | 12,461,881 B | 11,955,260 B | |
| `core/tca_base_*.php` | 6,146,421 B | 5,976,274 B | |
| `typoscript/` per template site | 5.76–5.86 MB | — | 13 files: include tree `site-template-setup-template-<slug>.php` 4.07–4.12 MB + resolved setup 1.48–1.51 MB + constants 0.05 MB (the first site after a flush also writes the shared files: 38 files, 6.39 MB) |
| `typoscript/` per other site (comparison) | camino 6.48 MB, desiderio 8.69 MB, astryx 8.48 MB | | |

Per page-cache-cold request (after `cache:flush -g pages`, system caches warm; PHP-FPM
"last request memory" of the worker that served it): every template home **61 MB** peak, 2.2–3.7 s
under qemu; camino 65 MB, desiderio 71 MB, astryx 70 MB. A template site's TypoScript is the
smallest in the lab because the base set loads no fluid_styled_content and no Content Blocks
virtual set. The numbers did not move between the integration round (2026-10-24, 186 pages) and
the finishing round: pages and content are data, not configuration. Method:
`Build/.cache/final/measure.php` (FPM status `?full&json`, the worker whose request counter moved).
The second round of 2026-10-25 (the table `webcon_templates_submission`, four `tx_scheduler_task`
columns, the preview page type, the core text variant "Note") is in the 21:46 numbers above.
