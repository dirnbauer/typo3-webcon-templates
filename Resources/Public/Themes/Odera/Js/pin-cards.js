/* pin-cards (Odera; imported by Odera/pin): the .vs-card steps stick one below the other (CSS); a card shrinks a
   little and darkens (--s, --dim) while the next one slides over it. */
export function cards(el, { clamp }) {
    const list = [...el.querySelectorAll('.vs-card')];
    return {
        nodes: list,
        update: () => list.forEach((card, i) => {
            const next = list[i + 1];
            const t = next ? clamp((innerHeight - next.getBoundingClientRect().top) / (innerHeight - 92 - (i + 1) * 22), 0, 1) : 0;
            card.style.setProperty('--s', (1 - 0.05 * t).toFixed(4));
            card.style.setProperty('--dim', (0.5 * t).toFixed(3));
        }),
    };
}
