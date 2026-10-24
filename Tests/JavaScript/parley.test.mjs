import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

const PARLEY = '../../Resources/Public/Themes/Parley/Js/';

function header(dom) {
    const { h, document } = dom;
    const link = h('a', { href: '#pricing' }, 'Pricing');
    const toggle = h('button', { type: 'button', 'aria-expanded': 'false', 'aria-label': 'Open menu', 'data-tpl-nav-toggle': '', 'data-tpl-nav-close': 'Close menu', hidden: true });
    const menu = h('div', { 'data-tpl-nav-menu': '' }, link);
    const bar = h('header', { class: 'nav-bar', 'data-tpl-nav': '' }, toggle, menu);
    const hero = h('section', { id: 'hero' });
    hero.rect = { left: 0, top: 0, width: 1200, height: 700 };
    bar.rect = { left: 0, top: 0, width: 1200, height: 73 };
    document.body.append(bar, hero);
    return { bar, toggle, menu, link, hero };
}

const scroll = (dom, y) => {
    globalThis.scrollY = y;
    dom.fire(dom.window, 'scroll', { bubbles: false });
    dom.flushFrames();
};

test('Parley/nav binds once, hides on the way down, returns on the way up and blurs over the hero', async () => {
    const dom = installDom();
    const r = header(dom);
    const { init } = await freshImport(`${PARLEY}nav.js`);
    init();
    init();
    assert.equal(r.bar.classList.contains('tpl-over-hero'), true, 'over the hero at the top');
    assert.equal(dom.window.listeners.get('scroll').length, 1, 'init twice binds one scroll listener');
    r.hero.rect = { left: 0, top: -800, width: 1200, height: 700 };
    scroll(dom, 400);
    assert.equal(r.bar.classList.contains('tpl-hidden'), true, 'hides on the way down');
    assert.equal(r.bar.classList.contains('tpl-over-hero'), false, 'no blur below the hero');
    scroll(dom, 300);
    assert.equal(r.bar.classList.contains('tpl-hidden'), false, 'returns on the way up');
    scroll(dom, 700);
    dom.fire(r.link, 'focusin');
    assert.equal(r.bar.classList.contains('tpl-hidden'), false, 'focus brings it back');
});

test('Parley/nav reveals the burger and opens and closes the menu (click, link, Escape)', async () => {
    const dom = installDom();
    const r = header(dom);
    (await freshImport(`${PARLEY}nav.js`)).init();
    assert.equal(r.toggle.hidden, false, 'the burger is revealed by JS');
    r.toggle.click();
    assert.equal(r.bar.classList.contains('is-open'), true);
    assert.equal(r.toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(r.toggle.getAttribute('aria-label'), 'Close menu');
    scroll(dom, 900);
    assert.equal(r.bar.classList.contains('tpl-hidden'), false, 'an open menu keeps the bar');
    r.link.click();
    assert.equal(r.bar.classList.contains('is-open'), false, 'a followed link closes it');
    assert.equal(r.toggle.getAttribute('aria-label'), 'Open menu');
    r.toggle.click();
    dom.fire(dom.window, 'keydown', { key: 'Escape', bubbles: false });
    assert.equal(r.bar.classList.contains('is-open'), false, 'Escape closes it');
    assert.equal(dom.document.activeElement, r.toggle, 'focus returns to the burger');
});

test('Parley/cards opens the card under the pointer or focus and keeps it open', async () => {
    const dom = installDom({ media: { '(min-width: 1201px)': true } });
    const { h, document } = dom;
    const cards = [1, 2, 3, 4].map((n) => h('div', { class: n === 2 ? 'wcard is-active' : 'wcard', tabindex: '0' }, `card ${n}`));
    const row = h('div', { class: 'why-cards', 'data-tpl-cards': '' }, cards);
    document.body.append(row);
    const { init } = await freshImport(`${PARLEY}cards.js`);
    init();
    init();
    assert.equal(row.classList.contains('tpl-sticky'), true, 'JS mode switches the CSS fallback off');
    dom.fire(cards[3], 'pointerenter', { bubbles: false });
    assert.deepEqual(cards.map((c) => c.classList.contains('is-active')), [false, false, false, true]);
    dom.fire(cards[3], 'pointerleave', { bubbles: false });
    assert.equal(cards[3].classList.contains('is-active'), true, 'stays open after the pointer leaves');
    dom.fire(cards[0], 'focus', { bubbles: false });
    assert.deepEqual(cards.map((c) => c.classList.contains('is-active')), [true, false, false, false]);
    assert.equal(cards[0].listeners.get('pointerenter').length, 1, 'init twice binds once');
});

test('Parley/cards keeps the cards in the tab order only where they open (from 1201 px)', async () => {
    const dom = installDom({ media: { '(min-width: 1201px)': false } });
    const { h, document } = dom;
    const cards = [1, 2].map((n) => h('div', { class: 'wcard', tabindex: '0', role: 'listitem' }, `card ${n}`));
    const row = h('div', { class: 'why-cards', 'data-tpl-cards': '' }, cards);
    document.body.append(row);
    const { init } = await freshImport(`${PARLEY}cards.js`);
    init();
    assert.deepEqual(cards.map((c) => c.getAttribute('tabindex')), [null, null], 'phones and tablets: every card is open, no focus stop');
    dom.setMedia('(min-width: 1201px)', true);
    assert.deepEqual(cards.map((c) => c.getAttribute('tabindex')), ['0', '0'], 'desktop: focus opens a card');
});
