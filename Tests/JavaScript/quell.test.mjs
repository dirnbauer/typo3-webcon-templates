import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { installDom, freshImport } from './dom-shim.mjs';

const QUELL = '../../Resources/Public/Themes/Quell/Js/';
const MOTION = '(prefers-reduced-motion: no-preference)';

/** The shim has no layout: words listed in `second` sit on the second rendered line. */
function lineLayout(dom, second) {
    const span = dom.document.createElement('span');
    Object.defineProperty(Object.getPrototypeOf(span), 'offsetTop', {
        configurable: true,
        get() {
            return second.includes(this.textContent.trim()) ? 30 : 0;
        },
    });
}

// ------------------------------------------------------------------- lines

test('Quell/lines splits a paragraph into one mask per rendered line, binds once', async () => {
    const dom = installDom();
    const { h, document } = dom;
    lineLayout(dom, ['carries', 'itself.']);
    const p = h('p', { 'data-tpl-lines': '' }, 'Build the shape that   carries itself.');
    document.body.append(p);
    const { init } = await freshImport(`${QUELL}lines.js`);
    init();
    init();
    const masks = p.querySelectorAll('.ln');
    assert.equal(masks.length, 2, 'two lines');
    assert.deepEqual(masks.map((m) => m.textContent), ['Build the shape that', 'carries itself.']);
    assert.equal(masks[1].children[0].style.getPropertyValue('--i'), '1', 'stagger index per line');
    assert.equal(p.dataset.tplText, 'Build the shape that carries itself.', 'the text is kept for a relayout');
    assert.equal(dom.window.listeners.get('resize').length, 1, 'one resize listener for all elements');
});

test('Quell/lines splits headings into words and leaves inline markup alone', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const heading = h('h2', { 'data-tpl-words': '' }, 'Where the structure');
    const accented = h('h2', { 'data-tpl-words': '' }, 'Book ', h('em', {}, 'now'));
    const linked = h('p', { 'data-tpl-lines': '' }, 'Write to ', h('a', { href: 'mailto:studio@example.com' }, 'us'));
    const block = h('div', { 'data-tpl-lines': '' }, h('p', {}, 'Fees are fixed per stage.'), h('p', {}, 'See ', h('a', { href: '#' }, 'here')));
    document.body.append(heading, accented, linked, block);
    (await freshImport(`${QUELL}lines.js`)).init();
    assert.deepEqual(heading.querySelectorAll('.wd').map((w) => w.textContent), ['Where', 'the', 'structure']);
    assert.equal(accented.querySelectorAll('.wd').length, 0, 'a heading with an accent stays as it is');
    assert.equal(linked.querySelectorAll('.ln').length, 0, 'a paragraph with a link stays as it is');
    assert.equal(block.children[0].querySelectorAll('.ln').length, 1, 'a plain paragraph of a block is split');
    assert.equal(block.children[1].querySelectorAll('.ln').length, 0, 'its paragraph with a link is not');
});

// ------------------------------------------------------------------ header

test('Quell/header shows the menu button after 90 % of the first screen on home, binds once', async () => {
    const dom = installDom({ innerHeight: 800 });
    const { h, document } = dom;
    const button = h('button', { class: 'menu-btn', type: 'button' }, 'Menu');
    document.body.append(button, h('header', { class: 'qhead qhead--top' }, h('nav', { class: 'hnav label' })));
    const { init } = await freshImport(`${QUELL}header.js`);
    init();
    init();
    assert.equal(button.classList.contains('on'), false, 'hidden over the hero');
    assert.equal(dom.window.listeners.get('scroll').length, 1, 'init twice binds one scroll listener');
    globalThis.scrollY = 760;
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
    assert.equal(button.classList.contains('on'), true, 'there once the page scrolled past 90 % of the screen');
    globalThis.scrollY = 100;
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
    assert.equal(button.classList.contains('on'), false, 'gone again near the top');
});

test('Quell/header on inner pages follows the ruled nav', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const button = h('button', { class: 'menu-btn', type: 'button' }, 'Menu');
    const nav = h('nav', { class: 'hnav pnav label' });
    nav.rect = { left: 0, top: 64, width: 1280, height: 30 };
    document.body.append(button, h('header', { class: 'qhead' }, nav));
    (await freshImport(`${QUELL}header.js`)).init();
    assert.equal(button.classList.contains('on'), false, 'the nav is in view');
    nav.rect = { left: 0, top: -200, width: 1280, height: 30 };
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
    assert.equal(button.classList.contains('on'), true, 'the nav has scrolled out');
});

// ------------------------------------------------------------------ motion

test('Quell/motion loads nothing with reduced motion or in the Visual Editor', async () => {
    const dom = installDom({ media: { [MOTION]: false } });
    const p = dom.h('p', { 'data-tpl-lines': '' }, 'Thin shells');
    dom.document.body.append(p);
    (await freshImport(`${QUELL}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 30));
    assert.equal(p.querySelectorAll('.ln').length, 0, 'lines was not loaded');

    const edit = installDom({ media: { [MOTION]: true } });
    edit.document.documentElement.classList.add('tpl-edit');
    const q = edit.h('p', { 'data-tpl-lines': '' }, 'Thin shells');
    edit.document.body.append(q);
    (await freshImport(`${QUELL}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 30));
    assert.equal(q.querySelectorAll('.ln').length, 0, 'never in the Visual Editor');
});

test('Quell/motion loads lines and reveal when motion is allowed', async () => {
    const dom = installDom({ media: { [MOTION]: true } });
    const { h, document } = dom;
    document.documentElement.classList.add('tpl-js');
    const p = h('p', { 'data-tpl-lines': '', 'data-tpl-reveal': '' }, 'Thin shells');
    p.rect = { left: 0, top: 2000, width: 100, height: 20 };
    document.body.append(p);
    (await freshImport(`${QUELL}motion.js`)).init();
    await new Promise((resolve) => setTimeout(resolve, 50));
    assert.equal(p.querySelectorAll('.ln').length, 1, 'lines split the paragraph');
    assert.equal(p.dataset.tplRevealState, 'out', 'reveal armed the paragraph below the fold');
});

test('the motion parts stay out of the per-site bundle and keep the per-file limit', async () => {
    const { PARTS } = await freshImport(`${QUELL}motion.js`);
    const base = new URL(QUELL, import.meta.url);
    const sizes = PARTS.map(([path]) => new URL(path, base)).map((url) => [url.pathname.split('/Js/').pop(), gzipSync(readFileSync(url), { level: 9 }).length]);
    assert.deepEqual(sizes.filter(([, size]) => size > 1024), [], sizes.map(([n, s]) => `${n} ${s}`).join(', '));
    const total = sizes.reduce((sum, [, size]) => sum + size, 0);
    assert.ok(total <= 5 * 1024, `on-demand motion parts ${total} B gzip (budget 5 KB, Architecture.md §10)`);
});
