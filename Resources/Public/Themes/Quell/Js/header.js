/* header (Quell): upstream's pill menu button appears once the section nav is gone: on home after 90 % of the
   first screen (upstream's rule), on inner pages once the ruled nav has scrolled out. Class "on"; the CSS keeps
   the button visible on phones and without JS. */
const bound = new WeakSet();

export function init() {
    const button = document.querySelector('.menu-btn');
    if (!button || bound.has(button)) return;
    bound.add(button);
    const head = document.querySelector('.qhead');
    const nav = head?.querySelector('.hnav');
    const top = Boolean(head?.classList.contains('qhead--top'));
    let ticking = false;
    const frame = () => {
        ticking = false;
        button.classList.toggle('on', !nav || (top ? scrollY > innerHeight * 0.9 : nav.getBoundingClientRect().bottom < 0));
    };
    addEventListener('scroll', () => ticking || ((ticking = true), requestAnimationFrame(frame)), { passive: true });
    addEventListener('resize', frame);
    frame();
}
