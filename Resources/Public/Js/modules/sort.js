/* sort: a <select data-tpl-sort> reorders the [data-tpl-filter-item]s of its [data-tpl-filter] root.
   Option values: "" = source order, "price" = ascending data-tpl-filter-price, "-price" = descending. */
const bound = new WeakSet();

function setup(select) {
    const root = select.closest('[data-tpl-filter]');
    if (!root) return;
    const items = [...root.querySelectorAll('[data-tpl-filter-item]')];
    const lang = document.documentElement.lang || 'en';
    const apply = () => {
        const order = select.value;
        const field = order.replace('-', '');
        const v = (item) => item.getAttribute('data-tpl-filter-' + field) || '';
        const d = (a, b) => (!v(a) || !v(b) || isNaN(v(a) - v(b)) ? v(a).localeCompare(v(b), lang) : v(a) - v(b));
        for (const item of field ? [...items].sort((a, b) => (order[0] === '-' ? d(b, a) : d(a, b))) : items) item.parentElement.append(item);
    };
    select.addEventListener('change', apply);
    select.closest('[data-tpl-filter-controls]')?.removeAttribute('hidden');
    if (select.value) apply();
}

export function init(root = document) {
    for (const select of [...(root.matches?.('[data-tpl-sort]') ? [root] : []), ...root.querySelectorAll('[data-tpl-sort]')]) {
        if (!bound.has(select)) {
            bound.add(select);
            setup(select);
        }
    }
}
