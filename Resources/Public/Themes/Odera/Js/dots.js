/* dots (Odera): square dots for a [data-tpl-slider] (reviews). [data-tpl-dot] buttons ship hidden; a click scrolls
   the track to that slide, aria-current follows the slide nearest the track's start edge. Arrows: module "slider". */
const bound = new WeakSet();

function setup(el) {
    const track = el.querySelector('[data-tpl-slider-track]');
    const dots = [...el.querySelectorAll('[data-tpl-dot]')];
    if (!track || dots.length === 0) return;
    const left = (node) => node.getBoundingClientRect().left;
    let frame = 0;
    const update = () => {
        frame = 0;
        const gaps = [...track.children].map((slide) => Math.abs(left(slide) - left(track)));
        const at = gaps.indexOf(Math.min(...gaps));
        dots.forEach((dot, i) => dot.setAttribute('aria-current', String(i === at)));
    };
    dots.forEach((dot, i) => {
        dot.hidden = false;
        dot.addEventListener('click', () => {
            const slide = track.children[i];
            const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
            if (slide) track.scrollBy({ left: left(slide) - left(track), behavior });
        });
    });
    track.addEventListener('scroll', () => { frame ||= requestAnimationFrame(update); }, { passive: true });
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
