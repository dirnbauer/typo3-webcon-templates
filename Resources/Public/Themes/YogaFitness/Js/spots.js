/* spots (Yoga Fitness): places the focus hotspots (shipped hidden) at data-tpl-focus-at ("58% 37%" = --x --y,
   percentages only) and reveals them; YogaFitness/focus selects the area a hotspot names. */
const bound = new WeakSet();

export function init(root = document) {
    for (const spot of [...(root.matches?.('[data-tpl-focus-at]') ? [root] : []), ...root.querySelectorAll('[data-tpl-focus-at]')]) {
        const at = spot.dataset.tplFocusAt.trim().split(/\s+/);
        if (bound.has(spot) || at.length !== 2 || !at.every((v) => /^\d+(\.\d+)?%$/.test(v))) continue;
        bound.add(spot);
        spot.style.setProperty('--x', at[0]);
        spot.style.setProperty('--y', at[1]);
        spot.hidden = false;
    }
}
