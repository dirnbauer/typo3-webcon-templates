import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { installDom, freshImport } from './dom-shim.mjs';

const THEME = '../../Resources/Public/Themes/QuietPages/Js/';
const JS = new URL('../../Resources/Public/Js/', import.meta.url);
const gz = (url) => gzipSync(readFileSync(url), { level: 9 }).length;

// ------------------------------------------------------------------ header

test('QuietPages/header binds once, turns solid, hides on the way down and returns on the way up', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const link = h('a', { href: '#' }, 'Writing');
    const bar = h('header', { class: 'site-header', 'data-qp-header': '' }, link);
    bar.rect = { left: 0, top: 0, width: 1200, height: 72 };
    document.body.append(bar);
    const { init } = await freshImport(`${THEME}header.js`);
    init();
    init();
    const scroll = (y) => {
        globalThis.scrollY = y;
        dom.fire(dom.window, 'scroll', { bubbles: false });
    };
    assert.equal(bar.hasAttribute('data-scrolled'), false, 'transparent at the top');
    scroll(400);
    assert.equal(bar.hasAttribute('data-scrolled'), true, 'solid once scrolled');
    assert.equal(bar.hasAttribute('data-hidden'), true, 'hides on the way down');
    assert.equal(dom.window.listeners.get('scroll').length, 1, 'init twice binds one scroll listener');
    scroll(300);
    assert.equal(bar.hasAttribute('data-hidden'), false, 'returns on the way up');
    scroll(800);
    assert.equal(bar.hasAttribute('data-hidden'), true);
    dom.fire(link, 'focusin');
    assert.equal(bar.hasAttribute('data-hidden'), false, 'focus brings it back');
    scroll(0);
    assert.equal(bar.hasAttribute('data-scrolled'), false, 'transparent again at the top');
});

test('QuietPages/header never slides away with reduced motion', async () => {
    const dom = installDom({ media: { '(prefers-reduced-motion: reduce)': true } });
    const bar = dom.h('header', { 'data-qp-header': '' });
    bar.rect = { left: 0, top: 0, width: 1200, height: 72 };
    dom.document.body.append(bar);
    (await freshImport(`${THEME}header.js`)).init();
    globalThis.scrollY = 900;
    dom.fire(dom.window, 'scroll', { bubbles: false });
    assert.equal(bar.hasAttribute('data-hidden'), false, 'reduced motion: no sliding away');
    assert.equal(bar.hasAttribute('data-scrolled'), true);
});

// The search dialog as Organism/SearchDialog renders it: n essays, the archive option last.
function palette(dom, n = 7) {
    const { h } = dom;
    const input = h('input', { type: 'text', role: 'combobox' });
    const options = Array.from({ length: n }, (_, i) => h('li', { role: 'none', 'data-qp-option': '', 'data-qp-text': i === 2 ? 'Field notes from a small harbour Travel Mira Iwasaki' : `Essay ${i} Writing Elena March` }, h('a', { href: `/writing/essay-${i}`, id: `o${i}`, role: 'option' }, `Essay ${i}`)));
    const query = h('span', { 'data-qp-palette-query': '' });
    const archive = h('li', { role: 'none', 'data-qp-option': '', 'data-qp-palette-archive': '', hidden: true }, h('a', { href: '/writing', id: 'oa', role: 'option' }, 'Search the archive for ', query));
    const label = h('p', { 'data-qp-recent': 'Recent', 'data-qp-results': 'Essays' }, 'Recent');
    const empty = h('p', { 'data-qp-palette-empty': '', hidden: true }, 'Nothing');
    const status = h('p', { 'data-qp-palette-status': '', 'data-qp-pattern': '{count, plural, one {# result} other {# results}}' });
    const close = h('button', { type: 'button', 'data-qp-palette-close': '' }, 'Esc');
    const dialog = h('dialog', { id: 'qp-search' }, input, close, label, empty, h('ul', {}, ...options, archive), status);
    dom.document.body.append(dialog);
    return { dialog, input, options, archive, label, empty, status, close, query };
}

const tick = () => new Promise((resolve) => setTimeout(resolve, 30));

test('QuietPages/header shows the "/" hint; "/", Ctrl+K and the Search pills open the search dialog', async () => {
    const dom = installDom();
    const { h, document } = dom;
    const kbd = h('kbd', { hidden: true }, '/');
    const pill = h('a', { href: '/writing#archive-search', 'data-qp-search': '' }, 'Search', kbd);
    const bar = h('header', { 'data-qp-header': '' }, pill);
    bar.rect = { left: 0, top: 0, width: 1200, height: 72 };
    document.body.append(bar);
    const p = palette(dom);
    (await freshImport(`${THEME}header.js`)).init();
    assert.equal(kbd.hidden, false, 'hint shown');
    const event = new dom.Event('keydown', { key: '/' });
    event.target = document.body;
    dom.window.fire(event);
    assert.equal(event.defaultPrevented, true);
    await tick();
    assert.equal(p.dialog.open, true, '"/" opens the dialog');
    assert.equal(document.activeElement, p.input, 'the field has focus');
    p.dialog.close();
    assert.equal(document.activeElement, pill, 'focus returns to the Search pill');
    const typing = new dom.Event('keydown', { key: '/' });
    typing.target = h('input');
    dom.window.fire(typing);
    assert.equal(typing.defaultPrevented, false, '"/" typed into a field stays a slash');
    const k = new dom.Event('keydown', { key: 'k' });
    k.ctrlKey = true;
    k.target = document.body;
    dom.window.fire(k);
    await tick();
    assert.equal(p.dialog.open, true, 'Ctrl+K opens it');
    p.dialog.close();
    const click = dom.fire(pill, 'click');
    assert.equal(click.defaultPrevented, true, 'the pill does not navigate');
    await tick();
    assert.equal(p.dialog.open, true, 'the Search pill opens it');
});

test('QuietPages/header leaves the Search pill a link without the dialog', async () => {
    const dom = installDom();
    const pill = dom.h('a', { href: '/writing#archive-search', 'data-qp-search': '' }, 'Search', dom.h('kbd', { hidden: true }, '/'));
    const bar = dom.h('header', { 'data-qp-header': '' }, pill);
    bar.rect = { left: 0, top: 0, width: 1200, height: 72 };
    dom.document.body.append(bar);
    (await freshImport(`${THEME}header.js`)).init();
    assert.equal(dom.fire(pill, 'click').defaultPrevented, false);
    assert.equal(pill.querySelector('kbd').hidden, true, 'no hint for a shortcut that does nothing');
});

test('QuietPages/palette: recent five, live matches with the archive option, arrows, Enter, focus return', async () => {
    const dom = installDom();
    const p = palette(dom);
    const opener = dom.h('a', { href: '/writing' }, 'Search');
    dom.document.body.append(opener);
    const { open } = await freshImport(`${THEME}palette.js`);
    open(p.dialog, opener);
    open(p.dialog, opener);
    assert.equal(p.dialog.open, true);
    assert.deepEqual(p.options.map((o) => o.hidden), [false, false, false, false, false, true, true], 'Recent: the five newest');
    assert.equal(p.archive.hidden, true);
    assert.equal(p.options[0].firstElementChild.getAttribute('aria-selected'), 'true', 'the first option is selected');
    assert.equal(p.input.getAttribute('aria-activedescendant'), 'o0');
    p.input.value = 'harbour';
    dom.fire(p.input, 'input');
    assert.deepEqual(p.options.map((o) => o.hidden), [true, true, false, true, true, true, true], 'only the matching essay');
    assert.equal(p.label.textContent, 'Essays');
    assert.equal(p.status.textContent, '1 result');
    assert.equal(p.archive.hidden, false, 'the archive option follows');
    assert.equal(p.archive.querySelector('a').getAttribute('href'), '/writing#q=harbour');
    assert.equal(p.dialog.hasAttribute('data-qp-query'), true, 'excerpts show (CSS)');
    dom.key(p.input, 'ArrowDown');
    assert.equal(p.archive.firstElementChild.getAttribute('aria-selected'), 'true', 'ArrowDown moves to the archive option');
    assert.equal(p.options[0].firstElementChild.getAttribute('aria-selected'), 'false', 'a hidden option is not selected');
    dom.key(p.input, 'ArrowDown');
    assert.equal(p.options[2].firstElementChild.getAttribute('aria-selected'), 'true', 'and wraps around');
    p.input.value = 'zzz';
    dom.fire(p.input, 'input');
    assert.equal(p.empty.hidden, false, 'no match: the message');
    assert.equal(p.status.textContent, '0 results');
    p.input.value = 'march';
    dom.fire(p.input, 'input');
    let followed = null;
    p.options[0].querySelector('a').addEventListener('click', () => { followed = 'o0'; });
    dom.key(p.input, 'Enter');
    assert.equal(followed, 'o0', 'Enter follows the selected option');
    assert.equal(p.dialog.open, false, 'and closes the dialog');
    assert.equal(dom.document.activeElement, opener, 'focus returns to the opener');
    open(p.dialog, opener);
    assert.equal(p.input.value, '', 'opens empty again');
    dom.fire(p.close, 'click');
    assert.equal(p.dialog.open, false, 'the close button closes it');
});

// ----------------------------------------------------------------- archive

function archive(dom) {
    const { h } = dom;
    const field = h('input', { type: 'search', 'data-tpl-filter-search': '' });
    const form = h('form', { role: 'search' }, field);
    const any = h('button', { type: 'button', 'data-tpl-filter-chip': '', 'aria-pressed': 'true' }, h('span', { class: 'facet-label' }, 'Any tag'));
    const travel = h('button', { type: 'button', 'data-tpl-filter-chip': 'travel', 'aria-pressed': 'false' }, h('span', { class: 'facet-label' }, 'Travel'));
    const pill = h('span', { 'data-qp-tag-value': 'Any' }, 'Any');
    const menu = h('details', {}, h('summary', {}, pill), any, travel);
    const reset = h('button', { type: 'button', 'data-qp-archive-reset': '', hidden: true }, 'Clear filters');
    const root = h('div', { 'data-tpl-filter': '', 'data-qp-archive': '' }, form, menu, reset);
    dom.document.body.append(root);
    const seen = [];
    // Stand-in for the shared filter module: it reports every change as tpl:filter.
    let tag = '';
    root.addEventListener('click', (e) => {
        const chip = e.target.closest?.('[data-tpl-filter-chip]');
        if (!chip) return;
        tag = chip.dataset.tplFilterChip;
        root.dispatchEvent(new dom.Event('tpl:filter', { bubbles: true, detail: { tag, shown: 1 } }));
    });
    field.addEventListener('input', () => {
        seen.push(field.value);
        root.dispatchEvent(new dom.Event('tpl:filter', { bubbles: true, detail: { tag, shown: 1 } }));
    });
    return { root, field, form, any, travel, pill, menu, reset, seen };
}

test('QuietPages/archive restores search and tag from the fragment and keeps them there', async () => {
    const dom = installDom({ url: 'https://example.test/writing#q=harbour&tag=travel' });
    const a = archive(dom);
    const { init } = await freshImport(`${THEME}archive.js`);
    init();
    init();
    assert.equal(a.field.value, 'harbour', 'the query from #q=');
    assert.deepEqual(a.seen, ['harbour'], 'the filter hears it once');
    assert.equal(a.travel.getAttribute('aria-pressed'), 'true', 'the tag from #tag=');
    assert.equal(a.pill.textContent, 'Travel', 'the pill names the tag');
    assert.equal(a.menu.hasAttribute('data-active'), true);
    assert.equal(a.reset.hidden, false, 'Clear filters shown');
    assert.equal(dom.fire(a.form, 'submit').defaultPrevented, true, 'Enter does not reload the page');
    a.field.value = 'boats';
    dom.fire(a.field, 'input');
    assert.equal(dom.location.hash, '#q=boats&tag=travel', 'typing updates the fragment, never ?q=');
    assert.equal(dom.location.search, '');
    dom.fire(a.reset, 'click');
    assert.equal(a.field.value, '');
    assert.equal(a.any.getAttribute('aria-pressed'), 'true');
    assert.equal(a.pill.textContent, 'Any');
    assert.equal(a.reset.hidden, true);
    assert.equal(dom.location.hash, '', 'the fragment is gone');
});

// ------------------------------------------------------------------- essay

function essay(dom) {
    const { h, document } = dom;
    const share = h('button', { type: 'button', 'data-qp-share': '', hidden: true }, 'Share');
    const row = h('div', { 'data-qp-share': '', hidden: true });
    const links = ['c1', 'c2', 'c3'].map((id) => h('a', { href: `#${id}`, 'data-qp-toc-link': id }, id));
    const headings = ['c1', 'c2', 'c3'].map((id) => h('h2', { id }, id));
    const article = h('article', { 'data-qp-essay': '' }, share, ...headings, row, h('nav', {}, links));
    const sheet = h('dialog', { id: 'share-sheet' });
    document.body.append(article, sheet);
    const layout = (offset) => headings.forEach((heading, i) => { heading.rect = { left: 0, top: 200 + i * 600 - offset, width: 600, height: 40 }; });
    layout(0);
    return { share, row, links, layout };
}

test('QuietPages/essay shows the share buttons and follows the heading being read', async () => {
    const dom = installDom({ innerHeight: 1000 });
    const e = essay(dom);
    const { init } = await freshImport(`${THEME}essay.js`);
    init();
    init();
    assert.equal(e.share.hidden, false, 'share button shown');
    assert.equal(e.row.hidden, false, 'share row shown');
    assert.deepEqual(e.links.map((l) => l.getAttribute('aria-current')), ['true', null, null], 'the first heading is current');
    assert.equal(dom.window.listeners.get('scroll').length, 1, 'init twice binds one scroll listener');
    e.layout(700);
    dom.fire(dom.window, 'scroll', { bubbles: false });
    assert.deepEqual(e.links.map((l) => l.getAttribute('aria-current')), [null, 'true', null], 'the second heading passed the top third');
});

test('QuietPages/essay keeps the share buttons hidden without a share sheet dialog', async () => {
    const dom = installDom();
    const share = dom.h('button', { type: 'button', 'data-qp-share': '', hidden: true });
    dom.document.body.append(dom.h('article', { 'data-qp-essay': '' }, share));
    (await freshImport(`${THEME}essay.js`)).init();
    assert.equal(share.hidden, true);
});

// -------------------------------------------------------------------- more

test('QuietPages/more loads a part only when the page has its hook, with the gate\'s cache-busting query', async () => {
    const dom = installDom({ navigator: {} });
    const { init, partUrl } = await freshImport(`${THEME}more.js`);
    await init();
    assert.match(partUrl('../../../Js/modules/lightbox.js', 'https://example.test/x/Themes/QuietPages/Js/more.js?v=7'), /\/x\/Js\/modules\/lightbox\.js\?v=7$/);
    const item = dom.h('a', { href: '/large.webp', 'data-tpl-lightbox-item': '' });
    const dialog = dom.h('dialog', { 'data-tpl-lightbox-dialog': '' }, dom.h('img', { 'data-tpl-lightbox-image': '' }));
    dom.document.body.append(dom.h('div', { 'data-tpl-lightbox': '' }, item, dialog));
    await init();
    await init();
    dom.fire(item, 'click');
    assert.equal(dialog.open, true, 'the lightbox part was loaded and initialised once');
});

// ----------------------------------------------------------------- budgets

test('Quiet Pages: theme modules stay within 1 KB, parts loaded on demand within 5 KB per page', () => {
    for (const name of ['header.js', 'more.js', 'essay.js', 'archive.js', 'palette.js', 'match.js']) {
        assert.ok(gz(new URL(`${THEME}${name}`, import.meta.url)) <= 1024, name);
    }
    // What a page may load after the site bundle: an essay (lightbox, copy, share, essay) or the
    // archive (archive), each plus the search dialog once it is opened (palette + match).
    const theme = (name) => new URL(`${THEME}${name}`, import.meta.url);
    const search = [theme('palette.js'), theme('match.js')];
    const pages = {
        essay: [new URL('modules/lightbox.js', JS), new URL('modules/copy.js', JS), new URL('modules/share.js', JS), theme('essay.js'), ...search],
        archive: [theme('archive.js'), ...search],
    };
    for (const [page, parts] of Object.entries(pages)) {
        const total = parts.reduce((sum, url) => sum + gz(url), 0);
        assert.ok(total <= 5 * 1024, `parts on demand (${page}): ${total} B`);
    }
});
