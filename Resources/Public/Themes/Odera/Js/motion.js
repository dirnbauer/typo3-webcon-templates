/* motion (Odera): loads the scroll choreography on demand, never with reduced motion or in the Visual Editor:
   reveal + ./fill.js whenever motion is allowed, ./pin.js from 1024 px. Not in a reduced-motion visitor's download. */
const MOTION = '(prefers-reduced-motion: no-preference)';
export const PARTS = [
    ['../../../Js/modules/reveal.js', MOTION],
    ['./fill.js', MOTION],
    ['./pin.js', `(min-width: 1024px) and ${MOTION}`],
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
