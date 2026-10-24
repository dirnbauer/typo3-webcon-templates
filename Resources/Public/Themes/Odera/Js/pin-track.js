/* pin-track (Odera; imported by Odera/pin): the treatments .tx-track pins one full-height photo. Each next .tx-media
   wipes up over the last (--r 0..1); the nearest treatment gets .on, its .tx-index button aria-current="true" and
   [data-count] its number (01, 02 ...); an index button scrolls to its treatment. --n = number of treatments sets the
   track's height in overrides.css. */
export function track(el, { clamp, progress }) {
    const items = [...el.querySelectorAll('.tx-item')];
    const photos = items.map((item) => item.querySelector('.tx-media'));
    const index = [...(el.querySelector('.tx-index')?.querySelectorAll('button') ?? [])];
    const count = el.querySelector('[data-count]');
    const last = Math.max(1, items.length - 1);
    let current = -1;
    const activate = (k) => {
        if (k === current) return;
        current = k;
        items.forEach((item, i) => item.classList.toggle('on', i === k));
        index.forEach((button, i) => button.setAttribute('aria-current', String(i === k)));
        if (count) count.textContent = String(k + 1).padStart(2, '0');
    };
    index.forEach((button, k) => button.addEventListener('click', () => {
        scrollTo({ top: el.getBoundingClientRect().top + scrollY + ((el.offsetHeight - innerHeight) * k) / last + 2, behavior: 'smooth' });
    }));
    return {
        nodes: [el, ...photos],
        update() {
            el.style.setProperty('--n', String(items.length));
            const f = progress(el) * (items.length - 1);
            photos.forEach((photo, k) => k && photo?.style.setProperty('--r', clamp(f - (k - 1), 0, 1).toFixed(4)));
            activate(clamp(Math.round(f), 0, last));
        },
        reset: () => activate(0),
    };
}
