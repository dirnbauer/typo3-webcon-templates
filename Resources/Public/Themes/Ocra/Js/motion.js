/* Ocra/motion: upstream's scroll effects. Every svg.slice turns with the scroll, alternating
   direction (0.12 / -0.09 deg per px, upstream's --turn); the hero photo ([data-ocra-drift] img)
   drifts up by up to 36 px (--float); the floating "Order a piece" pill ([data-ocra-float]) slides
   in once the page has scrolled past 90 % of the first screen, and out while #order is in view and
   once the page's end (the letter band, else the footer) comes up, so it never covers the footer.
   Turning and drifting stop under reduced motion and in the Visual Editor; the pill always works. */
const bound = new WeakSet();
let ticking = false;

function frame() {
    ticking = false;
    const y = scrollY;
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.contains('tpl-edit');
    document.querySelectorAll('.slice').forEach((slice, i) => {
        if (still) slice.style.removeProperty('--turn');
        else slice.style.setProperty('--turn', `${(y * (i % 2 ? -0.09 : 0.12)).toFixed(2)}deg`);
    });
    const photo = document.querySelector('[data-ocra-drift]')?.querySelector('img');
    if (photo) {
        if (still) photo.style.removeProperty('--float');
        else photo.style.setProperty('--float', `${(Math.min(y, 900) * -0.04).toFixed(2)}px`);
    }
    const pill = document.querySelector('[data-ocra-float]');
    if (pill) {
        const box = document.getElementById('order')?.getBoundingClientRect();
        const end = (document.querySelector('.letter') || document.querySelector('.foot'))?.getBoundingClientRect();
        pill.classList.toggle('on', y > innerHeight * 0.9 && (!box || box.bottom < 0 || box.top > innerHeight) && (!end || end.top > innerHeight - 40));
    }
}

const schedule = () => {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(frame);
};

export function init() {
    if (!bound.has(document)) {
        bound.add(document);
        addEventListener('scroll', schedule, { passive: true });
        addEventListener('resize', schedule);
        matchMedia('(prefers-reduced-motion: reduce)').addEventListener?.('change', schedule);
    }
    schedule();
}
