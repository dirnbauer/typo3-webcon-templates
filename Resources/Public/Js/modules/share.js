/* share: <button data-tpl-share data-tpl-share-title data-tpl-share-url data-tpl-copy-done hidden> opens the native
   share sheet, else copies the URL; shown only where one of the two APIs exists. */
import { copy } from './copy.js';

const bound = new WeakSet();

export function init(root = document) {
    const native = typeof navigator.share === 'function';
    if (!native && !navigator.clipboard?.writeText) return;
    for (const button of [...(root.matches?.('[data-tpl-share]') ? [root] : []), ...root.querySelectorAll('[data-tpl-share]')]) {
        if (bound.has(button)) continue;
        bound.add(button);
        button.hidden = false;
        button.addEventListener('click', () => {
            const url = button.dataset.tplShareUrl || location.href;
            return native ? navigator.share({ title: button.dataset.tplShareTitle || document.title, url }).catch(() => {}) : copy(button, url);
        });
    }
}
