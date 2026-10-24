import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { installDom, freshImport } from './dom-shim.mjs';

const FERNLOW = '../../Resources/Public/Themes/Fernlow/Js/';
const MOTION = '(prefers-reduced-motion: no-preference)';

// -------------------------------------------------------------------- pick

function services(dom, { photos = 3 } = {}) {
    const { h, document } = dom;
    const pics = Array.from({ length: photos }, (_, i) => h('img', { 'data-pic': String(i), class: i === 0 ? 'on' : null, 'aria-hidden': i === 0 ? null : 'true' }));
    const note = h('span', { class: 'pic-note', 'data-pic-note': '' }, 'Individual therapy');
    const rows = ['Individual therapy', 'Couples therapy', 'Anxiety and stress'].map((title, i) => h('li', { class: i === 0 ? 'row on' : 'row', 'data-pic': String(i) }, h('h3', {}, title), h('a', { href: '#' }, 'Ask about this')));
    const box = h('div', { 'data-fernlow-pick': '' }, h('figure', {}, pics, note), h('ol', {}, rows));
    document.body.append(box);
    return { pics, note, rows };
}

test('Fernlow/pick binds once and shows the photo and title of the row pointed at, focused or tapped', async () => {
    const dom = installDom();
    const s = services(dom);
    const { init } = await freshImport(`${FERNLOW}pick.js`);
    init();
    init();
    dom.fire(s.rows[1], 'mouseenter', { bubbles: false });
    assert.deepEqual(s.rows.map((r) => r.classList.contains('on')), [false, true, false]);
    assert.deepEqual(s.pics.map((p) => p.classList.contains('on')), [false, true, false]);
    assert.deepEqual(s.pics.map((p) => p.getAttribute('aria-hidden')), ['true', null, 'true'], 'only the photo shown is announced');
    assert.equal(s.note.textContent, 'Couples therapy');
    dom.fire(s.rows[2].querySelector('a'), 'focusin');
    assert.deepEqual(s.pics.map((p) => p.classList.contains('on')), [false, false, true], 'keyboard focus inside a row picks it');
    assert.equal(s.note.textContent, 'Anxiety and stress');
    dom.fire(s.rows[0], 'click');
    assert.equal(s.note.textContent, 'Individual therapy', 'a tap picks it too');
});

test('Fernlow/pick keeps the last photo when a row has none', async () => {
    const dom = installDom();
    const s = services(dom, { photos: 2 });
    (await freshImport(`${FERNLOW}pick.js`)).init();
    dom.fire(s.rows[1], 'mouseenter', { bubbles: false });
    dom.fire(s.rows[2], 'mouseenter', { bubbles: false });
    assert.deepEqual(s.rows.map((r) => r.classList.contains('on')), [false, false, true], 'the row is marked');
    assert.deepEqual(s.pics.map((p) => p.classList.contains('on')), [false, true], 'the frame never goes empty');
    assert.deepEqual(s.pics.map((p) => p.getAttribute('aria-hidden')), ['true', null], 'the photo still shown stays announced');
    assert.equal(s.note.textContent, 'Couples therapy');
});

// ------------------------------------------------------------------ motion

test('Fernlow/motion loads nothing with reduced motion or in the Visual Editor', async () => {
    const dom = installDom({ media: { [MOTION]: false } });
    const how = dom.h('section', { 'data-fernlow-stack': '' }, dom.h('ol', {}, dom.h('li', { class: 'card' })));
    dom.document.body.append(how);
    (await freshImport(`${FERNLOW}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 20));
    assert.equal(how.classList.contains('stacked'), false, 'the stack part was not loaded');

    const edit = installDom({ media: { [MOTION]: true } });
    edit.document.documentElement.classList.add('tpl-edit');
    const editHow = edit.h('section', { 'data-fernlow-stack': '' }, edit.h('li', { class: 'card' }));
    edit.document.body.append(editHow);
    (await freshImport(`${FERNLOW}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 20));
    assert.equal(editHow.classList.contains('stacked'), false);
});

test('Fernlow/motion loads reveal and the card stack when motion is allowed', async () => {
    const dom = installDom({ media: { [MOTION]: true } });
    const { h, document } = dom;
    document.documentElement.classList.add('tpl-js');
    const below = h('p', { 'data-tpl-reveal': '' }, 'Later');
    below.rect = { left: 0, top: 2000, width: 100, height: 20 };
    const how = h('section', { 'data-fernlow-stack': '' }, h('ol', {}, h('li', { class: 'card' })));
    document.body.append(below, how);
    (await freshImport(`${FERNLOW}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 50));
    assert.equal(below.dataset.tplRevealState, 'out', 'reveal armed the element below the fold');
    assert.equal(how.classList.contains('stacked'), true, 'the stack part pinned the steps');
});

test('the motion parts stay out of the per-site bundle and keep the per-file limit', async () => {
    const { PARTS } = await freshImport(`${FERNLOW}motion.js`);
    const base = new URL(FERNLOW, import.meta.url);
    const urls = [...PARTS.map(([path]) => new URL(path, base)), new URL('stack-scene.js', base)];
    const sizes = urls.map((url) => [url.pathname.split('/Js/').pop(), gzipSync(readFileSync(url), { level: 9 }).length]);
    assert.deepEqual(sizes.filter(([, size]) => size > 1024), [], sizes.map(([n, s]) => `${n} ${s}`).join(', '));
    const total = sizes.reduce((sum, [, size]) => sum + size, 0);
    assert.ok(total <= 5 * 1024, `on-demand motion parts ${total} B gzip (budget 5 KB on top of the site bundle, Architecture.md §10)`);
});

// ------------------------------------------------------------------- stack

function steps(dom) {
    const { h, document } = dom;
    const cards = [1, 2, 3, 4].map((n) => h('li', { class: `card c${n}` }, h('h3', {}, `Step ${n}`)));
    cards.forEach((card, i) => { card.rect = { left: 0, top: 0, width: 430, height: 380 + i * 10 }; });
    const dots = [1, 2, 3, 4].map((n) => h('li', { class: n === 1 ? 'on' : null }));
    const how = h('section', { class: 'how sheet', 'data-fernlow-stack': '' }, h('div', { class: 'how-pin' }, h('ol', { class: 'dots' }, dots), h('ol', { class: 'stack' }, cards)));
    document.body.append(how);
    // 800 px viewport; 4 cards → 400vh = 3200 px of section, 2400 px of travel.
    how.rect = { left: 0, top: 0, width: 1440, height: 3200 };
    return { how, cards, dots };
}

test('Fernlow/stack pins the steps, flies the cards off in turn and resets with reduced motion', async () => {
    const dom = installDom({ media: { [MOTION]: true }, innerHeight: 800 });
    const s = steps(dom);
    const { init } = await freshImport(`${FERNLOW}stack.js`);
    init();
    init();
    assert.equal(s.how.classList.contains('stacked'), true);
    assert.equal(s.how.style.getPropertyValue('height'), '400vh', 'n x 75vh + 100vh');
    assert.deepEqual(s.cards.map((c) => c.style.getPropertyValue('min-height')), ['410px', '410px', '410px', '410px'], 'all cards as tall as the tallest');
    assert.equal(s.cards[0].style.getPropertyValue('transform'), 'translate(calc(-50% - 0vw), calc(-50% - 0vh)) rotate(-2deg)', 'the first card waits on top');
    assert.equal(s.cards[1].style.getPropertyValue('transform'), 'translate(-50%, calc(-50% + 16px)) scale(0.955) rotate(2.5deg)', 'the next one waits a little lower and smaller');
    assert.deepEqual(s.cards.map((c) => c.style.getPropertyValue('z-index')), ['4', '3', '2', '1']);
    assert.equal(s.how.style.getPropertyValue('--tone'), '#FFD3DE');

    // Half way: t = .5, p = 1.75 → the first card is gone, the second is lifting, the third is next.
    s.how.rect = { ...s.how.rect, top: -1200 };
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
    assert.match(s.cards[0].style.getPropertyValue('transform'), /calc\(-50% - 125vh\)/, 'the first card has flown off');
    assert.equal(s.how.style.getPropertyValue('--tone'), '#CDEDE5', 'the background takes the active card’s tone');
    assert.deepEqual(s.dots.map((d) => d.classList.contains('on')), [false, false, true, false]);

    dom.setMedia(MOTION, false);
    assert.equal(s.how.classList.contains('stacked'), false);
    assert.equal(s.how.style.getPropertyValue('height'), '', 'inline values are removed');
    assert.equal(s.cards[0].style.getPropertyValue('transform'), '');
    assert.deepEqual(s.dots.map((d) => d.classList.contains('on')), [true, false, false, false], 'back to the first dot');
});
