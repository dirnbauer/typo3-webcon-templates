# Changelog

## 1.0.10 — 2026-12-23

### Changed

- Clarify German and English labels in the template library and theme settings.

## 1.0.9 — 2026-12-22

### Fixed

- Respect read-only forms when WS Commerce provides the extended form storage
  interface. The standard TYPO3 14.3 form storage continues to work.

## 1.0.8 — 2026-12-21

### Changed

- Place the website templates overview in the Desiderio menu and update
  its link to the design system.

## 1.0.7 — 2026-12-13

### Fixed

- Underline inline links in Ombra's editorial text and retain Parley's selected column header for screen readers on phones.

- Keep the Yoga Fitness FAQ introduction at `#faq` and give the following three question groups their own TYPO3 anchors.
- The Parley waitlist keeps its privacy link in the form grid. The note can wrap at small viewport widths without pushing the page sideways.

## 1.0.6 — 2026-12-13

### Fixed

- Match the pronunciation of TYPO3 in the templates overview to the lab films. The picture, timing and captions are unchanged.

## 1.0.5 — 2026-12-09

### Fixed

- Images are requested at the size and aspect ratio they are rendered, and link accessible names match their visible text (including the Yoga Fitness logo).
- Overview film music bed is synthesised directly in `Build/Film/music` instead of external audio assets, with updated third-party and CC-BY-4.0 documentation licence notices and non-Packagist installation instructions.

## 1.0.4 — 2026-11-05

### Overview copy

- The templates film's alt text is three sentences instead of one 66-word sentence, and the
  "Harvest" step of the timeline is two sentences, so the content audit of the overview page
  finds no sentence over 25 words. The film itself is unchanged.

## 1.0.3 — 2026-10-26

### Templates film

- The film opens on a start card ("The ten templates in one film") instead of black and ends on its
  closing card held still. Scenes, narration and music are unchanged, 1.5 s later; 91.2 s in all.
  The overview's film text ("A 91-second tour"), alt text and transcript timecodes follow; the
  film pipeline keeps the cards on a re-render.

## 1.0.2 — 2026-10-26

### Templates overview (/templates/)

- Menu entry "10 Website Templates", page title "10 website templates: finished sites for TYPO3 v14"
  and hero badge "10 website templates": only six of the ten originals are Astro themes, so the
  name does not say Astro.
- New section "Six Astro themes, four plain HTML pages" after the sources table: which templates
  are which, how the importer treats each kind (Astro: install and build offline in a throwaway
  container; HTML: copy the pinned files, fonts from Formgong's Astro download) and why the result
  in TYPO3 is the same. Linked from the jump box as "Astro or HTML".
- FAQ "Are these Astro templates?"; the film glossary's Astro entry and the importer's harvest
  step name both kinds.
- FAQ "What happens to form submissions?" replaces "Do the forms send anything?", whose answer
  ("stores nothing") was wrong since the forms store submissions for 3 months.

## 1.0.1 — 2026-10-26

### Contrast over photos (Parley, Yoga Fitness, Halftone)

- Every text over a photo or painting meets WCAG 2.2 AA at 1440/1024/768/390, measured against
  the rendered pixels (5th percentile under each line box): soft local radial/linear shades
  behind the type, halo text-shadows and small white-alpha shifts, so the designs stay as they are.
- Parley: painted hero, closing call-to-action panel, footer note.
- Yoga Fitness: home hero (title, members count, glass buttons), event cards, practice-focus
  label, inner-page photo heroes (header, breadcrumb, title, lead), closing photo band.
- Halftone: focus rings on photo plates are white with a dark halo (13:1 and more).

## 1.0.0 — 2026-10-25

First release: ten MIT site templates as TYPO3 v14 sites (237 pages), 18 shared archetypes,
per-site element libraries, database forms with stored submissions and a retention task, the
mini importer and the seeder. Requires webconsulting/desiderio ^4.25.1 for the per-site element
library (optional otherwise).

### Theme QA: hidden variant breaks, editor headlines (2026-10-25, last)

- 31 breaks fixed in combinations the theme sets offer but no live page used (1,054 combinations
  at 1440/1024/768/390): Odera tones, Quell opening and single-person team, Parley sand headings
  and lone forms, Ocra sand form card, Halftone desk index, focus rings on several tones.
- Visual Editor: headlines with raw `*`/`|` markers wrap at spaces, never mid-word, while editing.
- Odera's pinned hero clips the address at the photo seam instead of fading it (AA at every scroll).
- Seeder: optional `crop` on file references (Ombra's library banner).

### Forms, files and previews in production (2026-10-25, extension fixes)

- Form mail only with a real recipient: `EmailToReceiver` is `Form/Finisher/ReceiverEmailFinisher`
  (core's EmailFinisher); on a template site without `webconTemplates.forms.receiverAddress` (and
  without a real address typed in the Forms module) it is skipped, nothing goes to example.com, and
  the stored submission is the copy (README, Architecture.md §3).
- Forms module and workspaces: `form_definition` gets `versioningWS_alwaysAllowLiveEdit`, so forms
  save from any workspace (live at once); the create and duplicate wizards offer each template's
  Form data folder (7920–7929) as location (`Form/Storage/FormDataFolderStorageAdapter`, a decorator
  of core's database storage).
- `webcon-templates:files:purge --template=<slug>|--all [--dry-run] [--allow-production]` deletes the
  files of `fileadmin/webcon-templates/<slug>/` that no live reference uses, through FAL.
- `webcon-templates:library:warm-internal` prerenders the element library previews through PHP's
  built-in server inside the container, past the basic auth of the public URL; the page cache
  entries are the ones Apache serves (Architecture.md §7).
- Ombra: Source Sans 3 ships Adobe's own OFL text (copyright Adobe, Reserved Font Name "Source")
  instead of the @fontsource copy that named only "Google Inc."; notices regenerated.
- Footprint re-measured (Architecture.md §14): the extension's own TcaSchema share is 13.2 MiB.

### Odera motion contrast, Halftone library of eight (2026-10-25, later)

- Odera's word fill (statement 10) starts every word at the theme's muted grey instead of
  upstream's 20 % ink, so the sentence reads at 4.5:1 or more before, while and after it inks, in
  all four tones; the "+4" faces disc keeps an ink number on every tone. The pinned hero's address
  fades out before the opening photo reaches it and is painted on its ivory, so axe no longer
  measures it against the clipped photo (Architecture.md §10, contrast round).
- Halftone skins four more archetypes from its free edition's own parts: the picture (banner 12),
  photo essay (gallery 11), editor's note (statement 10) and tip line (contact 15, no form). Theme
  set, Content Blocks sets, labels (`Library/halftone.xlf` + de, group "News desk") and four new
  library records of the Ennerholm special issue (102 records in all) with five generated pictures,
  credited beside each and in the colophon (Architecture.md §7).

### Element library, real forms, thank-you notes (round of 2026-10-25)

- Element library for the Visual Editor's "+" panel (Architecture.md §7): the extension registers
  as a Desiderio library host (`ext_localconf.php`, only when desiderio is loaded); every archetype
  has a `library.json`, a card blurb and keyword chips (`Language/library_short.xlf`,
  `library_keywords.xlf` + de). Per template an "Element library" folder (7900–7909) with one
  complete demo record per kept archetype from `mapping.yaml` `library:` (98 in all: Odera 11,
  Ombra 8, Quell 11, Fernlow 11, Atelier Kō 11, Parley 14, Ocra 9, Halftone 4, Quiet Pages 6,
  Yoga Fitness 13; 24 images, 23 of them generated, all credited) and its own picker texts
  (`Language/Library/<snake>.xlf` + de: title, description, short, 10 keywords || 20 synonyms,
  group). Theme sets set `elementLibrary.storagePid|hosts|onlySeeded|labels` (read by Desiderio
  4.25.0). Preview page type 1777200001 (base set `elementLibraryPreview`, shared
  `Fallback/Preview` template, theme `PreviewAssets` partials, `Frontend/PreviewHeaderData`).
  `Build/Scripts/shoot-library.mjs` captures and checks every preview.
- `webcon-templates:library:refresh` flushes exactly the `l10n` and `desiderio_library` caches
  that keep old picker texts after a `Language/Library/*.xlf` edit (AddingATemplate.md §14).
- Forms that work (Architecture.md §3, forms storage + retention): the 21 definitions of nine
  templates are `form_definition` records (TYPO3 14.2 database storage) in each template's
  "Form data" folder 7920–7929, editable in the Forms module and seeded from
  `Resources/Private/Forms/<Theme>/*.form.yaml` (`{{form:<name>}}` in the site JSON; editor
  changes are skipped on reseed). Every submission is stored by the new `StoreSubmission`
  finisher in the read-only table `webcon_templates_submission` (labelled JSON values, name,
  e-mail; never on a filled honeypot), mailed by `EmailToReceiver` (example.com placeholders,
  site settings `webconTemplates.forms.*`) and confirmed honestly; every form carries a privacy
  note (3 months, privacy page). `TemplateFormGuard` replaces the TSconfig form guard; the
  theme form sets register no folder.
- Retention: `SubmissionCleanupService`, the native scheduler task "Delete old form
  submissions" (storage pids, period, dry run) and `webcon-templates:forms:cleanup`;
  `webcon-templates:forms:schedule-cleanup` provisions the task (daily, 3 months, the ten
  folders). The lab's public snapshot drops the table.
- Page tree: roots titled "Template: <Name> (<vertical>)" (frontend unchanged: `nav_title`,
  `seo_title`), a "Templates" divider 7910, the reserved second range 7900–7929 (library, divider,
  form data folders), written highest uid first.
- Visual Editor in all ten themes: every printed field editable in place (`f:render.text`, edit
  slots in components), text the editing view would hide shown while editing (`:has(ve-editable-text)`),
  `text-transform: none` on editables, and the header's right-hand control kept clear of the
  floating "+" in edit mode (`html.tpl-edit:not(.tpl-preview)`).
- Core text variant "Note" (layout 90, base set `tt_content.text.templateName`): a quiet
  small-print line drawn by each theme's `CoreContent/Templates/Note.fluid.html` (neutral fallback
  in `Fallback/Content`). Every home page ends with a thank-you to the template's author in it
  (licence link at the pinned upstream ref, "Original on GitHub", upstream copyright line, image
  credits).
- Team layouts follow the item count: Odera centres one or two dentists under its headline, Yoga
  Fitness turns one or two coaches into portrait-and-text cards, Parley sizes the authors' row to
  its authors (`:has()`/`:nth-child()`, full rows unchanged).
- Lab overview page `/templates/` on the Desiderio site (`webcon-templates:overview:seed`,
  `Resources/Private/Data/Overview/overview.json`, screenshots and the templates film in
  `Fixtures/Overview/`, de/zh/hu from the lab's translation memories).
- Fixes: Fernlow keeps the space after an underlined phrase followed by punctuation (nowrap
  `.hl-g` wrapper instead of an absolutely placed mark: "go further:what"); Ocra draws `*accents*`
  in the split title band upright and orange and styles every form for the orange card (ink
  labels, notes, accents and focus rings); Quiet Pages' library letter is the site's letter every
  other Sunday; Yoga Fitness' library course is "Yoga for Moms" (US English); Parley's denylist
  blocks `startfrom.co` links instead of the author's studio name.
- Integration (2026-10-25, second round): one full flush, `site:seed --all` twice (second run 0
  changes on all ten, a dry run after the file purge too), 22 unreferenced superseded files purged
  through FAL; notices regenerated; 249 template URLs plus `/templates/` in en/de/zh/hu answer
  200 (404 probes 404) with one h1; the element library endpoint lists exactly each theme set's
  CTypes with the site's (German) labels and previews, 98 previews warmed; form submissions on
  Odera and Quiet Pages stored in 7920/7928 and cleaned up; phpunit 227, PHPStan level 8,
  consistency, denylist, `test:js` 106, `check:css` ten themes, `fluid:analyze` 0 errors in 554
  files, `content-blocks:lint` no finding in this package.

### Foundation and the ten templates (2026-10-23 to 2026-10-25)

- Extension skeleton.
- 18 shared Content Blocks archetypes (`webcon_templates_<x>`) with the child tables
  `webcon_templates_item` / `webcon_templates_fact` (two new tt_content columns,
  `webcon_items` and `webcon_facts`), neutral fallbacks and backend previews.
- Hidden base set `webconsulting/webcon-templates`: PAGE + PAGEVIEW, menus, Camino-style
  core CE rendering, robots `noindex, follow`, skin paths from `webconTemplates.theme.name`,
  global CType leak guard, `tpl:format.{accent,lines,plain}` ViewHelpers.
- Mini importer (`webcon-templates:import`) and host-side harvester; all ten templates
  harvested; Odera imported (site JSON, labels, fixtures, fonts, theme CSS).
- DataHandler seeder (`webcon-templates:site:seed`) with identity map, editor-edit detection,
  the reserved uid blocks 7000–7099 and a scratch site.
- Shared JS runtime (`boot.js` + modules), EXT:form sets and renderer, third-party notices
  and denylist gates.
- Integration: one-truth consistency gate (`Build/Scripts/check-consistency.php`), one
  PHPUnit suite and one PHPStan level 8 config; the seeder no longer lets core write
  `config/sites/autogenerated-*` for its root pages; `testimonials` shows `lead`; Odera FAQ
  answers are RTE `content`.
- Template: Odera (pilot, first template built end to end): theme set
  `webconsulting/webcon-templates-odera` with backend layouts `WebconOderaHome|Page|Error`,
  Odera names for nine archetypes, their variants and tones; a Fluid 5.3 component collection
  (`Classes/Components/Odera`, 7 atoms, 5 molecules, 4 organisms, 1 layout); skins for hero
  (split + page band), statement, itemlist, banner, cards, team, testimonials, faq and contact;
  core-content skins (Text, Textmedia, Image, Header, Generic form); the EXT:form booking form
  (`Forms/Odera/booking.form.yaml`) with Odera markup and confirmation; theme modules
  `Odera/header` and `Odera/dots`; `overrides.css` for the static state (banner headline below
  the photo, team line clear of the portraits on phones, alternating treatment rows, review
  track) and scroll-driven motion. Lab site `template-odera` (/templates/odera/): the one-pager
  plus Treatments, Your visit, Team, Book a visit, Image credits and 404.
- Review round (Odera + foundation): Odera's pinned scroll choreography rebuilt as on-demand
  theme modules (`Odera/motion` → reveal, `Odera/fill`, `Odera/pin` with hero, treatment track and
  visit-card scenes; site bundle 5.6 KB, motion parts 4.4 KB); inner pages rewritten to add depth
  (new band facts, what prices include, treatment FAQ, before-you-come, longer bios with
  credentials, closing band) and to end with a next step; Reviews/FAQ link pages in the nav,
  upstream section ids, header Book button in-page / current; same-tone seams, upstream's static
  layout restored (photos left, banner overlap from 768 px), balanced headings, phone footer grid,
  responsive images (`Atom/Picture`), credits page with thumbnails. Foundation: form guard (template
  form definitions hidden on other sites, `_shared` unregistered, consistency rule); `topic` reads
  `#topic=` (no cHash) and keeps in-page links; escaped component attributes; core CTypes get
  "Standard" + tones on template sites; `tpl:format.lines` joins with a space and has `inner` /
  `classes`; importer escapes literal `*`/`|`, filters RTE hrefs, `parallel` item fields, page
  `fields`, credits as thumbnails; seeder resets fields and files dropped from the site JSON;
  fallback layout reads site settings; h1 rule counts page bands and shortcuts; JS per-file
  budget also for theme modules, Odera module tests.
- Odera expanded to 21 pages: one page per treatment, Prices, New patients, About the studio,
  a Journal with four articles, the full FAQ; posts and pricing skins, an Article backend layout,
  12 generated pictures.
- The other nine templates built end to end, each as a theme set with its components, skins,
  page templates, backend layouts, forms, theme modules, node tests and a seeded lab site
  (`/templates/<slug>/`): Ombra (7 pages), Quell (19), Fernlow (8), Atelier Kō (22), Parley (22),
  Ocra (22), Halftone (26), Quiet Pages (24), Yoga Fitness (15). Per-template notes:
  `Documentation/Templates.md`.
- Archetypes: `logos` shows `lead`; `cta` gained `images` and `note` (existing columns, no schema
  change). New variants, appended from per-template ranges: hero 150, tabs 151, cards 152,
  pricing 153, statement 154 (Parley), itemlist 120 (Quell), posts 180–184 (Quiet Pages, posts 180
  also Halftone). `archetypes.json` `templates` lists now name every template that uses a variant.
- Importer: assets.yaml `derived/…` rows ship (and are credited) without a File rule, so
  templates can add generated images that replace nothing; page `files:` (rules or literal
  fixtures, e.g. an article's `media`); literal records of other tables (`table: sys_category`);
  file rules take `link:` (→ `sys_file_reference.link`); page `fields:` accept camelCase core
  columns (`lastUpdated`); the credits generator lists a file once and names decorative pictures
  by their credit.
- Seeder: placeholder `{{pageuid:<key>}}` (a bare page uid for page relations such as the posts
  `pages` field; `{{page:}}` yields a typolink that DataHandler drops in group fields).
- Notices: licence `generated` is allowed; a font cites the OFL file of its own family when a
  folder holds several; copyright lines are read from the licence header only. All ten templates
  are in `THIRD_PARTY_NOTICES.md` (MIT texts, fonts, every image with author, licence, source,
  changes and AI notes).
- Global form guard lists every template form definition (Fernlow, Atelier Kō, Ombra, Quell,
  Ocra, Parley, Quiet Pages, Yoga Fitness); Halftone has no forms and offers no Form element.
- Denylist: the five Yoga Fitness face photos.
- Base set: the breadcrumb menu includes pages hidden in menus (`includeNotInMenu`), so article
  heads that read the current page from it keep their h1 when an editor hides the page.
- Integration (2026-10-24): one full flush, `site:seed --all` (pending seeds of the interrupted
  agents applied; Ombra and Yoga Fitness needed `--force` for records a killed run had left with
  a stale hash and duplicate file references), second run 0 changes; 202 template URLs (186 pages,
  6 link pages, ten not-found probes) answer as expected with one h1 and `noindex, follow`, the
  other ten lab sites still 200; camino, blog, desiderio and
  astryx offer no template element or form, each template site only its own; phpunit 152,
  PHPStan level 8, consistency, denylist, notices, `test:js` 105, `check:css` ten themes,
  `fluid:analyze` 0 errors in 529 files, `content-blocks:lint` no finding in this package, axe 0
  serious/critical on all ten homes at 1440 and 390 with reduced motion. Footprint measured
  (Architecture.md §14).
- The review-fix rounds of Ombra, Quell, Fernlow and Parley and the expansion rounds of Halftone
  and Quiet Pages, cut off by a spend limit on 2026-10-24, were completed in the finishing round
  below.
- Finishing round (2026-10-25): Ombra (19 pages: menu by movement, vegetarian menu, wine, chef and
  kitchen, the room, private dining, gift vouchers, growers, a journal with three notes, visit,
  questions), Quell (22: Services, People, Awards and publications under Practice), Fernlow (24:
  six areas of work, a page per therapist, the full FAQ, resources with three articles,
  accessibility and safeguarding), Parley (26: Customers, Security & privacy, Changelog at
  `/release-notes`, About) and Yoga Fitness (31: a page per class, coach and retreat, Schedule,
  About and FAQ as pages, a free-class form) finished as complete sites; 237 pages in all. New
  skins: Ombra posts + article layout, Fernlow posts + cta, Quell team, Yoga Fitness split; new
  form `Forms/YogaFitness/trial.form.yaml`; 80 more generated pictures (`derived/` rows,
  credited; 250 AI-generated content images in all); focus, tone and contrast fixes from the
  reviews (Templates.md).
- Importer: credits say "AI-generated (…)" once for lab-generated images instead of "generated,
  AI-generated"; the nine site JSONs with generated images re-imported with `--filter=text`
  (dry-run diff: credit lines only; Halftone has none and was unchanged).
- Seeder: `FalImporter` finds a sanitised SVG by its content-addressed name, so reseeding no longer
  adds `_NN.svg` copies; the 56 unreferenced copies in Parley's FAL folder were deleted through
  `ResourceStorage::deleteFile` (the four referenced ones stay), and a third seed imports no file.
- Notices: a font pairs with its licence by the longest family match, also through the
  `font-family` of its `@font-face` rule for hashed file names (Ocra's Inter Tight and Yoga
  Fitness' Next.js fonts cited the wrong OFL file), and per-file repeats of a copyright statement
  are listed once.
- `archetypes.json` `templates` lists name every site that uses a variant (yoga-fitness: split 14,
  contact 11; quell: team 14; ombra: posts 15, 16; fernlow: posts 12, 16, cta 10).
- Integration (2026-10-25): one full flush, `site:seed --all` twice (second run 0 changes on all
  ten), a third run after the SVG cleanup imports nothing; 249 URLs (237 pages, 2 link pages, ten
  not-found probes) answer as expected with one h1, `noindex, follow` and the theme's 404 page,
  the other ten lab sites still 200; camino, blog, desiderio and astryx offer no template element
  or form, each template site only its own; phpunit 152, PHPStan level 8, consistency, denylist,
  notices (0 licence gaps), `test:js` 105, `check:css` ten themes, `fluid:analyze` 0 errors in 538
  files of this package, `content-blocks:lint` no finding in this package, axe 0 serious/critical
  on all ten homes at 1440 and 390 with reduced motion (with motion only Odera's known word
  fill and its hero address, which axe measures against the clipped photo; both unchanged since
  the pilot); no new log entries. Footprint unchanged (Architecture.md §14).
