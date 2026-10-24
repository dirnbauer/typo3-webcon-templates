import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

function page(dom) {
    const { h, document } = dom;
    const opener = h('button', { type: 'button', 'data-tpl-menu-open': 'site-menu', 'aria-controls': 'site-menu' }, 'Menu');
    const close = h('button', { type: 'button', 'data-tpl-menu-close': '' }, h('span', {}, 'Close'));
    const link = h('a', { href: '#treatments' }, 'Treatments');
    const dialog = h('dialog', { id: 'site-menu', 'data-tpl-menu': '', 'data-tpl-menu-wide': '(min-width: 64rem)' }, close, h('nav', {}, link));
    document.body.append(h('header', {}, opener), dialog);
    return { opener, close, link, dialog };
}

test('opens modally, sets aria-expanded and the html hook, closes via the close button and returns focus', async () => {
    const dom = installDom();
    const { opener, close, dialog } = page(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/menu.js');
    init();
    init();
    assert.equal(opener.getAttribute('aria-expanded'), 'false');
    opener.focus();
    opener.click();
    assert.equal(dialog.open, true);
    assert.equal(dom.document.modal, dialog, 'showModal (inert page, native Escape)');
    assert.equal(opener.getAttribute('aria-expanded'), 'true');
    assert.ok(dom.document.documentElement.classList.contains('tpl-menu-open'));

    dom.document.body.focus();
    close.querySelector('span').click();
    assert.equal(dialog.open, false);
    assert.equal(opener.getAttribute('aria-expanded'), 'false');
    assert.ok(!dom.document.documentElement.classList.contains('tpl-menu-open'));
    assert.equal(dom.document.activeElement, opener, 'focus returns to the opener');
});

test('Escape (native close), in-page links, backdrop clicks and a wide viewport close the menu', async () => {
    const dom = installDom();
    const { opener, link, dialog } = page(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/menu.js');
    init();

    opener.click();
    dialog.close(); // what the browser does on Escape
    assert.equal(opener.getAttribute('aria-expanded'), 'false');

    opener.click();
    link.click();
    assert.equal(dialog.open, false, 'a link inside closes the menu');

    opener.click();
    dialog.click();
    assert.equal(dialog.open, false, 'a click on the backdrop closes the menu');

    opener.click();
    dom.setMedia('(min-width: 64rem)', true);
    assert.equal(dialog.open, false, 'growing past the breakpoint closes the menu');
});

test('ignores openers whose target is missing or not a dialog', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const lost = h('button', { 'data-tpl-menu-open': 'nope' }, 'x');
    const div = h('div', { id: 'panel' });
    const wrong = h('button', { 'data-tpl-menu-open': 'panel' }, 'y');
    document.body.append(lost, div, wrong);
    const { init } = await freshImport('../../Resources/Public/Js/modules/menu.js');
    init();
    assert.equal(lost.getAttribute('aria-expanded'), null);
    assert.equal(wrong.getAttribute('aria-expanded'), null);
});
