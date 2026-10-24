/* motion (Quell): loads upstream's text and photo reveal on demand, never with reduced motion or in the Visual Editor:
   ./lines.js (line and word masks) and the shared reveal module. The scroll scenes (the name sliding apart, the nav
   rising, the timeline filling, the footer photo drifting) are CSS scroll-driven animations and need no script. */
const MOTION = '(prefers-reduced-motion: no-preference)';
export const PARTS = [
    ['./lines.js', MOTION],
    ['../../../Js/modules/reveal.js', MOTION],
];
const bound = new WeakSet();

export function init(root = document) {
    if (bound.has(root) || document.documentElement.classList.contains('tpl-edit')) return;
    bound.add(root);
    for (const [path, query] of PARTS) {
        const media = matchMedia(query);
        const url = new URL(path, import.meta.url);
        url.search = new URL(import.meta.url).search;
        const start = () => media.matches && import(url.href).then((part) => part.init(root), (error) => console.error(`[tpl] ${path}`, error));
        media.addEventListener('change', start);
        start();
    }
}
