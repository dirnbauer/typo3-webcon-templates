/* pin (Odera; loaded by Odera/motion from 1024 px, no reduced motion): upstream's pinned choreography. html.pin turns
   on upstream's pinned CSS; on every scroll frame each scene sets the CSS variables that CSS reads: ./pin-hero.js
   (.hero), ./pin-track.js (.tx-track), ./pin-cards.js (.vs-cards). Leaving the query drops html.pin and the
   scenes' inline variables, so the static layout returns. */
import { hero } from './pin-hero.js';
import { track } from './pin-track.js';
import { cards } from './pin-cards.js';

const QUERY = '(min-width: 1024px) and (prefers-reduced-motion: no-preference)';
const SCENES = [['.hero', hero], ['.tx-track', track], ['.vs-cards', cards]];
const bound = new WeakSet();
const scenes = [];
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
let media = null;
let frame = 0;

/** 0..1 while a pinned element scrolls through its own height. */
function progress(el) {
    const r = el.getBoundingClientRect();
    const d = r.height - innerHeight;
    return d > 0 ? clamp(-r.top / d, 0, 1) : Number(r.top < 0);
}

function tick() {
    frame = 0;
    if (media.matches) scenes.forEach((scene) => scene.update());
}

function apply() {
    document.documentElement.classList.toggle('pin', media.matches);
    if (media.matches) return tick();
    scenes.forEach((scene) => {
        scene.nodes.forEach((node) => node?.removeAttribute('style'));
        scene.reset?.();
    });
}

export function init(root = document) {
    for (const [selector, make] of SCENES) {
        for (const el of [...(root.matches?.(selector) ? [root] : []), ...root.querySelectorAll(selector)]) {
            if (!bound.has(el)) {
                bound.add(el);
                scenes.push(make(el, { clamp, progress }));
            }
        }
    }
    if (!media) {
        media = matchMedia(QUERY);
        media.addEventListener('change', apply);
        const schedule = () => { frame ||= requestAnimationFrame(tick); };
        addEventListener('scroll', schedule, { passive: true });
        addEventListener('resize', schedule);
    }
    apply();
}
