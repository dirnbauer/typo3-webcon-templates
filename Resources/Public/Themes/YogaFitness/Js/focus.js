/* focus (Yoga Fitness): focus areas as tabs (arrows, Home/End) of the photo; a hotspot click selects its area. */
const bound = new WeakSet();
const pad = (n) => String(n).padStart(2, '0');

function setup(el) {
    const tabs = [...el.querySelectorAll('[data-tpl-focus-tab]')];
    const spots = [...el.querySelectorAll('[data-tpl-focus-hotspot]')];
    const [list, panel, label, count] = ['list', 'panel', 'label', 'count'].map((n) => el.querySelector(`[data-tpl-focus-${n}]`));
    if (!tabs.length || !list || !panel) return;
    const select = (i, focus) => {
        tabs.forEach((tab, n) => {
            tab.setAttribute('aria-selected', n === i);
            tab.tabIndex = n === i ? 0 : -1;
        });
        spots.forEach((spot) => spot.setAttribute('aria-pressed', spot.dataset.tplFocusHotspot == i));
        panel.setAttribute('aria-labelledby', tabs[i].id);
        if (label) label.textContent = tabs[i].querySelector('.focus__tab-title')?.textContent.trim() ?? '';
        if (count) count.textContent = (count.dataset.tplFocusFormat || '').replace('{current}', pad(i + 1)).replace('{total}', pad(tabs.length));
        if (focus) tabs[i].focus();
    };
    list.setAttribute('role', 'tablist');
    list.setAttribute('aria-label', list.dataset.tplFocusList || '');
    panel.setAttribute('role', 'tabpanel');
    for (const tab of tabs) {
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panel.id);
    }
    el.addEventListener('click', (e) => {
        const hit = e.target.closest?.('[data-tpl-focus-tab],[data-tpl-focus-hotspot]');
        if (hit) select(Number(hit.dataset.tplFocusTab ?? hit.dataset.tplFocusHotspot));
    });
    list.addEventListener('keydown', (e) => {
        const n = tabs.indexOf(e.target);
        const last = tabs.length - 1;
        const to = { ArrowDown: n < last ? n + 1 : 0, ArrowUp: n ? n - 1 : last, Home: 0, End: last }[e.key.replace('Right', 'Down').replace('Left', 'Up')];
        if (n < 0 || to === undefined) return;
        e.preventDefault();
        select(to, true);
    });
    select(Math.min(Number(el.dataset.tplFocus) || 0, tabs.length - 1));
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-focus]') ? [root] : []), ...root.querySelectorAll('[data-tpl-focus]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            setup(el);
        }
    }
}
