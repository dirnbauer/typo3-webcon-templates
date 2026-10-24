/* pin-hero (Odera; imported by Odera/pin): the opening .hero pins for 250vh. The photo seam opens from the middle to
   full width (--seam, --hz zoom), address and headline fade (--wfade, --tfade), then the .hero-run of treatments
   slides through with the .hero-tags (--rx, --ro). */
export function hero(el, { clamp, progress }) {
    const run = el.querySelector('.hero-run');
    const set = (name, value) => el.style.setProperty(name, value);
    return {
        nodes: [el],
        update() {
            const p = progress(el);
            const e = 1 - (1 - clamp(p / 0.42, 0, 1)) ** 3;
            const w = innerWidth;
            set('--seam', `${(50 * (1 - e)).toFixed(3)}%`);
            set('--hz', (1.08 - 0.08 * e).toFixed(4));
            set('--wfade', (1 - clamp(p / 0.2, 0, 1)).toFixed(3));
            set('--tfade', (1 - clamp((p - 0.28) / 0.12, 0, 1)).toFixed(3));
            if (run) set('--rx', `${(0.9 * w - clamp((p - 0.42) / 0.58, 0, 1) * (run.scrollWidth - 0.06 * w)).toFixed(1)}px`);
            set('--ro', clamp((p - 0.42) / 0.08, 0, 1).toFixed(3));
        },
    };
}
