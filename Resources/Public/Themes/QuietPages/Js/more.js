/* QuietPages/more: loads the parts only some pages need once the page has their hooks (Architecture.md
   10, parts on demand); init(root) re-runs the loaded parts' init(root). */
const PARTS = [
    ['[data-tpl-lightbox]', '../../../Js/modules/lightbox.js'],
    ['[data-tpl-copy]', '../../../Js/modules/copy.js'],
    ['[data-tpl-share]', '../../../Js/modules/share.js'],
    ['[data-qp-essay]', './essay.js'],
    ['[data-qp-archive]', './archive.js'],
];
const loaded = new Map();
const bound = new WeakSet();

export function partUrl(path, base = import.meta.url) {
    const url = new URL(path, base);
    url.search = new URL(base).search;
    return url.href;
}

export function init(root = document) {
    bound.add(root);
    const jobs = [];
    for (const [selector, path] of PARTS) {
        if (!root.matches?.(selector) && !root.querySelector?.(selector)) continue;
        if (!loaded.has(path)) loaded.set(path, import(partUrl(path)));
        jobs.push(loaded.get(path).then((part) => part.init?.(root)).catch((error) => console.error('[tpl] QuietPages/more', path, error)));
    }
    return Promise.all(jobs);
}
