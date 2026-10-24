import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { installDom, freshImport } from './dom-shim.mjs';

const OMBRA = '../../Resources/Public/Themes/Ombra/Js/';

function header(dom) {
    const { h, document } = dom;
    const toggle = h('summary', { class: 'mobile-nav__toggle' }, 'Menu');
    const link = h('a', { href: '#concept' }, 'Concept');
    const menu = h('details', { class: 'mobile-nav' }, toggle, h('nav', {}, link));
    const bar = h('header', { class: 'site-header', 'data-tpl-header': '' }, menu);
    const outside = h('p', {}, 'Page text');
    document.body.append(bar, outside);
    return { bar, menu, toggle, link, outside };
}

const scroll = (dom, y) => {
    globalThis.scrollY = y;
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
};

test('Ombra/header binds once and follows the scroll position (upstream is-scrolled at 12 px)', async () => {
    const dom = installDom();
    const { bar } = header(dom);
    const { init } = await freshImport(`${OMBRA}header.js`);
    init();
    init();
    assert.equal(dom.window.listeners.get('scroll').length, 1, 'init twice binds one scroll listener');
    assert.equal(bar.classList.contains('is-scrolled'), false, 'transparent at the top');
    scroll(dom, 13);
    assert.equal(bar.classList.contains('is-scrolled'), true, 'night background once scrolled');
    scroll(dom, 4);
    assert.equal(bar.classList.contains('is-scrolled'), false, 'transparent again near the top');
});

test('Ombra/header starts scrolled on a page opened half-way down', async () => {
    const dom = installDom({ scrollY: 900 });
    const { bar } = header(dom);
    (await freshImport(`${OMBRA}header.js`)).init();
    assert.equal(bar.classList.contains('is-scrolled'), true);
});

test('Ombra/header closes the details menu after a link, on Escape (focus back) and on a click outside', async () => {
    const dom = installDom();
    const { menu, toggle, link, outside } = header(dom);
    (await freshImport(`${OMBRA}header.js`)).init();

    menu.setAttribute('open', '');
    dom.fire(link, 'click');
    assert.equal(menu.hasAttribute('open'), false, 'a link closes it');

    menu.setAttribute('open', '');
    dom.fire(toggle, 'click');
    assert.equal(menu.hasAttribute('open'), true, 'a click on the toggle is left to <details>');

    dom.key(link, 'Escape');
    assert.equal(menu.hasAttribute('open'), false, 'Escape closes it');
    assert.equal(dom.document.activeElement, toggle, 'focus returns to the toggle');

    menu.setAttribute('open', '');
    dom.fire(outside, 'click');
    assert.equal(menu.hasAttribute('open'), false, 'a click outside closes it');

    dom.key(link, 'Escape');
    assert.equal(dom.document.activeElement, toggle, 'Escape on a closed menu changes nothing');
});

test('Ombra/header closes the menu when the keyboard focus leaves it, and on Escape from the page', async () => {
    const dom = installDom();
    const { menu, toggle, link, outside } = header(dom);
    (await freshImport(`${OMBRA}header.js`)).init();
    const focusout = (target, relatedTarget) => {
        const event = new dom.Event('focusout', { bubbles: true });
        event.relatedTarget = relatedTarget;
        target.dispatchEvent(event);
    };

    menu.setAttribute('open', '');
    focusout(toggle, link);
    assert.equal(menu.hasAttribute('open'), true, 'focus moving inside the menu keeps it open');
    focusout(link, null);
    assert.equal(menu.hasAttribute('open'), true, 'a click on the panel itself (no new focus) keeps it open');
    focusout(link, outside);
    assert.equal(menu.hasAttribute('open'), false, 'Tab past the last link closes it');
    assert.notEqual(dom.document.activeElement, toggle, 'without taking the focus back');

    menu.setAttribute('open', '');
    dom.key(outside, 'Escape');
    assert.equal(menu.hasAttribute('open'), false, 'Escape on the page closes the open menu');
    assert.equal(dom.document.activeElement, toggle, 'and returns focus to the toggle');
});

test('Ombra/header without a menu only follows the scroll position', async () => {
    const dom = installDom();
    const bar = dom.h('header', { 'data-tpl-header': '' });
    dom.document.body.append(bar);
    (await freshImport(`${OMBRA}header.js`)).init();
    scroll(dom, 40);
    assert.equal(bar.classList.contains('is-scrolled'), true);
});

test('Ombra ships one theme module within the per-file budget', () => {
    const size = gzipSync(readFileSync(new URL(`${OMBRA}header.js`, import.meta.url)), { level: 9 }).length;
    assert.ok(size <= 1024, `header.js ${size} B gzip`);
});
