/* QuietPages/header: the sticky header turns solid once scrolled and hides on the way down (not with
   reduced motion, an open menu or focus inside). Search pills, "/" and Ctrl/Cmd+K open #qp-search. */
const bound = new WeakSet();
let part;

function wire(header) {
    const still = matchMedia('(prefers-reduced-motion: reduce)');
    let last = Math.max(0, scrollY);
    const sync = () => {
        const y = Math.max(0, scrollY);
        const past = y > header.offsetHeight;
        const open = document.documentElement.classList.contains('tpl-menu-open');
        if (!open && past && y > last + 2 && !still.matches && !header.contains(document.activeElement)) {
            header.setAttribute('data-hidden', '');
        } else if (y < last - 2 || !past || open) {
            header.removeAttribute('data-hidden');
        }
        last = y;
        header.toggleAttribute('data-scrolled', y > 8);
    };
    sync();
    addEventListener('scroll', sync, { passive: true });
    header.addEventListener('focusin', () => header.removeAttribute('data-hidden'));
    const search = header.querySelector('[data-qp-search]');
    const dialog = document.getElementById('qp-search');
    if (!search || !dialog?.showModal) return;
    const show = (e, opener) => {
        e.preventDefault();
        const url = new URL('palette.js', import.meta.url);
        url.search = new URL(import.meta.url).search;
        (part ||= import(url)).then((m) => m.open(dialog, opener));
    };
    for (const a of document.querySelectorAll('[data-qp-search]')) a.addEventListener('click', (e) => show(e, a.closest('dialog') ? search : a));
    search.querySelector('kbd')?.removeAttribute('hidden');
    addEventListener('keydown', (e) => {
        const k = (e.metaKey || e.ctrlKey) && e.key === 'k';
        if (document.querySelector('dialog[open]') || (!k && (e.key !== '/' || e.metaKey || e.ctrlKey || e.altKey || e.target?.closest?.('input, textarea, select, [contenteditable]')))) return;
        show(e, search);
    });
}

export function init(root = document) {
    for (const header of [...(root.matches?.('[data-qp-header]') ? [root] : []), ...root.querySelectorAll('[data-qp-header]')]) {
        if (!bound.has(header)) {
            bound.add(header);
            wire(header);
        }
    }
}
