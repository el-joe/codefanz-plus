/**
 * Cinematic public site motion (docs/DESIGN_CINEMATIC_SCREENS.md §6) that CSS cannot do alone:
 * - backdrop parallax: [data-parallax] stills drift at 0.15× scroll (clamped ±60px) on desktop (≥1024px), rAF-throttled
 *   and only while on screen;
 * - stat count-up: [data-count-to] numbers count from 0 over 1.2s (ease-out) when they enter the viewport.
 * The letterbox, Ken Burns, hero rise, flare, grain and card sweeps are CSS. The final values are always in the HTML and
 * nothing is hidden before this module runs; with prefers-reduced-motion it does nothing.
 */
const PARALLAX_FACTOR = 0.15;
const PARALLAX_LIMIT = 60;
const COUNT_MS = 1200;

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function initParallax() {
    const layers = [...document.querySelectorAll('[data-parallax]')];
    const desktop = window.matchMedia('(min-width: 64rem)');

    if (layers.length === 0 || !('IntersectionObserver' in window)) {
        return;
    }

    const visible = new Set();
    let ticking = false;

    const update = () => {
        ticking = false;
        const centre = window.innerHeight / 2;

        visible.forEach((layer) => {
            if (!desktop.matches) {
                layer.style.transform = '';

                return;
            }

            const box = layer.parentElement.getBoundingClientRect();
            const offset = (centre - (box.top + box.height / 2)) * PARALLAX_FACTOR;
            const clamped = Math.max(-PARALLAX_LIMIT, Math.min(PARALLAX_LIMIT, offset));
            layer.style.transform = `translate3d(0, ${clamped.toFixed(1)}px, 0)`;
        });
    };

    const schedule = () => {
        if (!ticking) {
            ticking = true;
            window.requestAnimationFrame(update);
        }
    };

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => (entry.isIntersecting ? visible.add(entry.target) : visible.delete(entry.target)));
        schedule();
    });

    layers.forEach((layer) => {
        layer.style.willChange = 'transform';
        observer.observe(layer);
    });
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule, { passive: true });
}

function initCountUp() {
    const numbers = [...document.querySelectorAll('[data-count-to]')];

    if (numbers.length === 0 || !('IntersectionObserver' in window)) {
        return;
    }

    const format = (value, decimals) => value.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });

    const run = (element) => {
        const target = Number.parseFloat(element.dataset.countTo);
        const decimals = Number.parseInt(element.dataset.countDecimals ?? '0', 10);
        const final = element.textContent;
        const start = performance.now();

        const frame = (now) => {
            const progress = Math.min(1, (now - start) / COUNT_MS);
            const eased = 1 - (1 - progress) ** 3;
            element.textContent = progress < 1 ? format(target * eased, decimals) : final;

            if (progress < 1) {
                window.requestAnimationFrame(frame);
            }
        };

        window.requestAnimationFrame(frame);
    };

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    observer.unobserve(entry.target);
                    run(entry.target);
                }
            });
        },
        { threshold: 0.6 },
    );

    numbers.forEach((element) => {
        if (Number.isFinite(Number.parseFloat(element.dataset.countTo))) {
            observer.observe(element);
        }
    });
}

export function init() {
    if (!document.body.hasAttribute('data-site') || reducedMotion()) {
        return;
    }

    initParallax();
    initCountUp();
}
