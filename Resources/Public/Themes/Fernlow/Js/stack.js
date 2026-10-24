/* stack (Fernlow; loaded by Fernlow/motion when motion is allowed): upstream's card stack on every
   [data-fernlow-stack] (./stack-scene.js). Scroll updates it; reduced motion resets it (cards in a row). */
import { scene } from './stack-scene.js';

const bound = new WeakSet();
const scenes = [];
let media;
let frame = 0;

const apply = () => scenes.forEach((s) => (media.matches ? (s.size(), s.update()) : s.reset()));

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-fernlow-stack]') ? [root] : []), ...root.querySelectorAll('[data-fernlow-stack]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            scenes.push(scene(el));
        }
    }
    if (!media) {
        media = matchMedia('(prefers-reduced-motion: no-preference)');
        media.addEventListener('change', apply);
        addEventListener('resize', apply);
        addEventListener('scroll', () => {
            frame ||= requestAnimationFrame(() => {
                frame = 0;
                if (media.matches) scenes.forEach((s) => s.update());
            });
        }, { passive: true });
        document.fonts?.ready.then(apply);
    }
    apply();
}
