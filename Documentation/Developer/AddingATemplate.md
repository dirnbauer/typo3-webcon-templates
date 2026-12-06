# Adding a template — the per-template recipe

This is the procedure for turning one of the ten templates of
[Architecture.md](Architecture.md) §2 into a working demo site. The contract is binding; this
file is the *how*, in the order the work has to happen, with every trap found so far. Odera
(`odera`, root 7000) is the worked example throughout: it is the pilot and the first template
built end to end (2026-10-24), revised after a design and a TYPO3 review the same day (inner
pages with depth, pinned choreography, form guard, fragment topics) — every file named below
exists for Odera and is the reference to copy from. All ten templates were built this way the
same day (per-template notes: [../Templates.md](../Templates.md)); where another template is the
better example, the step names it. **Read the review lessons (sections 15–17) before you start**:
what the reviewers found on the pilot and on the nine others, so the next template avoids it.

Names for one template (all derived from the §2 row; `check-consistency.php` enforces them):

| Thing | Odera | Rule |
|---|---|---|
| slug | `odera` | §2, `ReservedBlocks::BLOCKS` |
| Theme folder | `Odera` | UpperCamel (`AtelierKo`, `QuietPages`, `YogaFitness`) |
| snake | `odera` | slug with `_` (`atelier_ko`): XLIFF file name + domain |
| Fluid prefix | `odera` | lower-case theme (`atelierko`) |
| root / 404 / data folder | 7000 / 7001 / 7002 | root, root+1, root+2; root+3..+9 spare |
| theme set | `webconsulting/webcon-templates-odera` in `Configuration/Sets/TemplateOdera/` | |
| form set | `webconsulting/webcon-templates-forms-odera` in `Configuration/Form/TemplateOdera/` | pre-created; registers no folder (definitions are records) |
| site | `template-odera`, `config/sites/template-odera/config.yaml` (lab repo) | |
| backend layouts | `WebconOderaHome`, `WebconOderaPage`, `WebconOderaError` | `Webcon<Theme><Name>` |
| spare page uids | 7003 Book, 7004 Treatments, 7005 Your visit, 7006 Team, 7007 Image credits | root+3 … root+9, for pages the theme set names in `settings.yaml` |
| XLIFF domain | `webcon_templates.themes.odera` (`Resources/Private/Language/Themes/odera.xlf`) | |
| element library folder | 7900 (`ReservedBlocks::libraryUid('odera')`) | 7900 + §2 rank − 1; `elementLibrary.storagePid` |
| form data folder | 7920 (`ReservedBlocks::formDataUid('odera')`) | 7920 + §2 rank − 1: the form definitions (records) and the submissions |
| library labels | `Resources/Private/Language/Library/odera.xlf` + `de.odera.xlf` | `elementLibrary.labels`, file = snake |
| page tree title | `Template: Odera (dental studio)` | root `title`; the old title moves to `fields.seo_title` |
| CTypes | `webcon_templates_<archetype>` (shared, never per template) | §5 |

## 0. Before you start

**What a template task owns** (edit freely):

```
Build/Templates/<slug>/{mapping.yaml, assets.yaml, image-prompts.json, images/…}
Classes/Components/<Theme>/ComponentCollection.php
Configuration/Sets/Template<Theme>/**            Configuration/BackendLayouts/<Theme>/**
Configuration/Form/Template<Theme>/config.yaml   Resources/Private/Forms/<Theme>/**
Resources/Private/Themes/<Theme>/**              Resources/Public/Themes/<Theme>/**  (minus importer outputs, below)
config/sites/template-<slug>/config.yaml         (lab repository)
```

**Importer outputs** — never edit by hand; change `mapping.yaml` / `assets.yaml` and re-import
(`import.lock.json` skips a hand-edited output and reports it, so a hand edit silently freezes
the file): `Resources/Private/Data/Sites/<slug>.json`, `Resources/Private/Language/Themes/<snake>.xlf`,
`Resources/Private/Fixtures/<Theme>/*.webp`, `Resources/Private/Themes/<Theme>/Css/upstream.generated.css`
(+ `tailwind.css`), `Resources/Public/Themes/<Theme>/{Fonts,Images}/`, plain themes'
`Resources/Public/Themes/<Theme>/Css/theme.css`. First-draft skins written by `--write-templates`
are the exception: they are created once and then belong to you (never overwritten).

**Shared — not in a template task** (ask the integrator; other templates depend on them):
`Build/Data/archetypes.json`, `ContentBlocks/**`, `Configuration/Sets/WebconTemplates/**`,
`Configuration/page.tsconfig`, `Resources/Private/Language/labels.xlf`, `Resources/Public/Js/**`,
`Resources/Private/Fallback/**`, `Classes/{Seeding,Importer,ViewHelpers}/**`, `Build/Data/banned.json`
(append-only), `THIRD_PARTY_NOTICES.md` (generated; see step 9).

**Lab rules** (hard): never `composer install/update/require` in the lab; never two seed runs
at once (the seeder waits on a lock anyway); throwaway scripts under `Build/.cache/`
(git-ignored; `var/` is not synced into ddev); `ddev mutagen sync` after writing many files and
before testing in ddev; `ddev typo3 …` for the TYPO3 CLI, `ddev exec …` for PHP; never a `wc_`
prefix; do not commit (the orchestrator does).

**Cache flushes.** A full `ddev typo3 cache:flush` takes about a minute because it rebuilds a
~288 MB TCA schema cache — do it once after changing TypoScript, TSconfig, a set, a site config,
XLIFF or a Content Block's `config.yaml`. After Fluid, CSS, JS or content changes,
`ddev typo3 cache:flush -g pages` is enough. A change to a set or its site settings
(`config.yaml`, `settings.yaml`) needs no schema rebuild either: delete
`var/cache/code/core/{Sets_*,SiteSettings_*,sites-configuration.php}` in ddev, then
`cache:flush -g pages`. Never flush in a loop.

**Reservation.** The ten uid blocks are already reserved in the lab (31 hidden placeholder pages
7000–7002 … 7090–7092 + sentinel 7099, plus since 2026-10-25 the element library folders 7900–7909,
the page tree divider 7910 and the form data folders 7920–7929; `sys_registry`
`webcon_templates.seed/@reserved`, pages AUTO_INCREMENT > 7929). Never create the root, 404 or data page yourself (backend or
script): the seeder *adopts* the placeholders. A root page created any other way also makes core
write `config/sites/autogenerated-<uid>-<md5>/`, which then claims the reserved root.

## 1. Harvest (host)

Already done for all ten (2026-10-24; pins and sizes in [Importer.md](Importer.md) §5). Re-run only
to move the pin:

```bash
cd packages/webcon_templates
node Build/Importer/harvest.mjs odera --date=2026-10-24      # or --all; --no-fetch --skip-build to re-snapshot
```

- Edit `Build/Templates/<slug>/upstream.json` first (`ref` + full `commit`; the harvest stops if
  the ref does not resolve to that SHA). Same `--date` → byte-identical snapshot.
- Astro builds run in `docker run --rm --cap-drop ALL node:22`, install with network, build
  with `--network none`. Halftone is the exception (pnpm via `corepack`, build needs network for
  Astro's font API).
- The snapshot never contains JavaScript (`scripts.json` lists bundle names only) or a
  `node_modules` path (Mutagen ignores every `node_modules`, so files under one never reach
  ddev; licence files of npm packages land in `snapshot/licences/npm/…`).
- Formgong extras (fonts, `site.css` @font-face, `content.json`) come from
  `downloads.formgong.com/…/<slug>-astro.zip`, pinned by sha256 in `upstream.json` `extras`; the
  HTML repo stays the markup authority.

## 2. `mapping.yaml`

`Build/Templates/<slug>/mapping.yaml` says which upstream section becomes which archetype,
variant and fields. Full schema: [Importer.md](Importer.md) §2; reference:
`Build/Templates/odera/mapping.yaml` (every section of the one-pager, 24 labels, five inner pages,
image credits, 404).

1. **Pick archetypes and variants** from `Build/Data/archetypes.json`. Each archetype lists its
   tt_content fields, the item form (`items.fields` — the only item fields editors see), the
   facts collection and its variants (`key` → stable `layout` int ≥ 10; `templates` says which
   template a variant was designed for). `variant: <key>` in the mapping resolves the int.
   Never invent a CType: 18 shared archetypes, re-skinned per site (each CType costs ~1.2 MB of
   schema cache).
2. **Fields must be in the archetype's form.** A tt_content field outside the archetype's field
   list is a warning (the column exists, editors do not see it). For `items:` the item table has
   every column, but only `items.fields` is shown: map a FAQ answer to `content` (RTE,
   `{select: 'p', html: true}`), not `text` — the importer and `check-consistency.php` both warn
   about item fields outside the form. If a field is genuinely missing from an archetype, ask the
   integrator to add it (only fields that already exist in `Build/Data/field-library.json` with
   the same type; `testimonials` gained `lead` this way) — never add a column.
3. **Headlines:** `{select: 'h2', lines: true, accent: true}` turns child blocks into `a|b` and
   `<em>` into `*word*`; the skins render them with `tpl:format.accent` / `tpl:format.lines`.
4. **Links** to upstream routes become `{{page:<key>}}`; anchors keep their fragment. A one-pager's
   in-page targets stay in-page on home: `'#book': '{{page:home}}#book'` (TYPO3 prints `#book` on
   home itself), a section reused on an inner page overrides the link with `as: {fields:
   {cta_link: '{{page:treatments}}#book'}}` when that page has the section too. Links whose topic
   the skin appends (`#topic=…`) get a literal target: `link: {value: '{{page:book}}'}`.
   `mailto:`/`tel:` stay.
5. **Text rules:** `curlyQuotes`, `regex`, and `deny:` for every real name the template leaks
   (a hit fails the import). Contact data must be fictional (§2: `@example.com`, drama phone
   ranges, invented streets).
6. **Theme labels** (chrome strings, ICU): `labels:` with `select`/`attr` or a literal
   `source: '© {year} {siteName}'`. Put *every* theme label here — also the backend wording you
   need in step 10 (variant names, CType titles, wizard group, backend layout names) as literal
   `source:` units such as `variant.itemlist.11: {source: 'Treatments with facts'}` — so the
   importer owns the whole XLIFF file and re-imports never collide with hand edits.
7. **Pages:** keys are seeder identities (stable, `^[a-z0-9][a-z0-9_-]*$`); the slug `/` page is
   the root; `{key: '404', uid: <root+1>, …}`; `generate: imageCredits` builds the credits page.
   Backend layouts per page (`backendLayout`, `backendLayoutNextLevel`) must match step 10.
   A slug whose last segment is `changelog`, `todo`, `readme` or `license` answers 403 before
   TYPO3 runs (core `.htaccess`): Parley's changelog lives at `/release-notes`. Renaming a seeded
   slug makes EXT:redirects add a `sys_redirect` row (old → new); look at `sys_redirect` after a
   rename and delete what nobody needs.
8. **Forms:** do not map the upstream `<form>` (Formgong endpoints and `fk_…` keys are banned);
   see step 7. Put the form element into the data folder page (`{key: data, uid: <root+2>,
   doktype: 254, content: [{key: booking-form, ctype: form_formframework, header_layout: 100,
   flexform: {sDEF: {settings.persistenceIdentifier: '{{form:<name>}}'}}}]}`, the uid of the
   seeded form_definition record of `Forms/<Theme>/<name>.form.yaml`)
   and point the section at it: `records: {value: '{{record:data/booking-form}}', raw: true}`.
9. **Inner pages** of a one-pager go *deeper* than home, they never copy it (the review's main
   content finding: the pilot's inner pages were the band plus verbatim home sections). Per page:
   - a literal hero *page band* (`ctype: webcon_templates_hero`, `layout: 14`, `header_layout: 1`
     — the page's only h1) whose lead and facts are **new** (Odera's Your visit band: tram,
     parking, access — not the "60 minutes, $95" the step cards below repeat);
   - the home section the page is about (`- visit`), unchanged or with `as:` overrides;
   - content home does not have, written in the template's voice: Odera's Treatments page adds
     "What every price includes" (core `textmedia`, `<ul><li><strong>Title</strong>Text</li>`) and
     a treatment FAQ; Your visit adds "Before you come" (what to bring, arriving, access, paying,
     cancelling); Team gets its own `team` element with longer bios and credentials (`kicker`);
   - a next step at the end: the booking section (with the form) or a closing band (contact
     archetype without a form: text, facts and a "Book a visit" button).
   Never repeat a sentence of the section below the band; never reuse a photo home shows
   full-bleed in a band (use another shipped image or a text-only band); don't repeat the
   eyebrow of the section below. Literal `files:` take fixture paths
   (`EXT:webcon_templates/Resources/Private/Fixtures/<Theme>/<slug>-<role>-<sha8>.webp`, plus
   `alt`, and `description` = visible caption); literal `collections:` take the site-JSON shape
   (`webcon_facts: [{fields: {label: …, value: …}}]`; items with `files:`). Quote YAML flow values
   that contain `?`, `:` or `#`.
10. **Fixed uids** for pages the theme set must name (header button, footer list): `uid:
    <root+3 … root+9>` on the page; the seeder creates them with exactly that uid.
11. **Upstream runtime hooks in the CSS:** rename them to the shared runtime with `css.replace`
    (applied in order, specific rules first): Odera renames `html.js` → `html.tpl-js`,
    `.menu-open` → `.tpl-menu-open`, `[data-rv].in` → `[data-tpl-reveal-state="in"]`,
    `[data-rv]` → `[data-tpl-reveal-state]` and arms `.lines` spans only when the reveal module set
    a state (`html.js .lines .ln > span { display` → `….lines[data-tpl-reveal-state] .ln > span …`),
    so nothing is hidden if a module fails. Leave JS-only states (`html.pin`) alone: they stay
    inert, the static state is the design.
12. **Menu entries for one-pager anchors.** If upstream's nav has entries that only exist as
    sections of the one-pager (Odera: Reviews, FAQ), add link pages after the inner pages:
    `{key: faq-link, title: FAQ, slug: /faq, doktype: 3, fields: {link: '{{page:home}}#faq'},
    content: []}`. The menu prints `#faq` on home and `…/odera/#faq` elsewhere (verified); the
    header keeps upstream's number of entries.
13. **Labels kept beside the items** (an index, a tab list): `parallel: true` on the item field
    reads the n-th match in the section for the n-th item (Odera: `kicker: {select: '.tx-index
    button', parallel: true}` → "Hygiene", not the title "& Care").
14. **Root page title** ≠ brand: `<title>` is `websiteTitle: page title`, so a root titled like the
    brand prints "Odera: Odera". Give the root the tagline (`title: Esthetic dental studio`,
    `navTitle: Home`).
15. **Image credits page:** a hero page band (eyebrow "About this site", h1, the shared credit
    sentence as lead) and `{key: credits, ctype: textmedia, header_layout: 100, generate:
    imageCredits, fields: {header: Photo credits, imagecols: 4}}` — the generator states the shared
    credit once and writes every image as a captioned thumbnail. Pick an `imagecols` that divides
    the image count (18 images → 3), and let the skin's column count follow it.
16. **Extraction details** (found on the nine other templates):
    - An item whose image lives outside the item (a sticky photo frame beside the rows): select
      the images as the items (`image: ':scope'`) and read every text field with `parallel: true`
      from the rows (Fernlow services).
    - Accents written as `<span class="…">` are not `<em>`: use `accent: 'h3 > span'` and strip
      the span's text from the title with per-item `replace`, or write the headline literally with
      `*…*` and `|` (Ombra). A separator like `<b>*</b>` needs `drop: ['b']`.
    - `labels:` read the pristine page (before `strip.drop`), so an `nth-child` selector shifts
      when a sibling is dropped, and `select` takes child spans' text too: use literal `source:`
      for multi-part lines and add stray credits ("powered by Formgong") to `text.deny`.
    - The text extractor drops attributes from headings: `replace: [{from: '<h3>', to: '<h2
      class="article__minor">'}]` keeps upstream's look with a correct h1 → h2 order (Parley).
    - Literal page content takes plain values (`records: '{{record:home/letter}}'`); `{value: …,
      raw: true}` works only in sections. A core element taken from upstream (a section head as
      `header`) must be a literal entry: sections require an archetype.
    - Page relations (posts `pages`) take `{{pageuid:<key>}}`, never `{{page:}}`; never a page
      and its own children in one relation (Architecture.md §7).
    - Alt text order: rule alt → replaced file's alt → upstream alt → assets.yaml alt, so a
      generic upstream alt ("view 1 of 3") wins; override per page with literal `as: {files:
      {images: [{src: <fixture>, alt: …}]}}` (Atelier Kō products).
    - Fragment preselection values are option keys without spaces (`#slot=glaze`, `#card=85`),
      mapped to labels in the form definition.
    - A fact or field value `0` disappears: the skins test values with `f:if`, which reads `"0"`
      as false. Write a word ("Free", "None") or the unit with it ("$0").

## 3. Import (ddev)

```bash
ddev mutagen sync
ddev typo3 webcon-templates:import odera --propose-assets --dry-run   # stub rows for unlisted assets → assets.proposed.yaml (git-ignored)
ddev typo3 webcon-templates:import odera --dry-run                    # plan + every warning; writes nothing
ddev typo3 webcon-templates:import odera                              # all-or-nothing: any error blocks every write
ddev typo3 webcon-templates:import odera --write-templates            # once: first-draft skins + header/menu/footer organisms
ddev typo3 webcon-templates:import odera --filter=text,assets,css,labels   # "basic filter update" on the frozen snapshot
```

- The import needs an `assets.yaml` row for every file it ships (step 9); start from
  `assets.proposed.yaml`, decide each row, then move it to `assets.yaml`.
- A second run must report `unchanged …, 0 file(s) written`.
- After a change to a shared importer class (a filter, the credits wording), run `--dry-run` for
  every template and diff the planned files before writing (`Build/.cache/final/dry-diff.php`
  dumps them): the 2026-10-25 credits change was meant to touch only credit lines, and the dry run
  proved it before ten site JSONs were rewritten.
- After editing `overrides.css`, re-run `--filter=css` (it writes the same bytes as
  `npm run build:css -- <slug>` and keeps `import.lock.json` in step), then `npm run check:css`.
- Treat every warning as a bug in the mapping (or a request to the integrator). Exit 2 =
  invalid invocation (e.g. `--filter=bogus`); the command refuses the Production context.
- Fixtures land in `Resources/Private/Fixtures/<Theme>/<slug>-<role>-<sha8>.webp` (≤ 2400 px,
  ≤ 350 KB; a WebP within budget ships byte-identical, a re-encoded one loses its metadata).

## 4. Components, skins, page templates

Templates are Fluid 5.3, `.fluid.html`, and keep **upstream class names and DOM nesting
exactly** (beauty comes from the upstream CSS). Astro's `data-astro-cid-*` is renamed to
`data-tpl-<component>` in HTML and CSS by the importer — use those names.

**Component collection** (one per theme):

```php
<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\Odera;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

final class ComponentCollection extends AbstractComponentCollection
{
    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:webcon_templates/Resources/Private/Themes/Odera/Components/'),
        ]);

        return $templatePaths;
    }
}
```

Components live in `Themes/Odera/Components/{Atom,Molecule,Organism,Layout}/<Name>/<Name>.fluid.html`,
start with typed `<f:argument>`s (new arguments optional; `class` + `attributes` array for extras)
and are used with a per-file namespace:
`<html xmlns:odera="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/Odera/ComponentCollection" data-namespace-typo3-fluid="true">`
→ `<odera:molecule.sectionHeader …/>`. Work top-down: atoms first, skins compose only their own
theme's atoms/molecules, page layouts may use organisms. The class is found by PSR-4 without a
dump-autoload (the package is linked); it is not a service.

**Where each template goes** (paths come from `webconTemplates.theme.name`; a missing file falls
back to the neutral one, so skin only what the site uses):

| What | File | Variable |
|---|---|---|
| Page template per backend layout | `Themes/Odera/Templates/Pages/WebconOderaHome.fluid.html` | `page`, `site`, `settings`, `content.main`, `mainMenu`, `footerMenu`, `legalMenu`, `breadcrumb` |
| Page layout | `Themes/Odera/Templates/Layouts/Odera.fluid.html` | |
| Page partials | `Themes/Odera/Templates/Partials/` | |
| Archetype skin | `Themes/Odera/ContentElements/<archetype>/frontend.fluid.html` | `{data}` (Content Blocks record) |
| Partials of the skins | `Themes/Odera/Partials/` (shared by all 18 archetypes) | |
| Core CE skins | `Themes/Odera/CoreContent/Templates/{Text,Textmedia,Image,Header,Shortcut,Generic}.fluid.html` (+ `Partials/`, `Layouts/Default.fluid.html`) | `{record}` (record-transformation) — **not** `{data}` |
| Core text variant "Note" (layout 90) | `Themes/Odera/CoreContent/Templates/Note.fluid.html` (no layout: the theme's own small-print band; neutral fallback `Fallback/Content/Templates/Note.fluid.html`) | `{record}` |
| EXT:form markup | `Themes/Odera/Form/{Templates,Partials,Layouts}/` | step 7 |

**The home page ends with a thank-you note** to the template's author (the last element of the home
`content:` in `mapping.yaml`, key `thanks`, colPos of the area right above the footer): core
`text`, `layout: 90`, `header_layout: 100`, header "Thank you", bodytext of two paragraphs:
"Thank you, <Author>. This site is <Template> by <Author>, shared under the [MIT licence] and rebuilt
for TYPO3 v14 in the lab. [Original on GitHub]" (licence link: `<repo>/blob/<tag or commit>/LICENSE`
from `upstream.json`) and "© <year> <holder from LICENSE.upstream> · MIT · [Image credits and
licences]" (`{{page:credits}}`). The theme's `Note.fluid.html` draws it in the footer's small print,
on the tone of the section before it where that avoids an empty band (Odera: `tone-inverse`).

**PAGEVIEW variables, measured:** `{page}` is a `PageInformation` (`{page -> f:render.text(field:
'title')}` works, `{page.id}` is the uid); `{settings}` are the **TypoScript constants** — a
multi-line site setting (address, hours) arrives cut after its first line, so read every site
setting from the site object: `{site.settings.all.webconTemplates.brand}`,
`{site.settings.all.webconTemplates.navigation.ctaPage}` (Odera's layout and the neutral fallback
layout do). The layout also sees `{content.main}`: Odera's checks whether the page has a booking
form (a contact element whose `records` hold a `form_formframework`) and then points the header's
Book button at `#book` instead of the booking page; on the booking page itself the button gets
`aria-current="page"` and the quiet outline style. A page template can tell the
layout something through an optional section: Odera's home template defines
`<f:section name="HeaderMode">top</f:section>` and the layout renders the transparent header for it.

PAGEVIEW resolves `Pages/<backend layout id without pagets__>.fluid.html` from `paths.10`; with no
backend layout it looks for `Pages/Default.fluid.html`. A page whose layout has no template in the
theme **and** none in the neutral fallback (`paths.0` has only `Default`) throws #1742058289, so
ship one page template per backend layout id the site JSON uses.

**Skin rules:**
- Branch on `{data.layout}` with `f:switch` (cases = the variant ints the site uses); tone =
  `{data.frame_class}`; media side = `{data.imageorient}`.
- Plain text: `{data -> f:render.text(field: 'eyebrow')}` (Visual Editor inline editing; item
  fields the same: `{item -> f:render.text(field: 'title')}`). `f:render.text` renders RTE fields
  (`bodytext`, item `content`) as HTML itself — do not wrap them in `f:format.html` again — and
  throws for anything that is not an Input/Text field (Link, File, Select).
- Marker headlines: `<f:editMode><f:then>{data -> f:render.text(field: 'header')}</f:then><f:else>{data.header -> tpl:format.accent() -> tpl:format.lines()}</f:else></f:editMode>`
  (the raw field must stay editable in the Visual Editor). `tpl:format.plain` strips the markers
  for attributes, `aria-label`, meta and sr-only h1s. `tpl` is global (no xmlns).
- Links: a Content Blocks `Link` field is an object — test `{data.cta_link.url}`, never
  `{data.cta_link}`; render with `<f:link.typolink parameter="{data.cta_link}">`.
- Files: File fields are collections **even with `maxitems: 1`** (`hasOne()` is false) — use
  `<f:for each="{data.image}" as="file">`.
- Collections: `{data.webcon_items}`, `{data.webcon_facts}`, per item `{item.facts}`,
  `{item.links}`, `{item.features}`; `{data.records}` / `{data.pages}`; `posts` also gets
  `{directory}` (subpages with `{entry.record}`).
- **Exactly one `h1` per page:** a content element owns it when it prints one — a non-empty header
  with `header_layout = 1`, or the hero page band (layout 14), which is always the h1 (unless its
  header is hidden, 100); look into the elements a shortcut shows. Otherwise the page template
  prints the page title. Copy Odera's `Templates/Partials/PageTitle.fluid.html` (section `Owns`).
- **Section ids = upstream's ids.** Pass upstream's section id to the layout component
  (`<odera:layout.section … id="c{data.uid}" anchor="book">`): upstream deep links, nav anchors and
  the header's in-page button keep working, TYPO3's `#c<uid>` target moves to an empty
  `.tpl-anchor` inside (`overrides.css`: `.tpl-anchor { position: absolute; }`). One section per
  anchor per page; give a variant without its upstream role no anchor (Odera's contact band without
  a form).
- **Escape every attribute value**, also inside raw strings: `{f:if(condition: id, then: ' id="{id
  -> f:format.htmlspecialchars()}"') -> f:format.raw()}`, never `' id="{id}"' -> f:format.raw()`
  (the probe injected `"><img onerror=…>`). Print `class`/`id` only when they have a value (Odera's
  `Atom/Heading` builds its attribute string that way).
- **Line headings use the ViewHelper, not `f:split`:** `{text -> tpl:format.accent(class: '') ->
  tpl:format.lines(wrap: 'span', class: 'ln', inner: 'span')}` for rising lines, `classes:
  'c,l,r,c'` for per-line alignment (Odera's banner), `wrap: 'span', class: 'lbl'` for frame
  labels. It joins lines with a space (the accessible name reads "Book a visit", not "Booka
  visit") and honours `\|`. Where you must loop yourself, put a space after each closing tag.
- **Images:** `Atom/Picture` (srcset 480/800/1200/1600 below the original's width + `sizes`) —
  pass the width the layout gives the image (`sizes="(min-width: 768px) 50vw, 92vw"`); phones then
  load 480/800 px files instead of the 1600 px original. `Atom/Photo` wraps it in upstream's `.ph`
  box.

  **Photos are fetched as large as they are drawn, and never drawn noticeably larger than their file**
  (QA4, 2026-12-06). Upstream CSS draws most photos with `object-fit: cover` in boxes of another shape;
  `sizes` alone describes the box width, and cover then enlarges the file to the box height. So the
  atom takes the box's shape:
  - `aspect="4/5"`: the box has one fixed shape (CSS `aspect-ratio`); every candidate is cropped to it
    by TYPO3 (`offsetX`/`offsetY` keep the CSS `object-position`).
  - `viewport="100vw 46vh; (min-width: 768px) 100vw 68vh"` (or `"92vw 4/5"` per breakpoint): the box
    is sized by the viewport; no crop, `sizes` asks for the width cover draws.
  - `box="8/7"`: the box changes shape at a breakpoint; no crop (it would change the composition),
    `sizes` is scaled for the tallest shape.

  Every photo carries a draw limit (`tpl:image.drawLimit`, an inline `max-inline-size` /
  `max-block-size`, centred): **its file's width**, so a box wider than the file shows its own
  background beside the photo instead of a blurred one. **The one exception: a full-bleed
  background photo** (a hero, band or page head behind the type: every `viewport` slot, or `bleed`)
  may be drawn up to **1.3 times** its file on screens wider than the file, and offers its whole
  source as the largest candidate. The reason: the upstream templates ship no larger sources (the
  generated replacements are 1,536–2,400 px wide), and a background that stops short of the screen
  edge breaks the design more than a 1.3× enlargement under a scrim. Above 1.3 the limit applies
  as well (`zoom` leaves room for a CSS scale the template adds, Quell's hero 1.06). Checked at
  390 (2×), 1,280, 1,920 and 2,560 px.
- **Scrolling rows** (review tracks, portrait strips on phones): `tabindex="0"` + `role="region"` +
  an `aria-label` that differs from the section heading (two regions must not share a name); a
  carousel gets `aria-roledescription` from the theme XLIFF ("carousel", slides "slide") — no
  literal English in templates. Put the region on a wrapper, never on the scrolling `ul`: a list
  with `role="region"` is no longer a list.
- Page layout must render: skip link → header organism → `<main id="main-content">` with
  `<f:render.contentArea contentArea="{content.main}"/>` → footer organism (brand facts from
  `{site.settings.all.webconTemplates.brand}` + `{legalMenu}`, the cross-site links to the real
  Camino imprint 102 / privacy 101 — keep them).
- Labels: `<f:translate key="header.book" domain="webcon_templates.themes.odera"/>` or the full
  `LLL:EXT:…` path; ICU only with **named** `arguments`. Never `extensionName=` (it reads
  `locallang.xlf`).
- Fluid 5 traps: an undeclared argument throws; literal `{`/`}` in static text, inline CSS or
  JSON must be escaped or moved out of the template; inline ViewHelper output inside a tag
  attribute arrives as a string; no inline `<script>`/`style=""` (CSP, contract §10).
- Component arguments are for data, not markup: an `UnsafeHTML` passed to a `string` argument is
  cast to a string and escaped on output — hand rendered HTML over a slot
  (`<f:fragment name="heading">…</f:fragment>`, captured with `<f:variable name="x"><f:slot
  name="heading"/></f:variable>` and printed with `{x -> f:format.raw()}`). Components may use
  `f:section` / `f:render section` internally.
- Chain order matters: `f:format.trim` escapes its output, so `{… -> f:format.stripTags() ->
  f:format.trim()}` prints `&lt;em&gt;` — trim first or not at all.
- A component's `href` gets a URL, not a Link object: `href="{f:uri.typolink(parameter:
  data.cta_link)}"`. **Never add query parameters for JS** (`additionalParams: '&topic=…'`): TYPO3
  adds a cHash, a hand-written URL without one answers 404, and every value caches its own copy of
  the page. Carry the value in the fragment: `{target}#topic={link.detail -> f:format.urlencode()}`
  (only when `{target -> f:split(separator: '#') -> f:count()} == 1`), Odera's itemlist skin.
- Never read a form element's `{record.pi_flexform}` in the frontend: instantiating it throws
  `RecordPropertyException` #1725892139 (EXT:form's data-structure event). Hand the record itself
  to the plugin: `<f:cObject typoscriptObjectPath="lib.webconTemplatesForm" data="{form}"
  table="tt_content"/>` passes the raw row, and the plugin reads its FlexForm XML (Odera's
  `Molecule/BookingForm`). Test the element type with `{form.recordType} == 'form_formframework'`
  and pick the first such record of `{data.records}` yourself: Content Blocks cannot narrow the
  shared `records` field to tt_content per type (`allowed` is non-overridable), so an editor can
  pick a news record or a text element there. Base layout switches (`ct-grid--info`) on "a form was
  found", not on "records is not empty".
- Lint: `ddev typo3 fluid:analyze --json` (0 errors, 0 deprecations for this extension; the JSON
  keys use the vendor path `webcon-templates`, with a hyphen). It does not catch argument values
  that only fail at render time — crawl every page.

**More Fluid traps (ten-template round):**
- `tpl:format.lines(wrap:)` takes inline tags only; `wrap: 'p'` throws #1761300002 when the page
  renders. Use `wrap: 'span', class: 'x'` with `display: block`.
- Markup after an accented word (a hand-drawn underline): `accent(tag: 'span', class: 'hl') ->
  tpl:format.lines() -> f:replace(search: '</span>', replace: svg) -> f:format.raw()` — safe,
  because accent escapes first (Fernlow `Molecule/Marked`).
- Per-letter spans: `f:range` over the length, `f:format.crop(maxCharacters: n, append: '',
  respectWordBoundaries: false, respectHtml: false)` for the prefix, then `f:split(separator:
  previousPrefix, limit: 2) -> f:last()` for the letter (Ocra). `f:replace` of the previous
  prefix drops a doubled letter ("aalto").
- Inline `f:if(condition: x, then: record.field)` prints unescaped (IfViewHelper does not
  escape): use tag mode or a section. Compare strings in tag mode with quotes
  (`<f:if condition="{place} == 'end'">`); never compute inside a condition
  (`{i} < {skip} + {limit}` is wrong silently): `f:variable` the sum first.
- Avoid escaped quotes inside inline expressions in attributes (`'{f:translate(key: \'x\')}'`):
  capture with tag syntax (`<f:variable name="x">…</f:variable>`) and let the attribute escape once.
- Components: content next to a named `f:fragment` does not reach the default `<f:slot/>` — name
  every slot; a component cannot test whether a slot was passed, so add an explicit argument.
- `f:render section` sees only the arguments you pass: data-processor variables (`{directory}`,
  `{articles}`) must be passed by name, or they are silently empty (a menu array in an object
  argument threw #1746637333 on Ocra's journal). A page *layout* cannot render its own sections
  (they are looked up in the page template): use a partial.
- An empty `f:variable` is `null`, and `f:image` then falls back to the reference's alternative
  text: a decorative image needs its own branch with a literal `alt=""`.
- `f:page.meta` needs `property`: `<f:page.meta property="theme-color" type="name">`.
- A Link field's `.url` is the raw typolink (`t3://page?uid=…`): test it, render with
  `f:uri.typolink`.
- Core textmedia defaults `imagecols` to 2: a skin branch on `imagecols == 2` also needs "two or
  more assets".
- Count rendered items without a second query: `{cards -> f:split(separator:
  'data-tpl-filter-item') -> f:count()}` (one more than the cards).
- Theme-local ViewHelpers live in `Classes/Components/<Theme>/ViewHelpers/` (Halftone and Yoga
  Fitness reading time); they are PHPStan-checked like everything in `Classes/`.

## 5. CSS

```bash
cd packages/webcon_templates
npm ci                                   # once, host only (node_modules never reaches ddev)
npm run build:css -- odera               # theme.css from the parts
npm run check:css                        # drift gate: every imported theme's theme.css is current
```

- `theme.css` = `[compiled tailwind.css] + upstream.generated.css + other Css/*.css by name +
  overrides.css`, each under a `/* <name> */` line, committed in
  `Resources/Public/Themes/<Theme>/Css/theme.css` and loaded by the page layout:
  `<f:asset.css identifier="webcon-templates-odera" href="EXT:webcon_templates/Resources/Public/Themes/Odera/Css/theme.css"/>`.
- Hand fixes only in `Resources/Private/Themes/<Theme>/Css/overrides.css` (appended last,
  unlayered). Unlayered rules beat every `@layer` rule whatever the specificity — a stray
  unlayered reset can wipe a component's look; keep upstream's layers.
- **Fix, don't redesign.** Upstream's static state (phones, reduced motion, JS off) is the
  design: change only what is broken there, and only at the widths where it breaks. The pilot
  alternated the treatment photos left/right (upstream keeps them left) and moved the banner
  headline below the photo at every width (upstream overlaps it on purpose; it is clipped only on
  phones) — both were review findings. Scope static-only fixes `html:not(.pin)` (or whatever class
  the theme's pinned mode sets) so the pinned layout does not inherit them.
- **Same-tone seams:** two ivory (or two dark) sections in a row stack both paddings into an empty
  band (331 px on the pilot's Team page). Copy Odera's "same-tone seams" block: one gap and a
  hairline with the eyebrow's accent dot; a title band and its first section stay one unit.
- `text-wrap: balance` on display headings (`.pg-h, .h2, .ct-h`): no orphan word ("This page is
  not / here").
- Footer link rows on phones: a grid of two columns for the site's pages, the legal pages on their
  own row — never one link alone on a ragged line.
- Inline styles upstream's markup carried (`style="--i:0"`) are not allowed (CSP): turn them into
  `:nth-child()` rules in `overrides.css`; a height that counts items (`calc(100vh + 4 * 75vh)`)
  reads a variable the theme module sets (`--n`).
- Tailwind themes (Atelier Kō, Halftone, Quiet Pages; `css.mode: tailwind`): the generated entry
  uses `source(none)` plus explicit `@source` over the theme's Fluid files and the site JSON, so a
  utility class that appears only in PHP, JS or a new file type does not exist until a `@source`
  covers it. Re-run `build:css` after adding classes to templates.
- No lab Vite build, no Desiderio/Astryx CSS, no Google Fonts: fonts are self-hosted woff2 in
  `Resources/Public/Themes/<Theme>/Fonts/` with their OFL texts.
- Shared patterns (wordmarks in `cqi`, scroll-driven rebuilds, AA tokens, focus per tone,
  pausing motion, Tailwind `[hidden]`): Architecture.md §9. Further traps:
  - Upstream CSS that hides photos until its script adds a class (`.js .ph img { opacity: 0 }`
    until `.ok`) keeps every photo invisible under `html.tpl-js`: drop it with `css.replace`.
  - A wrapper that spans two content elements (Fernlow's `.curtain` around hero + practice)
    cannot exist; a sticky hero directly inside `main` scrolls the same.
  - `text-wrap: balance` does not balance across `<br>`: render marker headlines with
    `lines(wrap: 'span', class: 'ln')` and `display: block` per line. It also cannot move a short
    trailing word down ("or"); use the editor's `|` there. `pretty` does not always prevent a
    one-word last line in short blocks — use `balance`.
  - Author `display: flex|grid` beats the `hidden` attribute: add `[hidden] { display: none }`
    for controls JS reveals.
  - A visually hidden span inside a horizontally scrolling track escapes the clipping unless the
    track is `position: relative` (Ocra scrolled 1344 px sideways with JS off).
  - When each row is its own content element, `:nth-child` alternation breaks: adjacent-sibling
    chains (`.rows + .rows .info`) restore it.
  - Check photo plates at 768 and 900 px too (Halftone's scrim covered tablets), and reflow at
    320 px (WCAG 1.4.10: Fernlow's two-column footer needed 278 px inside 256).

## 6. JavaScript

Every page must read completely with JS off. Prefer native `<details>`, `<dialog>`, popover,
scroll-snap, CSS marquees. What is left uses the shared runtime
([JavaScript.md](JavaScript.md)):

- The page layout loads the loader once:
  `<f:asset.script identifier="webcon-templates-boot" type="module" src="EXT:webcon_templates/Resources/Public/Js/boot.js"/>`;
  themes with the `theme` (dark mode) module also load, in `<head>`,
  `<f:asset.script identifier="webcon-templates-theme-boot" priority="1" src="EXT:webcon_templates/Resources/Public/Js/theme-boot.js" data-tpl-theme-key="tpl-theme-<slug>"/>`
  (the key must be per site: all template sites share one origin).
- The module list is the site setting `webconTemplates.jsModules: 'menu reveal'` in the theme
  set (the base set writes it into `<body data-tpl-modules>`). Tokens: `name` →
  `Js/modules/name.js`; `Theme/name` → `Themes/<Theme>/Js/name.js`; anything else is ignored.
- Theme-only behaviour: `Resources/Public/Themes/<Theme>/Js/<name>.js`, exporting idempotent
  `init(root = document)` (WeakSet of bound nodes), `hidden` controls revealed by JS,
  reduced-motion aware, `localStorage` in try/catch, ASCII, header comment, ≤ 1 KB gzip.
  Shared modules are integrator-owned.
- Odera's theme modules, as examples: `Odera/header` (fixed bar hides on the way down, the
  `top` class while over the hero), `Odera/dots` (square dots beside the shared `slider`'s
  arrows) and `Odera/motion`, the gate that loads the motion parts on demand: `reveal` and
  `Odera/fill` (the approach sentence inks word by word) when motion is allowed, `Odera/pin`
  (+ `pin-hero`, `pin-track`, `pin-cards`) from 1024 px. Site bundle 5.6 KB gzip; motion parts
  4.4 KB, loaded only on a desktop with motion.
- **Rebuild upstream's scroll choreography, don't drop it.** It was the largest fidelity gap of
  the pilot (the first six desktop viewports looked different). Read upstream's inline script
  (`~/.cache/webcon-templates/<slug>/src/…`, `snapshot/scripts.json` names it) and port its maths:
  set the same classes (`html.pin`) and CSS variables (`--seam`, `--r`, `--s`) upstream's own
  pinned CSS reads — that CSS is already in `upstream.generated.css`, inert until the class is
  set. Gate it exactly like upstream (`(min-width: 1024px) and (prefers-reduced-motion:
  no-preference)`), never in the Visual Editor, and remove the class and the inline variables when
  the query stops matching. Render the markup the pinned mode needs (Odera: `.tx-count`,
  `.tx-index` buttons, `.tx-cta` inside the sticky stage, `data-tpl-fill` on the sentence); upstream
  CSS keeps it hidden in the static state. Load it through a gate module with `import()` (motion
  parts budget 5 KB, each file ≤ 1 KB — split scenes into files). Then compare with the original
  step by step (step 12).
- Every theme module gets a node test (`Tests/JavaScript/<slug>.test.mjs`, the `dom-shim`): init
  twice binds once, the behaviour, the reset. The shim has no combinator selectors on purpose:
  write `el.querySelector('.tx-index')?.querySelectorAll('button')`, not `'.tx-index button'`.
- A modal `<dialog>` menu sits in the top layer above the fixed header, so the header's own
  button cannot close it: repeat the bar inside the dialog with a `data-tpl-menu-close` button
  (Odera's `Organism/SiteMenu`), and undo the UA dialog box (`max-width/height: none; margin: 0;
  border: 0`) in `overrides.css`.
- Budgets (enforced by `npm run test:js`, which reads the theme set's `jsModules`): ≤ 1 KB gzip
  per file (shared and theme modules), ≤ 6 KB per site for what every visitor loads, ≤ 5 KB for
  motion parts loaded on demand. Use the glob form (`node --test 'Tests/JavaScript/*.test.mjs'`);
  a directory argument does not work on Node 26. Measured bundles: Architecture.md §10.
- The dom-shim also lacks `className` assignment (use `classList`) and input `min`/`max`/
  `maxLength` properties (use `getAttribute`); hook modules to `data-` attributes.
- A native `<details>` phone menu opens without JS; a tiny module only closes it on link click,
  Escape (focus back to the summary) and outside click (Ombra). A burger with no dialog gets a
  JS-off twin: a link with the same look to `#footer`, hidden under `.tpl-js`, and a footer that
  links every page (Parley).
- Test modules without the lab: static mocks from the snapshot HTML, served with `python3 -m
  http.server` from the extension root with `<script type=module src=/Resources/Public/Js/boot.js>`.
- Combobox lists: put `role=option`, `id` and `aria-selected` on the link and `role=none` on the
  `li` (axe: nested-interactive); a scrolling list body needs `tabindex=0`.
- Hidden panels that upstream CSS shows anyway (`.mock { display: block }` beats `[hidden]`) stay
  focusable: add `[hidden] { display: none }` (Parley tabs). Under reduced motion, upstream's
  `animation-duration: .01ms` keeps `infinite` loops jumping: set `animation: none` on them.
- Keep JS files ASCII (`LC_ALL=C grep '[^ -~]'`); tool-written escapes such as `̀` can land as
  literal characters.

## 7. Forms

Pattern and example: `Resources/Private/Forms/_shared/README.md`.

- Definitions: `Resources/Private/Forms/<Theme>/<name>.form.yaml` is the **seed source**; the
  seeder writes it as a `form_definition` record (TYPO3 14.2 database storage) into the template's
  Form data folder (`ReservedBlocks::formDataUid()`), where editors change it in the Forms module
  (Architecture.md §3, forms storage). Identifier theme-prefixed (`oderaBooking`),
  `prototypeName: standard`, honeypot on, no uploads, and the three finishers in this order:
  `StoreSubmission` (`storagePid:` the Form data folder, the seeder checks it), `EmailToReceiver`
  (`forms@example.com` / `no-reply@example.com` placeholders only, `replyToRecipients: {'{email}':
  '{name}'}`, a subject in the template's words; without a `webconTemplates.forms.receiverAddress`
  setting the finisher is skipped and nothing is mailed, the site settings `webconTemplates.forms.*`
  set a real inbox), `Confirmation` (honest: fictional business, stored for 3 months, nobody answers).
  End with a `StaticText` privacy note (`privacy-note`): what is stored, "for 3 months, then
  deleted", `<a href="t3://page?uid=101">Privacy policy</a>`; the theme `StaticText` partial must
  render inline HTML (`-> f:sanitize.html() -> f:transform.html() -> f:format.stripTags(allowedTags:
  '<a><strong><em><b><i><br>')`) and the theme CSS must show the link as a link. Nothing to register:
  `Configuration/Form/Template<Theme>/config.yaml` lists no folder.
- The Form element in the site JSON points at `{{form:<name>}}`; `webcon-templates:site:seed
  --template=<slug>` creates the record (`form:<name>` in the report), then the element. A record
  someone saved in the Forms module is skipped and reported (`--force` overwrites it).
- Markup: theme set `settings.yaml` → `form.templates.{templateRootPath,partialRootPath,layoutRootPath}`
  and `form.translation.translationFile` (only for folders that exist). No per-theme prototypes.
- In a skin, **never `<formvh:render>`** (no Extbase request in a Content Blocks skin →
  #1791965474, and a cached element would answer POSTs from the page cache). Pass the site's Form
  element (the row's `records` relation, `recordType == 'form_formframework'`) to
  `<f:cObject typoscriptObjectPath="lib.webconTemplatesForm" data="{form}" table="tt_content" />`
  (EXTBASEPLUGIN; the element's flexform names the `form_definition` record; verified: cached first
  step, POST → confirmation, honeypot rejected, tampered `__state` → 400), wrapped in a theme
  molecule (Ocra `Molecule/FormCard`, Odera `Organism/Booking`). Never touch the Record API's
  `pi_flexform` of a form element in the frontend (#1725892139). An editor's own "Form" element (`form_formframework`) gets
  the same markup through the core CE skin `CoreContent/Templates/Generic.fluid.html`.
- Topic preselection: wrap in `<div data-tpl-topic="topic">` and add `topic` to `jsModules`; links
  carry `#topic=<value>` (fragment, never `?topic=`, see step 4); the radio option keys are the
  topic values (Odera keeps upstream's `data-pick` strings, spaces included: `'Hygiene visit':
  'Hygiene visit'` → `#topic=Hygiene%20visit`). On a page that has the form, the module keeps such a
  link in place (upstream's in-page booking).
- **Form guard:** nothing to do. `Classes/Form/EventListener/TemplateFormGuard.php` offers each
  site's Form element exactly its own folder's records (other sites: everything except template
  records). Never add `settings\.persistenceIdentifier.keepItems`/`removeItems` to a theme set: the
  values are record uids, and file paths in `keepItems` would hide the records
  (`check-consistency.php` fails on it).
- Check after seeding: one submission per form lands in the folder (List module, read-only), the
  honeypot stops spam, and Mailpit (`ddev launch -m`) shows **no** mail while the site sets no
  receiver (the forms log says "EmailToReceiver skipped"). To see the mail, put a temporary
  `config/sites/template-<slug>/settings.yaml` with `webconTemplates.forms.receiverAddress`, flush the
  system caches (site settings are cached under a key `settings.yaml` does not change), submit, then
  remove the file and flush again. Then remove your test
  record the way an editor would (delete it in the List module, or a DataHandler `delete` command)
  and run `ddev typo3 webcon-templates:forms:cleanup --pids=<folder>`: deleted rows go at once, a
  fresh row that is not deleted waits for the period (the shortest is 1 day).
- A form card on a toned surface must work in **every tone the CType offers**: Ocra's contact row
  offered "Orange" while the floating-label form was white on orange (2.8:1). Either style the form
  for each tone (Ocra: `.card.orange .fgk { --fgk-muted: var(--ink); --fgk-accent: var(--ink); … }`)
  or remove the tone for that CType in the theme TSconfig.
- Point the booking section's record browser at the data folder:
  `TCEFORM.tt_content.records.types.webcon_templates_contact.config.elementBrowserEntryPoints._default
  = <root+2>`.
- Upstream class names come from the definition, not from partials: `properties.containerClassAttribute:
  'fld full'`, `labelClassAttribute: lbl`. Copy only the partials whose DOM differs (Odera:
  `Field/Field`, `RadioButton`, `StaticText`, `Honeypot`, `Form/Navigation` and `Templates/Form`).
  Extbase wraps the hidden state fields in a `<div>`: in a grid form hide it
  (`.form > div:has(> input[type="hidden"]) { display: none; }`).
- The thank-you markup is a finisher template, not a form template: set
  `finishers[Confirmation].options.templateRootPaths.20: 'EXT:…/Themes/<Theme>/Form/Templates/Finishers/Confirmation/'`
  in the definition. `{name}`-style element identifiers in `message` are filled in.
- `Configuration/Form/Template<Theme>/config.yaml` is an EXT:form configuration set, **not a site
  set** — never list `webconsulting/webcon-templates-forms-<slug>` in the theme set's dependencies.
- A theme without forms leaves `form_formframework` out of `CType.keepItems` (Halftone):
  other extensions' definitions, with real recipients, would be offered otherwise.
- Several forms on one page (Ocra, seven): each form row takes its upstream anchor from the
  first word of the Form element's name ("Order form" → `#order`, `Atom/FormAnchor`), and the
  header button uses the same rule. EXT:form accepts custom `renderingOptions` and element
  `properties` (`ocraVariant`, `ocraStepper`): one theme partial set switches markup per
  definition, no prototypes. Multi-step progress renders on the server from
  `form.currentPage.index`.
- Confirmation messages may carry `headline|line|link text` (the theme template splits and
  escapes). Print the message escaped: neither `f:format.stripTags` nor `f:sanitize.html` escapes
  visitor markup, so a visitor's `{name}` would reach the page raw (five templates had it). Print
  the value with normal escaping (`{message}`), never through `f:format.raw`.
- A button that books something ("Book a free class", "Reserve", "Try … free") opens a real form
  whose definition has the choice as a field, not a contact page; the link carries the choice
  as a fragment option key (`#class=vinyasa-flow`, `#occasion=gift`) and `topic` preselects it.
- A form that comes back after a POST scrolls to `#<formIdentifier>`: give it
  `scroll-margin-top` under a fixed header; a thank-you note that is the fragment target and has
  `tabindex="-1"` needs `outline: none`; a form panel in a grid row needs `align-self: start` or
  a short thank-you leaves an empty frame.
- A placeholder is not a label: keep the label visible (Atelier Kō's newsletter showed only
  "email@example.com"), and give inputs a visible boundary of 3:1 and a visible focus.

## 8. Images, `assets.yaml`, credits

- Every shipped file has a row in `Build/Templates/<slug>/assets.yaml` (`sha256`, `kind`,
  `role`, `decision`, `alt`, credit `description`, licence fields; `defaults:` for the template's
  author/licence). Licences outside the allowlist, a missing author, a sha256 mismatch, a `drop`
  on a used file or a denylisted hash fail the import.
- Follow the binding image rules of §2 (Ombra: replace hero + menu photo, drop Michelin art;
  Parley: fictional wordmarks, regenerated covers, static Lottie frames; Halftone: visible
  Wikimedia credits, no Astro favicon; Quiet Pages: replace hero-mist + three Pexels portraits,
  add the Dane Deaner credit; Yoga Fitness: replace the five identifiable faces).
- Replacements (`decision: replace|regenerate`, `replacement: images/<file>` below
  `Build/Templates/<slug>/`): one art-direction preamble per template in `image-prompts.json`, then
  `ddev typo3 sitepackage:llm:generate-image '<prompt>' --size=1536x1024 --configuration=image-generation --model=<model> --output=var/generated-images/<name>.png`.
  `var/` is not synced: copy the file out with `ddev exec cat var/generated-images/<name>.png > Build/Templates/<slug>/images/<name>.png`.
  The command never overwrites; use a new name per attempt. Row: `aiGenerated: true`,
  `generator: <model>`, `licence: generated`.
- Add the sha256 of every file that must never ship again (real faces, stock matches, brand
  logos) to `Build/Data/banned.json` (append; each rule needs a self-test example). Not to the
  assets.yaml `denylist`: that is checked against the snapshot file before the decision, so it
  would block the row's own replacement.
- **Generated additions** (pictures for inner pages that replace nothing): put the WebP in
  `Build/Templates/<slug>/derived/`, add a row `source: derived/<name>.webp` (`kind: content`,
  `licence: generated`, `aiGenerated: true`, `generator`, `alt`), reference the fixture by path
  in the mapping. One art-direction preamble per template ("still life … no people, no hands, no
  text, no numbers"), a separate one for portraits of fictional people; `--size=1024x1536` for
  portraits and 4:5 tiles (a landscape crop cuts heads), 1536x1024 for full-bleed bands; ~30 s per
  image, three parallel streams are fine. Look at every image before it ships (text, hands, real
  logos), and never reuse one picture on two pages.
- Replacing a generated image leaves the old fixture (`<slug>-<role>-<oldsha8>.webp`) and its
  `import.lock.json` line behind, because the import never deletes what it wrote: delete both
  by hand, then check that every fixture is referenced by the site JSON and every lock entry
  exists. The lab's FAL copy of the old file stays in `fileadmin/webcon-templates/<slug>/`
  without a live reference.
- Give all generated rows of a template the same `generator` and `modifications` strings,
  worded true for the whole group: the credits generator states only the largest group of
  identical credits once.
- Fonts: two npm packages that both ship `LICENSE` need `target: …/Fonts/OFL-<Family>.txt` on
  their licence rows; fonts without a licence text in the snapshot (Astro font API) get rows
  with `target: …/Fonts/<family>/<file>.woff2` and a hand-placed `<family>/OFL.txt`. Identical
  font files shipped twice (Ocra's Inter weights) are deduped with a hand-written
  `derived/fonts.css` in `css.fontFaces`.
- Look into kept images for text: a Lottie end frame still showed a real-domain e-mail (Parley).
- Credits: a page with `generate: imageCredits` lists every content image from `assets.yaml`;
  link it in the footer.
- Notices: `ddev exec php packages/webcon_templates/Build/Scripts/build-notices.php` rewrites
  `THIRD_PARTY_NOTICES.md` (deterministic; `--check` must pass with 0 licence gaps). In parallel
  template work only run `--check` for gaps and let the orchestrator regenerate after merging.

## 9. Theme set, backend layouts, TSconfig

`Configuration/Sets/TemplateOdera/config.yaml`:

```yaml
name: webconsulting/webcon-templates-odera
label: 'Template: Odera'
dependencies:
  - webconsulting/webcon-templates
  # Layer 2 of the CType restriction (optional, recommended): the Content Blocks virtual sets of
  # the archetypes the site uses plus item and fact. Listing any CB set hides every other Content
  # Block (Desiderio, Astryx …) from this site's wizard.
  - webcon-templates/hero
  - webcon-templates/statement
  # … one per archetype used …
  - webcon-templates/item
  - webcon-templates/fact
```

`settings.yaml` (nested or dotted keys both work):

```yaml
webconTemplates:
  theme:
    name: Odera            # folder under Resources/Private/Themes/ — derives every skin path
    slug: odera            # <body data-tpl-template="odera">
  jsModules: 'menu reveal'
  brand:
    name: Odera
    email: hello@example.com
    phone: '+1 555-0142'
    address: "…"           # fictional (contract §2)
  navigation:
    footerPages: ''        # uid list; empty = no footerMenu (an empty special=list would list the current page)
form:
  templates:
    templateRootPath: 'EXT:webcon_templates/Resources/Private/Themes/Odera/Form/Templates/'
    partialRootPath: 'EXT:webcon_templates/Resources/Private/Themes/Odera/Form/Partials/'
  translation:
    translationFile: 'EXT:webcon_templates/Resources/Private/Language/Themes/odera.xlf'
```

`page.tsconfig` — re-add, narrow, relabel (verified mechanics, Architecture.md §5):

```
@import 'EXT:webcon_templates/Configuration/BackendLayouts/Odera/*.tsconfig'

TCEFORM.tt_content {
  # 1. undo the global leak guard for exactly the archetypes this site skins
  CType.removeItems := removeFromList(webcon_templates_hero, webcon_templates_statement, webcon_templates_itemlist, webcon_templates_banner, webcon_templates_cards, webcon_templates_team, webcon_templates_testimonials, webcon_templates_faq, webcon_templates_contact)
  # 2. and offer nothing else (+ the six core types)
  CType.keepItems = webcon_templates_hero, webcon_templates_statement, webcon_templates_itemlist, webcon_templates_banner, webcon_templates_cards, webcon_templates_team, webcon_templates_testimonials, webcon_templates_faq, webcon_templates_contact, text, textmedia, image, header, form_formframework, shortcut
  CType.altLabels.webcon_templates_itemlist = LLL:EXT:webcon_templates/Resources/Private/Language/Themes/odera.xlf:ctype.itemlist

  # 3. variants: the base set keeps only 0 ("Standard"); add exactly the ints the skins handle
  layout.types.webcon_templates_hero.addItems.10 = LLL:EXT:webcon_templates/Resources/Private/Language/labels.xlf:variant.hero.10
  layout.types.webcon_templates_itemlist.addItems.11 = LLL:EXT:webcon_templates/Resources/Private/Language/Themes/odera.xlf:variant.itemlist.11
  # … every (archetype, int) the site JSON uses …

  # 4. tones: base set offers default / tone-muted / tone-inverse / tone-accent
  frame_class.types.webcon_templates_cards.altLabels.tone-inverse = LLL:…:tone.night
  frame_class.types.webcon_templates_faq.removeItems = tone-accent
}
mod.wizards.newContentElement.wizardItems.webcon_templates {
  header = LLL:EXT:webcon_templates/Resources/Private/Language/Themes/odera.xlf:wizard.group
  elements.webcon_templates_itemlist.title = LLL:EXT:webcon_templates/Resources/Private/Language/Themes/odera.xlf:ctype.itemlist
}
```

- `keepItems` runs **before** `addItems`, so it only filters core's items; that is why the base set
  sets `layout … keepItems = 0` and theme sets only `addItems`. Every layout int the site JSON
  uses must be added, or the editor's select shows an invalid value (`check-consistency.php`
  fails on that, on a used CType that is not re-added or not kept, and on unknown ints).
- Reuse the neutral, translated labels (`labels.xlf:variant.<x>.<int>`, `tone.*`) unless the
  template's own words matter; template words come from the theme XLIFF (step 2.6, English only).
- The base set gives the six core types (text, textmedia, image, header, shortcut,
  form_formframework) only "Standard" and the four tones; rename the tones for them too
  (`frame_class.types.text.altLabels.tone-inverse = …`, Odera's page.tsconfig).
- After changing page TSconfig, FormEngine shows it only after `ddev typo3 cache:flush -g pages`.
- Offer a tone only where the skin draws it: simulate every tone on every section (DOM class
  swap + axe colour contrast) and `removeItems` each tone that leaves text unreadable (Fernlow
  keeps only the default on services, posts and the safety note; Yoga Fitness drops inverse and
  accent everywhere).
- Backend layouts: `Configuration/BackendLayouts/Odera/Home.tsconfig` etc., imported only by the
  theme set, ids `Webcon<Theme><Name>`, column `main` = colPos 0 (+ `rail` colPos 1 if needed):

```
mod.web_layout.BackendLayouts.WebconOderaHome {
  title = LLL:EXT:webcon_templates/Resources/Private/Language/Themes/odera.xlf:backendLayout.home
  config.backend_layout {
    colCount = 1
    rowCount = 1
    rows.1.columns.1 {
      name = LLL:EXT:webcon_templates/Resources/Private/Language/Themes/odera.xlf:backendLayout.main
      colPos = 0
      identifier = main
    }
  }
}
```

- `setup.typoscript` (optional): favicon and genuinely theme-specific TypoScript — paths, robots,
  body tag, menus and core CE rendering come from the base set. Odera repeats its paths for
  readability, inlines upstream's data-URI favicon (`page.headerData.7000`, no file, no asset row)
  and sets `page.10.dataProcessing.20.includeNotInMenu = 1` so the footer lists the nav-hidden
  "Image credits" page.
- Layer 2 of the CType restriction works: Odera's set lists its nine `webcon-templates/<x>` sets
  plus `item` and `fact`; the wizard then shows exactly the nine archetypes (Odera's names) + the
  six core types, the CType select the same 15, and camino still none.
- Shell trap when generating TSconfig in zsh: `$L:ctype` inside a heredoc applies the zsh `:c`
  modifier and eats the colon — write the full `LLL:` path or generate the file from a script.

## 10. Lab site config

`config/sites/template-odera/config.yaml` in the **lab** repository:

```yaml
base: 'https://webconsulting-typo3-lab.ddev.site/templates/odera/'
baseVariants:
  -
    base: 'https://typo3-lab.webconsulting.at/templates/odera/'
    condition: 'applicationContext == "Production"'
rootPageId: 7000
websiteTitle: 'Odera'
dependencies:
  - webconsulting/webcon-templates-odera
errorHandling:
  -
    errorCode: 404
    errorHandler: Page
    errorContentSource: 't3://page?uid=7001'
languages:
  -
    languageId: 0
    title: English
    navigationTitle: English
    locale: en_US.UTF-8        # or en_GB.UTF-8, as the copy is written
    hreflang: en-US
    base: /
    flag: us
```

- No Solr keys (template sites are `noindex, follow` and not searched).
- Then `ddev mutagen sync` and one full `ddev typo3 cache:flush`.
- `check-consistency.php` fails when any other site config (e.g. an `autogenerated-*`) claims the
  root, when the dependency is missing or when 404 does not point at root+1.

## 11. Seed

```bash
ddev typo3 webcon-templates:site:seed --template=odera --dry-run -v   # plan (validates schema, placeholders, TCA)
ddev typo3 webcon-templates:site:seed --template=odera                # adopts 7000/7001/7002, writes the rest
ddev typo3 webcon-templates:site:seed --template=odera                # must print "0 change(s)"
```

- DataHandler only, live workspace, `_cli_` admin; files are FAL-imported into
  `fileadmin/webcon-templates/<slug>/` (reused by sha1). The seeder flushes the site's page cache.
- Records an editor changed are skipped and reported (`--force` overwrites); keys removed from
  the JSON are soft-deleted; a field or file field removed from an entry is reset to its default /
  loses its references on the next run (since the review round — a record seeded before may still
  hold such a stale value: look at the page after removing a field). `--remove` turns the three reserved pages back into placeholders;
  `--remove --purge --force` deletes the rest for good.
- Odera (2026-10-24): 3 adopted, 2 moved, 5 pages, 26 tt_content, 57 items, 94 facts, 12 files
  imported (21 reused), 33 file references; the second run reports `0 change(s)`. The review round
  (inner pages, link pages, credits thumbnails) changed 80 records in one run; now 10 pages, 26
  tt_content, 46 items, 103 facts.
- Production (later, by the orchestrator only): the seeder refuses unless `--allow-production`;
  confirm `MAX(pages.uid) < 7000` there before the first reservation.
- Replacing a link page (doktype 3) with a real page on the same slug needs two runs: pages are
  written before deletes, so the first run gives the new page `<slug>-1` while the link page
  still holds the slug, and the second run writes the slug. Check the URL after the second run.
- Queue the idempotence run right after your own run (the lock is roughly FIFO). A run that
  waits for the lock holds nothing: kill it to change the JSON, never the holder. After a run
  was killed mid-write the next one reports records as "changed by an editor": compare them
  with the JSON and reseed that template with `--force` (Architecture.md §7). With Solr down,
  every delete waits ~3 s; if the queue is long, a `SeedOptions(dryRun: true)` run through the
  seeder service proves idempotence without the lock.

## 11a. Element library (Visual Editor "+" panel)

Every template offers its archetypes in the Visual Editor's "+" panel with a demo record each,
previewed in the template's own look (Architecture.md §7, element library). All ten are written (98
records); Odera is the worked example and `Build/Data/library-brief.md` the checklist for a new one.

1. **Theme set** (already done for all ten): `settings.yaml` `elementLibrary.storagePid` = the
   library folder, `hosts: webcon_templates`, `onlySeeded: true`, `labels:
   'EXT:webcon_templates/Resources/Private/Language/Library/<snake>.xlf'`.
2. **Records** in `mapping.yaml` under the top-level key `library:` (after `pages:`): one entry per
   archetype the theme set keeps (`CType.keepItems`), in the order the panel should list them,
   written like literal page content (`key` = archetype name, `ctype`, `layout` = one variant the
   set adds, `header_layout`, `frame_class`, `fields`, `files`, `collections`; a `section` with `as:`
   overrides works too). Content is **specific and new**: a real example in the template's voice
   that no page shows (Odera: a "Gentle whitening in one visit" page band, two care visits, an aligner
   journey, a third dentist, whitening reviews, three whitening questions, Thursday evening bookings,
   whitening fees, read-next cards). Pick the variant an editor needs on a *new* page (Odera's hero
   is the page band 14, not the home split 10). Links use `{{page:<key>}}`, a form section points at
   the data folder's form with `{{record:data/<key>}}`, posts at pages with `{{pageuid:<key>}}`.
   Collections are not touched by the text rules: write curly quotes yourself.
3. **Images**: the template's own fixtures, plus generated ones only where no fixture fits (a
   person who is not on the team pages, a photo no page shows). Same recipe as step 8: preamble from
   `image-prompts.json`, `ddev typo3 sitepackage:llm:generate-image --size=1536x1024 -o
   packages/webcon_templates/Build/.cache/<slug>/<name>.png "<prompt>"` (1024x1536 for portraits),
   look at it, `cwebp -q 82 -metadata none` into `Build/Templates/<slug>/derived/library-<name>.webp`,
   an assets.yaml row (`role: library-<name>`, `licence: generated`, `aiGenerated: true`, the
   template's generator/modifications strings), a prompt entry in `image-prompts.json`, and the
   fixture path `odera-library-<name>-<sha8>.webp` in the mapping. Generated rows are credited on the
   site's credits page automatically: check how the credits statement changes (Odera: 12 + 14 images,
   so the generated group became the stated one).
4. **Labels**: `Resources/Private/Language/Library/<snake>.xlf` + `de.<snake>.xlf` (XLIFF 2.0, file id
   `webcon_templates_library_<snake>`), five units per library CType: `<cType>.title` (the theme's
   CType name, as in `Themes/<snake>.xlf` `ctype.*`), `.description` ("Renders … Use it for: …" in the
   template's words, what the skin really draws), `.short` (one or two sentences with `**bold**`),
   `.keywords` (exactly 10 ranked `||` 20 synonyms, ` | ` between terms, no duplicates) and `.group`
   (the template's own section names; a few groups, not one per element). German targets, `state="final"`.
5. **Preview assets**: the preview page (typeNum 1777200001) renders one record with the theme's
   `theme.css`, `boot.js`, `theme-boot.js` (when `jsModules` has a `theme` module), the body tag
   and `page.headerData`, and nothing of the page layout. If the layout loads or renders more that
   sections need, copy `Resources/Private/Fallback/Preview/Partials/PreviewAssets.fluid.html` to
   `Resources/Private/Themes/<Theme>/Templates/Partials/PreviewAssets.fluid.html` and extend it.
   Fernlow, Ocra and Yoga Fitness add the inline SVG sprite their layouts print once per page
   (without it the previews show empty drawings and no icons). A section that relies on a page
   wrapper class gets the wrapper's rules on `main.tpl-element-preview` in the theme CSS (Parley:
   upstream's `.page > main.container` column; Quiet Pages: the first section's top margin).
6. **Import and seed**: `ddev typo3 webcon-templates:import <slug> --filter=assets,text` (assets only
   when you added images), then the seed twice (step 11): the first run adopts the library folder and
   writes the records, the second reports `0 change(s)`. After any edit of
   `Language/Library/<snake>.xlf` (or its `de.` twin) run `ddev typo3 webcon-templates:library:refresh`,
   or the panel keeps the old texts (trap index, "Element library").
7. **Verify**: `check-consistency.php` (one record per CType, every CType kept and labelled, keyword
   counts); each preview URL answers 200 in the template's look (`ddev typo3 desiderio:library:urls
   --site=template-<slug> --json` prints them, signed by Desiderio's `PreviewUrlBuilder`); a 1280 px
   Playwright capture of every preview, looked at (`node Build/Scripts/shoot-library.mjs
   Build/.cache/<slug>/library-urls.json Build/.cache/<slug>/library`); `ddev typo3 desiderio:library:warm --site=template-<slug>`
   (behind basic auth, e.g. production: `typo3 webcon-templates:library:warm-internal --site=template-<slug>`); in
   the Visual Editor's "+" panel (backend session from `Build/Scripts/backend-login.mjs`) the
   template's names, groups and previews, and a search for one of the template's keywords (Desiderio
   ≥ 4.25.0 reads `onlySeeded` and `labels`). Never drop a demo record into a page during the check.

## 12. Verify gates

Contract §12, in this order; a template is done when all pass.

```bash
B=https://webconsulting-typo3-lab.ddev.site/templates/odera
for p in / /treatments /your-visit /team /book /image-credits; do curl -sk -o /dev/null -w "%{http_code} $p\n" $B$p; done   # all 200
curl -s -o /dev/null -w '%{http_code}\n' $B/does-not-exist                    # 404, with the 404 page's content
for p in / /treatments /your-visit /team /book /image-credits /does-not-exist; do curl -sk $B$p | grep -o '<h1' | wc -l; done   # exactly 1 each
curl -sk $B/ | grep -o '<title>[^<]*'                                         # not "Odera: Odera"
curl -sk -o /dev/null -w '%{http_code}\n' "$B/book?topic=Implants"            # 404 is expected: links use #topic=
curl -s $B/ | grep -c 'noindex, follow'                                      # robots
ddev exec "grep -n \"$(date '+%d %b %Y')\" var/log/typo3_*.log | tail"      # no new PHP/Fluid warnings
ddev typo3 webcon-templates:site:seed --template=odera                       # 0 change(s)
ddev typo3 desiderio:library:warm --site=template-odera                      # every library preview 200 (step 11a)

ddev exec php packages/webcon_templates/Build/Scripts/check-consistency.php   # 0 errors (warnings explained)
ddev exec php packages/webcon_templates/Build/Scripts/build-notices.php --check
ddev exec php packages/webcon_templates/Build/Scripts/check-banned.php        # also --path=Resources/Private/Themes/Odera
ddev exec vendor/bin/phpunit -c packages/webcon_templates/Build/phpunit/UnitTests.xml
ddev exec vendor/bin/phpstan analyse -c packages/webcon_templates/phpstan.neon --memory-limit=2G
ddev typo3 fluid:analyze --json        # this extension: 0 errors, 0 deprecations
(cd packages/webcon_templates && npm run test:js && npm run check:css)
```

Browser checks (throwaway script under `Build/.cache/`, Playwright and axe from
`packages/desiderio/node_modules`, because the in-app browser pane does not load ddev assets):

- Side by side with the original at 1440, 820 and 390 px: the upstream demo (`upstream.json`
  `demoUrl`); keep your captures in `Build/.cache/<slug>/orig/` (session scratchpads vanish).
- **Motion on, step by step** (the review compared this, not only full pages): `node steps.mjs
  <dir> <tag> <url> 1440 900 900 motion` for the original and for TYPO3, then `python3 pairs.py
  <dir>/orig <dir>/typo3 <out> 3` (Odera's in `Build/.cache/review-critic/`): every scroll position
  of the pinned scenes must match. Also check 820 px (tablet) and the reduced-motion static state.
- Every inner page from top to bottom (`shoot-full.mjs` + a contact sheet, `Build/.cache/fix/sheet.py`):
  does it add something home does not have, does it end with a next step, is there an empty band
  between two same-tone sections, are CTA labels the same for the same target?
  Emulated device scale factors snap in CSS px; for pixel comparisons use
  `--force-device-scale-factor=2` or WebKit.
- Design preferences: no empty areas or orphans, muted captions, quiet repeated buttons.
- `javaScriptEnabled: false`: all text visible, no dead controls. `reducedMotion: 'reduce'`: no
  motion. Keyboard: menu dialog (Escape, focus return), tabs (arrows), lightbox.
- axe does not test focus visibility, error states, captions over photos or the tones an editor
  may pick: Tab through every page at 1440 and 390, submit each form invalid once, sample the
  pixels behind captions on photos, and simulate every tone the backend offers on every section
  (Fernlow's and Quell's tones left small text unreadable). A JS-off visibility probe must wait
  for CSS-only entrances (~1.6 s) and ignore `<option>` elements; with motion on, give axe a 2.5 s
  settle, or mid-reveal colours look like findings.
- axe (`@axe-core/playwright`, WCAG 2.2 AA tags): 0 serious/critical; text contrast AA. axe
  ignores `clip-path`, so text over a clipped photo (Odera's split hero) is reported against the
  photo: paint the background the reader actually sees (Odera: the transparent header's left half
  and the hero address get the ivory they sit on). A horizontally scrolling row (team strip on
  phones) needs `tabindex="0"` + `role="region"` + a label.
- Odera's throwaway review tools (copy them to your `Build/.cache/`): `shoot-full.mjs <dir> <tag>
  <url> [--width= --height= --nojs --motion]` (full page in 4000 px tiles), `montage.py` (phone
  tiles side by side), `fix/behave.mjs` (JS off text check + topic links without cHash, reveal,
  header, slider + dots, in-page `#topic=` link, `/book#topic=`, `html.pin`, header CTA target and
  `aria-current`, nav entries, menu Escape/close/focus, form error + confirmation), `axe.mjs`
  (reduced motion) and `fix/axe-motion.mjs`. Scroll-linked states are reading states: a visitor
  can stop anywhere, so check them mid-scroll too, in every tone. Odera's word fill once greyed
  the words to come at 1.5:1 (upstream's grey); they now fill from the muted grey, AA in every
  state (Architecture.md §10, contrast round). Text that only leaves the screen (Odera's hero
  address fading as the photo opens) may dim, but never over a picture. Full-page captures show lazy images below the fold as empty
  boxes unless the script sets `loading = 'eager'` on every lazy image and awaits each
  `img.decode()` before the screenshot (`Build/.cache/final/shoot2.mjs`); the empty boxes are the
  capture, not the page.
- Never click `mailto:`/`tel:` links in a test (Chromium hands them to the OS mail app); check
  them statically.
- Backend: the CType select and the wizard of the site show only the kept elements with the
  template's names; the variant select shows the site's variants; core types show "Standard" and
  the template's tone names; the Form element offers only the template's definitions; camino, the
  blogs and desiderio show no `webcon_templates_*` element and no template form
  (`Build/.cache/final/cross-site.php` checks all sites at once; count wizard elements, not the
  empty group headers).
- The integrator's whole-extension round (all sites, notices, footprint, contact sheets):
  Architecture.md §12.

## 13. Changing shared things (integrator)

- **Field on an archetype:** only an identifier from `Build/Data/field-library.json` with the
  same type. Edit `archetypes.json` (field order), the block's `config.yaml`, `labels.xlf` +
  `de.labels.xlf`, the neutral `frontend.fluid.html` and `backend-preview.fluid.html`; one full
  flush; `check-consistency.php`. New tt_content columns are not allowed (the table is at 942 of
  ~1017 columns; `extension:setup` silently applies nothing there — `Build/Scripts/apply-schema.php`
  exists only for the two collection pointers).
- **Variant:** append to the archetype's `variants` with the next free int (never renumber or
  reuse), add `variant.<x>.<int>` to `labels.xlf` + `de.labels.xlf`.
- **Item form field:** add to `items.fields` and the block's `overrideType` (repeat `type` +
  `useExistingField: true`).
- **Shared JS module:** contract in JavaScript.md; tests in `Tests/JavaScript/`; budgets.

## 14. Trap index

Seeder / DataHandler
- NEW ids must not contain `_` (DataHandler reads `<table>_<uid>` out of them; inline children
  and file references silently stay unattached) — `NEW` + hex.
- `_cli_` starts in workspace -99: the seeder calls `setTemporaryWorkspace(0)`.
- Hard deletes (`deleteAction`, `cleanup:deletedrecords`) leave stale `sys_refindex` rows: purge =
  soft delete through the cmdmap, then hard delete.
- New root-level pages make core write `config/sites/autogenerated-<uid>-*` unless the
  DataHandler is flagged `isImporting` (the seeder is); delete any such folder that claims a
  reserved root.
- `Connection::select()` silently applies deleted/hidden restrictions; identity and guard lookups
  use a QueryBuilder with `removeAll()`. `t3ver_*`, `deleted`, `tstamp` are not TCA columns.
- Purge/delete queries must filter `t3ver_wsid = 0` or they eat workspace drafts.

TCA / Content Blocks
- 18 shared CTypes only; each costs ~1.2 MB schema cache. One shared unprefixed collection column
  per child table (`webcon_items`, `webcon_facts`) works in CB 2.4.10.
- `keepItems` runs before `addItems` (variants: base `keepItems = 0`, theme `addItems`).
- A Content Blocks virtual set in a site's dependencies hides every other block on that site.
- The global leak guard hides all 18 everywhere; theme sets re-add with `removeFromList`.
- Item fields outside the archetype's item form are stored but invisible to editors.

Fluid / Visual Editor
- PAGEVIEW `{settings}` are TypoScript constants: multi-line settings keep their first line only —
  read `{site.settings.all.…}`.
- `' id="{id}"' -> f:format.raw()` prints `{id}` unescaped: escape inside the string.
- `f:split` line loops ignore `\|` and glue the words of the accessible name together: use
  `tpl:format.lines(wrap:, inner:, classes:)`.
- `?param=` for JS needs a cHash and caches per value: use a `#fragment`.
- Content Blocks: a Relation's `allowed` cannot be overridden per type.
- `{form.pi_flexform}` of a form element throws in the frontend (#1725892139); pass `data="{form}"`.
- `f:format.trim` escapes; string component arguments escape HTML — use slots.
- Undeclared component arguments throw; braces in static text; `f:translate extensionName=`
  reads `locallang.xlf`; inline VH output in attributes is a string.
- Content Blocks skin variable `{data}`, core CE skin variable `{record}`.
- `f:render.text` only for Input/Text fields; RTE fields come out as HTML already.
- Link field = object (`{x.link.url}`); File field = collection even with `maxitems: 1`.
- Marker headlines need the `f:editMode` pattern; `formvh:render` never in a skin.
- Fluid namespace registration: `Configuration/Fluid/Namespaces.php` (the `TYPO3_CONF_VARS`
  array is deprecated, #108524).

Importer / assets
- Hand edits to importer outputs freeze them (`import.lock.json`); change the mapping instead.
- YAML flow mappings: quote values with `?`, `:` or `#` (`{title: 'Can I …?'}`).
- After editing `overrides.css`, `--filter=css` again, or `npm run check:css` reports STALE.
- EXT:form "form sets" (`Configuration/Form/…`) are not site sets: not in a set's dependencies.
- Only images claimed by a `files:` rule become fixtures; re-encoded WebPs lose metadata (C2PA).
- No JS and no `node_modules` path in a snapshot; Formgong zips by sha256; Halftone needs network.
- Denylist: Michelin, real restaurants/chefs/brands, Formgong endpoints and `fk_` keys, Google
  Fonts, trackers, framework runtimes — `check-banned.php` (self-test: `--self-test`).

CSS / JS / browser
- Upstream JS hooks (`html.js`, `.menu-open`, `[data-rv]`) → `css.replace` to the runtime's names.
- Upstream's pinned mode (`html.pin` …) is a feature to rebuild, not to leave inert; static fixes
  are scoped away from it.
- Same-tone sections in a row: seam rule, or an empty band.
- Form definitions are install-wide: global guard + theme re-add for each one.
- A modal dialog menu covers the fixed header: give it its own bar and close button.
- axe and `clip-path`: paint the real background under text that crosses a clipped photo.
- Tailwind `source(none)`: a class exists only if an `@source` sees it.
- Unlayered CSS beats any `@layer` rule.
- JS budgets ≤ 1 KB per file / ≤ 6 KB per site; `node --test` needs the glob form on Node 26.
- The in-app browser pane renders ddev pages unstyled — use Playwright; never click mailto.

Seeder
- A field dropped from the JSON is reset only for records the identity map knew with that field;
  look at the page once after removing fields from an inner page.
- `{{page:}}` in a group field is dropped silently: `{{pageuid:}}`. A page and its children in one
  relation lose records (core runtime cache).
- A killed run leaves stale hashes and extra file references: `--force` that template, then
  compare live references with the counter columns.

Ten-template round (2026-10-24; details in the steps)
- `tpl:format.lines(wrap: 'p')` throws at render time; fluid:analyze misses it.
- Inline `f:if(then: field)` is unescaped; conditions with arithmetic are wrong silently.
- `f:render section` gets only named arguments; layouts cannot render their own sections.
- Empty `f:variable` = null → `f:image` uses the reference's alt.
- `f:format.stripTags` does not escape (confirmation messages).
- Article heads from the breadcrumb need `includeNotInMenu` (the base set has it now).
- Upstream photo-loaded hooks hide images; author `display` beats `hidden`; Tailwind preflight
  `[hidden]` is `!important`; unpositioned tracks leak sr-only text sideways.
- `balance` fails across `<br>`; `pretty` leaves orphans; check 320, 768 and 900 px.
- Accent-coloured focus rings vanish on accent sections; axe tests neither focus nor tones.
- Theme without forms: drop the Form element. Form panel in a grid: `align-self: start`.
- Credits: identical generator strings across generated rows; `imagecols` divides the count.
- assets.yaml `denylist` blocks its own replacement; banned.json is the place.
- Labels filter never prunes; `curlyQuotes` curls code.

Finishing round (2026-10-25; details in the steps)
- Slugs ending in `changelog`, `todo`, `readme`, `license` answer 403 (core `.htaccess`) (step 2.7).
- Renaming a seeded slug adds a `sys_redirect`; a link page replaced by a page on the same slug
  needs two seed runs (steps 2.7, 11).
- A value `0` vanishes behind `f:if`: write a word (step 2.16).
- A shared importer change: dry-run every template and diff before writing (step 3).
- `role="region"` belongs on a wrapper, not on the scrolling `ul` (step 4).
- `f:sanitize.html` and `f:format.stripTags` do not escape visitor input: print it escaped (step 7).
- "Book" buttons open a real form; the choice travels in a `#fragment` (step 7).
- Replaced generated images leave their old fixture and lock entry behind; portraits at
  `--size=1024x1536` (step 8).
- Never offer a tone the skin cannot draw (step 9).
- Set and site-setting changes: delete the `Sets_*`, `SiteSettings_*`, `sites-configuration`
  cache files + flush pages, no full flush (step 0).
- Full-page captures: eager images + `img.decode()` first (step 12).

Element library, forms, Visual Editor (2026-10-25, second round; details in steps 7, 11a, 12)
- **Edited picker labels do not show.** After editing `Resources/Private/Language/Library/<snake>.xlf`
  (or `de.<snake>.xlf`) the "+" panel keeps the old titles, blurbs, keywords and groups. Two caches
  hold them: TYPO3's `l10n` cache keys a parsed XLIFF file by path, language and domain, not by its
  mtime, so the edit is ignored; Desiderio's search index (`desiderio_library`) does key by the
  labels file's mtime, but it is built from the l10n texts, so the first search after the edit
  stores the stale texts under the new key and flushing `l10n` alone leaves that index behind. Fix,
  in this order and nothing else: `ddev mutagen sync`, `ddev typo3 webcon-templates:library:refresh`
  (flushes exactly `l10n`, then `desiderio_library`; `cache:flush -g system` works too, with more
  collateral), then `ddev typo3 desiderio:library:warm --site=template-<slug>`. A page cache flush
  does not help: previews do not print the labels.
- The panel lists only seeded CTypes with the site's own labels from Desiderio 4.25.0 on
  (`onlySeeded`, `labels`); with 4.24.x it lists all 18 archetypes with the shared labels.
- A preview renders one record without the page layout: anything the layout prints once per page
  (an SVG sprite, a wrapper class) belongs in the theme's `PreviewAssets` partial or in CSS on
  `main.tpl-element-preview` (step 11a.5).
- `desiderio:library:seed` without `--hosts` seeds every registered host, ours included: always pass
  `--hosts` on Desiderio sites.
- Form definitions are records: they save from any workspace and are live at once
  (`versioningWS_alwaysAllowLiveEdit`); in the create wizard pick "<root> › Form data" as location to
  offer the new form on that template site (the default, the root level, offers it on every other
  site; move it later with the List module); a folder registered as an extension path shows each
  form twice in the Forms module.
- Forms on toned cards: test every tone the CType offers with every definition (Ocra's white
  floating-label form on the orange card).
- Accents (`*word*`) must be styled in every title band container (Ocra's split band `.pgs-box`
  drew them black italic).
- Punctuation kept with an underlined phrase must stay in the flow: an absolutely placed mark sits
  in the following space ("further:what"). Wrap phrase and mark in a `white-space: nowrap` span:
  a line may break after an inline-block unless the common parent is nowrap.
- Team rows with one or two people leave empty columns: adapt to the count with `:has()` and
  `:nth-child()` / `:nth-last-child()` (Odera, Yoga Fitness, Parley) or a count class (Fernlow,
  Quell `people--n<count>`), never by changing full rows.
- The Visual Editor's floating "+" (fixed, 44 px, 18 px from the right, 14 px from the top of the
  editing frame) covers a header's right-hand control: clear it in the theme's "Visual Editor" CSS
  with `html.tpl-edit:not(.tpl-preview)`. Measure after the header's own transitions (Parley animates
  its padding).
- Naming a new class: grep the theme first (Fernlow `.note`, Quiet Pages `.qp-note`, Odera
  `.thanks` already existed).
- The importer's `deny` list matches case-insensitively inside every field: Parley's `startfrom`
  blocked the credit to the author's studio; deny the domain (`startfrom.co`) instead.
- Superseded fixtures stay in `fileadmin/webcon-templates/<slug>/` with only deleted references;
  purge them through FAL by live references with `webcon-templates:files:purge --template=<slug>
  --dry-run`, then without `--dry-run` (it never touches the overview folder, which the overview
  seeder owns).
- "File …/desiderio/…/library_core.xlf not found" in the log while Desiderio is being reinstalled
  is Desiderio's dist being replaced (transient), not a missing label file of ours.

QA round (every variant in every tone, 2026-10-25; details in §18)
- The live pages show one tone per section; the backend offers four (and "Standard", layout 0).
  Render a copy of a seeded record for every offered layout × frame_class × imageorient (TSconfig
  `addItems`/`removeItems` as FormEngine resolves them) before calling a theme done.
- A section drawn for a dark ground (forms, cards) hard-codes white or light-grey text and lines;
  on a light tone they vanish. A section drawn for a light ground puts its accent in the tone's
  own colour on that tone (ultramarine on ultramarine). Scope each fix to the combination.
- A component with its own ground (a charcoal card on any tone, a photograph) sets its own text
  colour; inheriting the section's ink drew ink on charcoal.
- Focus rings: `outline-color` per ground, also for rings drawn on a card (`:has(:focus-visible)`)
  and for labels on photographs or painted art.
- Full-page captures stretch the viewport: every vh-sized section grows and everything below it
  moves. Capture in the viewport, scrolled, and hide fixed chrome; sticky columns still misalign
  (check those with axe).
- Edit mode: raw marker headlines break mid-word (the contenteditable's `overflow-wrap:
  break-word` is inside a shadow root); size them with `cqi` of the heading, but never make a
  shrink-to-fit heading (flex or grid item) a size container: it collapses to zero width.
- A file reference's focus is `crop` in the site JSON / mapping (sys_file_reference.crop), e.g. to
  keep a bright detail of a photo out from under a caption.

Lab
- Never `composer install/update` (lab-linked clones get replaced); never two seed runs; flush
  the full cache rarely; `ddev mutagen sync` before testing in ddev; `var/` and every
  `node_modules` are not synced.
- Check the Docker disk before a full flush; `docker exec … php vendor/bin/typo3` when `ddev
  typo3` hangs; never `ddev restart` while others work (Architecture.md §13).

## 15. Review lessons (Odera, 2026-10-24)

What a design review and a TYPO3 review of the pilot found, and what to do from the start:

| Finding | Do instead |
|---|---|
| Pinned scroll choreography missing; desktop with motion looked different for six viewports | rebuild it as on-demand theme modules driving upstream's own pinned CSS (step 6); compare step by step with motion on (step 12) |
| Inner pages were the band plus verbatim home sections, repeating themselves | new facts in the band, the home section, then content home lacks, a next step at the end (step 2.9) |
| 331 px of empty ivory between two ivory sections | same-tone seam rule (step 5) |
| Pages ending without a next step | booking section or a closing band with the Book button |
| Banner headline moved below the photo at every width; treatment photos alternated sides | fix only where broken, keep upstream's static design (step 5) |
| Ragged footer links on phones, orphan word in a headline | footer grid on phones, `text-wrap: balance` |
| Credits page: the same long machine line twelve times, no photos | `generate: imageCredits` on a textmedia entry with `imagecols: 4`, band with eyebrow (step 2.15) |
| Three labels for the same booking target; the Book button linked to the page it was on | one label per intent; header button in-page when the page has the form, `aria-current` on the booking page |
| Three nav entries where upstream had five | link pages for the one-pager's anchors (step 2.12), stable section ids (step 4) |
| Inner-page bands reused home's full-bleed photos | another shipped image or a text-only band |
| Demo form definitions offered on every site | global form guard + theme re-add (step 7) |
| `?topic=` needed a cHash (404 without), cached per value | `#topic=` fragment (steps 4, 7) |
| Raw attribute strings without escaping in components | escape inside the string (step 4) |
| Core types offered Layout 1–3 and core frames the skin ignores | base set "Standard" + tones; theme renames tones for core types (step 9) |
| "Booka visit" in accessible names | `tpl:format.lines` joins lines with a space (step 4) |
| Unnamed / same-named scrolling regions; literal "slide" | distinct region names, roledescriptions from XLIFF (step 4) |
| h1 rule counted empty headers, missed bands and shortcuts | Odera's `PageTitle` partial (step 4) |
| `records` accepted news/addresses; empty form column | check the record type in the skin, browser entry point (step 7) |
| Literal `*`/`|` in upstream text became accents/line breaks; unsafe RTE hrefs | the importer escapes them now (no action, keep it in mind for hand copy: write `\*`, `\|`) |
| Fallback layout cut multi-line settings | fixed; always read `{site.settings.all.…}` |
| Theme modules without tests | `Tests/JavaScript/<slug>.test.mjs` (step 6) |
| "Odera: Odera" as home title | root title = tagline (step 2.14) |
| Phones downloaded the 1600 px originals | `Atom/Picture` with `sizes` (step 4) |
| Site config with a Production baseVariant pushed before production is seeded | hold back `config/sites/template-<slug>/` or seed production in the same rollout (orchestrator) |

## 16. Review lessons (the nine other templates, 2026-10-24)

A design critic and a TYPO3 critic reviewed each of the nine; these findings came up on more
than one template. Check them before you hand a template over.

| Finding | Do instead |
|---|---|
| Inner pages repeated whole home sections word for word (Ombra, Ocra, Quell) | one home section per inner page, the rest new (step 2.9) |
| The same picture on several pages or bands; inner pages without a picture of their own (Ombra, Fernlow, Quell, Ocra) | generated additions as `derived/` rows (step 8); no picture on two pages |
| Focus invisible: accent ring on an accent section, inputs with `border: 0` and `outline: none` (Fernlow, Ocra, Parley) | `--focus` per tone; Tab through every page (step 12) |
| States never audited: error messages, placeholders as labels, captions over photos, tones the backend offers (Parley, Atelier Kō, Quell, Fernlow) | test each state and tone (step 12); drop tones a theme cannot carry |
| Loops longer than 5 s without a pause; reduced motion still jumping (Parley, Fernlow) | pause on hover/focus + a no-JS control; `animation: none` under reduce |
| Content lost at 320 px (Fernlow) | reflow check at 320 px |
| `theme.css` stale after an `overrides.css` edit (Fernlow, Parley) | `--filter=css`, then `npm run check:css` before handing over |
| Foreign form definitions on a site without forms (Halftone) | drop the Form element (step 7) |
| Article head lost when the page is hidden in menus (Halftone) | base set breadcrumb with `includeNotInMenu` (shared now) |
| Lone cards and empty grid cells (Halftone desks, Quiet Pages sections, credits 4 + 3) | columns follow the item count; a closing tile; `imagecols` that divides |
| Visitor input printed unescaped in confirmations (Fernlow, Atelier Kō, Quiet Pages) | escape the message (step 7) |
| A header dropdown listing every blog post (Parley) | limit dropdowns to sections, not posts |
| `?q=` search reloading uncached pages (Quiet Pages) | state in the fragment (`#q=`, `#tag=`) |
| Duplicate font files, twice the download (Ocra) | dedupe with `derived/fonts.css` (step 8) |
| Real e-mail domain inside a kept image (Parley) | look at kept images for text |

## 17. Review lessons (finishing round, 2026-10-25)

Ombra, Quell, Fernlow, Parley and Yoga Fitness were reviewed again and finished as sites of 19 to
31 pages (after the Halftone and Quiet Pages expansions). New findings only (the rest are in §15
and §16):

| Finding | Do instead |
|---|---|
| Home's numbered eyebrows (01–05) reappeared out of order on inner pages (Ombra) | numbers stay on the one-pager; inner pages get plain eyebrows |
| A hand-drawn underline stopped after 300 px under longer phrases (Fernlow: `stroke-dasharray: 1` on a `non-scaling-stroke` path counts in viewBox units) | draw it with a `clip-path` reveal and check every accent at its widest |
| A comparison table squeezed into a before/after split (Parley) | keep tables in the RTE body, where upstream's article table rules style them |
| A redrawn SVG merged two touching squares into one large one (Parley mosaic) | compare traced art with the upstream raster at 2× |
| "Keep reading" lists showed the same three posts everywhere and repeated Previous/Next (Quiet Pages) | exclude the neighbours, rank by section and tags, fill by rotating from the current post |
| "Book" and "Try free" buttons led to a contact page (Yoga Fitness) | a real booking form with the choice preselected (step 7) |
| Sections an editor could turn unreadable with one tone (Fernlow, Yoga Fitness) | simulate every tone, offer only what passes (step 9) |

## 18. Review lessons (QA round: every variant in every tone, 2026-10-25)

All ten themes were rendered in every layout × tone × media side their theme sets offer (1,054
combinations at 1440, 1024, 768 and 390 px) and checked programmatically, then by eye. What broke
was never on a live page:

| Finding | Do instead |
|---|---|
| Odera: the booking form, visit cards, treatments and reviews (drawn for charcoal or ultramarine) lost their lines, selects, labels and card text on ivory and sand; team, prices, posts, FAQ, notes and core text drew grey or ultramarine on ultramarine and charcoal (1:1 to 2.8:1) | a "Tones beyond the live pages" block per theme: colours per ground for every section the tone can reach, scoped away from the live combinations |
| Quell: the opening's name and copyright line in ink on the vault photo (paper and sage tones); the note invisible on paper | photographic parts keep their own tokens; small print takes the tone's `--dim-text` |
| Ocra: the floating-label form ("Write to us") white on the sand card | give a form every card it can land on (sand, ink, orange) |
| Parley: the grey heading italics at 2.9:1 on the sand band; a lone Form element left half the grid empty | a shade darker on the band; one centred column without the info column |
| Quell (one person, tablets), Halftone (desk index in a narrow column) | rows follow their count and their container, not only the viewport (`:has()`, container queries) |
| Focus rings in the ground's colour: Odera posts on ultramarine, Fernlow's reviews on the sun sheet, Ocra's links on the ink card, Yoga Fitness' featured plan and event photos, Parley's product screens on the painted stage | `--focus` / `outline-color` per ground, also on live sections |
| Ombra: a lit candle in the library banner's photo sat behind the caption from 1024 px up | `crop` on the file reference in the mapping (the seeder writes `sys_file_reference.crop`) |
| Odera (edit mode): "Porcelain\|*vene / ers*" broke mid-word | per-theme `cqi` cap on marker headlines while editing, never on shrink-to-fit headings (Architecture §4) |
