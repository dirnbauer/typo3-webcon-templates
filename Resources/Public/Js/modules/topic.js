/* topic: preselects a form option from the URL fragment, e.g. /book#topic=Implants (a fragment adds no cHash and no
   page-cache variant). [data-tpl-topic="<field>"] wraps a form; the radio/checkbox/<select> named <field> or ...[<field>]
   gets the matching value (existing values only). A link to "#<field>=..." of another page stays on this page when this
   page has the form: the option is picked and the form's section scrolls into view (without JS the link opens that page). */
const bound = new WeakSet();

const wanted = (hash, field) => new URLSearchParams(String(hash).replace(/^#/, '')).get(field);

function pick(el, field, value) {
    let hit = false;
    for (const node of el.querySelectorAll('input, select')) {
        const name = node.name;
        if (name !== field && !name.endsWith(`[${field}]`) && !name.endsWith(`[${field}][]`)) continue;
        if (node.tagName === 'SELECT' ? [...node.querySelectorAll('option')].some((o) => o.value === value) : /^(radio|checkbox)$/.test(node.type) && node.value === value) {
            if (node.tagName === 'SELECT') node.value = value;
            else node.checked = true;
            hit = true;
        }
    }
    return hit;
}

function show(el, smooth) {
    const behavior = smooth && !matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'auto';
    (el.closest('section') ?? el).scrollIntoView?.({ behavior, block: 'start' });
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-topic]') ? [root] : []), ...root.querySelectorAll('[data-tpl-topic]')]) {
        if (bound.has(el)) continue;
        bound.add(el);
        const field = el.dataset.tplTopic || 'topic';
        const value = wanted(location.hash, field);
        if (value && pick(el, field, value)) show(el, false);
        document.addEventListener('click', (event) => {
            const link = event.target.closest?.('a[href*="#"]');
            const value = link && wanted(link.hash, field);
            if (!value || event.defaultPrevented || !pick(el, field, value)) return;
            event.preventDefault();
            show(el, true);
        });
    }
}
