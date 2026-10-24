/* slider: prev/next + live counter over a CSS scroll-snap [data-tpl-slider-track]; controls ship `hidden`.
   Counter = current slide's data-tpl-slider-label (ICU-formatted server-side) or data-tpl-slider-format. */
const bound = new WeakSet();
const fill = (pattern, args) => pattern.replace(/\{(\w+)\}/g, (m, k) => args[k] ?? m);

function setup(el) {
    const [track, prev, next, counter] = ['track', 'prev', 'next', 'counter'].map((s) => el.querySelector(`[data-tpl-slider-${s}]`));
    if (!track) return;
    const left = (node) => node.getBoundingClientRect().left;
    let index = 0;
    let frame = 0;
    const update = () => {
        const slides = [...track.children];
        const gaps = slides.map((slide) => Math.abs(left(slide) - left(track)));
        index = gaps.indexOf(Math.min(...gaps));
        const end = Math.abs(track.scrollLeft) + track.clientWidth > track.scrollWidth - 2;
        if (prev) prev.disabled = index === 0;
        if (next) next.disabled = index === slides.length - 1 || end;
        if (counter) counter.textContent = slides[index]?.dataset.tplSliderLabel
            || fill(counter.dataset.tplSliderFormat || '{current} / {total}', { current: index + 1, total: slides.length });
    };
    const go = (step) => {
        const slides = [...track.children];
        const target = slides[Math.max(0, Math.min(index + step, slides.length - 1))];
        const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
        if (target) track.scrollBy({ left: left(target) - left(track), behavior });
    };
    prev?.addEventListener('click', () => go(-1));
    next?.addEventListener('click', () => go(1));
    track.addEventListener('scroll', () => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(update);
    }, { passive: true });
    for (const control of [prev, next, counter]) control?.removeAttribute('hidden');
    update();
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-slider]') ? [root] : []), ...root.querySelectorAll('[data-tpl-slider]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            setup(el);
        }
    }
}
