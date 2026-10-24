/* theme: [data-tpl-theme-set="light|dark|system"] and [data-tpl-theme-toggle] buttons; the choice is kept in
   localStorage (guarded) under html[data-tpl-theme-key]. theme-boot.js applies it in <head> before paint. */
const bound = new WeakSet();
const MODES = ['light', 'dark', 'system'];
const html = document.documentElement;
const key = () => html.getAttribute('data-tpl-theme-key') || 'tpl-theme';
const system = () => matchMedia('(prefers-color-scheme: dark)');
let listening = false;

function stored() {
    try {
        const mode = localStorage.getItem(key());
        return MODES.includes(mode) ? mode : 'system';
    } catch {
        return 'system';
    }
}

export function apply(mode = stored()) {
    const dark = mode === 'dark' || (mode === 'system' && system().matches);
    html.setAttribute('data-tpl-theme', mode);
    html.setAttribute('data-tpl-scheme', dark ? 'dark' : 'light');
    html.classList.toggle('dark', dark);
    html.style.colorScheme = dark ? 'dark' : 'light';
    for (const b of document.querySelectorAll('[data-tpl-theme-set]')) b.setAttribute('aria-pressed', b.dataset.tplThemeSet === mode);
    for (const b of document.querySelectorAll('[data-tpl-theme-toggle]')) b.setAttribute('aria-pressed', dark);
}

export function choose(mode) {
    try {
        mode === 'system' ? localStorage.removeItem(key()) : localStorage.setItem(key(), mode);
    } catch {
        // Storage blocked (private mode): the choice lasts for this page view.
    }
    apply(mode);
}

export function init(root = document) {
    if (!listening) {
        listening = true;
        system().addEventListener?.('change', () => html.getAttribute('data-tpl-theme') === 'system' && apply('system'));
        addEventListener('storage', (e) => e.key === key() && apply());
    }
    for (const b of [...(root.matches?.('[data-tpl-theme-set],[data-tpl-theme-toggle]') ? [root] : []), ...root.querySelectorAll('[data-tpl-theme-set],[data-tpl-theme-toggle]')]) {
        if (bound.has(b)) continue;
        bound.add(b);
        b.hidden = false;
        b.addEventListener('click', () => choose(MODES.includes(b.dataset.tplThemeSet) ? b.dataset.tplThemeSet
            : html.getAttribute('data-tpl-scheme') === 'dark' ? 'light' : 'dark'));
    }
    apply(MODES.includes(html.getAttribute('data-tpl-theme')) ? html.getAttribute('data-tpl-theme') : stored());
}
