/* boot: sets html.tpl-js, imports <body data-tpl-modules="menu Odera/marquee"> (modules/menu.js,
   ../Themes/Odera/Js/marquee.js) and re-runs their idempotent init(root). Docs: Documentation/Developer/JavaScript.md */
const NAME = /^([A-Z][A-Za-z0-9]*\/)?[a-z][a-z0-9-]*$/;
const loaded = new Map();

export function moduleUrl(name, base = import.meta.url) {
    if (!NAME.test(name)) return null;
    const [theme, file] = name.includes('/') ? name.split('/') : ['', name];
    const url = new URL(theme ? `../Themes/${theme}/Js/${file}.js` : `modules/${file}.js`, base);
    url.search = new URL(base).search;
    return url.href;
}

export function run(root = document) {
    for (const [name, module] of loaded) {
        try {
            module.init?.(root);
        } catch (error) {
            console.error(`[tpl] ${name}`, error);
        }
    }
}

async function load(name) {
    const url = moduleUrl(name);
    if (!url) return console.warn(`[tpl] invalid module name "${name}"`);
    try {
        loaded.set(name, await import(url));
        loaded.get(name).init?.(document);
    } catch (error) {
        console.error(`[tpl] ${name}`, error);
    }
}

async function boot() {
    const html = document.documentElement.classList;
    // The Visual Editor, and the element library's previews (<html class="tpl-preview">), show the still state.
    const editing = Boolean(window.veInfo) || html.contains('tpl-preview');
    html.add('tpl-js');
    html.toggle('tpl-edit', editing);
    if (document.readyState === 'loading') await new Promise((resolve) => document.addEventListener('DOMContentLoaded', resolve, { once: true }));
    await Promise.all([...new Set(document.body.getAttribute('data-tpl-modules')?.split(/\s+/).filter(Boolean))].map(load));
    addEventListener('message', (e) => (e.data?.command === 've_reloadFrames' || e.data?.type === 'reloadFrames') && run());
    document.addEventListener('tpl:init', (e) => run(e.detail?.root || document));
    window.tplInit = run;
    return [...loaded.keys()];
}

export const ready = boot();
