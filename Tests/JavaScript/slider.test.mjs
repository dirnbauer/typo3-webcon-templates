import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installDom, freshImport } from './dom-shim.mjs';

function slider(dom, { labels = true } = {}) {
    const { h, document } = dom;
    const slides = [1, 2, 3].map((n) => h('figure', labels ? { 'data-tpl-slider-label': `${n} of 3` } : {}, `slide ${n}`));
    const track = h('div', { 'data-tpl-slider-track': '' }, slides);
    const prev = h('button', { type: 'button', 'data-tpl-slider-prev': '', hidden: true }, 'Previous');
    const next = h('button', { type: 'button', 'data-tpl-slider-next': '', hidden: true }, 'Next');
    const counter = h('p', { 'data-tpl-slider-counter': '', 'data-tpl-slider-format': 'Slide {current} of {total}', hidden: true });
    const root = h('div', { 'data-tpl-slider': '' }, track, prev, next, counter);
    document.body.append(root);
    // Layout: 400px track, 400px slides side by side, scrolled to `x`.
    const layout = (x) => {
        track.scrollLeft = x;
        track.clientWidth = 400;
        track.scrollWidth = 1200;
        track.rect = { left: 0, top: 0, width: 400, height: 300 };
        slides.forEach((slide, i) => { slide.rect = { left: i * 400 - x, top: 0, width: 400, height: 300 }; });
    };
    layout(0);
    return { root, track, slides, prev, next, counter, layout };
}

test('shows the controls, uses the server-formatted slide label and disables prev at the start', async () => {
    const dom = installDom();
    const s = slider(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/slider.js');
    init();
    init();
    assert.equal(s.prev.hidden, false);
    assert.equal(s.counter.hidden, false);
    assert.equal(s.counter.textContent, '1 of 3');
    assert.equal(s.prev.disabled, true);
    assert.equal(s.next.disabled, false);
});

test('next scrolls by one slide; the counter follows the scroll position', async () => {
    const dom = installDom();
    const s = slider(dom);
    const { init } = await freshImport('../../Resources/Public/Js/modules/slider.js');
    init();
    s.next.click();
    assert.equal(s.track.scrollCalls.length, 1);
    assert.deepEqual(s.track.scrollCalls[0], { kind: 'by', left: 400, behavior: 'smooth' });
    s.layout(800);
    dom.fire(s.track, 'scroll', { bubbles: false });
    dom.flushFrames();
    assert.equal(s.counter.textContent, '3 of 3');
    assert.equal(s.next.disabled, true, 'next disabled at the end');
    assert.equal(s.prev.disabled, false);
});

test('falls back to data-tpl-slider-format and honours reduced motion', async () => {
    const dom = installDom({ media: { '(prefers-reduced-motion: reduce)': true } });
    const s = slider(dom, { labels: false });
    const { init } = await freshImport('../../Resources/Public/Js/modules/slider.js');
    init();
    assert.equal(s.counter.textContent, 'Slide 1 of 3');
    s.next.click();
    assert.equal(s.track.scrollCalls[0].behavior, 'auto');
});
