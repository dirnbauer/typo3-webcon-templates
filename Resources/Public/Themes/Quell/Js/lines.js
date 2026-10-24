/* lines (Quell): upstream's text reveal. [data-tpl-lines] text becomes one mask per rendered line (.ln > span,
   again after the fonts load and on resize), [data-tpl-words] one per word (.wd > span), each span with --i.
   The reveal module arms them; the CSS lifts the spans in. Plain text only (a block: its plain paragraphs). */
const bound = new WeakSet();
const lined = new Set();

function mask(name, text, i) {
    const outer = document.createElement('span');
    const inner = document.createElement('span');
    outer.classList.add(name);
    inner.textContent = text;
    inner.style.setProperty('--i', i);
    outer.append(inner);
    return outer;
}

function split(el, name) {
    const text = (el.dataset.tplText ??= el.textContent.replace(/\s+/g, ' ').trim());
    el.textContent = '';
    let rows = text.split(' ').map((word) => [word]);
    if (name === 'ln') {
        const spans = rows.map(([word]) => el.appendChild(document.createElement('span')));
        spans.forEach((span, i) => (span.textContent = `${rows[i][0]} `));
        rows = [];
        let top = null;
        for (const span of spans) {
            if (span.offsetTop !== top) rows.push([]);
            top = span.offsetTop;
            rows.at(-1).push(span.textContent.trim());
        }
        el.textContent = '';
    }
    rows.forEach((row, i) => el.append(mask(name, row.join(' '), i), ' '));
}

const plain = (el) => !el.children.length;
const relayout = () => lined.forEach((el) => split(el, 'ln'));

export function init(root = document) {
    const all = (s) => [...(root.matches?.(s) ? [root] : []), ...root.querySelectorAll(s)];
    for (const el of all('[data-tpl-words]')) if (!bound.has(el) && plain(el)) bound.add(el) && split(el, 'wd');
    for (const el of all('[data-tpl-lines]')) {
        if (bound.has(el)) continue;
        bound.add(el);
        for (const t of plain(el) ? [el] : [...el.children].filter((c) => c.tagName === 'P' && plain(c))) lined.add(t) && split(t, 'ln');
    }
    if (bound.has(lined)) return;
    bound.add(lined);
    document.fonts?.ready.then(relayout);
    let width = innerWidth;
    let timer;
    addEventListener('resize', () => {
        if (innerWidth === width) return;
        width = innerWidth;
        clearTimeout(timer);
        timer = setTimeout(relayout, 150);
    });
}
