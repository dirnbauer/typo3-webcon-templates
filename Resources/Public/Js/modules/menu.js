/* menu: [data-tpl-menu-open="<dialog id>"] opens a modal <dialog> (native inert page + Escape); close buttons,
   inner links, backdrop clicks and data-tpl-menu-wide="(media)" close it; focus returns, aria-expanded follows. */
const bound = new WeakSet();
const opens = new WeakMap();

function wire(dialog) {
    let opener = null;
    const expand = (on) => {
        for (const b of document.querySelectorAll(`[data-tpl-menu-open="${dialog.id}"]`)) b.setAttribute('aria-expanded', on);
        document.documentElement.classList.toggle('tpl-menu-open', on);
    };
    dialog.addEventListener('click', (e) => {
        if (e.target === dialog || e.target.closest?.('[data-tpl-menu-close]')) e.preventDefault();
        else if (!e.target.closest?.('a[href]')) return;
        dialog.close();
    });
    dialog.addEventListener('close', () => {
        expand(false);
        opener?.focus();
        opener = null;
    });
    if (dialog.dataset.tplMenuWide) matchMedia(dialog.dataset.tplMenuWide).addEventListener?.('change', (e) => e.matches && dialog.close());
    opens.set(dialog, (button) => {
        if (dialog.open) return;
        opener = button;
        dialog.showModal();
        expand(true);
    });
}

export function init(root = document) {
    for (const button of [...(root.matches?.('[data-tpl-menu-open]') ? [root] : []), ...root.querySelectorAll('[data-tpl-menu-open]')]) {
        const dialog = document.getElementById(button.dataset.tplMenuOpen);
        if (bound.has(button) || !dialog?.showModal) continue;
        bound.add(button);
        if (!opens.has(dialog)) wire(dialog);
        button.setAttribute('aria-expanded', dialog.open);
        button.addEventListener('click', (e) => {
            e.preventDefault();
            opens.get(dialog)(button);
        });
    }
}
