/* Ocra/form: the small helpers of Ocra's EXT:form forms, as upstream's form script had them.
   [data-ocra-qty]: reveals the minus / plus buttons ([data-ocra-step]) and steps the number
   within its min / max. [data-ocra-count="<id>"]: reveals the "0 / 800" line under a text area and
   follows its length. Date fields refuse past days (min = today). After a submit, focus moves to
   the thank-you state (.fgk-sent) or to the first invalid field. JS off: plain fields, no dead
   buttons (the buttons and the counter ship with the hidden attribute). */
const bound = new WeakSet();

const all = (root, selector) => [...(root.matches?.(selector) ? [root] : []), ...root.querySelectorAll(selector)];

export function init(root = document) {
    for (const box of all(root, '[data-ocra-qty]')) {
        const input = box.querySelector('input');
        if (bound.has(box) || !input) continue;
        bound.add(box);
        for (const button of box.querySelectorAll('[data-ocra-step]')) {
            button.hidden = false;
            button.addEventListener('click', () => {
                const min = Number(input.getAttribute('min') || 1);
                const max = Number(input.getAttribute('max') || 99);
                const next = (Number(input.value) || min) + Number(button.dataset.ocraStep);
                input.value = String(Math.min(max, Math.max(min, next)));
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }
    }
    for (const counter of all(root, '[data-ocra-count]')) {
        const area = document.getElementById(counter.dataset.ocraCount);
        if (bound.has(counter) || !area) continue;
        bound.add(counter);
        const show = () => { counter.textContent = `${area.value.length} / ${area.getAttribute('maxlength')}`; };
        area.addEventListener('input', show);
        show();
        if (counter.parentElement) counter.parentElement.hidden = false;
    }
    const target = root.querySelector('.fgk-sent') || root.querySelector('[aria-invalid="true"]');
    if (target && !bound.has(target)) {
        bound.add(target);
        target.focus();
    }
    const today = new Date().toISOString().slice(0, 10);
    for (const date of all(root, 'input[type="date"]')) date.setAttribute('min', today);
}
