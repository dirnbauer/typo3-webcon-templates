import { test, mock } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

function pricing(dom, { checkbox = false } = {}) {
    const { h, document } = dom;
    const inputs = checkbox
        ? [h('input', { type: 'checkbox', name: 'annual', value: 'annual' })]
        : ['monthly', 'annual'].map((v, i) => h('input', { type: 'radio', name: 'billing', value: v, checked: i === 0 }));
    const monthly = h('span', { 'data-tpl-toggle-show': checkbox ? 'monthly' : 'monthly' }, '€29');
    const annual = h('span', { 'data-tpl-toggle-show': 'annual' }, '€290');
    const root = h('div', { 'data-tpl-toggle': '', 'data-tpl-toggle-off': 'monthly' }, inputs, monthly, annual);
    document.body.append(root);
    return { root, inputs, monthly, annual };
}

test('toggle mirrors the state and leaves hiding to :has() where supported', async () => {
    const dom = installDom({ hasSelector: true });
    const p = pricing(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/toggle.js');
    init();
    init();
    assert.equal(p.root.dataset.tplToggleState, 'monthly');
    p.inputs[1].click();
    assert.equal(p.root.dataset.tplToggleState, 'annual');
    assert.equal(p.monthly.hidden, false, ':has() CSS does the hiding');
});

test('toggle hides non-matching blocks without :has(), also for a checkbox switch', async () => {
    const dom = installDom({ hasSelector: false });
    const p = pricing(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/toggle.js');
    init();
    assert.deepEqual([p.monthly.hidden, p.annual.hidden], [false, true]);
    p.inputs[1].click();
    assert.deepEqual([p.monthly.hidden, p.annual.hidden], [true, false]);

    const dom2 = installDom({ hasSelector: false });
    const s = pricing(dom2, { checkbox: true });
    const fresh = await freshImport('../../Resources/Public/Js/modules/toggle.js');
    fresh.init();
    assert.equal(s.root.dataset.tplToggleState, 'monthly', 'unchecked = data-tpl-toggle-off');
    s.inputs[0].click();
    assert.equal(s.root.dataset.tplToggleState, 'annual');
    assert.deepEqual([s.monthly.hidden, s.annual.hidden], [true, false]);
});

test('topic preselects an existing EXT:form option from #topic= and ignores unknown values', async () => {
    const dom = installDom({ url: 'https://example.test/book#topic=implants' });
    const { h, document } = dom;
    const radios = ['cleaning', 'implants'].map((v) => h('input', { type: 'radio', name: 'tx_form_formframework[contact-12][topic]', value: v }));
    const other = h('input', { type: 'radio', name: 'tx_form_formframework[contact-12][subtopic]', value: 'implants' });
    const select = h('select', { name: 'topic' }, h('option', { value: 'cleaning' }, 'Cleaning'), h('option', { value: 'implants' }, 'Implants'));
    const wrapper = h('div', { 'data-tpl-topic': 'topic' }, radios, other, select);
    const section = h('section', { id: 'book' }, wrapper);
    document.body.append(section);
    const { init } = await freshImport('../../Resources/Public/Js/modules/topic.js');
    init();
    init();
    assert.deepEqual(radios.map((r) => r.checked), [false, true]);
    assert.equal(other.checked, false, 'only the named field');
    assert.equal(select.value, 'implants');
    assert.equal(section.scrollIntoViewCalls.length, 1, 'the form section scrolls into view (the fragment names no element)');

    const dom2 = installDom({ url: 'https://example.test/contact#topic=%3Cscript%3E' });
    const radio = dom2.h('input', { type: 'radio', name: 'x[topic]', value: 'cleaning' });
    dom2.document.body.append(dom2.h('div', { 'data-tpl-topic': '' }, radio));
    (await freshImport('../../Resources/Public/Js/modules/topic.js')).init();
    assert.equal(radio.checked, false);

    const dom3 = installDom({ url: 'https://example.test/book?topic=implants' });
    const query = dom3.h('input', { type: 'radio', name: 'topic', value: 'implants' });
    dom3.document.body.append(dom3.h('div', { 'data-tpl-topic': 'topic' }, query));
    (await freshImport('../../Resources/Public/Js/modules/topic.js')).init();
    assert.equal(query.checked, false, 'a query parameter is not read (it would need a cHash and cache a page per value)');
});

test('topic keeps a #topic= link on a page that has the form and lets other links go', async () => {
    const dom = installDom({ url: 'https://example.test/templates/odera/' });
    const { h, document } = dom;
    const radios = ['Consultation', 'Hygiene visit'].map((v) => h('input', { type: 'radio', name: 'f[topic]', value: v }));
    const section = h('section', { id: 'book' }, h('div', { 'data-tpl-topic': 'topic' }, radios));
    const here = h('a', { href: '/templates/odera/book#topic=Hygiene%20visit' }, 'Hygiene visit');
    const unknown = h('a', { href: '/templates/odera/book#topic=Braces' }, 'Braces');
    const plain = h('a', { href: '/templates/odera/team#reviews' }, 'Reviews');
    document.body.append(here, unknown, plain, section);
    (await freshImport('../../Resources/Public/Js/modules/topic.js')).init();
    const clicked = dom.fire(here, 'click');
    assert.equal(clicked.defaultPrevented, true, 'stays on this page');
    assert.equal(radios[1].checked, true, 'URL-decoded value, spaces included');
    assert.deepEqual(section.scrollIntoViewCalls.at(-1), { behavior: 'smooth', block: 'start' });
    assert.equal(dom.fire(unknown, 'click').defaultPrevented, false, 'an option the form does not have opens the link');
    assert.equal(dom.fire(plain, 'click').defaultPrevented, false, 'other fragments are not topics');
});

test('copy writes to the clipboard and confirms for two seconds; stays hidden without the API', async () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    try {
        const written = [];
        const dom = installDom({ navigator: { clipboard: { writeText: async (t) => { written.push(t); } } } });
        const { h, document } = dom;
        const button = h('button', { type: 'button', 'data-tpl-copy': '', 'data-tpl-copy-done': 'Copied', hidden: true }, h('span', { 'data-tpl-copy-label': '' }, 'Copy link'));
        document.body.append(button);
        const { init, copy } = await freshImport('../../Resources/Public/Js/modules/copy.js');
        init();
        assert.equal(button.hidden, false);
        assert.equal(await copy(button, dom.location.href), true);
        assert.deepEqual(written, ['https://example.test/templates/demo/']);
        assert.equal(button.textContent, 'Copied');
        mock.timers.tick(2000);
        assert.equal(button.textContent, 'Copy link');

        const bare = installDom();
        const hidden = bare.h('button', { 'data-tpl-copy': 'x', hidden: true }, 'Copy');
        bare.document.body.append(hidden);
        (await freshImport('../../Resources/Public/Js/modules/copy.js')).init();
        assert.equal(hidden.hidden, true);
    } finally {
        mock.timers.reset();
    }
});

test('share uses the native sheet when present and falls back to copying', async () => {
    const shared = [];
    const dom = installDom({ navigator: { share: async (data) => { shared.push(data); } } });
    const button = dom.h('button', { 'data-tpl-share': '', 'data-tpl-share-title': 'Essay', 'data-tpl-share-url': 'https://example.test/a', hidden: true }, 'Share');
    dom.document.body.append(button);
    (await freshImport('../../Resources/Public/Js/modules/share.js')).init();
    assert.equal(button.hidden, false);
    button.click();
    await Promise.resolve();
    assert.deepEqual(shared, [{ title: 'Essay', url: 'https://example.test/a' }]);

    const written = [];
    const dom2 = installDom({ navigator: { clipboard: { writeText: async (t) => { written.push(t); } } } });
    const fallback = dom2.h('button', { 'data-tpl-share': '', hidden: true }, 'Share');
    dom2.document.body.append(fallback);
    (await freshImport('../../Resources/Public/Js/modules/share.js')).init();
    fallback.click();
    await new Promise((resolve) => setImmediate(resolve));
    assert.deepEqual(written, ['https://example.test/templates/demo/']);
});
