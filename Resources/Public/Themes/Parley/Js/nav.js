/* nav (Parley): the [data-tpl-nav] bar hides on the way down, returns on the way up or on focus, blurs over
   #hero; below 811 px the burger (shipped hidden) folds the menu: is-open, Escape or a link closes it. */
const bound = new WeakSet();

function setup(bar) {
    const toggle = bar.querySelector('[data-tpl-nav-toggle]');
    const menu = bar.querySelector('[data-tpl-nav-menu]');
    const hero = document.getElementById('hero');
    let last = scrollY;
    let frame = 0;
    const update = () => {
        frame = 0;
        const y = scrollY;
        if (!bar.classList.contains('is-open')) {
            if (y > 80 && y > last + 5) bar.classList.add('tpl-hidden');
            else if (y < last - 5 || y <= 80) bar.classList.remove('tpl-hidden');
        }
        if (hero) bar.classList.toggle('tpl-over-hero', hero.getBoundingClientRect().bottom > bar.offsetHeight);
        last = y;
    };
    addEventListener('scroll', () => { frame ||= requestAnimationFrame(update); }, { passive: true });
    bar.addEventListener('focusin', () => bar.classList.remove('tpl-hidden'));
    update();
    if (!toggle || !menu) return;
    const label = toggle.getAttribute('aria-label') || '';
    const set = (open) => {
        bar.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? toggle.dataset.tplNavClose || label : label);
        if (open) menu.style.setProperty('--menu-h', `${menu.scrollHeight + 32}px`);
    };
    toggle.hidden = false;
    toggle.addEventListener('click', () => set(!bar.classList.contains('is-open')));
    menu.addEventListener('click', (e) => { if (e.target.closest?.('a')) set(false); });
    addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && bar.classList.contains('is-open')) {
            set(false);
            toggle.focus();
        }
    });
    matchMedia('(min-width: 811px)').addEventListener?.('change', (e) => { if (e.matches) set(false); });
}

export function init(root = document) {
    for (const bar of [...(root.matches?.('[data-tpl-nav]') ? [root] : []), ...root.querySelectorAll('[data-tpl-nav]')]) {
        if (!bound.has(bar)) {
            bound.add(bar);
            setup(bar);
        }
    }
}
