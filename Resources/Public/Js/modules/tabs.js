/* tabs: ARIA tablist over an anchor or radio+label baseline. Docs: Documentation/Developer/JavaScript.md */
const bound = new WeakSet();

function setup(el) {
    const tabs = [...el.querySelectorAll('[data-tpl-tab]')].filter((tab) => tab.closest('[data-tpl-tabs]') === el);
    const panels = tabs.map((tab) => document.getElementById(tab.getAttribute('aria-controls') || tab.hash?.slice(1) || tab.dataset.tplTab || ''));
    if (!tabs.length || panels.includes(null)) return;
    const list = el.querySelector('[data-tpl-tablist]') || tabs[0].parentElement;
    const [back, forth] = list.getAttribute('aria-orientation') === 'vertical' ? ['ArrowUp', 'ArrowDown'] : ['ArrowLeft', 'ArrowRight'];
    const select = (i, focus) => {
        tabs.forEach((tab, n) => {
            tab.setAttribute('aria-selected', n === i);
            tab.tabIndex = n === i ? 0 : -1;
            panels[n].hidden = n !== i;
        });
        if (tabs[i].control) tabs[i].control.checked = true;
        if (focus) tabs[i].focus();
    };
    list.setAttribute('role', 'tablist');
    tabs.forEach((tab, n) => {
        tab.id ||= panels[n].id + '-tab';
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panels[n].id);
        panels[n].setAttribute('role', 'tabpanel');
        panels[n].setAttribute('aria-labelledby', tab.id);
        panels[n].tabIndex = 0;
        if (tab.control) {
            tab.control.tabIndex = -1;
            tab.control.hidden = true;
        }
        tab.addEventListener('click', (e) => {
            e.preventDefault();
            select(n);
        });
    });
    list.addEventListener('keydown', (e) => {
        const at = tabs.indexOf(e.target);
        const last = tabs.length - 1;
        const to = { Home: 0, End: last, [back]: at ? at - 1 : last, [forth]: at < last ? at + 1 : 0 }[e.key];
        if (at < 0 || to === undefined) return;
        e.preventDefault();
        select(to, true);
    });
    const linked = panels.findIndex((panel) => location.hash === '#' + panel.id);
    const marked = tabs.findIndex((tab) => tab.getAttribute('aria-selected') === 'true' || tab.control?.checked);
    select(Math.max(linked < 0 ? marked : linked, 0));
}

export function init(root = document) {
    for (const el of [...(root.matches?.('[data-tpl-tabs]') ? [root] : []), ...root.querySelectorAll('[data-tpl-tabs]')]) {
        if (!bound.has(el)) {
            bound.add(el);
            setup(el);
        }
    }
}
