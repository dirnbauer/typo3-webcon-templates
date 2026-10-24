/* lightbox: a[data-tpl-lightbox-item][href=large image] open one dialog[data-tpl-lightbox-dialog] (image, text,
   counter, prev/next/close); Arrow keys page, Escape closes, focus returns to the item. JS off: links open images. */
const bound = new WeakSet();
const fill = (pattern, args) => pattern.replace(/\{(\w+)\}/g, (m, k) => args[k] ?? m);

function setup(el) {
    const dialog = el.querySelector('[data-tpl-lightbox-dialog]');
    const items = [...el.querySelectorAll('[data-tpl-lightbox-item]')];
    if (!dialog?.showModal || !items.length) return;
    const [image, text, counter, prev, next] = ['image', 'text', 'counter', 'prev', 'next'].map((s) => dialog.querySelector(`[data-tpl-lightbox-${s}]`));
    let index = 0;
    const show = (i) => {
        index = (i + items.length) % items.length;
        const item = items[index];
        image.src = item.getAttribute('href');
        image.alt = item.querySelector('img')?.alt ?? '';
        if (text) text.textContent = item.dataset.tplLightboxCaption ?? '';
        if (counter) counter.textContent = fill(counter.dataset.tplLightboxFormat || '{current} / {total}', { current: index + 1, total: items.length });
        if (!dialog.open) dialog.showModal();
    };
    items.forEach((item, i) => item.addEventListener('click', (e) => {
        e.preventDefault();
        show(i);
    }));
    dialog.addEventListener('click', (e) => {
        const hit = (s) => e.target.closest?.(`[data-tpl-lightbox-${s}]`);
        if (e.target === dialog || hit('close')) dialog.close();
        else if (hit('prev')) show(index - 1);
        else if (hit('next')) show(index + 1);
    });
    dialog.addEventListener('keydown', (e) => {
        const step = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
        if (step && items.length > 1) {
            e.preventDefault();
            show(index + step);
        }
    });
    dialog.addEventListener('close', () => items[index].focus());
    for (const button of [prev, next]) button?.toggleAttribute('hidden', items.length < 2);
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-lightbox]') ? [root] : []), ...root.querySelectorAll('[data-tpl-lightbox]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            setup(el);
        }
    }
}
