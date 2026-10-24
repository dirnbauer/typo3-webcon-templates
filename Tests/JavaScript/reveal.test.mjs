import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

const REDUCE = '(prefers-reduced-motion: reduce)';

function page(dom) {
    const { h, document } = dom;
    const above = h('section', { 'data-tpl-reveal': '' }, 'above the fold');
    const below = h('section', { 'data-tpl-reveal': '' }, 'below the fold');
    above.rect = { left: 0, top: 100, width: 100, height: 100 };
    below.rect = { left: 0, top: 2000, width: 100, height: 100 };
    document.body.append(above, below);
    return { above, below };
}

test('without html.tpl-js nothing is hidden', async () => {
    const dom = installDom();
    const { below } = page(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/reveal.js');
    init();
    assert.equal(below.dataset.tplRevealState, 'in');
    assert.equal(dom.observers.length, 0);
});

test('arms only elements below the fold and reveals them on intersection, idempotently', async () => {
    const dom = installDom();
    dom.document.documentElement.classList.add('tpl-js');
    const { above, below } = page(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/reveal.js');
    init();
    init();
    assert.equal(above.dataset.tplRevealState, 'in');
    assert.equal(below.dataset.tplRevealState, 'out');
    assert.equal(dom.observers.length, 1, 'one observer for the page');
    assert.equal(dom.observers[0].targets.size, 1);
    dom.observers[0].trigger([below]);
    assert.equal(below.dataset.tplRevealState, 'in');
    assert.equal(dom.observers[0].targets.size, 0, 'unobserved after reveal');
});

test('reduced motion, the Visual Editor and missing IntersectionObserver keep everything visible', async () => {
    for (const options of [{ media: { [REDUCE]: true } }, { intersectionObserver: false }, {}]) {
        const dom = installDom(options);
        dom.document.documentElement.classList.add('tpl-js');
        if (!options.media && options.intersectionObserver !== false) dom.document.documentElement.classList.add('tpl-edit');
        const { below } = page(dom);
        const { init } = await freshImport('../../Resources/Public/Js/modules/reveal.js');
        init();
        assert.equal(below.dataset.tplRevealState, 'in', JSON.stringify(options));
    }
});

test('switching to reduced motion and printing reveal what is still hidden', async () => {
    const dom = installDom();
    dom.document.documentElement.classList.add('tpl-js');
    const { below } = page(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/reveal.js');
    init();
    assert.equal(below.dataset.tplRevealState, 'out');
    dom.setMedia(REDUCE, true);
    assert.equal(below.dataset.tplRevealState, 'in');

    const dom2 = installDom();
    dom2.document.documentElement.classList.add('tpl-js');
    const second = page(dom2);
    const fresh = await freshImport('../../Resources/Public/Js/modules/reveal.js');
    fresh.init();
    dom2.window.dispatchEvent(new dom2.Event('beforeprint'));
    assert.equal(second.below.dataset.tplRevealState, 'in');
});
