/* reveal: [data-tpl-reveal] gets data-tpl-reveal-state="out" (theme CSS hides it) until it scrolls into view.
   Armed only with html.tpl-js, motion allowed and outside the Visual Editor; JS off = all visible. */
const bound = new WeakSet();
let io;

const show = (el) => {
    el.dataset.tplRevealState = 'in';
    io?.unobserve(el);
};
const showAll = () => document.querySelectorAll('[data-tpl-reveal-state="out"]').forEach(show);

export function init(root = document) {
    const html = document.documentElement.classList;
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const calm = !html.contains('tpl-js') || html.contains('tpl-edit') || motion.matches || !self.IntersectionObserver;
    if (!calm && !io) {
        // No negative rootMargin: an element at the very end of a page must still be able to come in.
        io = new IntersectionObserver((entries) => entries.forEach((e) => e.isIntersecting && show(e.target)));
        motion.addEventListener?.('change', (e) => e.matches && showAll());
        addEventListener('beforeprint', showAll);
    }
    for (const el of [...(root.matches?.('[data-tpl-reveal]') ? [root] : []), ...root.querySelectorAll('[data-tpl-reveal]')]) {
        if (bound.has(el)) continue;
        bound.add(el);
        if (calm || el.getBoundingClientRect().top < innerHeight) el.dataset.tplRevealState = 'in';
        else {
            el.dataset.tplRevealState = 'out';
            io.observe(el);
        }
    }
}
