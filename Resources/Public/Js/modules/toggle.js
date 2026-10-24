/* toggle: two-state switch (pricing monthly/annual). Theme CSS uses :has() on [data-tpl-toggle]'s radios (or one
   checkbox); JS mirrors data-tpl-toggle-state and, only without :has(), hides non-matching [data-tpl-toggle-show]. */
const bound = new WeakSet();

function sync(el) {
    let value = '';
    for (const node of el.querySelectorAll('input')) {
        if (node.type === 'radio' && node.checked) value = node.value;
        if (node.type === 'checkbox') value = node.checked ? node.value : el.dataset.tplToggleOff || 'off';
    }
    el.dataset.tplToggleState = value;
    if (!CSS.supports('selector(:has(*))')) {
        for (const block of el.querySelectorAll('[data-tpl-toggle-show]')) block.hidden = block.dataset.tplToggleShow !== value;
    }
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-toggle]') ? [root] : []), ...root.querySelectorAll('[data-tpl-toggle]')]) {
        if (bound.has(el)) continue;
        bound.add(el);
        el.addEventListener('change', () => sync(el));
        sync(el);
    }
}
