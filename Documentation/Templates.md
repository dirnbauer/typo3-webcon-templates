# The ten templates

One section per template: what it is, its page tree, the shared archetypes it uses (with the
`layout` variant ints from `Build/Data/archetypes.json`), its JavaScript, where every image
comes from, and where it departs from the upstream template. The contract is
[Developer/Architecture.md](Developer/Architecture.md); full licence texts and per-file credits are in
[`THIRD_PARTY_NOTICES.md`](../THIRD_PARTY_NOTICES.md).

All ten sites share these rules:

- Every business, person, address, phone number and e-mail is fictional (`@example.com`, drama
  phone ranges). The footer links the lab operator's real imprint and privacy pages.
- Every page prints `<meta name="robots" content="noindex, follow">`: the sites reproduce demo copy.
- Forms are EXT:form definitions with a honeypot and one `Confirmation` finisher. They send,
  store and upload nothing, and say so.
- Inner pages go deeper than home. Each opens with a title band whose facts are new, shows the
  home section it is about, adds content home does not have, and ends with a next step.
- Upstream JavaScript (Astro islands, Lottie, Lenis, inline scroll scripts) is not shipped. The
  look is rebuilt with CSS (scroll-driven animations, container query units, `:has()`) and small
  `data-tpl-*` modules ([Developer/JavaScript.md](Developer/JavaScript.md)). Every page reads in full with
  JavaScript off. Bundle sizes below are what every visitor downloads (the loader, the listed
  modules and their imports, gzip); motion parts loaded on demand come on top.
- "Generated" images were made for this site with GPT Image (`sitepackage:llm:generate-image`),
  one art direction per template (prompts in `Build/Templates/<slug>/image-prompts.json`), and
  are credited as AI-generated on each site's credits page.
- Page counts include home and the 404 page; link pages (doktype 3) and the data folder are
  not counted.

| Template | Vertical | Lab URL (`/templates/…`) | Root | Pages | Locale |
|---|---|---|---|---|---|
| [Odera](#odera) | esthetic dental studio | `odera/` | 7000 | 21 | en-US |
| [Ombra](#ombra) | fine-dining tasting counter | `ombra/` | 7010 | 7 (+1 link page) | en-GB |
| [Quell](#quell) | architect and engineer portfolio | `quell/` | 7020 | 19 | en-GB |
| [Fernlow](#fernlow) | therapy practice | `fernlow/` | 7030 | 8 (+1 link page) | en-US |
| [Atelier Kō](#atelier-kō) | furniture workshop and catalogue | `atelier-ko/` | 7040 | 22 | en-US |
| [Parley](#parley) | SaaS / AI agent | `parley/` | 7050 | 22 | en-US |
| [Ocra](#ocra) | ceramics studio and workshops | `ocra/` | 7060 | 22 | en-GB |
| [Halftone](#halftone) | photo-led news magazine | `halftone/` | 7070 | 26 (+1 link page) | en-GB |
| [Quiet Pages](#quiet-pages) | independent journal | `quiet-pages/` | 7080 | 24 | en-GB |
| [Yoga Fitness](#yoga-fitness) | yoga studio | `yoga-fitness/` | 7090 | 15 (+3 link pages) | en-US |

## Odera

**Upstream:** [formgong/odera-template](https://github.com/formgong/odera-template) v1.1.0
(`4c14c0d`), MIT, with the fonts and `content.json` of the `odera-astro.zip` 1.0.0 release.
Demo: <https://odera.formgong.com>.

**Concept.** An editorial serif one-pager for a two-dentist studio: a split hero over a dental
chair, treatments with an index, a word-by-word statement, a booking form. The pilot template:
every recipe in [Developer/AddingATemplate.md](Developer/AddingATemplate.md) was first worked out
here. It grew from the one-pager into a full practice site.

**Page tree.**
- Home (`/`, the one-pager in upstream's order)
- Treatments, with a page per treatment: Porcelain veneers, Dental implants, Clear aligners,
  Gentle whitening, Hygiene and care (what it is, who it suits, steps, time and price, aftercare,
  questions, related treatments, booking with the topic preselected)
- Prices · Your visit · New patients · About the studio · Team
- Journal, with four articles (trial smile, implant or bridge, 3D scan, looking after veneers)
- Questions (the full FAQ by topic) · Book a visit · Image credits · 404

**Archetypes.** hero 10 split, 14 page · statement 10 intro · itemlist 11 treatments · banner 10
· cards 10 process, 11 steps · team 10 portraits · testimonials 10 band · faq 10 list · pricing
10 notes · posts 15 featured, 16 related · contact 11 booking. Core: text, textmedia, form.
Backend layouts `WebconOdera{Home,Page,Article,Error}`.

**JavaScript.** Site bundle `menu slider topic Odera/header Odera/dots Odera/motion` (5.4 KB
gzip). `Odera/motion` loads on demand: `reveal` and `Odera/fill` (the statement inks word by
word) when motion is allowed, and `Odera/pin` with `pin-hero`, `pin-track` and `pin-cards`
(upstream's pinned hero seam, treatment track and stacking visit cards) from 1024 px.

**Images.** 24: the 12 photos Formgong made with AI for the template (MIT, kept byte-identical)
and 12 generated for the treatment, prices, studio and journal pages.

**Departures from upstream.**
- The header lists Treatments, Prices, Your visit, Studio, Journal and FAQ: the inner pages
  replaced upstream's in-page Team / Reviews entries.
- Booking is EXT:form. "Book" links carry `#topic=…` (a fragment, so no cHash and one cache
  entry), and the header button scrolls in-page on pages that have the form.
- The pinned choreography is rebuilt as on-demand modules; phones and reduced motion get
  upstream's static layout. With motion on, the not-yet-inked words of the statement are grey by
  design (axe reports them mid-scroll).

## Ombra

**Upstream:** [xocothemes/ombra](https://github.com/xocothemes/ombra) `3d005a7`, MIT. Demo:
<https://ombra-lemon.vercel.app>.

**Concept.** A dark, ember-lit site for a twelve-seat tasting counter: full-bleed hero, an
ingredient ticker, numbered chapters (Concept, Tasting, Chef, Sala, Reserve) and a framed,
blurred reservation panel.

**Page tree.** Home · Concept (link page to `#concept`) · The tasting menu · The chef · The sala
· Reserve · Image credits · 404. The menu adds pairings and "Around the menu"; the chef page "A
week at the counter"; the sala "Before you come" and private evenings; Reserve the form with six
questions.

**Archetypes.** hero 11 full bleed, 14 page · marquee 10 ticker · split 10 editorial, 11 chef ·
itemlist 10 menu · banner 11 interior · faq 10 list · contact 10 reserve. Core: text, textmedia,
form. One `sys_redirect` row. Backend layouts `WebconOmbra{Home,Page,Error}`.

**JavaScript.** `reveal Ombra/header` (2.5 KB; the header gets its blurred background once scrolled).
The hero entrance and the ticker are CSS.

**Images.** 19: the five author photos (AI-made, MIT, kept), two generated replacements for the
hero and the menu photo (the originals match stock photos; both are denylisted), and 12
generated pictures for the inner pages in the same grade.

**Departures from upstream.**
- New hero and menu photos (licence rule); the Michelin-star SVG and every real restaurant and
  chef name are removed (`text.deny` keeps them out).
- Fictional contact data (+44 20 7946 0140, `house@example.com`, the invented town Valcenere).
- Headline lines are block spans so `text-wrap: balance` works; with reduced motion the ticker
  wraps into balanced rows; the header is solid without JS.
- The fix round after the last review was interrupted (spend limit, 2026-10-24); its edits are
  seeded, but it did not report back. See CHANGELOG.

## Quell

**Upstream:** [formgong/quell-template](https://github.com/formgong/quell-template) v1.0.0
(`2395865`), MIT, with `quell-astro.zip` (Archivo variable, width 62–125). Demo:
<https://quell.formgong.com>.

**Concept.** A concrete-and-shadow portfolio for an architect-engineer: a giant split name over a
vault, a hover timeline of eight buildings, practice and notes, a project form.

**Page tree.** Home · Work, with a page per building (Salt Store, House on the Ridge, Covered
Market, Chapel in the Pines, Bus Station, Water Tower, School Gymnasium, Ferry Terminal) ·
Practice · Notes, with four notes (on thickness, earth, formwork, budgets) · Contact · Image
credits · 404.

**Archetypes.** hero 12 wordmark, 14 page · statement 13 heading, 14 duo · split 10 editorial,
12 practice · itemlist 13 timeline, 120 timeline with names · testimonials 13 pull quote · banner
12 wide caption · facts 11 spec table · gallery 10 grid · posts 12 grid, 16 related · contact 12
enquiry. Core: text, textmedia, form. Backend layouts `WebconQuell{Home,Page,Error}`.

**JavaScript.** `menu topic Quell/header Quell/motion` (3.7 KB). Upstream's scroll script is rebuilt as CSS
scroll-driven animations (the name splits, the nav rises, the photo settles, the timeline fills);
`Quell/header` shows the menu pill once the nav is gone, `Quell/motion` loads `Quell/lines`
(line and word masks) and `reveal` only when motion is allowed. The giant names fit with `cqi`.

**Images.** 59: the 15 author photos (AI-made, MIT) and 44 generated (four per project page, one
per note, four project stages).

**Departures from upstream.**
- Project and note pages are new (upstream is a one-pager).
- Building names on the timeline still appear on hover from 861 px (upstream's design); touch
  screens get static captions, and the Work page lists every building in an index table.
- The fix round after the last review was interrupted (spend limit); its edits are seeded, but
  it did not report back.

## Fernlow

**Upstream:** [formgong/fernlow-template](https://github.com/formgong/fernlow-template) v1.0.0
(`ffd4f9f`), MIT, with `fernlow-astro.zip` (Bricolage Grotesque, Lexend). Demo:
<https://fernlow.formgong.com>.

**Concept.** A warm, playful counselling practice: a giant lower-case wordmark over a sunny room,
a turning badge, tilted sheets in fern, berry and butter, a stack of step cards.

**Page tree.** Home · What we help with · How it works · Team · Fees · FAQ (link page to
`#faq`) · Book a free intro call · Image credits · 404.

**Archetypes.** hero 12 wordmark, 14 page · statement 12 bento · itemlist 12 services · cards 11
steps · team 11 arches · pricing 10 notes · testimonials 11 slider · faq 10 list · contact 11
booking. Core: text, textmedia, form. Backend layouts `WebconFernlow{Home,Page,Error}`.

**JavaScript.** `menu slider topic Fernlow/pick Fernlow/motion` (4.8 KB). `Fernlow/pick` swaps the
services photo for the row you point at, focus or tap; `Fernlow/motion` loads the card stack
(`Fernlow/stack`, `stack-scene`) on demand. Letter rise, badge and floating shapes are CSS; the
curtain and drifting shapes are scroll-driven. The wordmark fits with `27.45cqi`.

**Images.** 17: the 12 author photos (AI-made, MIT) and five generated for the inner pages.

**Departures from upstream.**
- Focus rings turn butter on fern and berry sheets (upstream's berry ring was invisible there).
- `hello@example.com` instead of upstream's address; the 555-01xx number and street stay.
- The fix round after the last review was interrupted (spend limit); its edits are seeded, but
  it did not report back.

## Atelier Kō

**Upstream:** [xocothemes/atelier-ko](https://github.com/xocothemes/atelier-ko) v2.0.0
(`787c4ae`), MIT. Tailwind theme. Demo: <https://atelier-ko-topaz.vercel.app>.

**Concept.** A quiet catalogue of six hand-carved pieces in three timbers: a split hero, a
filterable catalogue, product pages with galleries and spec rows, a studio story.

**Page tree.**
- Home · The Catalogue, with the six product pages (Oken Stool, Arvid Chair, Low Plinth Table,
  Monolith Bench, Halla Shelf, Tora Desk)
- The Studio, with The makers, Materials, Visit the workshop and the Journal (three notes)
- Commissions, with Delivery & returns, Care guide, Questions
- Image credits · 404

**Archetypes.** hero 10 split, 13 product, 14 page · itemlist 14 numbered · cards 13 feature ·
split 10 editorial, 13 feature-spec · facts 10 band · testimonials 13 pull quote · team 14
profiles · faq 10 list · posts 11 rundown, 12 grid, 15 featured, 16 related, 17 listings · cta 10
band, 12 newsletter · contact 12 enquiry. Core: text, textmedia, form. Backend layouts
`WebconAtelierKo{Home,Page,Product,Article,Error}`.

**JavaScript.** `menu reveal sort topic AtelierKo/catalogue` (5.4 KB): two AND-ed chip groups, the ICU
count ("06 pieces shown"), the empty state and `#material=` / `#category=` preselection. The
product gallery is radio labels switched by `:has()` (no JS, arrow keys work).

**Images.** 33: the author's 16 photos (AI-made, MIT) and 17 generated (studio, materials,
journal, page heads, two portraits of fictional makers).

**Departures from upstream.**
- No cart: "Add to cart" became "Enquire about this piece" (Commissions with the piece
  preselected), the header's "Cart 00" became "Enquire".
- Product data lives once, in each product page's hero; listings read it through theme
  TypoScript (`product` database query, `picked` menu), so editors change a price in one place.
- The footer is built from the page tree (`levels = 2`): new pages under Studio or Commissions
  appear without fixed uids.
- Phone tracks (picks, related pieces, commission steps) scroll sideways below 768 px.

## Parley

**Upstream:** [agnilem/parley-astro](https://github.com/agnilem/parley-astro) `50a9056`, MIT
(README and buyer docs extend it to the art, screens and logos). Demo:
<https://parley.startfrom.co>.

**Concept.** A SaaS landing site for an AI agent: painterly desert art behind product screens,
client wordmarks, tabs, a pricing toggle, a comparison table, a blog.

**Page tree.** Home · Workflows, with Lead enrichment, Inbound triage, Ticket triage · Pricing ·
Contact · Blog, with ten posts · Waitlist · Terms & Conditions · Image credits · 404.

**Archetypes.** hero 14 page, 15 painted, 150 centred · logos 10 strip, 11 integrations · cards
13 feature, 15 tiles, 152 feature tiles · tabs 10, 151 pills · split 10 editorial, 15
before/after · statement 154 proof · itemlist 14 numbered · testimonials 12 marquee · team 0 ·
pricing 12 toggle, 153 comparison · faq 10 list · posts 15 featured, 16 related · cta 10 band, 11
image band, 12 newsletter · contact 15 methods. Core: text, textmedia, image, shortcut (sections
reused across pages), form. Backend layouts `WebconParley{Home,Page,Article,Bare,Error}`.

**JavaScript.** `tabs toggle Parley/nav Parley/cards` (3.9 KB). On phones with JS off a twin link with the
burger's look jumps to the footer, which links every page.

**Images.** 64: 22 upstream files kept (art, avatars, mockups, the five fictional client
wordmarks); 24 upstream screens repainted with neutral labels (real product chips, icons and
e-mail domains removed); 8 integration glyphs drawn for this site (the eight real brand icons
never ship); 10 blog covers regenerated in the painted style (upstream's were uncredited
photos). The three Lottie animations are static frames of their closing scene.

**Departures from upstream.**
- No Lottie runtime; no real brand icons; the waitlist confirms in place (the separate
  thank-you page stays as a plain page).
- Marquees and tickers have a pause control (WCAG 2.2.2).
- The fix round after the last review was interrupted (spend limit); its edits are seeded, but
  it did not report back.

## Ocra

**Upstream:** [formgong/ocra-template](https://github.com/formgong/ocra-template) v1.0.0
(`be13b0d`), MIT, with `ocra-astro.zip` (Inter, Inter Tight). Demo: <https://ocra.formgong.com>.

**Concept.** A sunny ceramics studio that sells by message: a giant OCRA wordmark with a citrus
O, an orange facts band, kiln pieces with price tags, and seven forms (order, workshop,
commission, wholesale, feedback, write, letter).

**Page tree.**
- Home · Shop, with Vases, Bowls, Plates and platters, Cups and mugs, Pitchers and jars, Seconds,
  Gift cards
- Workshops, with The Saturday class, The glaze morning, Private evenings
- Commissions · Visit · Journal, with three articles · Questions · Image credits · 404

**Archetypes.** hero 10 split, 12 wordmark, 14 page · marquee 11 pills · statement 12 bento ·
cards 14 product, 16 classes, 17 events · pricing 10 notes, 11 plans · posts 12 grid, 15
featured, 16 related · faq 10 list · cta 10 band, 12 newsletter · contact 13 row, 14 visit.
Core: header, text, textmedia, image, shortcut, form (eight definitions, incl. a gift card form).
Backend layouts `WebconOcra{Home,Page,Error}`.

**JavaScript.** `menu topic reveal Ocra/motion Ocra/form` (5.2 KB). `Ocra/form` reveals the quantity
steppers and text counters and moves focus after a submit; the class booking is a real three-step form whose progress is
rendered on the server. Wordmark at `36cqi`; letters rise and slices turn in CSS.

**Images.** 57: the seven author photos (AI-made, MIT, byte-identical) and 50 generated (single
pieces and shelf groups on the striped beige set, class and studio scenes, hands only).

**Departures from upstream.**
- AA colour tokens: muted grey a shade darker, burnt orange for orange text, ink instead of white
  on the orange band and price tags (the one visible change of the look).
- The orange band pauses on hover or focus and has a keyboard pause switch (a checkbox, no JS);
  with reduced motion it scrolls sideways.
- The commission form's upload zone became a note; "Order this" preselects the piece through
  `#piece=`. Fonts are declared once per family (2 files instead of 4).
- Class dates and firing days are fixed November and December 2026 values.

## Halftone

**Upstream:** [ondelva/astro-theme-halftone](https://github.com/ondelva/astro-theme-halftone)
v1.1.2 (`d389a3d`), the free repository only, MIT. Tailwind theme. Demo:
<https://halftone-free.ondelva.com>.

**Concept.** A photo-led news magazine: a dark cover with a red wordmark over a full-bleed plate,
four desks, articles in three formats (report, brief, photo essay), a colophon.

**Page tree.** Cover · Ports, Transit, Power, Land (desk fronts, 19 articles below them) ·
Colophon · Picture credits (link page to the colophon's credits) · 404.

**Archetypes.** hero 14 page · posts 10 cover plate, 11 rail list, 12 desk block, 13 photo-essay
strip, 15 desk front, 16 related reading, 180 section rows · facts 12 rail · team 12 masthead,
14 byline card. Core: text, shortcut (each article shows its author's byline card from the data
folder). No form element: the site has no forms. Backend layouts
`WebconHalftone{Cover,Desk,Report,Brief,Essay,Page}`.

**JavaScript.** `Halftone/theme` (1.8 KB with the loader; a System → Light → Dark switch) with the shared
`theme-boot.js` so the stored choice applies before first paint. Reading time and desk names come
from theme-local ViewHelpers (`Classes/Components/Halftone/ViewHelpers/`).

**Images.** 25: 19 Wikimedia Commons photos (CC BY 2.0/3.0/4.0, CC0, public domain), each with a
visible credit on its plate and a full table in the colophon, and the theme's six MIT portrait
drawings. No generated images.

**Departures from upstream.**
- Articles are ordinary pages: kicker = `subtitle`, deck = `abstract`, standfirst =
  `description`, byline = `author`, date = `starttime`, photo = `media`; core "Frontend layout"
  is relabelled as the photo's focus.
- No desk pagination, no RSS feed (the footer offers Picture credits), no Pro demo bar, no Astro
  favicon.
- Up to 64rem the cover and desk photos show as a band under the wordmark (upstream's overlay hid
  them on phones and tablets). Desk blocks fill their rows and end with a desk tile.
- The colophon's "Pictures" paragraph is rewritten to the truth (real photos, credited).

## Quiet Pages

**Upstream:** [xocothemes/quietpages](https://github.com/xocothemes/quietpages) v3.0.1
(`dfaf8e3`), MIT (the licence excludes the photos). Tailwind theme. Demo:
<https://quietpages.xocoweb.workers.dev>.

**Concept.** A calm independent journal on writing, design and the slow web: a serif headline
over a misty landscape, essays with covers, sections, contributors, a dark mode and a command
palette search.

**Page tree.** Home · The archive, with eight essays · Sections (Essays, Design, Engineering, Field
Notes, Interviews) · Contributors (Elena March, Samuel Okafor, Mira Iwasaki) · About · Contact ·
Image credits · 404.

**Archetypes.** hero 11 full bleed, 14 page · posts 12 grid, 13 lead, 14 tiles, 180 section
rows, 181 contributor cards, 182 contributor list, 183 latest, 184 archive · itemlist 14
numbered · split 14 about · cta 10 band, 13 subscribe · contact 12 enquiry. Core: text, image,
textmedia, form. Backend layouts `WebconQuietPages{Home,Page,Article,Collection,Error}`.

**JavaScript.** `menu theme filter QuietPages/header QuietPages/more` (5.9 KB). The search
dialog (`/`, Ctrl/Cmd+K) loads on first use; archive search and tags live in the fragment
(`#q=`, `#tag=`). "Keep reading" ranks related essays in Fluid.

**Images.** 18: nine Unsplash covers (credited, incl. the Dane Deaner credit upstream missed),
one Unsplash cover retouched (a café logo removed), four generated replacements (the hero mist
and three contributor portraits that showed real people) and four generated essay figures.

**Departures from upstream.**
- Every essay has its own text (upstream repeated one placeholder body), so reading times differ.
- The essay code sample shows curly quotes: the importer's `curlyQuotes` rule also runs inside
  `<pre>` (known, not fixed).
- The lead essay shows its publication date only (pages have one date field).

## Yoga Fitness

**Upstream:** [Scintillaweb/Yoga-Fitness](https://github.com/Scintillaweb/Yoga-Fitness) `e390960`,
MIT; photos CC0 from pxhere. Demo: <https://yoga-fitness-seven.vercel.app>.

**Concept.** A calm, editorial yoga studio: a meditating figure in tall grass, "GROUND / Soften /
RISE", classes, a timetable, coaches, memberships with a period switch, retreats, stories and a
journal.

**Page tree.** Home · Classes · Schedule (link page to the timetable) · Coaches · Memberships ·
Retreats & Workshops · Journal, with six articles · Contact · About and FAQ (link pages to home's
sections) · Image credits · 404.

**Archetypes.** hero 14 page, 16 inset · statement 15 pillars · cards 11 steps, 16 classes, 17
events · tabs 11 hotspots, 12 schedule · team 14 profiles · pricing 12 toggle · testimonials 11
slider · gallery 12 masonry · faq 10 list · posts 12 grid, 15 featured, 16 related · cta 11 image
band, 12 newsletter · contact 16 info. Core: text, textmedia, form. Backend layouts
`WebconYogaFitness{Home,Page,Article,Error}`.

**JavaScript.** `tabs topic YogaFitness/nav YogaFitness/focus YogaFitness/spots
YogaFitness/stories` (5.9 KB): the phone nav, focus areas as tabs with photo hotspots, and the stories
slider (fades when motion is allowed). Reading time from a theme-local ViewHelper.

**Images.** 41: 31 CC0 pxhere photos as cropped by the author, five generated replacements for
the identifiable faces (two coaches, three member avatars; originals denylisted) and five
generated page-band images.

**Departures from upstream.**
- The header's one-pager anchors Classes, Coaches, Pricing and Retreats open pages of their own.
- The build round was cut off by the spend limit just before its final seed; the integrator's
  seed applied it (the credits page needed `--force` after a killed run left duplicate file
  references).
