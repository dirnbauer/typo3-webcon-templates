/* QuietPages/essay: an essay's extras (article[data-qp-essay]). Shows the Share buttons ([data-qp-share];
   they open the share sheet through the shared "menu" module) and marks the heading being read in
   "On this page" (aria-current on [data-qp-toc-link]): the last one scrolled past the top third of the
   viewport, as upstream does. The reading progress bar is CSS (scroll-driven, overrides.css). */
const bound = new WeakSet();

function wire(essay) {
    if (document.getElementById('share-sheet')?.showModal) {
        for (const element of essay.querySelectorAll('[data-qp-share]')) element.hidden = false;
    }
    const pairs = [...essay.querySelectorAll('[data-qp-toc-link]')]
        .map((link) => [link, document.getElementById(link.dataset.qpTocLink)])
        .filter(([, heading]) => heading);
    if (!pairs.length) return;
    const update = () => {
        const line = innerHeight * 0.3;
        let current = pairs[0][0];
        for (const [link, heading] of pairs) if (heading.getBoundingClientRect().top <= line) current = link;
        for (const [link] of pairs) {
            if (link === current) link.setAttribute('aria-current', 'true');
            else link.removeAttribute('aria-current');
        }
    };
    update();
    addEventListener('scroll', update, { passive: true });
}

export function init(root = document) {
    for (const essay of [...(root.matches?.('[data-qp-essay]') ? [root] : []), ...root.querySelectorAll('[data-qp-essay]')]) {
        if (!bound.has(essay)) {
            bound.add(essay);
            wire(essay);
        }
    }
}
