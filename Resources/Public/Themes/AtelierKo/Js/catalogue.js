/* AtelierKo/catalogue: chip groups [data-tpl-catalogue-group] (items match every group), ICU count, empty state;
   #material=Oak preselects. Sorting: shared "sort". */
import { plural } from '../../../Js/modules/icu.js';

const bound = new WeakSet();
const CHIP = '[data-tpl-catalogue-chip]';

function setup(root) {
    const items = [...root.querySelectorAll('[data-tpl-filter-item]')];
    const count = root.querySelector('[data-tpl-filter-count]');
    const empty = root.querySelector('[data-tpl-filter-empty]');
    const hash = new URLSearchParams(location.hash.slice(1));
    const picked = {};
    const press = (group, value) => {
        picked[group.dataset.tplCatalogueGroup] = value;
        for (const chip of group.querySelectorAll(CHIP)) chip.setAttribute('aria-pressed', chip.dataset.tplCatalogueChip === value);
    };
    const apply = () => {
        let shown = 0;
        for (const item of items) {
            item.hidden = Object.entries(picked).some(([key, value]) => value && item.getAttribute('data-tpl-catalogue-' + key) !== value);
            shown += !item.hidden;
        }
        const pattern = count?.dataset.tplFilterPattern;
        if (pattern) count.textContent = pattern.replace(/\{count,\s*plural,(?:[^{}]|\{[^{}]*\})*\}/, (b) => plural(b, shown)).replace('{shown}', String(shown).padStart(2, '0'));
        if (empty) empty.hidden = shown > 0;
    };
    for (const group of root.querySelectorAll('[data-tpl-catalogue-group]')) {
        const want = hash.get(group.dataset.tplCatalogueGroup);
        const hit = [...group.querySelectorAll(CHIP)].some((chip) => chip.dataset.tplCatalogueChip === want);
        press(group, hit ? want : group.querySelector('[aria-pressed="true"]')?.dataset.tplCatalogueChip || '');
    }
    root.addEventListener('click', (e) => {
        const chip = e.target.closest?.(CHIP);
        const group = chip?.closest('[data-tpl-catalogue-group]');
        if (group) {
            press(group, chip.dataset.tplCatalogueChip);
            apply();
        }
    });
    for (const controls of root.querySelectorAll('[data-tpl-filter-controls]')) controls.hidden = false;
    apply();
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-catalogue]') ? [root] : []), ...root.querySelectorAll('[data-tpl-catalogue]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            setup(el);
        }
    }
}
