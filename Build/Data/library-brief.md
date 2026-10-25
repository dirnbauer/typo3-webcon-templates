# Element library brief — for the nine template agents after Odera

Goal: in the Visual Editor, the "+" panel of your template site lists exactly the archetypes your
theme set keeps, each with a demo record that previews in your template's own look, in your
template's own words (EN + DE). Odera (7000, library folder 7900) is the worked example: copy its
pattern, not its words. Contract: `Documentation/Developer/Architecture.md` §7 ("Decision (element
library, 2026-10-25)"); recipe: `Documentation/Developer/AddingATemplate.md` step 11a.

## Already done for you (do not redo)

- Host registration (`ext_localconf.php`), the 18 archetypes' shared card blurbs and keyword chips
  (`Resources/Private/Language/library_short.xlf`, `library_keywords.xlf` + de) and their long
  descriptions (`labels.xlf`).
- The preview page type (base set `elementLibraryPreview`, typeNum 1777200001): it renders one
  record of your library folder with your `theme.css`, `boot.js` (still state), `theme-boot.js` when
  your `jsModules` has a `theme` module, your body tag and your `page.headerData`. If your layout
  loads more than that (another stylesheet, a script), add
  `Resources/Private/Themes/<Theme>/Templates/Partials/PreviewAssets.fluid.html` (copy
  `Resources/Private/Fallback/Preview/Partials/PreviewAssets.fluid.html` and extend it).
- Your theme set's `settings.yaml`: `elementLibrary.storagePid` (your folder), `hosts:
  webcon_templates`, `onlySeeded: true`, `labels: 'EXT:webcon_templates/Resources/Private/Language/Library/<snake>.xlf'`.
- Your folders exist as reserved placeholders and are adopted by your next seed run: "Element
  library" and "Form data" (empty; the forms agent uses it), plus the root's page tree title
  "Template: <Name> (<vertical>)".

| Template | library folder | form data folder | labels file |
|---|---|---|---|
| ombra | 7901 | 7921 | `Library/ombra.xlf` |
| quell | 7902 | 7922 | `Library/quell.xlf` |
| fernlow | 7903 | 7923 | `Library/fernlow.xlf` |
| atelier-ko | 7904 | 7924 | `Library/atelier_ko.xlf` |
| parley | 7905 | 7925 | `Library/parley.xlf` |
| ocra | 7906 | 7926 | `Library/ocra.xlf` |
| halftone | 7907 | 7927 | `Library/halftone.xlf` |
| quiet-pages | 7908 | 7928 | `Library/quiet_pages.xlf` |
| yoga-fitness | 7909 | 7929 | `Library/yoga_fitness.xlf` |

## What you add

### 1. `library:` in `Build/Templates/<slug>/mapping.yaml`

A top-level list after `pages:` (Odera: the end of `Build/Templates/odera/mapping.yaml`). One entry
per archetype in your theme set's `CType.keepItems` (`check-consistency.php` lists your set's CTypes),
in the order the panel should show them. Each entry is literal content like a page's:

```yaml
library:
  - key: hero                       # = the archetype name (the seeder's default)
    ctype: webcon_templates_hero
    layout: 14                      # ONE variant your set adds; pick what an editor needs on a NEW page
    header_layout: 1
    frame_class: default            # a tone your skin draws
    fields: {eyebrow: …, header: 'Gentle whitening|in *one visit*', lead: …, cta_label: …, cta_link: '{{page:book}}#topic=Whitening'}
    files:
      image:
        - {src: 'EXT:webcon_templates/Resources/Private/Fixtures/<Theme>/<fixture>.webp', alt: '…'}
    collections:
      webcon_facts:
        - {fields: {label: Visits, value: '1'}}
```

Rules:
- **Specific and new.** A real example in your template's voice that no page of your site shows:
  not the home section again, not lorem. Odera: a whitening page band, two care visits, an aligner
  journey, a third dentist with a new portrait, whitening reviews, three real whitening questions,
  Thursday evening bookings, whitening fees, read-next cards.
- **Complete.** Fill every field your skin renders for that variant (look at
  `Resources/Private/Themes/<Theme>/ContentElements/<x>/frontend.fluid.html`), with items, facts and
  images where the variant shows them, so the preview looks finished. 2–4 items is plenty.
- Only fields and item fields the archetype's form shows (`check-consistency.php` warns otherwise).
- Links: `{{page:<key>}}` (+ `#topic=…` fragments as your pages do), the data folder's form with
  `{{record:data/<form key>}}` in `records`, posts with `{{pageuid:<key>},…}` in `pages` (never a page
  and its own children together).
- The text rules (curly quotes) run on top-level `fields` only: write ’ “ ” yourself inside
  `collections`.
- Contact data stays fictional (contract §2).

### 2. Images

Your own fixtures first. Generate only what no fixture can be (a person who is not on your team
pages, a photo no page shows; never reuse one of your page's full-bleed photos as the library banner
if another fits). Recipe (AddingATemplate step 8 and 11a.3):

```bash
ddev typo3 sitepackage:llm:generate-image --size=1536x1024 -o packages/webcon_templates/Build/.cache/<slug>/library-<name>.png "<your preamble> <prompt>"   # 1024x1536 for portraits
cwebp -q 82 -metadata none Build/.cache/<slug>/library-<name>.png -o Build/Templates/<slug>/derived/library-<name>.webp
shasum -a 256 Build/Templates/<slug>/derived/library-<name>.webp
```

Look at every image (no text, logos, hands gone wrong, real people). Add an assets.yaml row (`source:
derived/library-<name>.webp`, `kind: content`, `role: library-<name>`, `licence: generated`,
`aiGenerated: true`, your template's `generator` and `modifications` strings, `alt`), an
`image-prompts.json` entry, and reference the fixture `<slug>-library-<name>-<sha8>.webp`. Generated
rows land on your credits page automatically; check how its statement changes.

### 3. `Resources/Private/Language/Library/<snake>.xlf` + `de.<snake>.xlf`

XLIFF 2.0 like `Library/odera.xlf` (file id `webcon_templates_library_<snake>`, German twin with
`trgLang="de"`, `state="final"`, source repeated). Five units per library CType:

| unit | content |
|---|---|
| `<cType>.title` | your CType name (as in `Language/Themes/<snake>.xlf` `ctype.*`, e.g. "Patient reviews") |
| `<cType>.description` | "Renders … Use it for: …" in your template's words: what your skin really draws |
| `<cType>.short` | 1–2 sentences, 20–35 words, 1–3 `**bold**` spans, optionally one `*italic*` |
| `<cType>.keywords` | exactly 10 ranked keywords ` \|\| ` exactly 20 synonyms, terms separated by ` \| `, lower case, no duplicates |
| `<cType>.group` | your own section names; a few groups for the whole library (Odera: Openings, Treatments, Studio, Patients, Book a visit, Journal) |

German: real German search terms and copy, not word-by-word. Odera's file was generated by a small
script (`Build/.cache/library/odera_labels.py` in the lab, git-ignored) that also counts the keywords;
`check-consistency.php` checks the units, the targets and the 10 || 20 counts.

### 4. Import, seed, verify

```bash
ddev typo3 webcon-templates:import <slug> --filter=assets,text     # assets only if you added images; never edit Sites/<slug>.json by hand
ddev typo3 webcon-templates:site:seed --template=<slug>            # adopts the folders, writes the library
ddev typo3 webcon-templates:site:seed --template=<slug>            # must say 0 change(s)
ddev exec php packages/webcon_templates/Build/Scripts/check-consistency.php
ddev typo3 desiderio:library:urls --site=template-<slug> --json > packages/webcon_templates/Build/.cache/<slug>/library-urls.json
node Build/Scripts/shoot-library.mjs Build/.cache/<slug>/library-urls.json Build/.cache/<slug>/library   # in packages/webcon_templates
ddev typo3 webcon-templates:library:refresh                       # after any edit of Library/<snake>.xlf (l10n + library index)
ddev typo3 desiderio:library:warm --site=template-<slug>
```

- Every preview: 200, your `data-tpl-template`, one element, no header/footer, no console error
  (`shoot-library.mjs` checks and captures at 1280 px). **Look at every capture**: it must look like
  the element on a page of your site (fonts, tone, images, spacing). A section that relies on a page
  wrapper class looks wrong in a preview: fix it in your theme CSS or in your `PreviewAssets` override.
- Your pages still render as before (200, one h1); `cache:flush -g pages` after Fluid/CSS changes.
- In the Visual Editor (backend session: `node Build/Scripts/backend-login.mjs`), the "+" panel on a
  page of your site shows your names, groups, blurbs and previews. Do not drop an element into a
  page during the check, and do not switch the user's workspace or language.
- Desiderio 4.25.0 (installed) reads `elementLibrary.onlySeeded` and `elementLibrary.labels`: the
  panel lists only your seeded CTypes, sorted by your titles, grouped by your groups, in the editor's
  language (German from your `de.` file). Check the search too: your own keywords must rank the
  right element first, and a typo of one should come back as "did you mean". Odera's check script
  (lab, git-ignored): `Build/.cache/library/endpoint-check.mjs <pageId> 'term,term'` calls both
  endpoints from inside the edit frame with the editor's request token, read-only.

## Odera, for reference

- Records: `Build/Templates/odera/mapping.yaml` → `library:` (11 entries); result in
  `Resources/Private/Data/Sites/odera.json` → `library`.
- Labels: `Resources/Private/Language/Library/odera.xlf` + `de.odera.xlf`.
- Images: `Build/Templates/odera/derived/library-{portrait,lounge}.webp`, assets.yaml rows
  `library-portrait`, `library-lounge`.
- Captures: `Build/.cache/odera/library/*.png` (lab, git-ignored).
