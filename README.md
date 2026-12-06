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
  EXT:form and EXT:seo; optional: EXT:scheduler (retention task), `webconsulting/desiderio` 4.25+
  (the Visual Editor's element library panel)

## Features

- **Ten site sets**, one per template, each with its own page templates, backend layouts, Fluid
  component collection, skins of the shared content elements, labels (EN + DE), forms and CSS.
  The page tree names each demo root "Template: <Name> (<vertical>)" and a "Templates" divider
  (7910) groups them; the frontend keeps each template's own home title.
- **Visual Editor everywhere:** every field a skin prints is editable in place; text the editing
  view would otherwise hide (screen-reader headings, tickers, switch labels) is shown while
  editing; the floating "+" never covers a header button.
- **Element library** for the Visual Editor's "+" panel (with Desiderio 4.25+ installed): per
  template an "Element library" folder (7900–7909) with one complete demo record per content
  element the theme keeps (98 in all), previews rendered in the template's own look, and the
  template's own names, groups, card blurbs and search keywords (`Language/Library/<snake>.xlf` +
  `de.`). After editing those labels run `webcon-templates:library:refresh` (Architecture.md §7).
  To prerender the previews where the public URL is behind basic auth (production), run
  `typo3 webcon-templates:library:warm-internal [--site=template-<slug>]` inside the web container as
  the web server's user: it renders them through PHP's built-in server on 127.0.0.1 into the same
  page cache entries Apache serves.
- **Real forms** (EXT:form database storage): stored, confirmed, and mailed once a site names a
  receiver; privacy and retention below. Forms save from any workspace, and the create wizard offers
  each template's Form data folder as location.
- **Layouts that follow the content:** team rows with one or two people centre or widen instead of
  leaving empty columns; a core text variant "Note" (layout 90) gives every theme a quiet small-print
  line, used for the thank-you to each template's author at the end of every home page.
- **Tools:** a host-side harvester, a mini importer, a DataHandler seeder with an identity map and
  a lab overview page seeder; gates for PHPStan level 8, unit and JS tests, CSS drift, notices,
  denylist and consistency.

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

## Install

The package is not on Packagist; Composer installs it from its GitHub repository:

```bash
composer config repositories.webcon-templates vcs https://github.com/dirnbauer/typo3-webcon-templates.git
composer require webconsulting/webcon-templates:^1.0
vendor/bin/typo3 extension:setup
```

## Using a template set

1. Install the extension (see above) and run `vendor/bin/typo3 extension:setup`. The two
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
ddev typo3 webcon-templates:files:purge --all --dry-run          # unused files in fileadmin/webcon-templates/<slug>/
ddev typo3 webcon-templates:files:purge --all                    # delete them (Production: --allow-production)
```

DataHandler only, live workspace; files are FAL-imported into `fileadmin/webcon-templates/<slug>/`.
Each template owns a reserved uid block (root 7000, 7010 … 7090; root, 404 and data folder at
+0/+1/+2). The seeder keeps an identity map, skips and reports records an editor changed, and
refuses the Production context unless `--allow-production`. Site JSON schema:
`Resources/Private/Data/Sites/_schema.json`. Between pages and records it seeds the template's form
definitions (`form:<name>` in the report) into the Form data folder; a definition saved in the Forms
module is skipped and reported like any edited record.

## Forms, privacy and retention

Every template form is a real EXT:form form. Its definition is a `form_definition` record (TYPO3 14.2
database storage) in the template's "Form data" folder (7920–7929), editable in the Forms module and
seeded from `Resources/Private/Forms/<Theme>/*.form.yaml`. Each submission:

- is **stored** as a read-only `webcon_templates_submission` record in that folder (finisher
  `StoreSubmission`; labelled values as JSON, name and e-mail for the list; never when the honeypot
  was filled);
- is **mailed** by `EmailToReceiver` only when the site names a real inbox. The definitions carry a
  placeholder (`forms@example.com`); without a receiver setting the finisher is skipped, nothing is
  sent, and the stored record is the copy that counts. To enable mails on one site, set the receiver
  in `config/sites/template-<slug>/settings.yaml` (never a personal address in the repository):

  ```yaml
  webconTemplates:
    forms:
      receiverAddress: '%env(TEMPLATE_FORMS_RECEIVER)%'   # empty or unset: no mail
      receiverName: 'Odera studio'
      senderAddress: ''                                   # empty: MAIL defaultMailFromAddress
      senderName: 'Odera website'
  ```

  then `typo3 cache:flush` (the site configuration is cached in the system caches; a deploy flushes
  them). The finisher decides on every submission, so no page cache is involved. An address an editor
  types into the finisher in the Forms module counts as real too; `example.com`, `example.net`,
  `example.org` and the `.example`, `.test`, `.invalid`, `.localhost` names never receive mail;
- holds only what the form asks for (no IP address, no user agent, no uploads): form identifier and
  label, site, page, the labelled values, name and e-mail for the list view, creation time;
- is visible only in the backend, to editors whose page mounts include the template's Form data
  folder; it is read-only there, and deleting it (an erasure request) hands it to the next cleanup,
  which removes it for good at once instead of waiting for the period;
- is **deleted after 3 months**, as the privacy note of every form says (with a link to the lab
  operator's privacy page, `t3://page?uid=101`):

```bash
ddev typo3 webcon-templates:forms:cleanup --dry-run                         # count only
ddev typo3 webcon-templates:forms:cleanup --pids=7920,7921 --older-than="3 months"
ddev typo3 webcon-templates:forms:schedule-cleanup                          # scheduler task, once
```

The scheduler task "Delete old form submissions" (group "Privacy & retention", daily 03:30) takes a
comma-separated list of storage folders, a period (number + days/weeks/months/years) and a dry-run
switch; edit them in the Scheduler module. It runs only if something calls `typo3 scheduler:run`
(neither DDEV nor the deployed lab does today). Submissions never leave the lab: the public snapshot
drops the table. There is no captcha: a honeypot, the 3-month retention and placeholder recipients
keep spam harmless on demo sites. Decisions: Architecture.md §3 (forms storage, retention).

## Lab overview page

```bash
ddev typo3 webcon-templates:overview:seed [--dry-run] [-v] [--parent=<uid>] [--remove] [--allow-production]
```

Lab only: seeds the "Templates" page (`/templates/`) of the lab's Desiderio site from
`Resources/Private/Data/Overview/overview.json` with Desiderio content elements and the screenshots in
`Resources/Private/Fixtures/Overview/` (the template sites themselves never use Desiderio). The film is
added once `Fixtures/Overview/film/film.json` exists. Decision and details: Architecture.md §7.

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

## Licence

[GNU General Public License, version 2 or later](LICENSE) (SPDX: `GPL-2.0-or-later`).

Copyright (C) 2026 webconsulting GmbH

Third-party material in this package keeps its own licence; each item, its source and its licence text are listed in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

The documentation in `Documentation/` is published under [Creative Commons BY 4.0](https://creativecommons.org/licenses/by/4.0/), like the documentation of all webconsulting packages.
