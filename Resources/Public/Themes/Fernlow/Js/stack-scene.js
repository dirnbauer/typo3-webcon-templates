/* stack-scene (Fernlow; imported by ./stack.js): one card stack. size() sets .stacked, n*75+100vh and even card
   heights; update() flies the cards off in turn (upstream's maths), sets --tone and the dots; reset() undoes it. */
const TONES = ['#FFD3DE', '#FFE2CC', '#CDEDE5', '#FFF0B8'];
const SPINS = [-2, 2.5, -1.5, 3];

export function scene(el) {
    const cards = [...el.querySelectorAll('.card')];
    const dots = [...(el.querySelector('.dots')?.querySelectorAll('li') ?? [])];
    const n = cards.length;
    let last = -1;
    const mark = (a) => dots.forEach((dot, i) => dot.classList.toggle('on', i === a));
    return {
        size() {
            el.classList.add('stacked');
            el.style.setProperty('height', `${n * 75 + 100}vh`);
            cards.forEach((c) => c.style.removeProperty('min-height'));
            const tall = Math.max(...cards.map((c) => c.offsetHeight));
            cards.forEach((c) => c.style.setProperty('min-height', `${tall}px`));
        },
        update() {
            const t = Math.min(1, Math.max(0, -el.getBoundingClientRect().top / (el.offsetHeight - innerHeight || 1)));
            const p = Math.min(n - 1, Math.max(0, t * n - 0.25));
            cards.forEach((card, i) => {
                const d = p - i;
                const r = SPINS[i % 4];
                let e = Math.min(1, d);
                e = e * e * (3 - 2 * e);
                const k = Math.min(3, -d);
                card.style.setProperty('transform', d >= 0
                    ? `translate(calc(-50% - ${e * 18}vw), calc(-50% - ${e * 125}vh)) rotate(${r - e * 26}deg)`
                    : `translate(-50%, calc(-50% + ${k * 16}px)) scale(${1 - k * 0.045}) rotate(${r}deg)`);
                card.style.setProperty('z-index', n - i);
            });
            const a = Math.min(n - 1, Math.round(p));
            if (a !== last) {
                last = a;
                el.style.setProperty('--tone', TONES[a % 4]);
                mark(a);
            }
        },
        reset() {
            last = -1;
            el.classList.remove('stacked');
            [el, ...cards].forEach((node) => node.removeAttribute('style'));
            mark(0);
        },
    };
}
