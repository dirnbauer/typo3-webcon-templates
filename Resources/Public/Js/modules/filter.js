/* filter: chips + search over [data-tpl-filter-item]s, aria-live ICU count. Docs: Documentation/Developer/JavaScript.md */
import { plural } from './icu.js';

const bound = new WeakSet();
const fold = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

function setup(el) {
    const lang = document.documentElement.lang || 'en';
    const [search, count, empty] = ['search', 'count', 'empty'].map((s) => el.querySelector(`[data-tpl-filter-${s}]`));
    const items = [...el.querySelectorAll('[data-tpl-filter-item]')];
    let tag = el.querySelector('[data-tpl-filter-chip][aria-pressed="true"]')?.dataset.tplFilterChip || '';
    const apply = () => {
        const words = fold(search?.value || '').split(/\s+/).filter(Boolean);
        let shown = 0;
        for (const item of items) {
            const text = fold(item.dataset.tplFilterText ?? item.textContent);
            item.hidden = !((!tag || ` ${item.dataset.tplFilterTags} `.includes(` ${tag} `)) && words.every((w) => text.includes(w)));
            shown += !item.hidden;
        }
        for (const chip of el.querySelectorAll('[data-tpl-filter-chip]')) chip.setAttribute('aria-pressed', chip.dataset.tplFilterChip === tag);
        if (count?.dataset.tplFilterPattern) count.textContent = plural(count.dataset.tplFilterPattern, shown, lang);
        if (empty) empty.hidden = shown > 0;
        el.dispatchEvent(new CustomEvent('tpl:filter', { bubbles: true, detail: { tag, shown } }));
    };
    el.addEventListener('click', (e) => {
        const chip = e.target.closest?.('[data-tpl-filter-chip]');
        if (chip) {
            tag = chip.dataset.tplFilterChip;
            apply();
        }
    });
    search?.addEventListener('input', apply);
    for (const controls of el.querySelectorAll('[data-tpl-filter-controls]')) controls.hidden = false;
    apply();
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-filter]') ? [root] : []), ...root.querySelectorAll('[data-tpl-filter]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            setup(el);
        }
    }
}
