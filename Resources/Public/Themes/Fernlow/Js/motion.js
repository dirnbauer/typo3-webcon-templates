/* motion (Fernlow): loads the scroll choreography on demand, never with reduced motion or in the Visual Editor:
   reveal (sections rise in, the hand-drawn underlines draw themselves) and ./stack.js (the step cards lift off one
   by one). Not in a reduced-motion visitor's download. */
const MOTION = '(prefers-reduced-motion: no-preference)';
export const PARTS = [
    ['../../../Js/modules/reveal.js', MOTION],
    ['./stack.js', MOTION],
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
