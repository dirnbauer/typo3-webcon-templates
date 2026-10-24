/* QuietPages/archive: the archive's search and tag live in the fragment (#q=...&tag=..., no cHash), so
   Enter does not reload and links land filtered; shows the tag in its pill and the Clear button. */
const bound = new WeakSet();

function wire(root) {
    const field = root.querySelector('[data-tpl-filter-search]');
    const pill = root.querySelector('[data-qp-tag-value]');
    const reset = root.querySelector('[data-qp-archive-reset]');
    const chips = [...root.querySelectorAll('[data-tpl-filter-chip]')];
    const chip = (tag) => chips.find((c) => c.dataset.tplFilterChip === tag);
    const press = (tag) => {
        const pick = chip(tag) || chips[0];
        for (const c of chips) c.setAttribute('aria-pressed', c === pick);
        pick?.click();
    };
    const load = () => {
        const p = new URLSearchParams(location.hash.slice(1));
        if (field && p.has('q')) {
            field.value = p.get('q');
            field.dispatchEvent(new Event('input'));
        }
        if (p.has('tag')) press(p.get('tag'));
    };
    root.querySelector('form')?.addEventListener('submit', (e) => e.preventDefault());
    root.addEventListener('tpl:filter', (e) => {
        const tag = e.detail?.tag || '';
        const q = field?.value.trim() || '';
        const hash = new URLSearchParams(Object.entries({ q, tag }).filter(([, v]) => v)).toString();
        if (hash !== location.hash.slice(1)) history.replaceState(history.state, '', hash ? '#' + hash : location.pathname);
        const menu = pill?.closest('details');
        if (menu) {
            pill.textContent = tag ? chip(tag)?.querySelector('.facet-label')?.textContent : pill.dataset.qpTagValue;
            menu.toggleAttribute('data-active', !!tag);
            if (menu.contains(document.activeElement)) menu.open = false;
        }
        if (reset) reset.hidden = !tag && !q;
    });
    reset?.addEventListener('click', () => {
        if (field) field.value = '';
        press('');
        field?.dispatchEvent(new Event('input'));
    });
    addEventListener('hashchange', load);
    load();
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-qp-archive]') ? [root] : []), ...root.querySelectorAll('[data-qp-archive]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            wire(el);
        }
    }
}
