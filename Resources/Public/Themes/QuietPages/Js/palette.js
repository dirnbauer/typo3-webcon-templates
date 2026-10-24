/* QuietPages/palette: the search dialog (SearchDialog), loaded by QuietPages/header on first use. Arrows
   move through the options match.js shows, Enter opens, Escape closes, focus returns to the opener. */
import { match } from './match.js';

const ready = new WeakMap();

function wire(dialog) {
    const input = dialog.querySelector('input');
    let shown = [];
    let at = 0;
    let opener;
    const select = (i) => {
        at = (i + shown.length) % (shown.length || 1);
        const pick = shown[at]?.firstElementChild;
        for (const o of dialog.querySelectorAll('[role="option"]')) o.setAttribute('aria-selected', o === pick);
        pick?.scrollIntoView?.({ block: 'nearest' });
        input.setAttribute('aria-activedescendant', pick?.id || '');
    };
    const update = () => {
        shown = match(dialog, input.value.trim());
        select(0);
    };
    input.addEventListener('input', update);
    input.addEventListener('keydown', (e) => {
        const step = { ArrowDown: 1, ArrowUp: -1 }[e.key];
        if (step) select(at + step);
        else if (e.key === 'Enter' && shown[at]) shown[at].querySelector('a').click();
        else return;
        e.preventDefault();
    });
    dialog.addEventListener('click', (e) => {
        if (e.target === dialog || e.target.closest?.('[data-qp-palette-close], a[href]')) dialog.close();
    });
    dialog.addEventListener('close', () => opener?.focus());
    return (from) => {
        opener = from;
        input.value = '';
        update();
        dialog.showModal();
        input.focus();
    };
}

export function open(dialog, opener) {
    if (!ready.has(dialog)) ready.set(dialog, wire(dialog));
    if (!dialog.open) ready.get(dialog)(opener);
}
