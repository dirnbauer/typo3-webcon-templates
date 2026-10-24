import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { installDom, freshImport } from './dom-shim.mjs';

const OCRA = '../../Resources/Public/Themes/Ocra/Js/';
const STILL = '(prefers-reduced-motion: reduce)';

// ------------------------------------------------------------------ motion

function page(dom, { order = true } = {}) {
    const { h, document } = dom;
    const slices = [0, 1, 2].map(() => h('svg', { class: 'slice' }));
    const photo = h('img', { alt: '' });
    const stage = h('figure', { class: 'stage', 'data-ocra-drift': '' }, photo);
    const pill = h('a', { class: 'float-order', href: '#order', 'data-ocra-float': '' }, 'Order a piece');
    const form = order ? h('article', { id: 'order' }) : null;
    document.body.append(...slices, stage, pill, ...(form ? [form] : []));
    if (form) form.rect = { left: 0, top: 3000, width: 1000, height: 500 };
    const scroll = (y, top) => {
        globalThis.scrollY = y;
        if (form && top !== undefined) form.rect = { left: 0, top, width: 1000, height: 500 };
        dom.fire(dom.window, 'scroll', { bubbles: false });
        dom.flushFrames();
    };
    return { slices, photo, pill, form, scroll };
}

test('Ocra/motion binds once, turns the slices both ways and drifts the hero photo', async () => {
    const dom = installDom({ innerHeight: 900 });
    const p = page(dom);
    const { init } = await freshImport(`${OCRA}motion.js`);
    init();
    init();
    dom.flushFrames();
    assert.equal(dom.window.listeners.get('scroll').length, 1, 'init twice binds one scroll listener');
    p.scroll(100);
    assert.deepEqual(p.slices.map((s) => s.style.getPropertyValue('--turn')), ['12.00deg', '-9.00deg', '12.00deg']);
    assert.equal(p.photo.style.getPropertyValue('--float'), '-4.00px');
    p.scroll(2000);
    assert.equal(p.photo.style.getPropertyValue('--float'), '-36.00px', 'the drift stops at 900 px');
});

test('Ocra/motion keeps still under reduced motion and in the Visual Editor', async () => {
    const dom = installDom({ media: { [STILL]: true } });
    const p = page(dom);
    (await freshImport(`${OCRA}motion.js`)).init();
    p.scroll(500);
    assert.equal(p.slices[0].style.getPropertyValue('--turn'), '');
    assert.equal(p.photo.style.getPropertyValue('--float'), '');

    const edit = installDom();
    const q = page(edit);
    edit.document.documentElement.classList.add('tpl-edit');
    (await freshImport(`${OCRA}motion.js`)).init();
    q.scroll(500);
    assert.equal(q.slices[0].style.getPropertyValue('--turn'), '', 'no motion in the Visual Editor');
});

test('Ocra/motion shows the order pill after the first screen and hides it over the form', async () => {
    const dom = installDom({ innerHeight: 900, media: { [STILL]: true } });
    const p = page(dom);
    (await freshImport(`${OCRA}motion.js`)).init();
    p.scroll(200);
    assert.equal(p.pill.classList.contains('on'), false, 'not on the first screen');
    p.scroll(1200, 1800);
    assert.equal(p.pill.classList.contains('on'), true, 'on below the first screen, also with reduced motion');
    p.scroll(2900, 100);
    assert.equal(p.pill.classList.contains('on'), false, 'off while the order form is in view');

    const other = installDom({ innerHeight: 900 });
    const q = page(other, { order: false });
    (await freshImport(`${OCRA}motion.js`)).init();
    q.scroll(1200);
    assert.equal(q.pill.classList.contains('on'), true, 'a page without the form shows it after the first screen');
});

test('Ocra/motion hides the order pill once the page end (letter band, else footer) comes up', async () => {
    const dom = installDom({ innerHeight: 900 });
    const p = page(dom, { order: false });
    const letter = dom.h('section', { class: 'letter' });
    const foot = dom.h('footer', { class: 'foot' });
    dom.document.body.append(letter, foot);
    letter.rect = { left: 0, top: 2400, width: 1000, height: 400 };
    foot.rect = { left: 0, top: 2900, width: 1000, height: 400 };
    (await freshImport(`${OCRA}motion.js`)).init();
    p.scroll(1200);
    assert.equal(p.pill.classList.contains('on'), true, 'on while the end is below the screen');
    letter.rect = { left: 0, top: 700, width: 1000, height: 400 };
    foot.rect = { left: 0, top: 1200, width: 1000, height: 400 };
    p.scroll(1900);
    assert.equal(p.pill.classList.contains('on'), false, 'off once the letter band is in view');

    const bare = installDom({ innerHeight: 900 });
    const q = page(bare, { order: false });
    const footOnly = bare.h('footer', { class: 'foot' });
    bare.document.body.append(footOnly);
    footOnly.rect = { left: 0, top: 500, width: 1000, height: 400 };
    (await freshImport(`${OCRA}motion.js`)).init();
    q.scroll(1200);
    assert.equal(q.pill.classList.contains('on'), false, 'without a letter band the footer decides');
});

// -------------------------------------------------------------------- form

test('Ocra/form reveals the stepper once and keeps the number within min and max', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const input = h('input', { type: 'number', min: '1', max: '3', value: '1' });
    const less = h('button', { type: 'button', 'data-ocra-step': '-1', hidden: true }, '-');
    const more = h('button', { type: 'button', 'data-ocra-step': '1', hidden: true }, '+');
    document.body.append(h('div', { 'data-ocra-qty': '' }, less, input, more));
    const { init } = await freshImport(`${OCRA}form.js`);
    init();
    init();
    assert.deepEqual([less.hidden, more.hidden], [false, false], 'buttons revealed');
    more.click();
    assert.equal(input.value, '2', 'one click steps once (bound once)');
    more.click();
    more.click();
    assert.equal(input.value, '3', 'never above max');
    less.click();
    less.click();
    less.click();
    assert.equal(input.value, '1', 'never below min');
});

test('Ocra/form fills and reveals the character counter and refuses past dates', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const area = h('textarea', { id: 'idea', maxlength: '800' });
    const counter = h('span', { 'data-ocra-count': 'idea' }, '0 / 800');
    const meta = h('div', { class: 'fgk-meta', hidden: true }, counter);
    const date = h('input', { type: 'date' });
    document.body.append(area, meta, date);
    (await freshImport(`${OCRA}form.js`)).init();
    assert.equal(meta.hidden, false);
    area.value = 'Twelve plates';
    dom.fire(area, 'input');
    assert.equal(counter.textContent, '13 / 800');
    assert.match(date.getAttribute('min'), /^\d{4}-\d{2}-\d{2}$/);
});

test('Ocra/form moves focus to the thank-you state, else to the first invalid field, once', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const sent = h('div', { class: 'fgk-sent', tabindex: '-1' }, 'Thank you');
    document.body.append(sent);
    const { init } = await freshImport(`${OCRA}form.js`);
    init();
    assert.equal(document.activeElement, sent, 'the thank-you state has focus');
    const other = h('button', { type: 'button' }, 'x');
    document.body.append(other);
    other.focus();
    init();
    assert.equal(document.activeElement, other, 'a second init does not steal focus again');

    const bad = installDom();
    const field = bad.h('input', { type: 'email', 'aria-invalid': 'true' });
    bad.document.body.append(bad.h('input', { type: 'text' }), field);
    (await freshImport(`${OCRA}form.js`)).init();
    assert.equal(bad.document.activeElement, field, 'the first invalid field has focus');
});

test('Ocra modules stay within 1 KB gzip each', () => {
    for (const name of ['motion', 'form']) {
        const bytes = gzipSync(readFileSync(new URL(`${OCRA}${name}.js`, import.meta.url)), { level: 9 }).length;
        assert.ok(bytes <= 1024, `${name}.js is ${bytes} B gzip`);
    }
});
