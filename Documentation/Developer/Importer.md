# Mini importer — reference

Contract: `Architecture.md` §6. This page is the working reference for the people (and
agents) who port a template: what each input file looks like and what each filter does.

```
node Build/Importer/harvest.mjs <slug>|--all --date=YYYY-MM-DD    # host: fetch + build + snapshot
ddev typo3 webcon-templates:import <slug> --dry-run                # what would change
ddev typo3 webcon-templates:import <slug>                          # write data outputs
ddev typo3 webcon-templates:import <slug> --write-templates        # + first-draft Fluid (never overwrites)
ddev typo3 webcon-templates:import <slug> --filter=text,assets,css,labels   # basic filter update
ddev typo3 webcon-templates:import <slug> --propose-assets --dry-run        # stub rows for assets.yaml
npm run build:css -- <slug>      # host: theme.css (required for Tailwind themes)
npm run check:css                # host: fails when a theme.css is stale
ddev exec vendor/bin/phpunit -c packages/webcon_templates/Build/phpunit/UnitTests.xml
```

The harvest runs on the host and the import in ddev: run `ddev mutagen sync` in between
(and after the import before reading its files on the host).

Workflow per template: harvest once (pinned) → write `mapping.yaml` + `assets.yaml` →
`import --dry-run` until it reports no error → `import` → `build:css` → seed. Refine in
`mapping.yaml`; never edit generated files (the hand-edit guard skips them anyway).

## 1. Harvest (`Build/Importer/harvest.mjs`)

Host Node, no npm dependencies (node built-ins, git, docker). Per template it reads
`Build/Templates/<slug>/upstream.json`:

| key | meaning |
|---|---|
| `slug`, `theme` | contract §2 slug and UpperCamel theme |
| `family` | `formgong-html`, `xoco-astro`, `startfrom-astro`, `ondelva-astro`, `scintilla-astro` |
| `repo`, `ref`, `commit` | the pin: `ref` (tag/branch/SHA) must resolve to the full 40-char `commit`, else the harvest fails |
| `licence` | expected SPDX; the LICENSE file must read as it |
| `build` | `null` (plain HTML) or `{install, command, network, image?, env?}`; runs as `docker run --rm --cap-drop ALL -v ~/.cache/webcon-templates/<slug>/src:/src node:22` — install with network, build with `--network none` unless `network: true` |
| `outputDir` | `dist` for Astro, `.` for plain HTML |
| `routes` | `"all"`, a list of routes, or `{include: [globs], exclude: [globs]}` over the output's `*.html` |
| `siteOrigins` | absolute origins that count as the template's own site (canonical URLs, og tags) |
| `content` | globs (relative to the checkout) copied verbatim to `snapshot/content/` — Markdown, JSON, TS data, the Tailwind entry |
| `licenceFiles` | extra licence texts copied to `snapshot/licences/` |
| `extras` | pinned downloads `{name, url, sha256, take: [globs], skip: [globs]}`, unzipped, the `take` files copied to `snapshot/extras/<name>/` |

No template needs npm install scripts: sharp ≥ 0.33 ships prebuilt `@img/sharp-*` binaries
and esbuild finds its platform package, so `--ignore-scripts` stays on everywhere. A
template that ever needs one gets an explicit `build.install` without the flag plus a note
in its `upstream.json`.

The checkout lives in `~/.cache/webcon-templates/<slug>/src` (outside the lab and Mutagen);
`--no-fetch` works offline from it, `--skip-build` re-collects from the last build.
The harvest date comes from `--date` (first harvest or new commit) and is kept afterwards,
so a re-run without changes rewrites identical files.

Snapshot layout (`Build/Templates/<slug>/snapshot/`):

```
routes.json     [{route, file, title, bytes, sha256}]
pages/          built HTML per route, byte-exact (index.html, about/index.html, …)
assets/         only the files the kept pages and their CSS reference, at their site path
                (assets/img/hero.webp, assets/_astro/hero.Ab12Cd34_Z1x.webp, assets/_astro/site.css)
assets.json     {files: {path: {sha256, bytes, kind, referencedBy}}, aliases: {site path: kept path},
                 external: [remote URLs], skipped: [{path, reason}]}
scripts.json    JS names and sizes only (never copied)
extras/<name>/  files taken from pinned release zips
content/        upstream content sources (md, json, ts, css entry)
licences/       extra licence texts
```

`aliases`: a smaller srcset candidate, or another Astro derivative of the same source
(`name.SRCHASH_TRANSFORM.ext`), points at the one file that was kept (the largest).
Snapshot paths are what `assets.yaml` rows and the import refer to.

## 2. `mapping.yaml`

The only human input next to `assets.yaml`. Unknown keys fail (a typo must never drop a
refinement silently); a selector that matches nothing fails as a stale anchor unless the
rule is `optional: true`. Selectors are CSS (lexbor): `:scope` means the section / item
element itself (`:scope > h2` = direct child).

```yaml
schema: 1
template: odera              # = slug
route: /                     # default upstream route for sections and labels
rootUid: 7000                # contract §2
locale: en-US
websiteTitle: Odera
set: webconsulting/webcon-templates-odera   # optional, this is the default

strip:                       # extra DOM removals (after the built-in runtime/3rd-party list)
  drop: ['.credit']          # elements removed on every route
  unwrap: []                 # elements replaced by their children
scope:
  names: {fzpbxy5g: nav-link}   # Astro cid hash → data-tpl-<name> (default: first class of the first carrier)
links:
  anchors: {'#book': '{{page:book}}'}      # in-page anchors → placeholders
  routes: {'/legal/': '{{uid:102}}'}       # upstream routes no page claims
text:
  curlyQuotes: true          # ' and " → ’ ‘ “ ” (markup and {{…}} untouched)
  replace: [{from: 'EUR245', to: '€245'}]
  regex: [{pattern: '/\s->\s/', to: ' → '}]
  deny: ['Mugaritz']         # identity scrub: any hit in the site data or a label fails
                             # (built in: formgong.com/submit, fk_your_access_key, access_key, michelin)
layout:                      # chrome → organism drafts and chrome images
  header: 'body > header'
  menu: 'body > nav#menu'
  footer: 'body > footer'
css:
  mode: plain                # plain | tailwind
  routes: ['/']              # pages whose <style>/<link rel=stylesheet> make the theme CSS (deduplicated)
  fontFaces: ['extras/odera-astro/public/site.css']   # @font-face rules taken from these files
  replace: [{from: '…', to: '…'}]                       # literal edits of the generated CSS (stale = warning)
  tailwindEntry: content/src/styles.css                 # tailwind: upstream entry (@theme, @utility …)
  dropLayers: [utilities]    # tailwind: bundle layers replaced by the recompile (default)
labels:                      # theme chrome → Language/Themes/<snake>.xlf
  skip.link: 'a.skip'                              # text of the first match (pristine page)
  header.home: {select: 'header .logo', attr: aria-label}
  footer.copyright: {source: '© {year} {siteName}', note: 'ICU named arguments'}
sections:
  <key>: …                   # see below
pages:
  - …                        # see below
```

### Sections

```yaml
sections:
  treatments:
    select: 'section#treatments'   # section root on `route`
    route: /                       # optional, default mapping.route
    archetype: itemlist            # contract §5 / Build/Data/archetypes.json
    variant: treatments            # → core layout int from archetypes.json (or layout: 11)
    ctype: webcon_templates_itemlist   # default webcon_templates_<archetype>; core CTypes allowed
    header_layout: 2
    frame_class: tone-inverse      # default | tone-muted | tone-inverse | tone-accent
    imageorient: 0
    colPos: 0
    hidden: false
    optional: false                # true: a missing section is skipped, not an error
    drop: ['.lite']                # removed inside the section before extraction and drafting
    flexform: {sDEF: {'settings.x': 'y'}}
    fields: {…}                    # tt_content columns (scalars)
    files: {…}                     # File fields
    items: {…}                     # → collections.webcon_items (webcon_templates_item)
    facts: {…}                     # → collections.webcon_facts (webcon_templates_fact)
    collections: {name: {…}}       # any other inline field
```

Field rules (`fields:` in sections, items and facts):

```yaml
header: 'h1'                                     # text of the first match
header: {select: 'h2', lines: true, accent: true}   # child blocks → "a|b", <em>/<i> → *word*
address: {select: '.where p', multiline: true}   # <br> → newline
bodytext: {select: '.copy', html: true}          # sanitised inline HTML (p, br, em, strong, a, lists, h2–h4)
badge_text: {select: '.frame span', all: true, join: ' / '}
cta_link: {select: 'a.cta', attr: href}          # *_link / link fields → {{page:…}}, no typography
tone: {select: ':scope', attr: class, map: {solid: accent}, optional: true}   # class token → value
note: {value: 'Literal text'}                    # literal (text rules apply; raw: true skips them)
kicker: {select: '.tx-index button', parallel: true}   # items only: the n-th match in the collection's
                                                 # parent for the n-th item (labels kept beside the items)
lead: {select: '.lead', default: '', replace: [{from: 'x', to: 'y'}]}
```

An empty element between words (`<b></b>`) becomes a space, so
`Veneers<b></b><i>Implants</i>` reads `Veneers *Implants*` with `accent: true`. A literal `*`
(accent mode) or `|` (lines mode) in upstream text is written as `\*` / `\|`, which the skins'
`tpl:format.accent` / `tpl:format.lines` print as the character. `html: true` keeps only link
targets that are http(s), mailto:, tel:, relative, a fragment or a `{{…}}` placeholder; any other
scheme unwraps the link to its words.

File rules: `image: '.hero img'` or `{select, all, limit, optional, alt, title, description, link}`
(`link` → `sys_file_reference.link`, e.g. the Unsplash page behind a caption's credit).
The element may be an `<img>`, `<picture>`, `<source>`, an SVG `<image>`, anything with a
`style="background-image:url()"`, or a wrapper containing an `<img>`. Alt text: the rule's
`alt`, else (for replaced images) the assets.yaml `alt`, else the upstream `alt`
(`alt=""` stays decorative), else the assets.yaml `alt`. `description` is the visible caption
(photo credits).

Collection rules: `{select, fields, files, facts, links, features, collections, limit, optional}`
or `{values: [{title: …}, …]}` for literal records. Item fields must exist in
`webcon_templates_item` / `webcon_templates_fact` (archetypes.json `childTables`), else the
import fails. A `webcon_items` field outside the archetype's item form (archetypes.json
`items.fields`, the block's `overrideType`) is a warning: it is stored, but editors never see it
(an FAQ answer belongs in `content`, not `text`).

### Pages

```yaml
pages:
  - key: home                      # seeder identity (^[a-z0-9][a-z0-9_-]*$)
    route: /                       # links to this upstream route become {{page:home}}
    title: Odera
    slug: /
    backendLayout: WebconOderaHome
    backendLayoutNextLevel: WebconOderaPage
    description: {select: 'meta[name="description"]', attr: content}   # any property can be a field rule
    content:
      - hero                                           # section key = content key
      - {section: faq, key: faq-visit}                 # the same section again
      - {section: hero, key: page-hero, variant: page, as: {fields: {header: 'Treatments'}}}
      - {key: credits, ctype: textmedia, header_layout: 100, generate: imageCredits, fields: {header: Photo credits, imagecols: 4}}
      - {key: note, ctype: text, fields: {bodytext: '<p>Go <a href="{{page:home}}">home</a>.</p>'}}
    children: [ … ]
  - {key: '404', uid: 7001, title: Page not found, slug: /404, navHide: true, content: []}
  - {key: faq-link, title: FAQ, slug: /faq, doktype: 3, fields: {link: '{{page:home}}#faq'}, content: []}
```

`fields:` sets literal page columns (link fields get their placeholders resolved), e.g. a doktype 3
link page that puts one of the one-pager's anchors into the menu.

`generate: imageCredits` lists every content image the site uses (from `assets.yaml`): the credit
most of them share (author, licence with its link, AI note, modifications — `none (…)` reads
"unmodified (…)") is stated once; an image whose credit differs carries it in its own line. On a
`textmedia` entry the images also become captioned thumbnails (`files.assets`, alt "" because the
caption describes the image; the skin shows a grid when `imagecols` ≥ 3); on a `text` entry the
list goes into the text.

Page properties: `uid` (reserved uids only), `title`, `slug`, `doktype`, `hidden`,
`backendLayout`, `backendLayoutNextLevel`, `navTitle`, `navHide`, `description`, `subtitle`,
`abstract`, `author`, `fields` (column names, core's camelCase ones such as `lastUpdated`
included), `files` (a file rule read from the page's own route, or a literal list
`[{src: 'EXT:…/Fixtures/…', alt, title, description, crop}]`, e.g. an article's `media`; `crop`
is the reference's crop variants as the image editor stores them, passed through to the site JSON
and written by the seeder). A literal
content entry may be a record of another table (`table: sys_category`, no CType). Content keys must be unique on a page. `as:` / literal keys override
the extracted entry (`fields`, `files`, `collections`, `flexform` merge per key; `null`
removes one). `generate: imageCredits` fills `bodytext` with a credit list of every content
image the site uses (from assets.yaml). Placeholders: `{{page:<key>}}`, `{{uid:<n>}}`,
`{{site:<identifier>}}`, `{{record:<pageKey>/<recordKey>}}`, `{{pageuid:<key>}}` (a bare page
uid for page relations such as posts `pages`; seeder, `_schema.json`).

## 3. `assets.yaml` (licence gate)

```yaml
defaults: {author: Formgong, licence: MIT, licenceUrl: …, origin: formgong/odera-template@4c14c0d,
           aiGenerated: true, generator: …, modifications: none}
assets:
  - source: assets/img/hero.webp       # snapshot path
    sha256: 37eda299…                  # must match the snapshot file
    kind: content                      # content | chrome | font | licence
    role: hero                         # fixture name <slug>-<role>-<sha8>.webp
    decision: keep                     # keep | replace | regenerate | drop
    replacement: images/hero-new.webp  # replace/regenerate: file below Build/Templates/<slug>/
    alt: '…'
    title: '…'
    description: 'Photo: … / CC BY 4.0, cropped'   # caption (credit) for the file reference
    target: Resources/Public/Themes/X/Images/logo.svg   # optional fixed target
denylist:
  - {sha256: …, reason: 'Shutterstock match'}
```

Every file the import ships needs a row: images of `files:` rules (→ fixtures), url()s of the
theme CSS and images inside the layout chrome (→ `Resources/Public/Themes/<Theme>/Images|Fonts`),
rows of kind `licence` (OFL texts → `…/Fonts/`), and rows whose `source` is `derived/<file>`
(a file below `Build/Templates/<slug>/derived/` that replaces nothing: generated pictures for inner
pages, a hand-written `fonts.css`, static frames; they ship without a File rule, the mapping names
the fixture by path, and content ones are credited). The import fails on a missing row, a sha256
mismatch, a licence outside `MIT, ISC, OFL-1.1, CC0-1.0, PDM-1.0, CC-BY-2.0/2.5/3.0/3.0-DE/3.0-BR/4.0,
Unsplash, Pexels, generated`, a `drop` decision on a used file, a missing replacement, a
denylisted sha256, or a missing author. `--propose-assets` writes
`assets.proposed.yaml` (git-ignored) with stub rows for every unlisted snapshot asset.

## 4. Filters and outputs

| filter | does | writes |
|---|---|---|
| `strip` | removes every `<script>`, astro islands (SSR children kept), Astro templates, preconnect/modulepreload/remote font links, generator/view-transition meta, hidden access keys, third-party form `action`s, `on*` handlers, prefetch/transition attributes, `strip.drop`/`unwrap` | — |
| `scope` | `data-astro-cid-<hash>` / `.astro-<hash>` → `data-tpl-<name>` in the documents | — |
| `assets` | licence gate; content images → WebP (≤ 2400 px, ≤ 350 KB; in-budget WebP byte-identical), CSS/chrome files copied; rewrites `src` (keeps `data-webcon-source`) | `Resources/Private/Fixtures/<Theme>/*.webp`, `Resources/Public/Themes/<Theme>/{Images,Fonts}/` |
| `links` | hrefs → placeholders | — |
| `text` | site definition from pages/sections, text rules, identity scrub, schema validation | `Resources/Private/Data/Sites/<slug>.json` |
| `labels` | chrome strings, ICU compile check, merge | `Resources/Private/Language/Themes/<snake>.xlf` |
| `css` | upstream CSS + @font-face, url() rewrite, scope rename | `Resources/Private/Themes/<Theme>/Css/upstream.generated.css` (+ `tailwind.css`), plain: `Resources/Public/Themes/<Theme>/Css/theme.css` |
| `fluid` | drops comments, unwraps `o:p`-style tags; drafts with holes (`--write-templates`) | `Themes/<Theme>/ContentElements/<archetype>/frontend.fluid.html`, `Themes/<Theme>/Components/Organism/Site{Header,Menu,Footer}/…` |

Every filter is idempotent (`Tests/Unit/Importer/FilterIdempotenceTest.php`), and two
imports in a row write nothing. Writes happen only at the end and only without errors.
`Build/Templates/<slug>/import.lock.json` holds the sha256 of each generated file; a file
changed since (`skip-edited`) or present but never written by the importer
(`skip-unknown`) is left alone unless `--force`. Drafts are only created, never updated.

Exit codes: 0 ok, 1 errors (nothing written) or Production context, 2 invalid invocation.

## 5. Harvest status (2026-10-24)

Node v22.23.4 (`node:22`) for every Astro build; Astro 7.1–7.4; Tailwind 4.3.3 where used.

| slug | commit (ref) | routes | files | size | notes |
|---|---|---|---|---|---|
| odera | 4c14c0d (v1.1.0) | 1 | 46 | 1.6 MB | plain HTML + odera-astro.zip 1.0.0 (fonts + OFL, site.css @font-face, content.json, 11 section components) |
| ombra | 3d005a7 (main = v1.1.0 + lockfile audit fix) | 1 | 28 | 0.9 MB | fontsource woff/woff2 + their LICENSE; hero/menu photos must be replaced (contract §2) |
| quell | 2395865 (v1.0.0) | 1 | 39 | 1.6 MB | + quell-astro.zip (Archivo variable, wdth 62–125) |
| fernlow | ffd4f9f (v1.0.0) | 1 | 39 | 1.8 MB | + fernlow-astro.zip (Bricolage Grotesque, Lexend) |
| atelier-ko | 787c4ae (v2.0.0) | 10 | 45 | 1.5 MB | Tailwind (entry `content/src/styles.css`); `/cart/` excluded |
| parley | 50a9056 (main, no tag) | 22 | 141 | 10.7 MB | CSS inlined in every page (`inlineStylesheets: always`); post covers ~0.5 MB each (to be regenerated); Lottie JSON, `lottie.min.js` and `/admin/` (Sveltia) not harvested |
| ocra | be13b0d (v1.0.0) | 1 | 41 | 1.2 MB | + ocra-astro.zip (Inter, Inter Tight); six Formgong forms |
| halftone | d389a3d (v1.1.2, free repo) | 29 | 97 | 3.2 MB | pnpm via corepack; the build needs network (Astro fonts API → fontsource); desk pagination pages included |
| quiet-pages | dfaf8e3 (v3.0.1) | 32 | 75 | 3.4 MB | Tailwind; 61 derivative aliases; LICENSE excludes the photos |
| yoga-fitness | e390960 (main, no tag) | 10 | 72 | 2.6 MB | local fonts with OFL texts; README lists the CC0 photo sources |
