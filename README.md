# webcon_templates

Ten MIT-licensed site templates for TYPO3 14.3, rebuilt from their upstream projects as Fluid
5.3 components, PAGEVIEW page templates and re-skinned Content Blocks. Each template is a site
set: add it to a site and that site looks like the original, with editable content, EXT:form
forms and a small optional vanilla JavaScript layer. No JS framework, no Desiderio or Astryx
dependency, no new tt_content columns beyond two collection pointers.

The extension also ships the tools that built it: a host-side harvester and a mini importer
(upstream snapshot → site JSON, labels, fixtures, theme CSS) and a DataHandler seeder that turns
a site JSON into a complete demo site.

- Composer: `webconsulting/webcon-templates` · extension key `webcon_templates` · GPL-2.0-or-later
- Requires PHP 8.4+, TYPO3 14.3, `friendsoftypo3/content-blocks` 2.4, `friendsoftypo3/visual-editor` 1.8,
  EXT:form and EXT:seo

## The templates

| Template | Vertical | Upstream (pinned) | Licence | Pages |
|---|---|---|---|---|
| Odera | esthetic dental studio | [formgong/odera-template](https://github.com/formgong/odera-template) v1.1.0 | MIT | 21 |
| Ombra | fine-dining tasting counter | [xocothemes/ombra](https://github.com/xocothemes/ombra) `3d005a7` | MIT | 19 |
| Quell | architect and engineer portfolio | [formgong/quell-template](https://github.com/formgong/quell-template) v1.0.0 | MIT | 22 |
| Fernlow | therapy practice | [formgong/fernlow-template](https://github.com/formgong/fernlow-template) v1.0.0 | MIT | 24 |
| Atelier Kō | furniture workshop and catalogue | [xocothemes/atelier-ko](https://github.com/xocothemes/atelier-ko) v2.0.0 | MIT | 22 |
| Parley | SaaS / AI agent | [agnilem/parley-astro](https://github.com/agnilem/parley-astro) `50a9056` | MIT | 26 |
| Ocra | ceramics studio and workshops | [formgong/ocra-template](https://github.com/formgong/ocra-template) v1.0.0 | MIT | 22 |
| Halftone | photo-led news magazine | [ondelva/astro-theme-halftone](https://github.com/ondelva/astro-theme-halftone) v1.1.2 (free) | MIT | 26 |
| Quiet Pages | independent journal | [xocothemes/quietpages](https://github.com/xocothemes/quietpages) v3.0.1 | MIT | 24 |
| Yoga Fitness | yoga studio | [Scintillaweb/Yoga-Fitness](https://github.com/Scintillaweb/Yoga-Fitness) `e390960` | MIT | 31 |

Pages = seeded demo pages including home and the 404 page (237 in all; link pages not counted). Images keep their own
licences (author-made MIT images, Wikimedia CC BY/CC0/public domain, Unsplash, pxhere CC0) or
were generated for these demos; real faces, stock matches and brand logos were replaced. Fonts
are self-hosted with their OFL texts. Everything is listed in
[`THIRD_PARTY_NOTICES.md`](THIRD_PARTY_NOTICES.md); each template is described in
[`Documentation/Templates.md`](Documentation/Templates.md) (concept, page tree, archetypes, JS,
image provenance, departures from upstream).

## Using a template set

1. Install the extension (Composer) and run `vendor/bin/typo3 extension:setup`. The two
   collection columns on tt_content (`webcon_items`, `webcon_facts`) come from the Content Blocks;
   on a database with very wide tt_content rows apply them with `php Build/Scripts/apply-schema.php
   --apply` (it touches only this extension's statements).
2. Add the set **Template: <Name>** (`webconsulting/webcon-templates-<slug>`) to a site's
   dependencies. The set depends on the hidden base set `webconsulting/webcon-templates` (PAGE +
   PAGEVIEW, menus, core content rendering, `noindex, follow`) and brings the theme's page
   templates, skins, backend layouts, labels, forms and CSS.
3. Fill in the site settings under `webconTemplates.*` (brand name, contact data, social links,
   footer pages, booking page). Contact data in the shipped defaults is fictional.
4. Editors get the theme's content elements in the theme's own words: the shared archetypes it
   skins plus text, text and media, image, header, form and shortcut. Other sites keep their own
   elements; the template elements and template forms are hidden there.

To get a complete demo site instead of an empty one, seed it (below).

## Content model in one paragraph

18 shared content elements ("archetypes": hero, marquee, statement, split, itemlist, cards,
banner, team, testimonials, faq, pricing, facts, logos, contact, cta, posts, gallery, tabs;
CTypes `webcon_templates_<x>`) are re-skinned per theme. Variants are the core `layout` field
with stable ints per archetype (`Build/Data/archetypes.json`), tones are `frame_class`, child
items live in `webcon_templates_item` / `webcon_templates_fact`. Each theme has a Fluid 5.3
component collection (`<odera:molecule.sectionHeader …/>`). Labels are XLIFF 2.0 with ICU
MessageFormat. Details: [`Documentation/Developer/Architecture.md`](Documentation/Developer/Architecture.md).

## Importer

```bash
node Build/Importer/harvest.mjs <slug> --date=YYYY-MM-DD        # host: pinned upstream → Build/Templates/<slug>/snapshot/
ddev typo3 webcon-templates:import <slug> --dry-run             # plan and warnings
ddev typo3 webcon-templates:import <slug>                       # site JSON, XLIFF, fixtures, theme CSS
ddev typo3 webcon-templates:import <slug> --filter=text,assets,css,labels
npm run build:css -- <slug>                                     # host: theme.css (Tailwind themes)
```

`Build/Templates/<slug>/mapping.yaml` maps upstream sections to archetypes and fields;
`assets.yaml` holds a licence row for every shipped file. Reference:
[`Documentation/Developer/Importer.md`](Documentation/Developer/Importer.md).

## Seeder

```bash
ddev typo3 webcon-templates:site:seed --template=<slug> [--dry-run] [-v]
ddev typo3 webcon-templates:site:seed --all                     # a second run must report 0 changes
ddev typo3 webcon-templates:site:seed --template=<slug> --force # overwrite records changed since seeding
ddev typo3 webcon-templates:site:seed --template=<slug> --remove [--purge]
```

DataHandler only, live workspace; files are FAL-imported into `fileadmin/webcon-templates/<slug>/`.
Each template owns a reserved uid block (root 7000, 7010 … 7090; root, 404 and data folder at
+0/+1/+2). The seeder keeps an identity map, skips and reports records an editor changed, and
refuses the Production context unless `--allow-production`. Site JSON schema:
`Resources/Private/Data/Sites/_schema.json`.

## Adding a template

The recipe, with every trap found while building the ten:
[`Documentation/Developer/AddingATemplate.md`](Documentation/Developer/AddingATemplate.md).
JavaScript runtime and module contract: [`Documentation/Developer/JavaScript.md`](Documentation/Developer/JavaScript.md).

## Gates

```bash
composer check          # PHPStan level 8, unit tests, consistency, notices, denylist
npm run test:js         # node --test, incl. the JS size budgets (Node >= 22)
npm run check:css       # every theme.css is current
```

In the lab the same run through ddev, plus `fluid:analyze`, `content-blocks:lint`, the seeder's
idempotence run, a crawl of every page (200, one h1, `noindex`), the cross-site CType and form
check, and axe on every home page (Architecture.md §12).
