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
- Forms are real EXT:form forms: a honeypot, then `StoreSubmission` (one record per submission in
  the site's "Form data" folder), `EmailToReceiver` (example.com placeholders; the site settings
  `webconTemplates.forms.*` set a real inbox) and the theme's `Confirmation`. Stored submissions
  are deleted after 3 months. The definitions are `form_definition` records in the same folder,
  editable in the Forms module, seeded from `Resources/Private/Forms/<Theme>/*.form.yaml`
  ([Developer/Architecture.md](Developer/Architecture.md) §3, forms storage). No uploads.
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
  not counted (237 pages in all, 2 link pages).
- Every form ends with a privacy note in the template's voice: what is stored, for 3 months, and a
  link to the lab operator's privacy page; confirmations say the business is fictional and nobody
  answers. Buttons that book something open a real form and carry the choice in a `#fragment`
  (`#topic=`, `#occasion=`, `#class=` …), never in a query.
- The page tree names each root "Template: <Name> (<vertical>)"; menus, breadcrumbs and the
  browser title keep the template's own home title (`nav_title`, `seo_title`).
- Every variant reads in every tone its theme set offers, and editable headlines wrap at spaces in
  the Visual Editor: checked for all ten on 2026-10-25 (Developer/Architecture.md §4, §9).
- Each site has an "Element library" folder (7900 + rank − 1) for the Visual Editor's "+" panel
  and a "Form data" folder (7920 + rank − 1); a "Templates" divider (7910) sits above the ten roots
  in the page tree. All ten libraries are written: 102 demo records, one per archetype a theme set
  keeps, each a new example in the template's voice (counts and groups per template below).
- Each home page ends with a quiet thank-you to the template's author above the footer (core text,
  variant "Note", layout 90, in the theme's small print): the template's name and author, a link to
  the MIT licence at the pinned upstream commit or tag, "Original on GitHub", the upstream
  copyright line and a link to the image credits.

| Template | Vertical | Lab URL (`/templates/…`) | Root | Pages | Locale |
|---|---|---|---|---|---|
| [Odera](#odera) | esthetic dental studio | `odera/` | 7000 | 21 | en-US |
| [Ombra](#ombra) | fine-dining tasting counter | `ombra/` | 7010 | 19 (+1 link page) | en-GB |
| [Quell](#quell) | architect and engineer portfolio | `quell/` | 7020 | 22 | en-GB |
| [Fernlow](#fernlow) | therapy practice | `fernlow/` | 7030 | 24 | en-US |
| [Atelier Kō](#atelier-kō) | furniture workshop and catalogue | `atelier-ko/` | 7040 | 22 | en-US |
| [Parley](#parley) | SaaS / AI agent | `parley/` | 7050 | 26 | en-US |
| [Ocra](#ocra) | ceramics studio and workshops | `ocra/` | 7060 | 22 | en-GB |
| [Halftone](#halftone) | photo-led news magazine | `halftone/` | 7070 | 26 (+1 link page) | en-GB |
| [Quiet Pages](#quiet-pages) | independent journal | `quiet-pages/` | 7080 | 24 | en-GB |
| [Yoga Fitness](#yoga-fitness) | yoga studio | `yoga-fitness/` | 7090 | 31 | en-US |

**Forms per template.** Definitions (seed source → `form_definition` records), the Form data
folder that holds the definitions and the submissions, the subject line `EmailToReceiver` sends.

| Template | Form data folder | Definitions (`Resources/Private/Forms/<Theme>/`) | Mail subject |
|---|---|---|---|
| Odera | 7920 | `booking` (`oderaBooking`, /book and the booking sections) | "Odera: visit request from {name}" |
| Ombra | 7921 | `reservation` (`ombraReservation`, /reserve) | "Ombra: table request from {name}" |
| Quell | 7922 | `project` (`quellProject`, /contact) | "Quell: project enquiry from {name}" |
| Fernlow | 7923 | `booking` (`fernlowBooking`, /book) | "Fernlow: intro call request from {name}" |
| Atelier Kō | 7924 | `enquiry` (/commissions), `newsletter` (footer band) | "Atelier Kō: enquiry from {name}", "… newsletter sign-up {email}" |
| Parley | 7925 | `contact` (/contact), `waitlist` (/waitlist) | "Parley: message from {first-name}", "… waitlist sign-up {email}" |
| Ocra | 7926 | `order`, `workshop` (three steps), `commission`, `wholesale`, `feedback`, `write`, `letter`, `giftcard` | "Ocra: order request from {name}" … |
| Halftone | 7927 | none (the folder stays empty) | — |
| Quiet Pages | 7928 | `contact` (/contact), `newsletter` (home band) | "Quiet Pages: note from {name}", "… newsletter sign-up {email}" |
| Yoga Fitness | 7929 | `trial` (first visit), `contact` (/contact), `newsletter` (band) | "Yoga Fitness: free class request from {name}" … |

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

**Images.** 26: the 12 photos Formgong made with AI for the template (MIT, kept byte-identical),
12 generated for the treatment, prices, studio and journal pages and 2 for the element library
(a portrait of a fictional third dentist, an evening lounge photo).

**Element library** (folder 7900, `mapping.yaml` `library:`, labels
`Resources/Private/Language/Library/odera.xlf` + de). Eleven demo records, one per archetype, in
Odera's voice and new to the site: a page band "Gentle whitening in one visit" (hero 14), the
whitening rule as the approach sentence (statement 10), two care visits with facts and booking
links (itemlist 11), "Open late on Thursdays" over the evening lounge (banner 10), an aligner
journey in three framed steps (cards 10), a third dentist, Dr. Teodor Lind (team 10), three whitening
reviews (testimonials 10), three whitening questions (faq 10), Thursday evening bookings with the
booking form (contact 11), whitening fees in two groups (pricing 10) and read-next cards (posts 16).
Picker groups in Odera's words: Openings, Treatments, Studio, Patients, Book a visit, Journal.

**Library, forms, pages.** 11 element library records in folder 7900. Picker groups: Openings,
Treatments, Studio, Patients, Book a visit, Journal. Forms: `booking`; definitions and submissions
in the Form data folder 7920. 21 pages.

**Departures from upstream.**
- The header lists Treatments, Prices, Your visit, Studio, Journal and FAQ: the inner pages
  replaced upstream's in-page Team / Reviews entries.
- Booking is EXT:form. "Book" links carry `#topic=…` (a fragment, so no cHash and one cache
  entry), and the header button scrolls in-page on pages that have the form.
- The pinned choreography is rebuilt as on-demand modules; phones and reduced motion get
  upstream's static layout. The statement's word fill starts from the theme's muted grey instead
  of upstream's 20 % ink (1.5:1), so every word reads at AA before, while and after it inks, in
  every tone. The hero address is wiped at the opening photo's edge like the headline (a clip from
  the seam `Odera/pin-hero` sets), never faded: it reads in full ink or is not drawn (upstream let
  it linger at a third of its strength over the photo).
- Every section reads in all four tones the backend offers (ivory, sand, charcoal, ultramarine),
  the booking form and the visit cards on ivory included (QA round, 2026-10-25).

## Ombra

**Upstream:** [xocothemes/ombra](https://github.com/xocothemes/ombra) `3d005a7`, MIT. Demo:
<https://ombra-lemon.vercel.app>.

**Concept.** A dark, ember-lit site for a twelve-seat tasting counter: full-bleed hero, an
ingredient ticker, numbered chapters (Concept, Tasting, Chef, Sala, Reserve) and a framed,
blurred reservation panel. It grew from the one-pager into a restaurant site with the pages a
guest reads before booking.

**Page tree.** 19 pages and one link page.
- Home (`/`, the one-pager in upstream's order) · Concept (link page to `#concept`)
- The tasting menu (one section per movement: producer, technique and the glass beside it; "Around
  the menu"), with The vegetarian menu · Wine & pairings
- The chef (the five cooks at the pass, learning fire, a week at the counter), with Join the
  kitchen · The room (`/sala`)
- Private dining & events · Gift vouchers · Growers
- Journal, with three notes (A day's drive, How the fire is built, Why twelve seats)
- Visit · Reserve · Questions · Image credits · 404

The header keeps upstream's five entries; the footer lists every first-level page (the evening,
then the house and the visit). Inner pages use unnumbered eyebrows: home's 01–05 stay on home.

**Archetypes.** hero 11 full bleed, 14 page · marquee 10 ticker · split 10 editorial, 11 chef ·
itemlist 10 menu · banner 11 interior · posts 15 featured, 16 related · faq 10 list · contact 10
reserve. Core: text, textmedia, form; a `sys_redirect` record in the data folder sends `/concept`
to `#concept` (307). Backend layouts `WebconOmbra{Home,Page,Article,Error}`.

**JavaScript.** `reveal topic Ombra/header` (3.5 KB). `Ombra/header` gives the bar its blurred
background once scrolled and closes the native `<details>` phone menu (link, outside click, focus
leaving, Escape); `topic` preselects the reservation's occasion from `#occasion=` (private
evenings, gift vouchers). The hero entrance and the ticker are CSS.

**Images.** 41 (three of them for the element library): the five author photos (AI-made, MIT, kept), two generated replacements for the
hero and the menu photo (the originals match stock photos; both are denylisted) and 31 generated
pictures for the inner pages in the same smoky, ember-lit grade (courses, the pass, the room, the
lane door, growers' crates; no faces).

**Library, forms, pages.** 8 element library records in folder 7901, each new to the site: white
truffle shaved at the counter (hero 14), the winter larder ticker (marquee 10), six chairs by the
bread oven (split 10), five pours for the cold months (itemlist 10), the longest night (banner 11),
December at the counter with the reservation form (contact 10), cooking around allergies (faq 10)
and three notes before you come (posts 16); the banner's photo is cropped on its file reference
(a lit candle sat behind the caption). Picker groups: Concept, Tasting, Sala, Reserve, Journal.
Forms: `reservation`; definitions and submissions in the Form data folder 7921. 19 pages.

**Forms.** `reservation.form.yaml` (`ombraReservation`): name, e-mail, phone, date, guests,
seating, occasion and a note for the kitchen. Reserve and every inner page's closing band lead to
it.

**Departures from upstream.**
- New hero and menu photos (licence rule); the Michelin-star SVG and every real restaurant and
  chef name are removed (`text.deny` keeps them out).
- Fictional contact data (+44 20 7946 0140, `house@example.com`, the invented town Valcenere).
- Headline lines are block spans so `text-wrap: balance` works; with reduced motion the ticker
  wraps into balanced rows; the header is solid without JS.
- Pages beyond the one-pager (menu by movement, wine, journal, visit, private dining, vouchers,
  growers, questions) are new; their sections reuse Ombra's own parts (frames, mono meta lines,
  ember rules).

## Quell

**Upstream:** [formgong/quell-template](https://github.com/formgong/quell-template) v1.0.0
(`2395865`), MIT, with `quell-astro.zip` (Archivo variable, width 62–125). Demo:
<https://quell.formgong.com>.

**Concept.** A concrete-and-shadow portfolio for an architect-engineer: a giant split name over a
vault, a hover timeline of eight buildings, practice and notes, a project form.

**Page tree.** 22 pages.
- Home (`/`, the one-pager) · Work, with a page per building (Salt Store, House on the Ridge,
  Covered Market, Chapel in the Pines, Bus Station, Water Tower, School Gymnasium, Ferry Terminal:
  spec band, the story, a gallery, what it is made of, more work, next step)
- Practice, with Services, People and Awards and publications
- Notes, with four notes (on thickness, earth, formwork, budgets)
- Contact · Image credits · 404

**Archetypes.** hero 12 wordmark, 14 page · statement 13 heading, 14 duo · split 10 editorial,
12 practice · itemlist 13 timeline, 120 timeline with names · testimonials 13 pull quote · banner
12 wide caption · facts 11 spec table · gallery 10 grid · team 14 profiles · posts 12 grid, 16
related · contact 12 enquiry. Core: text, textmedia, form. Backend layouts
`WebconQuell{Home,Page,Error}`.

**JavaScript.** `menu topic Quell/header Quell/motion` (3.7 KB). Upstream's scroll script is
rebuilt as CSS scroll-driven animations (the name splits, the nav rises, the photo settles, the
timeline fills); `Quell/header` shows the menu pill once the nav is gone, `Quell/motion` loads
`Quell/lines` (line and word masks) and `reveal` only when motion is allowed. The giant names fit
with `cqi`.

**Images.** 75 (three for the element library): the 15 author photos (AI-made, MIT) and 57 generated in their cool, overcast
look: three or four per project page, one per note, the practice stages and the four services,
bands for Services, People, Awards and Notes, and four black-and-white portraits of the fictional
team.

**Library, forms, pages.** 11 element library records in folder 7902, each new to the site: the
Pavilion in the Garden (hero 14), keeping a 1960s gym (statement 14), a fifth of the weight (split
10), models first (itemlist 120), from the school (testimonials 13), a lecture on tour (banner 12),
the footbridge over the Tâmega (facts 11), a lecture invitation with the project form (contact 12),
before it meets the river (gallery 10), keeping an old hall (posts 16) and the year's student (team
14). Picker groups: Openings, Work, Practice and notes, Contact. Forms: `project`; definitions and
submissions in the Form data folder 7922. 22 pages.

**Forms.** `project.form.yaml` (`quellProject`): name, e-mail, what you are building (chips),
where, when and the project. Project and service pages preselect the chip through `#project=`.

**Departures from upstream.**
- Project, practice and note pages are new (upstream is a one-pager); the timeline items and the
  Work index rows link to the project pages.
- Building names on the timeline still appear on hover from 861 px (upstream's design); touch
  screens get static captions, and the Work page lists every building in an index table.
- Placeholders keep upstream's look but are darker (upstream's 22 % grey failed AA).

## Fernlow

**Upstream:** [formgong/fernlow-template](https://github.com/formgong/fernlow-template) v1.0.0
(`ffd4f9f`), MIT, with `fernlow-astro.zip` (Bricolage Grotesque, Lexend). Demo:
<https://fernlow.formgong.com>.

**Concept.** A warm, playful counselling practice: a giant lower-case wordmark over a sunny room,
a turning badge, tilted sheets in fern, berry and butter, a stack of step cards.

**Page tree.** 24 pages.
- Home (`/`, the one-pager in upstream's order)
- What we help with, with Anxiety and stress, Low mood, Couples therapy, Grief and loss, Burnout
  and work stress, Online sessions (what it can feel like, how the practice works with it, who you
  might see, questions, the safety note, a booking band)
- How it works · Team, with a page per therapist (Nadia Brennan, Tomás Ferreira, Ruth Adeyemi,
  Ivo Lindqvist) · Fees and insurance · Frequently asked questions (every question, by topic)
- Resources, with three articles (nights, being there for someone, writing it down)
- Book a free intro call · Accessibility and safeguarding · Image credits · 404

**Archetypes.** hero 12 wordmark, 14 page · statement 12 bento · itemlist 12 services · cards 11
steps · team 11 arches · pricing 10 notes · testimonials 11 slider · faq 10 list · posts 12 grid,
16 related · cta 10 band (the safety note: one element in the data folder, shown through
shortcuts) · contact 11 booking. Core: text, textmedia, shortcut, form. Backend layouts
`WebconFernlow{Home,Page,Error}`.

**JavaScript.** `menu slider topic Fernlow/pick Fernlow/motion` (4.8 KB). `Fernlow/pick` swaps the
services photo for the row you point at, focus or tap; `Fernlow/motion` loads the card stack
(`Fernlow/stack`, `stack-scene`) on demand. Letter rise, badge and floating shapes are CSS; the
curtain and drifting shapes are scroll-driven. The wordmark fits with `27.45cqi`.

**Images.** 39 (three for the element library): the 12 author photos (AI-made, MIT) and 24 generated in the same golden-hour
interior look (the four therapists' rooms, one picture per area of work, the resources and the
practice's rooms; no faces).

**Library, forms, pages.** 11 element library records in folder 7903, each new to the site: Thursday
evening groups (hero 14), the group room (statement 12), groups and short courses (itemlist 12), a
first session as a couple (cards 11), who leads the group (team 11), group fees (pricing 10), after
the group (testimonials 11), what stays private (faq 10), asking about a place with the booking form
(contact 11), reading for grief (posts 16) and when Thursday feels too far away (cta 10). Picker
groups: Welcome, How we help, The people, Questions and safety, Next steps. Forms: `booking`;
definitions and submissions in the Form data folder 7923. 24 pages.

**Forms.** `booking.form.yaml` (`fernlowBooking`): the topic as sticky notes and the meeting
format as chips (radios), name, e-mail, phone, best time and a note. "Book" links on the area and
therapist pages carry `#topic=`.

**Departures from upstream.**
- Focus rings turn butter or ink on fern, berry and sun sheets (upstream's berry ring was
  invisible there). Tones are offered only where the skin draws them (services, posts and the
  safety note keep the default).
- The hand-drawn underline spans any phrase: upstream's dash (`stroke-dasharray: 1` on a
  non-scaling stroke) ended after 300 px, so the line is drawn with a `clip-path` instead.
- `hello@example.com` instead of upstream's address; the 555-01xx number and street stay.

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

**Images.** 36 (three for the element library): the author's 16 photos (AI-made, MIT) and 17 generated (studio, materials,
journal, page heads, two portraits of fictional makers).

**Library, forms, pages.** 11 element library records in folder 7904, each new to the site: the
Ekdal Dining Bench (hero 13), three pieces in oak (posts 12), board 117 set aside (split 13), the
open workshop day at a glance (facts 10) and in cards (cards 13), a walnut top's first year
(itemlist 14), two winters later (testimonials 13), a table from the same boards (cta 10),
furnishing a whole room with the enquiry form (contact 12), benches at the table (faq 10) and a new
apprentice (team 14). Picker groups: Catalogue, Studio, Commissions. Forms: `enquiry`, `newsletter`;
definitions and submissions in the Form data folder 7924. 22 pages.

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

**Page tree.** 26 pages.
- Home (`/`) · Workflows, with Lead enrichment, Inbound triage, Ticket triage · Pricing
- Customers (three stories with results) · Security & privacy · Changelog (`/release-notes`)
- Contact · Blog, with ten posts · About
- Waitlist · Terms & Conditions · Image credits · 404

The header keeps upstream's entries; only Workflows opens a dropdown (an entry with more than five
subpages, the blog, does not). Customers, Security, Changelog and About are in the footer's
Company column, which lists every page below the root.

**Archetypes.** hero 14 page, 15 painted, 150 centred · logos 10 strip, 11 integrations · cards
13 feature, 15 tiles, 152 feature tiles · tabs 10, 151 pills · split 10 editorial, 15
before/after · statement 154 proof · itemlist 14 numbered · testimonials 12 marquee · team 0
(data folder) · pricing 12 toggle, 153 comparison · faq 10 list · posts 15 featured, 16 related ·
cta 10 band, 11 image band, 12 newsletter · contact 15 methods. Core: text, textmedia, image,
shortcut (logos and the call to action are shared from the data folder), form. Backend layouts
`WebconParley{Home,Page,Article,Bare,Error}`.

**JavaScript.** `tabs toggle Parley/nav Parley/cards` (3.9 KB). On phones with JS off a twin link
with the burger's look jumps to the footer, which links every page.

**Images.** 65 on the pages, plus three generated for the element library. From the template: 19 unchanged (art, avatars, mockups), 19 adapted (product
screens repainted with neutral labels and without real product chips, icons or e-mail domains;
the five fictional client wordmarks joined into one SVG each; larger avatar files; the 404 mosaic
scaled) and 3 static end frames of the Lottie animations. Made for this site: 8 neutral
integration glyphs (the eight real brand icons never ship), 10 blog covers regenerated in the
painted style (upstream's were uncredited photos) and 6 generated paintings for the new pages
(Security, Changelog, About and the three customer stories).

**Library, forms, pages.** 14 element library records in folder 7905, each new to the site: call
notes as a second product line: the hero, the call tools (logos 11), three kinds of call (cards 15),
one call, three jobs (tabs 10), reps who stopped typing (testimonials 12), forty reps, one way of
writing up (split 10), the handover call cancelled (statement 154), per-seat pricing (pricing 12),
where calls are kept (faq 10), the closing call to action (cta 11), a demo booking with the contact
form (contact 15), read-next posts (posts 16), call recording terms (itemlist 14) and the hosts of a
live session (team). Picker groups: Openings, Product tour, Customer proof, Pricing & questions, Get
started, Company & blog. Forms: `contact`, `waitlist`; definitions and submissions in the Form data
folder 7925. 26 pages.

**Forms.** `contact.form.yaml` (`parleyContact`: first name, work e-mail, company, message) and
`waitlist.form.yaml` (`parleyWaitlist`: e-mail), which confirms in place.

**Departures from upstream.**
- No Lottie runtime; no real brand icons; the separate waitlist thank-you page stays a plain page.
- Marquees and tickers have a pause control (WCAG 2.2.2).
- The changelog lives at `/release-notes`: TYPO3's `.htaccess` answers 403 for a path ending in
  `changelog`.
- The "minimal vs. maximal" comparison is a real table in the post body; section numbers use an
  AA grey (upstream's was 3.1:1); links without a ring of their own get a burnt-orange focus ring.
- Phones load 1024/480 px copies of the two painted CSS backgrounds.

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

**Images.** 59 (two for the element library): the seven author photos (AI-made, MIT, byte-identical) and 50 generated (single
pieces and shelf groups on the striped beige set, class and studio scenes, hands only).

**Library, forms, pages.** 9 element library records in folder 7906, each new to the site: the raku
weekend (hero 10), glaze-test notes (marquee 11), nothing goes to waste (statement 12), the
breakfast set (cards 14), kids' clay afternoons (pricing 11), gifts under €40 (posts 12), booking a
Wednesday with the workshop form (contact 13), the kiln opening (cta 10) and questions before the
raku weekend (faq 10). Picker groups: The studio, Shelves and classes, Ask us. Forms: `order`,
`workshop`, `commission`, `wholesale`, `feedback`, `write`, `letter`, `giftcard`; definitions and
submissions in the Form data folder 7926. 22 pages.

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
14 byline card · banner 12 the picture · gallery 11 photo essay · statement 10 editor's note ·
contact 15 tip line (the last four are offered to editors and shown in the element library; no
page uses them). Core: text, shortcut (each article shows its author's byline card from the data
folder). No form element: the site has no forms, and the tip line's form relation is disabled. Backend layouts
`WebconHalftone{Cover,Desk,Report,Brief,Essay,Page}`.

**JavaScript.** `Halftone/theme` (1.8 KB with the loader; a System → Light → Dark switch) with the shared
`theme-boot.js` so the stored choice applies before first paint. Reading time and desk names come
from theme-local ViewHelpers (`Classes/Components/Halftone/ViewHelpers/`).

**Images.** 31: 19 Wikimedia Commons photos (CC BY 2.0/3.0/4.0, CC0, public domain), each with a
visible credit on its plate and a full table in the colophon, the theme's six MIT portrait
drawings and, for the element library, one of them mirrored and recoloured. The pages carry no
generated image; the element library's special issue shows Ennerholm, an island that does not
exist, so its picture and its photo essay use 5 generated images, each marked "Generated image
(GPT Image 2.5), not a photograph" beside it and listed last in the colophon's credits.

**Library, forms, pages.** 8 element library records in folder 7907, each new to the site and all
from one special issue: one night on Ennerholm (hero 14), island crossings (posts 13), the island
line in figures (facts 12), a new stringer (team 14), the surge watch on the dike as the picture
(banner 12), the last ferry, "The 23:40", in four pictures (gallery 11), the editor's note on why
one island (statement 10) and the news desk's tip line (contact 15). Picker groups: Copy desk,
Picture desk, Masthead, News desk. The four added on 2026-10-25 use only the free edition's own
parts (label box, plate-head type, mono figcaption, rules, `.article-body`, the byline card),
nothing of Halftone Pro. Forms: none; definitions
and submissions in the Form data folder 7927 (empty). 26 pages.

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

**Images.** 19 (one generated for the element library): nine Unsplash covers (credited, incl. the Dane Deaner credit upstream missed),
one Unsplash cover retouched (a café logo removed), four generated replacements (the hero mist
and three contributor portraits that showed real people) and four generated essay figures.

**Library, forms, pages.** 6 element library records in folder 7908, each new to the site: a series
of slow letters (hero 14), a reading list on paper, thread and type (posts 12), a conversation with
a typesetter (split 14), how an interview is edited (itemlist 14), the Sunday letter every other
week with the newsletter form (cta 13) and the letters page with the contact form (contact 12).
Picker groups: Openings, Writing, The magazine, Letters. Forms: `contact`, `newsletter`; definitions
and submissions in the Form data folder 7928. 24 pages.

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

**Page tree.** 31 pages.
- Home (`/`, the one-pager in upstream's order)
- Classes, with Vinyasa Flow, Hatha Foundations, Yin & Restore, Prenatal Care, Breathwork Lab,
  Power & Balance and Your First Class (what to expect, how the hour unfolds, questions, a free
  class)
- Schedule · Coaches, with a page per coach (Maya Collins, Arjun Mehta, Sofia Lindqvist, Walter
  Greene) · Memberships
- Retreats & Workshops, with Coastal Reset Weekend and New Year Mountain Retreat
- Journal, with six articles · Contact · About · FAQ · Image credits · 404

**Archetypes.** hero 14 page, 16 inset · statement 15 pillars · split 14 about · cards 11 steps,
16 classes, 17 events · tabs 11 hotspots, 12 schedule · team 14 profiles · pricing 12 toggle ·
testimonials 11 slider · gallery 12 masonry · faq 10 list · posts 12 grid, 15 featured, 16 related
· cta 11 image band, 12 newsletter · contact 11 booking, 16 info. Core: text, textmedia, form.
Backend layouts `WebconYogaFitness{Home,Page,Article,Error}`.

**JavaScript.** `tabs topic YogaFitness/nav YogaFitness/focus YogaFitness/spots
YogaFitness/stories` (5.9 KB): the phone nav, focus areas as tabs with photo hotspots, the stories
slider (fades when motion is allowed) and the form preselection (`#class=`, `#topic=`). Reading
time from a theme-local ViewHelper.

**Images.** 67 (three generated for the element library): 31 CC0 pxhere photos as cropped by the author, five generated replacements for
the identifiable faces (two coaches, three member avatars; originals denylisted) and 28 generated
in the same warm, faded look (bands for the classes, coaches, retreats, schedule, about and FAQ,
the studio, private sessions).

**Library, forms, pages.** 13 element library records in folder 7909, each new to the site: Yoga for
Moms, a postnatal course with the babies on the mat (hero 14, split 14, testimonials 11 and the free
class with the trial form, contact 11), your first month (statement 15), November at the studio
(cards 17), between the holidays (tabs 12), the Tuesday coaches (team 14), class passes (pricing
12), sunrise on the pier (gallery 12), beginner questions (faq 10), before your second class (posts
16) and Saturday at sunrise (cta 12). Picker groups: Openings, Classes, Studio, Book a class,
Members, Journal. Forms: `trial`, `contact`, `newsletter`; definitions and submissions in the Form
data folder 7929. 31 pages.

**Forms.** Three: `trial.form.yaml` (`yogaFitnessTrial`: a free first class: name, e-mail, class,
best time, a note for the coach) on Your First Class, which every "Try … free" button opens with
the class in `#class=`; `contact.form.yaml` (`yogaFitnessContact`, with a topic) and
`newsletter.form.yaml` (`yogaFitnessNewsletter`).

**Departures from upstream.**
- The header's one-pager anchors (Classes, Schedule, Coaches, Pricing, Retreats, Journal) open
  pages of their own; About and FAQ are pages too.
- Focus rings are ink (upstream's sand ring is 1.96:1 on white), form fields get a 3:1 boundary,
  the active hotspot pings twice instead of forever, the closing band's scrolling words pause
  under the pointer and with a switch. Toned sections offer only the tones the skin draws.
- Five journal articles in rows of three would leave an empty cell: the last two share the row.
