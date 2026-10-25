import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

test('moduleUrl maps shared and theme tokens and rejects anything else', async () => {
    installDom();
    const { moduleUrl } = await freshImport('../../Resources/Public/Js/boot.js');
    const base = 'https://example.test/_assets/abc/Js/boot.js?1700000000';
    assert.equal(moduleUrl('menu', base), 'https://example.test/_assets/abc/Js/modules/menu.js?1700000000');
    assert.equal(moduleUrl('Odera/marquee', base), 'https://example.test/_assets/abc/Themes/Odera/Js/marquee.js?1700000000');
    for (const bad of ['../evil', 'Menu', 'menu.js', 'https://x.test/a', 'odera/marquee', 'Odera/../x', 'a/b/c', '']) {
        assert.equal(moduleUrl(bad, base), null, bad);
    }
});

test('boot sets html.tpl-js, loads the named modules once and runs init(document)', async () => {
    const { document } = installDom();
    document.body.setAttribute('data-tpl-modules', 'toggle  toggle reveal not.valid');
    const errors = [];
    const warn = console.warn;
    console.warn = (...args) => errors.push(args.join(' '));
    try {
        const boot = await freshImport('../../Resources/Public/Js/boot.js');
        const loaded = await boot.ready;
        assert.deepEqual(loaded.sort(), ['reveal', 'toggle']);
    } finally {
        console.warn = warn;
    }
    assert.ok(document.documentElement.classList.contains('tpl-js'));
    assert.ok(!document.documentElement.classList.contains('tpl-edit'));
    assert.equal(errors.length, 1, 'one warning for the invalid token');
});

test('boot shows the still state in an element library preview (html.tpl-preview)', async () => {
    const { document } = installDom();
    document.documentElement.classList.add('tpl-preview');
    const boot = await freshImport('../../Resources/Public/Js/boot.js');
    await boot.ready;
    assert.ok(document.documentElement.classList.contains('tpl-edit'), 'previews render like the Visual Editor: motion modules stay still');
});

test('boot marks the Visual Editor and re-runs init on reloadFrames and tpl:init', async () => {
    const dom = installDom({ veInfo: { pageId: 1 } });
    const { document, h, window } = dom;
    document.body.setAttribute('data-tpl-modules', 'toggle');
    const boot = await freshImport('../../Resources/Public/Js/boot.js');
    await boot.ready;
    assert.ok(document.documentElement.classList.contains('tpl-edit'));

    const late = h('div', { 'data-tpl-toggle': '' }, h('input', { type: 'radio', name: 'b', value: 'annual', checked: true }));
    document.body.append(late);
    window.dispatchEvent(new dom.Event('message', { data: { command: 've_reloadFrames' } }));
    assert.equal(late.dataset.tplToggleState, 'annual', 've_reloadFrames re-runs init');

    const later = h('div', { 'data-tpl-toggle': '' }, h('input', { type: 'radio', name: 'c', value: 'monthly', checked: true }));
    document.body.append(later);
    document.dispatchEvent(new dom.Event('tpl:init', { detail: { root: later } }));
    assert.equal(later.dataset.tplToggleState, 'monthly', 'tpl:init re-runs init on the given root');
    assert.equal(typeof window.tplInit, 'function');
});
