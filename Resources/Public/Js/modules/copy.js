/* copy: <button data-tpl-copy="text (empty = page URL)" data-tpl-copy-done="Copied" hidden> copies to the
   clipboard; shown only where the Clipboard API exists. The confirmation replaces [data-tpl-copy-label] for 2 s. */
const bound = new WeakSet();

export async function copy(button, text) {
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        return false;
    }
    const label = button.querySelector('[data-tpl-copy-label]') || button;
    const done = button.dataset.tplCopyDone;
    if (done && !label.dataset.tplCopyBusy) {
        const before = label.textContent;
        label.dataset.tplCopyBusy = '1';
        label.textContent = done;
        setTimeout(() => {
            label.textContent = before;
            delete label.dataset.tplCopyBusy;
        }, 2000);
    }
    return true;
}

export function init(root = document) {
    if (!navigator.clipboard?.writeText) return;
    for (const button of [...(root.matches?.('[data-tpl-copy]') ? [root] : []), ...root.querySelectorAll('[data-tpl-copy]')]) {
        if (bound.has(button)) continue;
        bound.add(button);
        button.hidden = false;
        button.addEventListener('click', () => copy(button, button.dataset.tplCopy || location.href));
    }
}
