import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

const YOGA = '../../Resources/Public/Themes/YogaFitness/Js/';
const STILL = '(prefers-reduced-motion: reduce)';

// --------------------------------------------------------------------- nav

function header(dom) {
    const { h, document } = dom;
    const links = ['Home', 'Classes', 'Contact'].map((label) => h('a', { href: '#' + label }, label));
    const nav = h('nav', { id: 'primary-nav', class: 'nav' }, links);
    const toggle = h('button', { type: 'button', 'aria-controls': 'primary-nav', 'aria-expanded': 'false', 'data-tpl-nav-toggle': '' }, 'Menu');
    const bar = h('header', { class: 'site-header' }, nav, toggle);
    const outside = h('a', { href: '#main' }, 'Main');
    document.body.append(bar, outside);
    return { nav, toggle, links, outside };
}

test('YogaFitness/nav binds once, opens and closes the panel with the button', async () => {
    const dom = installDom({ media: { '(min-width: 1081px)': false } });
    const s = header(dom);
    const { init } = await freshImport(`${YOGA}nav.js`);
    init();
    init();
    dom.fire(s.toggle, 'click');
    assert.equal(s.toggle.getAttribute('aria-expanded'), 'true', 'one click opens (bound once)');
    assert.equal(s.nav.classList.contains('is-open'), true);
    dom.fire(s.toggle, 'click');
    assert.equal(s.toggle.getAttribute('aria-expanded'), 'false');
    assert.equal(s.nav.classList.contains('is-open'), false);
});

test('YogaFitness/nav closes on Escape (focus back), a link, focus outside and wide screens', async () => {
    const dom = installDom({ media: { '(min-width: 1081px)': false } });
    const s = header(dom);
    (await freshImport(`${YOGA}nav.js`)).init();
    dom.fire(s.toggle, 'click');
    dom.key(s.links[1], 'Escape');
    assert.equal(s.toggle.getAttribute('aria-expanded'), 'false');
    assert.equal(dom.document.activeElement, s.toggle, 'Escape returns the focus to the button');
    dom.fire(s.toggle, 'click');
    dom.fire(s.links[2], 'click');
    assert.equal(s.nav.classList.contains('is-open'), false, 'a link closes the panel');
    dom.fire(s.toggle, 'click');
    dom.fire(s.outside, 'focusin');
    assert.equal(s.nav.classList.contains('is-open'), false, 'focus outside the header closes it');
    dom.fire(s.toggle, 'click');
    dom.setMedia('(min-width: 1081px)', true);
    assert.equal(s.toggle.getAttribute('aria-expanded'), 'false', 'growing past 1080 px closes it');
});

// ------------------------------------------------------------ focus + spots

function focus(dom, selected = 1) {
    const { h, document } = dom;
    const tabs = ['Release Your Neck', 'Open Your Shoulders', 'Lengthen Your Spine'].map((title, i) => h('div', { class: 'focus__tab', id: `t${i}`, 'data-tpl-focus-tab': String(i) }, h('span', { class: 'focus__tab-title' }, title)));
    const list = h('div', { class: 'focus__tabs', 'data-tpl-focus-list': 'Focus areas' }, tabs);
    const spots = ['58% 37%', '72% 46%', 'bad'].map((at, i) => h('button', { class: 'hotspot', type: 'button', hidden: true, 'aria-pressed': 'false', 'data-tpl-focus-at': at, 'data-tpl-focus-hotspot': String(i) }));
    const label = h('strong', { 'data-tpl-focus-label': '' }, 'Open Your Shoulders');
    const count = h('span', { 'data-tpl-focus-count': '', 'data-tpl-focus-format': 'Focus {current} / {total}' }, 'Focus 02 / 03');
    const panel = h('div', { id: 'panel', 'data-tpl-focus-panel': '' }, spots, label, count);
    const box = h('section', { 'data-tpl-focus': String(selected) }, list, panel);
    document.body.append(box);
    return { tabs, list, spots, label, count, panel };
}

test('YogaFitness/focus turns the areas into tabs once and selects the area that carries the photo', async () => {
    const dom = installDom();
    const s = focus(dom);
    const { init } = await freshImport(`${YOGA}focus.js`);
    init();
    init();
    assert.equal(s.list.getAttribute('role'), 'tablist');
    assert.equal(s.list.getAttribute('aria-label'), 'Focus areas');
    assert.equal(s.panel.getAttribute('role'), 'tabpanel');
    assert.deepEqual(s.tabs.map((t) => t.getAttribute('role')), ['tab', 'tab', 'tab']);
    assert.deepEqual(s.tabs.map((t) => t.getAttribute('aria-selected')), ['false', 'true', 'false']);
    assert.deepEqual(s.tabs.map((t) => t.tabIndex), [-1, 0, -1], 'roving tabindex');
    assert.equal(s.panel.getAttribute('aria-labelledby'), 't1');
    assert.equal(s.count.textContent, 'Focus 02 / 03');
});

test('YogaFitness/focus follows arrows, Home/End and hotspot clicks', async () => {
    const dom = installDom();
    const s = focus(dom, 0);
    (await freshImport(`${YOGA}focus.js`)).init();
    dom.key(s.tabs[0], 'ArrowDown');
    assert.equal(s.tabs[1].getAttribute('aria-selected'), 'true');
    assert.equal(dom.document.activeElement, s.tabs[1], 'the focus moves with the selection');
    dom.key(s.tabs[1], 'End');
    assert.equal(s.tabs[2].getAttribute('aria-selected'), 'true');
    dom.key(s.tabs[2], 'ArrowRight');
    assert.equal(s.tabs[0].getAttribute('aria-selected'), 'true', 'wraps around');
    dom.key(s.tabs[0], 'ArrowUp');
    assert.equal(s.tabs[2].getAttribute('aria-selected'), 'true');
    dom.fire(s.spots[1], 'click');
    assert.equal(s.tabs[1].getAttribute('aria-selected'), 'true', 'a hotspot selects its area');
    assert.deepEqual(s.spots.map((b) => b.getAttribute('aria-pressed')), ['false', 'true', 'false']);
    assert.equal(s.label.textContent, 'Open Your Shoulders');
    assert.equal(s.count.textContent, 'Focus 02 / 03');
});

test('YogaFitness/spots places valid hotspots once and keeps invalid ones hidden', async () => {
    const dom = installDom();
    const s = focus(dom);
    const { init } = await freshImport(`${YOGA}spots.js`);
    init();
    init();
    assert.equal(s.spots[0].hidden, false);
    assert.equal(s.spots[0].style.getPropertyValue('--x'), '58%');
    assert.equal(s.spots[1].style.getPropertyValue('--y'), '46%');
    assert.equal(s.spots[2].hidden, true, 'a position that is not two percentages is never shown');
});

// ----------------------------------------------------------------- stories

function stories(dom) {
    const { h, document } = dom;
    const items = ['Priya Nair', 'Daniel Brooks', 'Elena Ruiz'].map((name, i) => h('div', { class: 'story', 'aria-label': `Story ${i + 1} of 3: ${name}`, 'data-tpl-story': '' },
        h('div', { class: 'story__media' }),
        h('blockquote', { class: 'story__quote' }, 'Quote'),
        h('button', { type: 'button', 'data-tpl-story-step': '-1' }, 'Previous'),
        h('button', { type: 'button', 'data-tpl-story-step': '1' }, 'Next')));
    const status = h('p', { 'data-tpl-stories-status': '' });
    const box = h('div', { 'data-tpl-stories': '' }, items, status);
    document.body.append(box);
    return { items, status };
}

test('YogaFitness/stories shows one story, pages with wrap-around and announces it (reduced motion)', async () => {
    const dom = installDom({ media: { [STILL]: true } });
    const s = stories(dom);
    const { init } = await freshImport(`${YOGA}stories.js`);
    init();
    init();
    assert.deepEqual(s.items.map((i) => i.hidden), [false, true, true]);
    dom.fire(s.items[0].querySelector('[data-tpl-story-step="1"]'), 'click');
    assert.deepEqual(s.items.map((i) => i.hidden), [true, false, true], 'one click = one step (bound once)');
    assert.equal(s.status.textContent, 'Story 2 of 3: Daniel Brooks');
    assert.equal(dom.document.activeElement, s.items[1].querySelector('[data-tpl-story-step="1"]'), 'the focus stays on the same arrow');
    dom.fire(s.items[1].querySelector('[data-tpl-story-step="-1"]'), 'click');
    dom.fire(s.items[0].querySelector('[data-tpl-story-step="-1"]'), 'click');
    assert.deepEqual(s.items.map((i) => i.hidden), [true, true, false], 'previous from the first wraps to the last');
});

test('YogaFitness/stories fades between stories when motion is allowed', async () => {
    const dom = installDom({ media: { [STILL]: false } });
    const s = stories(dom);
    (await freshImport(`${YOGA}stories.js`)).init();
    dom.fire(s.items[0].querySelector('[data-tpl-story-step="1"]'), 'click');
    assert.equal(s.items[0].querySelector('.story__quote').classList.contains('is-fading'), true, 'the old story fades out first');
    await new Promise((resolve) => setTimeout(resolve, 320));
    assert.deepEqual(s.items.map((i) => i.hidden), [true, false, true]);
    dom.flushFrames();
    assert.equal(s.items[1].querySelector('.story__quote').classList.contains('is-fading'), false, 'and the new one fades in');
});

test('YogaFitness/stories leaves a single story alone', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const only = h('div', { 'data-tpl-story': '' });
    document.body.append(h('div', { 'data-tpl-stories': '' }, only));
    (await freshImport(`${YOGA}stories.js`)).init();
    assert.equal(only.hidden, false);
});
