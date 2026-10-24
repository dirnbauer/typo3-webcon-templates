/* nav (Yoga Fitness): below 1081 px the [data-tpl-nav-toggle] button opens the header nav as upstream's dark glass
   panel (.nav.is-open, aria-expanded). A link, Escape (focus back to the button), a click or focus outside the header
   and growing past 1080 px close it. Without JS the CSS shows the links below the logo and hides the button. */
const bound = new WeakSet();

function setup(toggle) {
    const nav = document.getElementById(toggle.getAttribute('aria-controls') || '');
    const bar = toggle.closest('header');
    if (!nav) return;
    const open = () => toggle.getAttribute('aria-expanded') === 'true';
    const set = (state) => {
        nav.classList.toggle('is-open', state);
        toggle.setAttribute('aria-expanded', String(state));
    };
    const outside = (e) => { if (open() && bar && !bar.contains(e.target)) set(false); };
    toggle.addEventListener('click', () => set(!open()));
    nav.addEventListener('click', (e) => { if (e.target.closest?.('a')) set(false); });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && open()) {
            set(false);
            toggle.focus();
        }
    });
    document.addEventListener('focusin', outside);
    document.addEventListener('click', outside);
    matchMedia('(min-width: 1081px)').addEventListener?.('change', (e) => { if (e.matches) set(false); });
}

export function init(root = document) {
    for (const toggle of [...(root.matches?.('[data-tpl-nav-toggle]') ? [root] : []), ...root.querySelectorAll('[data-tpl-nav-toggle]')]) {
        if (!bound.has(toggle)) {
            bound.add(toggle);
            setup(toggle);
        }
    }
}
