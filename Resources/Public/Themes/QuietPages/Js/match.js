/* QuietPages/match: the options of the search dialog for a query (part of QuietPages/palette). Empty:
   the five newest essays ("Recent"); else the essays whose text holds every word (accents folded), with
   their excerpt, then "Search the archive for ..." (#q=), and the count in the live region (ICU). */
import { plural } from '../../../Js/modules/icu.js';

const fold = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

export function match(dialog, q) {
    const $ = (s) => dialog.querySelector(s);
    const label = $('[data-qp-recent]');
    const status = $('[data-qp-palette-status]');
    const more = $('[data-qp-palette-archive]');
    const words = fold(q).split(/\s+/).filter(Boolean);
    const shown = [...dialog.querySelectorAll('[data-qp-option]')].filter((o, n) => o !== more
        && !(o.hidden = !(q ? words.every((w) => fold(o.dataset.qpText).includes(w)) : n < 5)));
    dialog.toggleAttribute('data-qp-query', !!q);
    $('[data-qp-palette-empty]').hidden = !q || shown.length > 0;
    label.textContent = label.dataset[q ? 'qpResults' : 'qpRecent'];
    status.textContent = q ? plural(status.dataset.qpPattern, shown.length, document.documentElement.lang || 'en') : '';
    if (more) {
        more.hidden = !q;
        $('[data-qp-palette-query]').textContent = '\u201c' + q + '\u201d';
        const a = more.querySelector('a');
        a.setAttribute('href', a.getAttribute('href').split('#')[0] + '#q=' + encodeURIComponent(q));
        if (q) shown.push(more);
    }
    return shown;
}
