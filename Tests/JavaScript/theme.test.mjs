import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { installDom, freshImport } from './dom-shim.mjs';

const DARK = '(prefers-color-scheme: dark)';
const themeBoot = readFileSync(new URL('../../Resources/Public/Js/theme-boot.js', import.meta.url), 'utf8');

function runThemeBoot(dom, key) {
    dom.document.currentScript = dom.h('script', key ? { 'data-tpl-theme-key': key } : {});
    vm.runInThisContext(themeBoot);
    dom.document.currentScript = null;
}

function buttons(dom) {
    const { h, document } = dom;
    const set = ['light', 'dark', 'system'].map((mode) => h('button', { type: 'button', 'data-tpl-theme-set': mode, hidden: true }, mode));
    const toggle = h('button', { type: 'button', 'data-tpl-theme-toggle': '', hidden: true }, 'Toggle');
    document.body.append(...set, toggle);
    return { set, toggle };
}

test('theme-boot applies the stored choice under the per-site key before paint', () => {
    const dom = installDom();
    dom.storage.setItem('tpl-theme-halftone', 'dark');
    runThemeBoot(dom, 'tpl-theme-halftone');
    const html = dom.document.documentElement;
    assert.equal(html.getAttribute('data-tpl-theme-key'), 'tpl-theme-halftone');
    assert.equal(html.getAttribute('data-tpl-theme'), 'dark');
    assert.equal(html.getAttribute('data-tpl-scheme'), 'dark');
    assert.ok(html.classList.contains('dark'));
    assert.equal(html.style.colorScheme, 'dark');
});

test('theme-boot follows the system when nothing (or garbage) is stored and survives blocked storage', () => {
    for (const options of [{ media: { [DARK]: true } }, { media: { [DARK]: true }, storageThrows: true }]) {
        const dom = installDom(options);
        if (!options.storageThrows) dom.storage.setItem('tpl-theme', 'neon');
        runThemeBoot(dom);
        const html = dom.document.documentElement;
        assert.equal(html.getAttribute('data-tpl-theme'), 'system');
        assert.equal(html.getAttribute('data-tpl-scheme'), 'dark');
    }
});

test('buttons choose, store and reflect the mode; system follows media changes', async () => {
    const dom = installDom();
    dom.document.documentElement.setAttribute('data-tpl-theme-key', 'tpl-theme-qp');
    const { set, toggle } = buttons(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/theme.js');
    init();
    init();
    const html = dom.document.documentElement;
    assert.equal(set[0].hidden, false, 'buttons ship hidden and appear with JS');
    assert.equal(html.getAttribute('data-tpl-theme'), 'system');
    assert.deepEqual(set.map((b) => b.getAttribute('aria-pressed')), ['false', 'false', 'true']);

    set[1].click();
    assert.equal(dom.storage.getItem('tpl-theme-qp'), 'dark');
    assert.equal(html.getAttribute('data-tpl-scheme'), 'dark');
    assert.equal(toggle.getAttribute('aria-pressed'), 'true');

    toggle.click();
    assert.equal(dom.storage.getItem('tpl-theme-qp'), 'light');
    assert.ok(!html.classList.contains('dark'));

    set[2].click();
    assert.equal(dom.storage.getItem('tpl-theme-qp'), null, 'system removes the stored value');
    dom.setMedia(DARK, true);
    assert.equal(html.getAttribute('data-tpl-scheme'), 'dark', 'system mode follows the OS');
});

test('blocked storage still switches the page', async () => {
    const dom = installDom({ storageThrows: true });
    const { set } = buttons(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/theme.js');
    init();
    set[1].click();
    assert.equal(dom.document.documentElement.getAttribute('data-tpl-scheme'), 'dark');
});
