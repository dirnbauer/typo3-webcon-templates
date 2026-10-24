import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

// Atelier Kō's catalogue (Resources/Private/Themes/AtelierKo/ContentElements/posts, variant 17):
// two chip groups that must both match, the zero-padded ICU count, the empty state and the
// #category=…/#material=… preselection of Themes/AtelierKo/Js/catalogue.js.
const MODULE = '../../Resources/Public/Themes/AtelierKo/Js/catalogue.js';
const PATTERN = '{shown} {count, plural, one {piece} other {pieces}} shown';
const PIECES = [
    ['Oken Stool', 'Seating', 'Oak', '320'],
    ['Arvid Chair', 'Seating', 'Ash', '840'],
    ['Low Plinth Table', 'Tables', 'Walnut', '1200'],
    ['Monolith Bench', 'Seating', 'Oak', '1480'],
    ['Halla Shelf', 'Storage', 'Oak', '460'],
    ['Tora Desk', 'Tables', 'Walnut', '1980'],
];

function catalogue(dom) {
    const { h, document } = dom;
    const group = (name, values) => {
        const chips = ['', ...values].map((value, i) => h('button', { type: 'button', class: 'chip', 'data-tpl-catalogue-chip': value, 'aria-pressed': i === 0 ? 'true' : 'false' }, value || 'All'));
        return { el: h('div', { 'data-tpl-catalogue-group': name }, h('div', { role: 'group' }, chips)), chips };
    };
    const category = group('category', ['Seating', 'Tables', 'Storage']);
    const material = group('material', ['Oak', 'Ash', 'Walnut']);
    const controls = h('section', { 'data-tpl-filter-controls': '', hidden: true }, category.el, material.el);
    const count = h('p', { 'data-tpl-filter-count': '', 'data-tpl-filter-pattern': PATTERN }, '06 pieces shown');
    const empty = h('p', { 'data-tpl-filter-empty': '', hidden: true }, 'No pieces match that combination.');
    const items = PIECES.map(([name, cat, mat, price]) => h('li', { 'data-tpl-filter-item': '', 'data-tpl-catalogue-category': cat, 'data-tpl-catalogue-material': mat, 'data-tpl-filter-price': price }, name));
    const root = h('div', { 'data-tpl-filter': '', 'data-tpl-catalogue': '' }, controls, count, empty, h('ul', {}, items));
    document.body.append(root);
    return { root, controls, count, empty, items, category, material };
}

const visible = (items) => items.filter((i) => !i.hidden).map((i) => i.textContent);

test('AtelierKo/catalogue binds once, shows the controls and keeps every piece', async () => {
    const dom = installDom();
    const c = catalogue(dom);
    const { init } = await freshImport(MODULE);
    init();
    init();
    assert.equal(c.controls.hidden, false);
    assert.equal(visible(c.items).length, 6);
    assert.equal(c.count.textContent, '06 pieces shown');
    assert.equal(c.empty.hidden, true);
    c.category.chips[1].click();
    assert.deepEqual(c.category.chips.map((b) => b.getAttribute('aria-pressed')), ['false', 'true', 'false', 'false'], 'one listener: the chip stays pressed');
});

test('both groups must match; the count pluralises and pads; an empty combination shows the note', async () => {
    const dom = installDom();
    const c = catalogue(dom);
    const { init } = await freshImport(MODULE);
    init();
    c.category.chips[1].click(); // Seating
    assert.deepEqual(visible(c.items), ['Oken Stool', 'Arvid Chair', 'Monolith Bench']);
    assert.equal(c.count.textContent, '03 pieces shown');
    c.material.chips[2].click(); // Ash
    assert.deepEqual(visible(c.items), ['Arvid Chair']);
    assert.equal(c.count.textContent, '01 piece shown');
    c.category.chips[3].click(); // Storage + Ash
    assert.deepEqual(visible(c.items), []);
    assert.equal(c.count.textContent, '00 pieces shown');
    assert.equal(c.empty.hidden, false);
    c.material.chips[0].click(); // all materials
    assert.deepEqual(visible(c.items), ['Halla Shelf']);
    assert.equal(c.empty.hidden, true);
    assert.deepEqual(c.material.chips.map((b) => b.getAttribute('aria-pressed')), ['true', 'false', 'false', 'false']);
});

test('#material=… preselects a chip; an unknown value keeps "all"', async () => {
    let dom = installDom({ url: 'https://example.test/templates/atelier-ko/catalog#material=Walnut' });
    let c = catalogue(dom);
    let { init } = await freshImport(MODULE);
    init();
    assert.deepEqual(visible(c.items), ['Low Plinth Table', 'Tora Desk']);
    assert.equal(c.material.chips[3].getAttribute('aria-pressed'), 'true');
    assert.equal(c.count.textContent, '02 pieces shown');

    dom = installDom({ url: 'https://example.test/templates/atelier-ko/catalog#material=Teak' });
    c = catalogue(dom);
    ({ init } = await freshImport(MODULE));
    init();
    assert.equal(visible(c.items).length, 6);
    assert.equal(c.material.chips[0].getAttribute('aria-pressed'), 'true');
});

test('the shared sort module orders the same items by their numeric price', async () => {
    const dom = installDom();
    const { h } = dom;
    const c = catalogue(dom);
    const select = h('select', { 'data-tpl-sort': '' }, h('option', { value: '' }, 'Featured'), h('option', { value: 'price' }, 'Low to high'), h('option', { value: '-price' }, 'High to low'));
    c.controls.append(select);
    await freshImport(MODULE).then((m) => m.init());
    const sort = await freshImport('../../Resources/Public/Js/modules/sort.js');
    sort.init();
    select.value = 'price';
    dom.fire(select, 'change');
    const list = c.items[0].parentElement;
    assert.deepEqual(list.children.map((li) => li.textContent), ['Oken Stool', 'Halla Shelf', 'Arvid Chair', 'Low Plinth Table', 'Monolith Bench', 'Tora Desk']);
});
