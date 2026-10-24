/* header (Ombra): the fixed [data-tpl-header] bar gets upstream's "is-scrolled" (blurred night background) once the
   page has scrolled past 12 px. Its native <details> menu (phones) closes after a link, on a click outside, when the
   keyboard focus leaves it (so the open panel never covers the element that now has focus) and on Escape from
   anywhere while it is open (focus back to the toggle). Without this module the bar is solid and the menu still
   opens and closes. */
const bound = new WeakSet();

function setup(bar) {
    let frame = 0;
    const update = () => {
        frame = 0;
        bar.classList.toggle('is-scrolled', scrollY > 12);
    };
    addEventListener('scroll', () => { frame ||= requestAnimationFrame(update); }, { passive: true });
    update();
    const menu = bar.querySelector('details');
    if (!menu) return;
    const close = (refocus) => {
        if (!menu.hasAttribute('open')) return;
        menu.removeAttribute('open');
        if (refocus) menu.querySelector('summary')?.focus();
    };
    menu.addEventListener('click', (event) => { if (event.target.closest?.('a')) close(false); });
    // Tab past the last link: focus moved to the page, so the panel goes (a click on the panel's own padding
    // moves focus to nowhere, relatedTarget null, and keeps it open).
    menu.addEventListener('focusout', (event) => { if (event.relatedTarget && !menu.contains(event.relatedTarget)) close(false); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(true); });
    document.addEventListener('click', (event) => { if (!menu.contains(event.target)) close(false); });
}

export function init(root = document) {
    for (const bar of [...(root.matches?.('[data-tpl-header]') ? [root] : []), ...root.querySelectorAll('[data-tpl-header]')]) {
        if (!bound.has(bar)) {
            bound.add(bar);
            setup(bar);
        }
    }
}
