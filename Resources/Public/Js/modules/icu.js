/* icu: tiny ICU MessageFormat subset for live labels whose patterns come from XLIFF (no init; imported by
   other modules). Docs: Documentation/Developer/JavaScript.md */

// fill('{current} of {total}', {current: 2, total: 5}) === '2 of 5'
export const fill = (pattern, args) => pattern.replace(/\{(\w+)\}/g, (m, k) => args[k] ?? m);

// plural('{n, plural, =0 {None} one {# piece} other {# pieces}}', 3, 'en') === '3 pieces' (flat branches)
export function plural(pattern, n, lang = document.documentElement.lang || 'en') {
    const branch = {};
    for (const [, k, t] of pattern.matchAll(/(=\d+|zero|one|two|few|many|other)\s*\{([^{}]*)\}/g)) branch[k] = t;
    return (branch['=' + n] ?? branch[new Intl.PluralRules(lang).select(n)] ?? branch.other ?? pattern)
        .replace(/#/g, new Intl.NumberFormat(lang).format(n));
}
