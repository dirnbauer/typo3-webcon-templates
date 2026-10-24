/* header (Odera): the fixed [data-tpl-header] bar hides on the way down and returns on the way up or on focus;
   data-tpl-header="top" also keeps class "top" (transparent over the split hero) until the page scrolls. */
const bound = new WeakSet();

function setup(bar) {
    const top = bar.dataset.tplHeader === 'top';
    let last = scrollY;
    let frame = 0;
    const update = () => {
        frame = 0;
        const y = scrollY;
        if (top) bar.classList.toggle('top', y < 10);
        if (!document.documentElement.classList.contains('tpl-menu-open')) {
            if (y > 160 && y > last + 1) bar.classList.add('hide');
            else if (y < last - 1 || y <= 160) bar.classList.remove('hide');
        }
        last = y;
    };
    addEventListener('scroll', () => { frame ||= requestAnimationFrame(update); }, { passive: true });
    bar.addEventListener('focusin', () => bar.classList.remove('hide'));
    update();
}

export function init(root = document) {
    for (const bar of [...(root.matches?.('[data-tpl-header]') ? [root] : []), ...root.querySelectorAll('[data-tpl-header]')]) {
        if (!bound.has(bar)) {
            bound.add(bar);
            setup(bar);
        }
    }
}
