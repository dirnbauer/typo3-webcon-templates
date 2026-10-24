/* stories (Yoga Fitness): one [data-tpl-story] of [data-tpl-stories] at a time, as upstream's member stories. Each
   story's arrows ([data-tpl-story-step] -1 / 1, hidden by CSS without JS) page with wrap-around and upstream's 300 ms
   fade (.is-fading; none under reduced motion), keep the focus on the same arrow and announce the new story. */
const bound = new WeakSet();

function setup(el) {
    const stories = [...el.querySelectorAll('[data-tpl-story]')];
    const status = el.querySelector('[data-tpl-stories-status]');
    if (stories.length < 2) return;
    const still = matchMedia('(prefers-reduced-motion: reduce)');
    const parts = (story) => [story.querySelector('.story__media'), story.querySelector('.story__quote')].filter(Boolean);
    let at = 0;
    let timer = 0;
    const show = (i, step) => {
        stories.forEach((story, n) => { story.hidden = n !== i; });
        at = i;
        if (step === undefined) return;
        if (status) status.textContent = stories[i].getAttribute('aria-label') || '';
        stories[i].querySelector(`[data-tpl-story-step="${step}"]`)?.focus();
    };
    const go = (step) => {
        const next = (at + step + stories.length) % stories.length;
        if (still.matches) return show(next, step);
        clearTimeout(timer);
        parts(stories[at]).forEach((part) => part.classList.add('is-fading'));
        timer = setTimeout(() => {
            parts(stories[at]).forEach((part) => part.classList.remove('is-fading'));
            const fresh = parts(stories[next]);
            fresh.forEach((part) => part.classList.add('is-fading'));
            show(next, step);
            requestAnimationFrame(() => requestAnimationFrame(() => fresh.forEach((part) => part.classList.remove('is-fading'))));
        }, 300);
    };
    el.addEventListener('click', (e) => {
        const button = e.target.closest?.('[data-tpl-story-step]');
        if (button) go(Number(button.dataset.tplStoryStep) < 0 ? -1 : 1);
    });
    show(0);
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-stories]') ? [root] : []), ...root.querySelectorAll('[data-tpl-stories]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            setup(el);
        }
    }
}
