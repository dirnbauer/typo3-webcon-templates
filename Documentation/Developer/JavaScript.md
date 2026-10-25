# JavaScript runtime

Contract §10 in one sentence: every page reads completely without JavaScript;
the little that remains after native HTML (`<details>`, `<dialog>`, popover,
`commandfor`) and CSS (scroll-snap, `:has()`, keyframes, scroll-driven
animations) is a set of tiny, idempotent ES modules wired by `data-tpl-*`
attributes. No framework, no build step, no upstream runtime, no inline script.

```
Resources/Public/Js/
  boot.js                 loader (ES module)
  theme-boot.js           classic <head> script, only for the theme module
  modules/<name>.js       shared modules (this file)
Resources/Public/Themes/<Theme>/Js/<name>.js   theme-only modules, same contract
Tests/JavaScript/         node --test suite + dom-shim.mjs
```

## Loading

The theme's page layout loads the loader once:

```html
<f:asset.script identifier="webcon-templates-boot" type="module"
    src="EXT:webcon_templates/Resources/Public/Js/boot.js"/>
```

and the `<body>` names the modules the site uses:

```html
<body data-tpl-template="odera" data-tpl-modules="menu slider topic reveal">
```

The body tag comes from TypoScript (`page.bodyTagCObject`, contract §11). Keep
the list in the theme set, either literally in the theme's body tag or as the
site setting `webconTemplates.jsModules: 'menu slider topic reveal'` that the
base set writes into the body tag. Both spellings are what the per-site budget
test looks for (below).

Tokens: `name` loads `Js/modules/name.js`; `Theme/name` loads
`Themes/<Theme>/Js/name.js` (UpperCamel theme, lower-case file). Anything else
is ignored with a console warning, so a body attribute can never import an
arbitrary URL. Module URLs inherit `boot.js`'s cache-busting query, so a
changed module ships together with a touched `boot.js` (or a cache flush).

`boot.js` then

1. adds `html.tpl-js` at once (CSS that needs JS goes under `.tpl-js`) and
   `html.tpl-edit` when the page runs inside the Visual Editor (`window.veInfo`) or is an
   element library preview (`<html class="tpl-preview">`, Architecture.md §7), so motion
   modules stay still there;
2. imports every listed module in parallel and calls its `init(document)`;
   a failing module logs and leaves the others running;
3. re-runs every `init()` when the Visual Editor posts `ve_reloadFrames`
   (or the `{type: 'reloadFrames'}` shape Astryx listens for), on a document
   event `new CustomEvent('tpl:init', {detail: {root}})`, and via
   `window.tplInit(root)` (handy in Playwright).

The Visual Editor itself reloads its frames on `reloadFrames`
(`visual-editor/Resources/Public/JavaScript/Backend/reload-all-child-frames.js`),
so a fresh page load is the normal path; the listeners cover content that is
swapped in place. Moved nodes keep their listeners.

## Module contract

- An ES module that exports `init(root = document)`.
- Idempotent: a module-level `WeakSet` remembers bound nodes, so `init()` can
  run any number of times and on any sub-tree (`root` itself is checked too).
- Reads configuration from `data-tpl-<module>-*` attributes; never builds
  markup with `innerHTML`, never `eval`; text it shows comes from the server
  (XLIFF 2.0 + ICU, contract §8) through data attributes.
- Controls that make no sense without JS ship with the `hidden` attribute and
  are revealed by the module (slider buttons, filter controls, theme, copy,
  share), so a JS-off page has no dead buttons.
- Respects `prefers-reduced-motion` wherever it moves something.
- Guards every `localStorage` access with `try/catch`.
- ASCII source, a header comment, ≤ 1 KB gzip as shipped (see Budgets).

## Modules

### reveal

```html
<section data-tpl-reveal>…</section>
```

Sets `data-tpl-reveal-state="out"` on elements below the fold and `"in"` when
they scroll into view (IntersectionObserver, as soon as a pixel shows).
Elements already in view start `"in"`. Nothing is armed without `html.tpl-js`,
inside the Visual Editor, under reduced motion or without IntersectionObserver;
switching to reduced motion or printing reveals everything. The theme CSS owns
the look:

```css
.tpl-js [data-tpl-reveal-state] { transition: opacity .6s, translate .6s; }
.tpl-js [data-tpl-reveal-state="out"] { opacity: 0; translate: 0 1.5rem; }
```

### menu

```html
<button type="button" data-tpl-menu-open="site-menu" aria-controls="site-menu"
        aria-haspopup="dialog" commandfor="site-menu" command="show-modal">Menu</button>
<dialog id="site-menu" aria-label="Menu" data-tpl-menu-wide="(min-width: 64rem)">
  <button type="button" data-tpl-menu-close commandfor="site-menu" command="close">Close</button>
  <nav>…links…</nav>
</dialog>
```

Opens the dialog with `showModal()`: the page behind becomes inert and Escape
closes it natively. The close button, any link inside (one-page anchors), a
click on the backdrop and growing past `data-tpl-menu-wide` close it. Focus
returns to the opener, every opener's `aria-expanded` follows and
`html.tpl-menu-open` is set while open (scroll lock hook). `commandfor` +
`command` make the opener work without JS in browsers with invoker commands;
the module cancels the native command and does the same with the extra
behaviour. For JS-off browsers without invoker commands, keep the header nav
reachable (e.g. the full list on wide screens and in the footer).

### slider

```html
<div data-tpl-slider>
  <ul data-tpl-slider-track tabindex="0" aria-label="Reviews">        <!-- CSS scroll-snap -->
    <li data-tpl-slider-label="{f:translate(key: '…:slider.position', arguments: {current: i.cycle, total: i.total})}"
        role="group" aria-roledescription="slide" aria-label="…same text…">…</li>
  </ul>
  <button type="button" data-tpl-slider-prev hidden>Previous</button>
  <button type="button" data-tpl-slider-next hidden>Next</button>
  <p data-tpl-slider-counter aria-live="polite" hidden></p>
</div>
```

Prev/next scroll the track by one slide (`smooth`, `auto` under reduced
motion; scroll-snap aligns). The current slide is the one nearest the track's
start edge; buttons get `disabled` at either end. The counter shows the current
slide's `data-tpl-slider-label`, which the server formats with ICU named
arguments (`{current} of {total}` in XLIFF), else the counter's
`data-tpl-slider-format` with `{current}`/`{total}` filled in. JS off: a
swipeable, keyboard-scrollable row.

### tabs

Anchor baseline (all panels visible, links jump):

```html
<div data-tpl-tabs>
  <div data-tpl-tablist aria-label="Plans">
    <a href="#tab-team" data-tpl-tab>Team</a> <a href="#tab-solo" data-tpl-tab>Solo</a>
  </div>
  <section id="tab-team">…</section> <section id="tab-solo">…</section>
</div>
```

Radio baseline (CSS `:has(:checked)` shows the panel): the trigger is the
`<label for>` with `data-tpl-tab="<panel id>"`; the module keeps the radio
checked, so the CSS keeps working, and takes the radios out of the tab order.
A trigger names its panel by `aria-controls`, `href="#id"` or
`data-tpl-tab="id"`. JS adds `role=tablist/tab/tabpanel`, `aria-selected`,
`aria-controls`/`aria-labelledby`, roving `tabindex`, hides inactive panels and
handles ArrowLeft/Right (Up/Down with `aria-orientation="vertical"`), Home and
End with wrap-around (automatic activation). A `#panel` hash selects that tab.
Nested tab groups are independent.

### filter (+ icu)

```html
<div data-tpl-filter>
  <div data-tpl-filter-controls hidden>
    <button type="button" data-tpl-filter-chip="" aria-pressed="true">All</button>
    <button type="button" data-tpl-filter-chip="chairs" aria-pressed="false">Chairs</button>
    <input type="search" data-tpl-filter-search aria-label="Search the catalogue">
  </div>
  <p data-tpl-filter-count aria-live="polite"
     data-tpl-filter-pattern="{f:translate(key: 'LLL:…/Themes/atelier_ko.xlf:catalogue.count')}">
     {f:translate(key: 'LLL:…/Themes/atelier_ko.xlf:catalogue.count', arguments: {count: total})}</p>
  <ul>
    <li data-tpl-filter-item data-tpl-filter-tags="chairs oak" data-tpl-filter-price="245">…</li>
  </ul>
  <p data-tpl-filter-empty hidden>Nothing matches.</p>
</div>
```

Chips are single-choice toggle buttons (`""` = all; the server may pre-press
one). Search matches all words, case- and accent-insensitive, against
`data-tpl-filter-text` or the item's text. Non-matching items get `hidden`.
The count uses the raw ICU pattern: `f:translate` **without** arguments returns
the XLIFF text unformatted, and `modules/icu.js` picks the plural branch with
`Intl.PluralRules` (exact `=n` first, `#` = localised number; flat branches
only, no nested arguments). The same XLIFF unit renders the server-side first
count with named arguments. Each change dispatches a bubbling `tpl:filter`
event (`detail: {tag, shown}`), the hook for URL sync or analytics-free
extras in a theme module.

### sort

```html
<select data-tpl-sort aria-label="Sort">
  <option value="">Featured</option>
  <option value="price">Price, low to high</option>
  <option value="-price">Price, high to low</option>
  <option value="title">Name</option>
</select>
```

Lives inside a `[data-tpl-filter]` root and reorders its
`[data-tpl-filter-item]`s by `data-tpl-filter-<field>`: numeric when both
values are numbers, else `localeCompare` in the page language; `-field`
descends, `""` restores source order. Separate from `filter` so sites without
sorting do not ship it.

### lightbox

```html
<div data-tpl-lightbox>
  <a href="/fileadmin/…/large.webp" data-tpl-lightbox-item data-tpl-lightbox-caption="Photo: …">
    <img src="…thumb…" alt="A bowl on linen"></a>
  <dialog data-tpl-lightbox-dialog aria-label="Image viewer">
    <img data-tpl-lightbox-image alt="">
    <p data-tpl-lightbox-text></p>
    <p data-tpl-lightbox-counter data-tpl-lightbox-format="{current} of {total}"></p>
    <button type="button" data-tpl-lightbox-prev aria-label="Previous image">‹</button>
    <button type="button" data-tpl-lightbox-next aria-label="Next image">›</button>
    <button type="button" data-tpl-lightbox-close aria-label="Close">×</button>
  </dialog>
</div>
```

A click on an item opens the modal dialog with its `href`, the thumbnail's
`alt` and the caption; ArrowLeft/Right page with wrap-around, Escape closes,
a backdrop click closes, focus returns to the item that is showing. A single
image hides prev/next. JS off: the links open the images. Put the format
pattern into the attribute from XLIFF, not as literal braces in a Fluid
template (Fluid would parse them).

### theme (+ theme-boot)

```html
<!-- in <head>, before CSS paints -->
<f:asset.script identifier="webcon-templates-theme-boot" priority="1"
    src="EXT:webcon_templates/Resources/Public/Js/theme-boot.js" data-tpl-theme-key="tpl-theme-halftone"/>

<button type="button" data-tpl-theme-set="light" hidden>Light</button>
<button type="button" data-tpl-theme-set="dark" hidden>Dark</button>
<button type="button" data-tpl-theme-set="system" hidden>System</button>
<!-- or one switch -->
<button type="button" data-tpl-theme-toggle aria-label="Dark mode" hidden>…</button>
```

`theme-boot.js` (classic script, ~0.5 KB) applies the stored choice before the
first paint: `html[data-tpl-theme]` = choice (`light|dark|system`),
`html[data-tpl-scheme]` = result, `html.dark` (Tailwind themes) and
`color-scheme`. The key is per site (`data-tpl-theme-key`; all template sites
share one origin). The module wires the buttons (`aria-pressed`), stores the
choice (`system` removes it), follows OS changes in system mode and other tabs
via `storage` events. Blocked storage degrades to a per-page choice.

### toggle

```html
<div data-tpl-toggle>
  <fieldset><legend class="sr-only">Billing period</legend>
    <label><input type="radio" name="billing" value="monthly" checked> Monthly</label>
    <label><input type="radio" name="billing" value="annual"> Annual</label></fieldset>
  <span data-tpl-toggle-show="monthly">€29</span><span data-tpl-toggle-show="annual">€290</span>
</div>
```

The theme CSS switches with `:has()` (`[data-tpl-toggle]:has([value=annual]:checked)
[data-tpl-toggle-show=monthly] { display: none }`). The module mirrors the
state to `data-tpl-toggle-state` and, only where `:has()` is unsupported,
sets `hidden` on the blocks that do not match. One checkbox works too
(checked = its value, unchecked = `data-tpl-toggle-off`, default `off`).

### topic

```html
<section id="book"><div data-tpl-topic="topic"> …EXT:form form with a radio group "topic"… </div></section>
<a href="/book#topic=Implants">Single implant with crown</a>
```

`/book#topic=Implants` preselects the radio, checkbox or `<select>` option whose field name is
`topic` or ends in `[topic]` (EXT:form names) and whose value is exactly `Implants` (URL-decoded,
spaces allowed: `#topic=Hygiene%20visit`), then scrolls the form's section into view (the fragment
names no element). Unknown values do nothing. The value travels in the fragment, never in the
query: a query parameter takes part in TYPO3's cHash (`/book?topic=…` without one answers 404)
and caches one copy of the page per value. A click on a `#topic=` link stays on the current page
when that page has the form (the option is picked, the section scrolls into view); otherwise the
link opens its page as usual, which also is what happens without JS. Skins build the link as the
booking page's URL plus `#topic=` + the urlencoded value (Odera's itemlist skin).

### copy, share

```html
<button type="button" data-tpl-copy="" data-tpl-copy-done="Link copied" hidden>
  <span data-tpl-copy-label>Copy link</span></button>
<button type="button" data-tpl-share data-tpl-share-title="…" data-tpl-share-url="…"
        data-tpl-copy-done="Link copied" hidden>Share</button>
```

`copy` writes `data-tpl-copy` (empty = page URL) with the Clipboard API and
swaps `[data-tpl-copy-label]` to the confirmation for two seconds. `share`
opens `navigator.share` where it exists, else copies the URL. Each button stays
hidden when its API is missing.

## Budgets

Measured as `gzip -9` of the shipped, readable file (no minifier):

| File | gzip | | File | gzip |
|---|---|---|---|---|
| boot.js | 0.9 KB | | slider | 1.0 KB |
| theme-boot.js | 0.5 KB | | tabs | 1.0 KB |
| reveal | 0.7 KB | | filter (+ icu 0.5 KB) | 0.9 KB |
| menu | 0.7 KB | | sort | 0.6 KB |
| lightbox | 0.9 KB | | theme | 0.9 KB |
| toggle | 0.5 KB | | topic, copy, share | 0.5–0.6 KB |

`Tests/JavaScript/budget.test.mjs` fails when any shipped file (shared or theme
module) exceeds 1 KB gzip, and when a site's bundle (boot + listed modules + their
static imports + theme-boot for `theme`) exceeds 6 KB.

**Motion parts on demand** (Architecture.md §10): a theme gate module may load
motion-only parts with `import()` once `matchMedia` allows it (never with
`html.tpl-edit`). They are not in the site bundle, keep the 1 KB per-file limit and
have their own budget of 5 KB gzip. Odera's `Themes/Odera/Js/motion.js` exports
`PARTS = [[path, media query], …]` — shared `reveal` and `fill.js` for
`(prefers-reduced-motion: no-preference)`, `pin.js` (statically importing
`pin-hero.js`, `pin-track.js`, `pin-cards.js`) for `(min-width: 1024px) and
(prefers-reduced-motion: no-preference)` — and `Tests/JavaScript/odera.test.mjs`
checks both budgets. A module that drives upstream CSS sets the classes and CSS
variables upstream's own script set (`html.pin`, `--seam`, `--r` …) and removes
them (`removeAttribute('style')`, class off) when its media query stops matching. It finds the lists in
`data-tpl-modules="…"` and `jsModules: '…'` anywhere under `Configuration/` and
`Resources/Private/`. Planned sets (Build/Research/synthesis.json; measured
Odera: 5.6 KB + 4.4 KB motion parts on demand): Odera
(menu, slider, topic, reveal) ≈ 3.9 KB, Fernlow ≈ 2.5 KB, Quell and Ombra
≈ 1.6 KB, Parley ≈ 1.9 KB (2.4 KB with toggle), Halftone ≈ 2.3 KB, Atelier Kō
(filter, sort, menu, reveal) ≈ 4.4 KB, Quiet Pages (filter, lightbox, theme,
copy, share) ≈ 5.8 KB; Ocra loads no JS at all. See
the decision note in Architecture.md §10.

## Tests

```sh
node --test "Tests/JavaScript/*.test.mjs"       # Node 22+, no npm install
```

`Tests/JavaScript/dom-shim.mjs` is a deliberately small DOM (elements,
attributes, dataset, compound selectors, bubbling events, focus, `<dialog>`,
layout rectangles set by the test, matchMedia, IntersectionObserver,
localStorage, CSS.supports, URL/history, rAF). Each test installs a fresh DOM
and imports a fresh module instance (`freshImport`). What the shim cannot prove
— real layout and scroll-snap, focus rings, native Escape and invoker
commands, screen-reader output — belongs to the Playwright gates of contract
§12 (run from `packages/desiderio`; the in-app browser pane blocks ddev
assets).
