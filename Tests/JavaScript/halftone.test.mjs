// Halftone theme module: Themes/Halftone/Js/theme.js (the one-word System / Light / Dark switch).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

const DARK = '(prefers-color-scheme: dark)';
const MODULE = '../../Resources/Public/Themes/Halftone/Js/theme.js';

function switchButton(dom) {
    const { h, document } = dom;
    const label = h('span', { 'data-halftone-theme-label': '' }, 'System');
    const button = h('button', { type: 'button', 'data-halftone-theme': '', hidden: true, 'data-label-system': 'System', 'data-label-light': 'Light', 'data-label-dark': 'Dark' }, label);
    document.body.append(button);
    return { button, label };
}

test('init twice binds once; the switch appears with JS and names the current choice', async () => {
    const dom = installDom();
    dom.document.documentElement.setAttribute('data-tpl-theme-key', 'tpl-theme-halftone');
    const { button, label } = switchButton(dom);
    const { init } = await freshImport(MODULE);
    init();
    init();
    assert.equal(button.hidden, false);
    assert.equal(label.textContent, 'System');
    button.click();
    assert.equal(label.textContent, 'Light', 'one click moves on once (not twice)');
    assert.equal(dom.storage.getItem('tpl-theme-halftone'), 'light');
});

test('cycles System -> Light -> Dark -> System, storing per site and removing System', async () => {
    const dom = installDom();
    dom.document.documentElement.setAttribute('data-tpl-theme-key', 'tpl-theme-halftone');
    const { button, label } = switchButton(dom);
    const { init } = await freshImport(MODULE);
    init();
    const html = dom.document.documentElement;
    button.click();
    button.click();
    assert.equal(label.textContent, 'Dark');
    assert.equal(html.getAttribute('data-tpl-scheme'), 'dark');
    assert.ok(html.classList.contains('dark'));
    assert.equal(html.style.colorScheme, 'dark');
    button.click();
    assert.equal(label.textContent, 'System');
    assert.equal(dom.storage.getItem('tpl-theme-halftone'), null, 'System removes the stored value');
    dom.setMedia(DARK, true);
    assert.equal(html.getAttribute('data-tpl-scheme'), 'dark', 'System follows the OS');
});

test('reads the stored choice and survives blocked storage', async () => {
    const dom = installDom();
    dom.storage.setItem('tpl-theme', 'dark');
    const { label } = switchButton(dom);
    const { init } = await freshImport(MODULE);
    init();
    assert.equal(label.textContent, 'Dark');

    const blocked = installDom({ storageThrows: true });
    const second = switchButton(blocked);
    const fresh = await freshImport(MODULE);
    fresh.init();
    second.button.click();
    assert.equal(blocked.document.documentElement.getAttribute('data-tpl-theme'), 'light');
});
