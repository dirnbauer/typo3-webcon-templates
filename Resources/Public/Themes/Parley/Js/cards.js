/* cards (Parley): in [data-tpl-cards] the "Why Parley" card under the pointer or keyboard focus opens
   (is-active) and stays open until another one opens, as upstream; tpl-sticky switches the CSS hover
   fallback (JS off) off. Below 1201 px every card stands open, so the cards leave the tab order there
   (tabindex only while they open on focus). */
const bound = new WeakSet();

export function init(root = document) {
    for (const row of [...(root.matches?.('[data-tpl-cards]') ? [root] : []), ...root.querySelectorAll('[data-tpl-cards]')]) {
        if (bound.has(row)) continue;
        bound.add(row);
        const cards = [...row.querySelectorAll('.wcard')];
        const open = (card) => cards.forEach((c) => c.classList.toggle('is-active', c === card));
        for (const card of cards) {
            card.addEventListener('pointerenter', () => open(card));
            card.addEventListener('focus', () => open(card));
        }
        const wide = matchMedia('(min-width: 1201px)');
        const focusable = () => cards.forEach((c) => (wide.matches ? c.setAttribute('tabindex', '0') : c.removeAttribute('tabindex')));
        focusable();
        wide.addEventListener('change', focusable);
        row.classList.add('tpl-sticky');
    }
}
