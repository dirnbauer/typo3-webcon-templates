import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

function anchorTabs(dom) {
    const { h, document } = dom;
    const tabs = ['overview', 'details', 'faq'].map((id) => h('a', { href: `#${id}`, 'data-tpl-tab': '' }, id));
    const panels = ['overview', 'details', 'faq'].map((id) => h('section', { id, 'data-tpl-tab-panel': '' }, `${id} text`));
    const list = h('div', { 'data-tpl-tablist': '', 'aria-label': 'Sections' }, tabs);
    document.body.append(h('div', { 'data-tpl-tabs': '' }, list, panels));
    return { tabs, panels, list };
}

test('anchor baseline becomes an ARIA tablist with one visible panel', async () => {
    const dom = installDom();
    const { tabs, panels, list } = anchorTabs(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/tabs.js');
    init();
    init();
    assert.equal(list.getAttribute('role'), 'tablist');
    assert.deepEqual(tabs.map((t) => t.getAttribute('role')), ['tab', 'tab', 'tab']);
    assert.deepEqual(tabs.map((t) => t.getAttribute('aria-selected')), ['true', 'false', 'false']);
    assert.deepEqual(tabs.map((t) => t.tabIndex), [0, -1, -1]);
    assert.deepEqual(panels.map((p) => p.hidden), [false, true, true]);
    assert.equal(panels[1].getAttribute('role'), 'tabpanel');
    assert.equal(panels[1].getAttribute('aria-labelledby'), tabs[1].id);
    assert.equal(tabs[1].getAttribute('aria-controls'), 'details');
});

test('click selects; arrow keys, Home and End move focus and selection with wrap-around', async () => {
    const dom = installDom();
    const { tabs, panels } = anchorTabs(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/tabs.js');
    init();
    tabs[1].click();
    assert.deepEqual(panels.map((p) => p.hidden), [true, false, true]);
    const event = dom.key(tabs[1], 'ArrowRight');
    assert.equal(event.defaultPrevented, true);
    assert.equal(dom.document.activeElement, tabs[2]);
    dom.key(tabs[2], 'ArrowRight');
    assert.equal(dom.document.activeElement, tabs[0], 'wraps to the first tab');
    dom.key(tabs[0], 'ArrowLeft');
    assert.equal(dom.document.activeElement, tabs[2], 'wraps to the last tab');
    dom.key(tabs[2], 'Home');
    assert.equal(tabs[0].getAttribute('aria-selected'), 'true');
    dom.key(tabs[0], 'End');
    assert.equal(tabs[2].getAttribute('aria-selected'), 'true');
    assert.equal(dom.key(tabs[2], 'a').defaultPrevented, false, 'other keys pass through');
});

test('a location hash pointing at a panel selects it', async () => {
    const dom = installDom({ url: 'https://example.test/page#faq' });
    const { panels } = anchorTabs(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/tabs.js');
    init();
    assert.deepEqual(panels.map((p) => p.hidden), [true, true, false]);
});

test('radio + label baseline keeps the radio checked and hides the radios from keyboard users', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const radios = ['monthly', 'annual'].map((v, i) => h('input', { type: 'radio', name: 'plan', id: `r-${v}`, value: v, checked: i === 1 }));
    const labels = ['monthly', 'annual'].map((v) => h('label', { for: `r-${v}`, 'data-tpl-tab': `p-${v}` }, v));
    const panels = ['monthly', 'annual'].map((v) => h('div', { id: `p-${v}` }, v));
    document.body.append(h('div', { 'data-tpl-tabs': '' }, radios, h('div', { 'data-tpl-tablist': '' }, labels), panels));
    const { init } = await freshImport('../../Resources/Public/Js/modules/tabs.js');
    init();
    assert.deepEqual(panels.map((p) => p.hidden), [true, false], 'the checked radio wins');
    assert.deepEqual(radios.map((r) => r.tabIndex), [-1, -1]);
    labels[0].click();
    assert.equal(radios[0].checked, true);
    assert.equal(radios[1].checked, false);
    assert.deepEqual(panels.map((p) => p.hidden), [false, true]);
});

test('a group with a missing panel is left alone', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const tab = h('a', { href: '#missing', 'data-tpl-tab': '' }, 'x');
    document.body.append(h('div', { 'data-tpl-tabs': '' }, h('div', {}, tab)));
    const { init } = await freshImport('../../Resources/Public/Js/modules/tabs.js');
    init();
    assert.equal(tab.getAttribute('role'), null);
});
