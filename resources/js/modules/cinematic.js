/**
 * Cinematic public site motion (docs/DESIGN_CINEMATIC_SCREENS.md §6) that CSS cannot do alone:
 * - backdrop parallax: [data-parallax] stills drift at 0.15× scroll (clamped ±60px) on desktop (≥1024px), rAF-throttled
 *   and only while on screen;
 * - stat count-up: [data-count-to] numbers count from 0 over 1.2s (ease-out) when they enter the viewport.
 * - launcher hand-off (not motion, so it also runs under reduced motion): below lg the fixed assistant launcher would
 *   cover the hero's secondary CTA, so while the hero action row ([data-hero-actions], else the [data-page-hero]) is on
 *   screen the launcher is marked [data-launcher-away] + inert + aria-hidden; it returns as soon as the row scrolls away.
 *   Without JavaScript the launcher is always visible.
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

function initLauncherHandOff() {
    const launcher = document.querySelector('[data-assistant-launcher]');
    const target = document.querySelector('[data-hero-actions]') ?? document.querySelector('[data-page-hero]');

    if (!launcher || !target || !('IntersectionObserver' in window)) {
        return;
    }

    const mobile = window.matchMedia('(max-width: 63.99rem)');
    let heroVisible = false;

    const apply = () => {
        const away = heroVisible && mobile.matches;
        launcher.toggleAttribute('data-launcher-away', away);
        launcher.toggleAttribute('inert', away);

        if (away) {
            launcher.setAttribute('aria-hidden', 'true');
        } else {
            launcher.removeAttribute('aria-hidden');
        }
    };

    new IntersectionObserver((entries) => {
        heroVisible = entries.some((entry) => entry.isIntersecting);
        apply();
    }).observe(target);
    mobile.addEventListener('change', apply);
}

/**
 * Project film strip ([data-gallery]): a thumb click shows that image in the main frame (a clone of the thumb's
 * <picture> with the main frame's `sizes`), updates the optional caption and moves aria-current. Without JavaScript
 * the thumbs link to the images.
 */
function initGalleries() {
    document.querySelectorAll('[data-gallery]').forEach((gallery) => {
        const main = gallery.querySelector('[data-gallery-main]');
        const thumbs = [...gallery.querySelectorAll('[data-gallery-thumb]')];
        const mainImage = main?.querySelector('img');
        const caption = gallery.querySelector('[data-gallery-caption]');

        if (!main || !mainImage || thumbs.length < 2) {
            return;
        }

        const mainSizes = mainImage.getAttribute('sizes') ?? main.querySelector('source')?.getAttribute('sizes') ?? '100vw';
        const mainClass = mainImage.className;

        thumbs.forEach((thumb) => {
            thumb.addEventListener('click', (event) => {
                const picture = thumb.querySelector('picture');

                if (!picture) {
                    return;
                }

                event.preventDefault();
                const clone = picture.cloneNode(true);
                clone.querySelectorAll('source').forEach((source) => source.setAttribute('sizes', mainSizes));
                const image = clone.querySelector('img');
                image.className = mainClass;
                image.setAttribute('sizes', mainSizes);
                image.loading = 'eager';
                main.replaceChildren(clone);

                if (caption) {
                    caption.textContent = thumb.dataset.caption ?? '';
                }
                thumbs.forEach((other) => other.removeAttribute('aria-current'));
                thumb.setAttribute('aria-current', 'true');
            });
        });
    });
}

export function init() {
    if (!document.body.hasAttribute('data-site')) {
        return;
    }

    initLauncherHandOff();
    initGalleries();

    if (reducedMotion()) {
        return;
    }

    initParallax();
    initCountUp();
}
