import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { installDom, freshImport } from './dom-shim.mjs';

const ODERA = '../../Resources/Public/Themes/Odera/Js/';
const MOTION = '(prefers-reduced-motion: no-preference)';
const PIN = `(min-width: 1024px) and ${MOTION}`;

// ------------------------------------------------------------------ header

test('Odera/header binds once, hides on the way down, returns on the way up and on focus', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const link = h('a', { href: '#' }, 'Treatments');
    const bar = h('header', { class: 'hdr top', 'data-tpl-header': 'top' }, link);
    document.body.append(bar);
    const { init } = await freshImport(`${ODERA}header.js`);
    init();
    init();
    const scroll = (y) => {
        globalThis.scrollY = y;
        dom.fire(dom.window, 'scroll', { bubbles: false });
        dom.flushFrames();
    };
    scroll(400);
    assert.equal(bar.classList.contains('top'), false, 'no longer over the hero');
    assert.equal(bar.classList.contains('hide'), true, 'hides on the way down');
    assert.equal(dom.window.listeners.get('scroll').length, 1, 'init twice binds one scroll listener');
    scroll(300);
    assert.equal(bar.classList.contains('hide'), false, 'returns on the way up');
    scroll(700);
    assert.equal(bar.classList.contains('hide'), true);
    dom.fire(link, 'focusin');
    assert.equal(bar.classList.contains('hide'), false, 'a focused link brings the bar back');
    scroll(0);
    assert.equal(bar.classList.contains('top'), true, 'transparent again at the top');
});

test('Odera/header keeps the bar while the menu is open', async () => {
    const dom = installDom();
    const bar = dom.h('header', { 'data-tpl-header': 'solid' });
    dom.document.body.append(bar);
    (await freshImport(`${ODERA}header.js`)).init();
    dom.document.documentElement.classList.add('tpl-menu-open');
    globalThis.scrollY = 900;
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
    assert.equal(bar.classList.contains('hide'), false);
    assert.equal(bar.classList.contains('top'), false, 'a solid header never gets "top"');
});

// -------------------------------------------------------------------- dots

function reviews(dom) {
    const { h, document } = dom;
    const slides = [1, 2, 3].map((n) => h('figure', {}, `quote ${n}`));
    const track = h('div', { 'data-tpl-slider-track': '' }, slides);
    const dots = [1, 2, 3].map((n) => h('button', { type: 'button', 'data-tpl-dot': '', 'aria-current': String(n === 1), hidden: true }));
    document.body.append(h('div', { 'data-tpl-slider': '' }, track, h('div', {}, dots)));
    const layout = (x) => {
        track.rect = { left: 0, top: 0, width: 500, height: 300 };
        slides.forEach((slide, i) => { slide.rect = { left: i * 500 - x, top: 0, width: 500, height: 300 }; });
    };
    layout(0);
    return { track, slides, dots, layout };
}

test('Odera/dots shows the dots, follows the track and scrolls to a clicked slide', async () => {
    const dom = installDom();
    const r = reviews(dom);
    const { init } = await freshImport(`${ODERA}dots.js`);
    init();
    init();
    assert.deepEqual(r.dots.map((d) => d.hidden), [false, false, false]);
    r.layout(1000);
    dom.fire(r.track, 'scroll', { bubbles: false });
    dom.flushFrames();
    assert.deepEqual(r.dots.map((d) => d.getAttribute('aria-current')), ['false', 'false', 'true']);
    r.dots[1].click();
    assert.equal(r.track.scrollCalls.length, 1, 'one click handler despite init twice');
    assert.deepEqual(r.track.scrollCalls[0], { kind: 'by', left: -500, behavior: 'smooth' });
});

// ------------------------------------------------------------------ motion

test('Odera/motion loads nothing with reduced motion or in the Visual Editor', async () => {
    const dom = installDom({ media: { [MOTION]: false, [PIN]: false } });
    dom.document.body.append(dom.h('p', { 'data-tpl-fill': '' }, 'Our work is careful.'));
    (await freshImport(`${ODERA}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 20));
    assert.equal(dom.document.querySelectorAll('.w').length, 0, 'the fill part was not loaded');

    const edit = installDom({ media: { [MOTION]: true, [PIN]: true } });
    edit.document.documentElement.classList.add('tpl-edit');
    edit.document.body.append(edit.h('section', { class: 'hero' }));
    (await freshImport(`${ODERA}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 20));
    assert.equal(edit.document.documentElement.classList.contains('pin'), false);
});

test('Odera/motion loads reveal and fill with motion, the pinned scenes only from 1024 px', async () => {
    const dom = installDom({ media: { [MOTION]: true, [PIN]: false } });
    const { h, document } = dom;
    document.documentElement.classList.add('tpl-js');
    const fill = h('p', { 'data-tpl-fill': '' }, 'Our work is careful.');
    const below = h('p', { 'data-tpl-reveal': '' }, 'Later');
    below.rect = { left: 0, top: 2000, width: 100, height: 20 };
    document.body.append(fill, below, h('section', { class: 'hero' }));
    (await freshImport(`${ODERA}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 50));
    assert.equal(fill.querySelectorAll('.w').length, 4, 'fill split the sentence');
    assert.equal(below.dataset.tplRevealState, 'out', 'reveal armed the element below the fold');
    assert.equal(document.documentElement.classList.contains('pin'), false, 'no pinning below 1024 px');
    dom.setMedia(PIN, true);
    await new Promise((resolve) => setTimeout(resolve, 50));
    assert.equal(document.documentElement.classList.contains('pin'), true, 'the pin part loads once the query matches');
});

test('the motion parts stay out of the per-site bundle and keep the per-file limit', async () => {
    const { PARTS } = await freshImport(`${ODERA}motion.js`);
    const base = new URL(ODERA, import.meta.url);
    const parts = PARTS.map(([path]) => new URL(path, base));
    const pinned = ['pin-hero.js', 'pin-track.js', 'pin-cards.js'].map((name) => new URL(name, base));
    const sizes = [...parts, ...pinned].map((url) => [url.pathname.split('/Js/').pop(), gzipSync(readFileSync(url), { level: 9 }).length]);
    assert.deepEqual(sizes.filter(([, size]) => size > 1024), [], sizes.map(([n, s]) => `${n} ${s}`).join(', '));
    const total = sizes.reduce((sum, [, size]) => sum + size, 0);
    assert.ok(total <= 5 * 1024, `on-demand motion parts ${total} B gzip (budget 5 KB on top of the site bundle, Architecture.md §10)`);
});

// --------------------------------------------------------------------- pin

function onePager(dom) {
    const { h, document } = dom;
    const run = h('p', { class: 'hero-run' }, 'Veneers Implants');
    run.scrollWidth = 3000;
    const hero = h('section', { class: 'hero' }, h('div', { class: 'hero-stick' }, run));
    const items = [1, 2, 3].map((n) => h('article', { class: n === 1 ? 'tx-item on' : 'tx-item' }, h('div', { class: 'tx-media ph' }), h('h3', {}, `T${n}`)));
    const buttons = [1, 2, 3].map((n) => h('button', { type: 'button', 'aria-current': String(n === 1) }, `T${n}`));
    const count = h('span', { 'data-count': '' }, '01');
    const track = h('div', { class: 'tx-track' }, h('div', { class: 'tx-stick' }, items, h('p', { class: 'tx-count' }, count), h('div', { class: 'tx-index' }, buttons)));
    const cards = [1, 2].map(() => h('article', { class: 'vs-card' }));
    const stack = h('div', { class: 'vs-cards' }, cards);
    document.body.append(hero, h('section', {}, track), stack);
    // 800 px viewport; the hero pins for 2000 px, the track for 1600 px.
    hero.rect = { left: 0, top: 0, width: 1440, height: 2000 };
    track.rect = { left: 0, top: 3000, width: 1440, height: 2400 };
    cards[1].rect = { left: 0, top: 900, width: 1300, height: 600 };
    return { hero, items, buttons, count, track, cards };
}

test('Odera/pin sets html.pin and the variables upstream CSS reads, and removes them below 1024 px', async () => {
    const dom = installDom({ media: { [PIN]: true }, innerWidth: 1440, innerHeight: 800 });
    const p = onePager(dom);
    const { init } = await freshImport(`${ODERA}pin.js`);
    init();
    init();
    const html = dom.document.documentElement;
    assert.equal(html.classList.contains('pin'), true);
    assert.equal(p.hero.style.getPropertyValue('--seam'), '50.000%', 'the seam starts in the middle');
    assert.equal(p.track.style.getPropertyValue('--n'), '3', 'the track height follows the number of treatments');

    // Half way through the hero, and the track scrolled to its second treatment.
    p.hero.rect = { ...p.hero.rect, top: -600 };
    p.track.rect = { ...p.track.rect, top: -800 };
    p.cards[1].rect = { ...p.cards[1].rect, top: 400 };
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
    assert.equal(p.hero.style.getPropertyValue('--seam'), '0.000%', 'the photo is fully open past 42 %');
    assert.equal(p.hero.style.getPropertyValue('--ro'), '1.000', 'the treatment run is fully visible past 50 %');
    assert.equal(p.hero.style.getPropertyValue('--tfade'), '0.000', 'the headline has faded');
    assert.equal(p.items[1].querySelector('.tx-media').style.getPropertyValue('--r'), '1.0000', 'the second photo has wiped up');
    assert.deepEqual(p.items.map((item) => item.classList.contains('on')), [false, true, false]);
    assert.deepEqual(p.buttons.map((b) => b.getAttribute('aria-current')), ['false', 'true', 'false']);
    assert.equal(p.count.textContent, '02');
    assert.notEqual(p.cards[0].style.getPropertyValue('--s'), '', 'the covered card shrinks');

    p.buttons[2].click();
    assert.equal(globalThis.scrollCalls.length, 1, 'one click handler despite init twice');
    assert.equal(globalThis.scrollCalls[0].top, -800 + 0 + 1600 + 2, 'jumps to the third treatment of the track');

    dom.setMedia(PIN, false);
    assert.equal(html.classList.contains('pin'), false);
    assert.equal(p.hero.style.getPropertyValue('--seam'), '', 'inline variables are removed');
    assert.equal(p.items[1].querySelector('.tx-media').style.getPropertyValue('--r'), '');
    assert.deepEqual(p.items.map((item) => item.classList.contains('on')), [true, false, false], 'back to the first treatment');
});

// -------------------------------------------------------------------- fill

test('Odera/fill splits the sentence once and inks the words in reading order', async () => {
    const dom = installDom({ innerHeight: 800 });
    const { h, document } = dom;
    const sentence = h('p', { 'data-tpl-fill': '' }, h('span', { class: 'lead' }, 'Our work is'), ' to plan ', h('em', {}, 'carefully'), '.');
    sentence.rect = { left: 0, top: 900, width: 1000, height: 200 };
    document.body.append(sentence);
    const { init } = await freshImport(`${ODERA}fill.js`);
    init();
    init();
    const words = sentence.querySelectorAll('.w');
    assert.deepEqual(words.map((w) => w.textContent), ['Our', 'work', 'is', 'to', 'plan', 'carefully', '.']);
    assert.equal(sentence.textContent, 'Our work is to plan carefully.', 'the text reads the same');
    assert.equal(words.filter((w) => w.classList.contains('on')).length, 0, 'below the fold nothing is inked');
    sentence.rect = { ...sentence.rect, top: 500 };
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
    const on = words.map((w) => w.classList.contains('on'));
    assert.ok(on.includes(true) && on.includes(false), 'part of the sentence is inked');
    assert.equal(on.indexOf(false), on.lastIndexOf(true) + 1, 'in reading order');
});
