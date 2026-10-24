/* Halftone/theme: upstream's one-word scheme switch, System -> Light -> Dark; the label names the
   choice (data-label-<mode>, XLIFF). theme-boot.js applies the stored choice before paint. */
const bound = new WeakSet();
const ORDER = ['system', 'light', 'dark'];
const html = document.documentElement;
const key = () => html.getAttribute('data-tpl-theme-key') || 'tpl-theme';
const os = () => matchMedia('(prefers-color-scheme: dark)');
let listening = false;

function stored() {
    try {
        const mode = localStorage.getItem(key());
        return ORDER.includes(mode) ? mode : 'system';
    } catch {
        return 'system';
    }
}

export function apply(mode = stored()) {
    const dark = mode === 'dark' || (mode === 'system' && os().matches);
    html.setAttribute('data-tpl-theme', mode);
    html.setAttribute('data-tpl-scheme', dark ? 'dark' : 'light');
    html.classList.toggle('dark', dark);
    html.style.colorScheme = dark ? 'dark' : 'light';
    for (const button of document.querySelectorAll('[data-halftone-theme]')) {
        const label = button.querySelector('[data-halftone-theme-label]');
        if (label) label.textContent = button.getAttribute('data-label-' + mode) || mode;
    }
}

export function next(mode = stored()) {
    return ORDER[(ORDER.indexOf(mode) + 1) % ORDER.length];
}

function choose(mode) {
    try {
        mode === 'system' ? localStorage.removeItem(key()) : localStorage.setItem(key(), mode);
    } catch {
        // blocked: lasts for this page view
    }
    apply(mode);
}

export function init(root = document) {
    if (!listening) {
        listening = true;
        os().addEventListener?.('change', () => html.getAttribute('data-tpl-theme') === 'system' && apply('system'));
        addEventListener('storage', (event) => event.key === key() && apply());
    }
    const buttons = [...(root.matches?.('[data-halftone-theme]') ? [root] : []), ...root.querySelectorAll('[data-halftone-theme]')];
    for (const button of buttons) {
        if (bound.has(button)) continue;
        bound.add(button);
        button.hidden = false;
        button.addEventListener('click', () => choose(next(html.getAttribute('data-tpl-theme') || stored())));
    }
    apply(ORDER.includes(html.getAttribute('data-tpl-theme')) ? html.getAttribute('data-tpl-theme') : stored());
}
