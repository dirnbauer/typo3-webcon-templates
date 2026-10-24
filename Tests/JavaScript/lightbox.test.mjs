import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

function gallery(dom, count = 3) {
    const { h, document } = dom;
    const items = Array.from({ length: count }, (_, i) => h('a', {
        href: `/fileadmin/big-${i + 1}.webp`,
        'data-tpl-lightbox-item': '',
        'data-tpl-lightbox-caption': `Caption ${i + 1}`,
    }, h('img', { src: `/thumb-${i + 1}.webp`, alt: `Bowl ${i + 1}` })));
    const image = h('img', { 'data-tpl-lightbox-image': '', alt: '' });
    const text = h('p', { 'data-tpl-lightbox-text': '' });
    const counter = h('p', { 'data-tpl-lightbox-counter': '', 'data-tpl-lightbox-format': '{current} of {total}' });
    const prev = h('button', { type: 'button', 'data-tpl-lightbox-prev': '' }, 'Previous');
    const next = h('button', { type: 'button', 'data-tpl-lightbox-next': '' }, 'Next');
    const close = h('button', { type: 'button', 'data-tpl-lightbox-close': '' }, 'Close');
    const dialog = h('dialog', { 'data-tpl-lightbox-dialog': '', 'aria-label': 'Image viewer' }, h('figure', {}, image, text), counter, prev, next, close);
    document.body.append(h('div', { 'data-tpl-lightbox': '' }, items, dialog));
    return { items, image, text, counter, prev, next, close, dialog };
}

test('opens the clicked image in a modal dialog with alt, caption and counter', async () => {
    const dom = installDom();
    const g = gallery(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/lightbox.js');
    init();
    init();
    g.items[1].click();
    assert.equal(g.dialog.open, true);
    assert.equal(dom.document.modal, g.dialog);
    assert.equal(g.image.src, '/fileadmin/big-2.webp');
    assert.equal(g.image.alt, 'Bowl 2');
    assert.equal(g.text.textContent, 'Caption 2');
    assert.equal(g.counter.textContent, '2 of 3');
});

test('arrow keys and buttons page with wrap-around; close returns focus to the shown item', async () => {
    const dom = installDom();
    const g = gallery(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/lightbox.js');
    init();
    g.items[2].click();
    dom.key(g.dialog, 'ArrowRight');
    assert.equal(g.counter.textContent, '1 of 3', 'wraps forward');
    dom.key(g.dialog, 'ArrowLeft');
    assert.equal(g.counter.textContent, '3 of 3', 'wraps back');
    g.prev.click();
    assert.equal(g.counter.textContent, '2 of 3');
    g.next.click();
    assert.equal(g.counter.textContent, '3 of 3');
    g.close.click();
    assert.equal(g.dialog.open, false);
    assert.equal(dom.document.activeElement, g.items[2]);
});

test('a single image hides prev/next; a click on the backdrop closes', async () => {
    const dom = installDom();
    const g = gallery(dom, 1);
    const { init } = await freshImport('../../Resources/Public/Js/modules/lightbox.js');
    init();
    assert.equal(g.prev.hidden, true);
    assert.equal(g.next.hidden, true);
    g.items[0].click();
    assert.equal(dom.key(g.dialog, 'ArrowRight').defaultPrevented, false);
    g.dialog.click();
    assert.equal(g.dialog.open, false);
});
