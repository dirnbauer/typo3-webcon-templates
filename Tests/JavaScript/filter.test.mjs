import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

const PATTERN = '{count, plural, =0 {Nothing matches} one {# piece} other {# pieces}}';

function catalogue(dom) {
    const { h, document } = dom;
    const items = [
        h('li', { 'data-tpl-filter-item': '', 'data-tpl-filter-tags': 'chairs oak', 'data-tpl-filter-price': '245' }, 'Oak chair'),
        h('li', { 'data-tpl-filter-item': '', 'data-tpl-filter-tags': 'tables', 'data-tpl-filter-price': '1200' }, 'Long table'),
        h('li', { 'data-tpl-filter-item': '', 'data-tpl-filter-tags': 'chairs', 'data-tpl-filter-price': '90' }, 'Café stool'),
    ];
    const chips = ['', 'chairs', 'tables'].map((tag, i) => h('button', { type: 'button', 'data-tpl-filter-chip': tag, 'aria-pressed': i === 0 ? 'true' : 'false' }, tag || 'All'));
    const search = h('input', { type: 'search', 'data-tpl-filter-search': '' });
    const sort = h('select', { 'data-tpl-sort': '' }, h('option', { value: '' }, 'Featured'), h('option', { value: 'price' }, 'Price up'), h('option', { value: '-price' }, 'Price down'), h('option', { value: 'title' }, 'Name'));
    const controls = h('div', { 'data-tpl-filter-controls': '', hidden: true }, chips, search, sort);
    const count = h('p', { 'data-tpl-filter-count': '', 'aria-live': 'polite', 'data-tpl-filter-pattern': PATTERN }, '3 pieces');
    const empty = h('p', { 'data-tpl-filter-empty': '', hidden: true }, 'Try another word.');
    const list = h('ul', {}, items);
    const root = h('div', { 'data-tpl-filter': '' }, controls, count, list, empty);
    document.body.append(root);
    return { root, items, chips, search, sort, controls, count, empty, list };
}

const visible = (items) => items.filter((i) => !i.hidden).map((i) => i.textContent);

test('shows the controls and renders the ICU count', async () => {
    const dom = installDom();
    const c = catalogue(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/filter.js');
    init();
    init();
    assert.equal(c.controls.hidden, false);
    assert.equal(c.count.textContent, '3 pieces');
    assert.equal(c.empty.hidden, true);
});

test('chips filter by tag with aria-pressed, search folds case and accents, empty state appears', async () => {
    const dom = installDom();
    const c = catalogue(dom);
    const events = [];
    c.root.addEventListener('tpl:filter', (e) => events.push(e.detail));
    const { init } = await freshImport('../../Resources/Public/Js/modules/filter.js');
    init();
    c.chips[1].click();
    assert.deepEqual(visible(c.items), ['Oak chair', 'Café stool']);
    assert.deepEqual(c.chips.map((b) => b.getAttribute('aria-pressed')), ['false', 'true', 'false']);
    assert.equal(c.count.textContent, '2 pieces');

    c.search.value = 'CAFE';
    dom.fire(c.search, 'input');
    assert.deepEqual(visible(c.items), ['Café stool']);
    assert.equal(c.count.textContent, '1 piece');

    c.search.value = 'sofa';
    dom.fire(c.search, 'input');
    assert.equal(c.count.textContent, 'Nothing matches');
    assert.equal(c.empty.hidden, false);
    assert.deepEqual(events.at(-1), { tag: 'chairs', shown: 0 });

    c.chips[0].click();
    c.search.value = '';
    dom.fire(c.search, 'input');
    assert.equal(visible(c.items).length, 3);
});

test('sort reorders numerically, descending and by text, and restores source order', async () => {
    const dom = installDom();
    const c = catalogue(dom);
    c.items[0].setAttribute('data-tpl-filter-title', 'Oak chair');
    c.items[1].setAttribute('data-tpl-filter-title', 'Long table');
    c.items[2].setAttribute('data-tpl-filter-title', 'Cafe stool');
    const { init } = await freshImport('../../Resources/Public/Js/modules/sort.js');
    init();
    const order = () => c.list.children.map((li) => li.textContent);
    c.sort.value = 'price';
    dom.fire(c.sort, 'change');
    assert.deepEqual(order(), ['Café stool', 'Oak chair', 'Long table'], '90 < 245 < 1200 (numeric, not text)');
    c.sort.value = '-price';
    dom.fire(c.sort, 'change');
    assert.deepEqual(order(), ['Long table', 'Oak chair', 'Café stool']);
    c.sort.value = 'title';
    dom.fire(c.sort, 'change');
    assert.deepEqual(order(), ['Café stool', 'Long table', 'Oak chair']);
    c.sort.value = '';
    dom.fire(c.sort, 'change');
    assert.deepEqual(order(), ['Oak chair', 'Long table', 'Café stool']);
});

test('icu.plural picks exact, CLDR and other branches and localises #', async () => {
    installDom();
    const { plural, fill } = await freshImport('../../Resources/Public/Js/modules/icu.js');
    assert.equal(plural(PATTERN, 0, 'en'), 'Nothing matches');
    assert.equal(plural(PATTERN, 1, 'en'), '1 piece');
    assert.equal(plural(PATTERN, 1234, 'en'), '1,234 pieces');
    assert.equal(plural(PATTERN, 1234, 'de'), '1.234 pieces');
    assert.equal(plural('{n, plural, one {# Stück} other {# Stück}}', 2, 'de'), '2 Stück');
    assert.equal(plural('# items', 5, 'en'), '5 items', 'a pattern without branches keeps working');
    assert.equal(fill('{current} of {total}', { current: 2, total: 5 }), '2 of 5');
    assert.equal(fill('{current} of {missing}', { current: 2 }), '2 of {missing}');
});
