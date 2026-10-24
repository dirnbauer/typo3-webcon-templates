/* pick (Fernlow): in [data-fernlow-pick] (the services list) the row you point at, focus or tap shows its photo
   (img[data-pic] with the row's data-pic) and writes its title on the tape note; class "on" marks both, as upstream.
   The photos nobody sees carry aria-hidden, which moves with "on". JS off: the first photo stays, every row reads. */
const bound = new WeakSet();

function setup(box) {
    const rows = [...box.querySelectorAll('li[data-pic]')];
    const pics = [...box.querySelectorAll('img[data-pic]')];
    const note = box.querySelector('[data-pic-note]');
    const show = (row) => {
        const key = row.dataset.pic;
        rows.forEach((r) => r.classList.toggle('on', r === row));
        if (!pics.some((p) => p.dataset.pic === key)) return;
        pics.forEach((p) => {
            const on = p.dataset.pic === key;
            p.classList.toggle('on', on);
            if (on) p.removeAttribute('aria-hidden');
            else p.setAttribute('aria-hidden', 'true');
        });
        const title = row.querySelector('h3');
        if (note && title) note.textContent = title.textContent;
    };
    for (const row of rows) {
        for (const type of ['mouseenter', 'focusin', 'click']) row.addEventListener(type, () => show(row));
    }
}

export function init(root = document) {
    for (const box of [...(root.matches?.('[data-fernlow-pick]') ? [root] : []), ...root.querySelectorAll('[data-fernlow-pick]')]) {
        if (!bound.has(box)) {
            bound.add(box);
            setup(box);
        }
    }
}
