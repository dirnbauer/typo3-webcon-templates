/* fill (Odera; loaded by Odera/motion when motion is allowed): a [data-tpl-fill] sentence is split into word spans
   once (class "w"); scrolling through it marks them "on" in reading order, so upstream's CSS inks the sentence word by
   word (greyed words only exist once this module has split them). */
const bound = new WeakSet();
const fills = [];
let frame = 0;

function split(node) {
    for (const child of [...node.childNodes]) {
        if (child.nodeType === 1) {
            split(child);
            continue;
        }
        if (child.nodeType !== 3 || child.textContent.trim() === '') continue;
        child.replaceWith(...child.textContent.split(/(\s+)/).filter(Boolean).map((part) => {
            if (/^\s+$/.test(part)) return document.createTextNode(part);
            const word = document.createElement('span');
            word.classList.add('w');
            word.textContent = part;
            return word;
        }));
    }
}

function update() {
    frame = 0;
    for (const fill of fills) {
        const r = fill.el.getBoundingClientRect();
        const t = Math.min(1, Math.max(0, (innerHeight * 0.9 - r.top) / (r.height + innerHeight * 0.45)));
        const k = Math.round(t * fill.words.length);
        if (k === fill.k) continue;
        fill.k = k;
        fill.words.forEach((word, i) => word.classList.toggle('on', i < k));
    }
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-fill]') ? [root] : []), ...root.querySelectorAll('[data-tpl-fill]')]) {
        if (bound.has(el)) continue;
        bound.add(el);
        split(el);
        fills.push({ el, words: [...el.querySelectorAll('.w')], k: -1 });
        if (fills.length === 1) addEventListener('scroll', () => { frame ||= requestAnimationFrame(update); }, { passive: true });
    }
    update();
}
