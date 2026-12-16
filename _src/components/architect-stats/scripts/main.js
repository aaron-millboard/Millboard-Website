/**
 * Architect stats: count each figure up once, the first time it is well in view.
 *
 * Runs on the aria-hidden copy only. Each figure keeps its final width while it
 * counts, so nothing beside it moves. No motion asked for, or no observer: the
 * final numbers simply stay as they were rendered.
 */
window.addEventListener('DOMContentLoaded', () => {
    const numbers = [...document.querySelectorAll('.architect-stats__num[data-count-to]')];

    if (!numbers.length || !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const format = new Intl.NumberFormat(document.documentElement.lang || undefined);
    const DURATION = 2000;
    const STAGGER = 120;

    const count = (element) => {
        const target = Number(element.dataset.countTo);
        const siblings = [...element.closest('.architect-stats').querySelectorAll('.architect-stats__num')];
        const start = performance.now() + siblings.indexOf(element) * STAGGER;

        element.style.minWidth = `${element.getBoundingClientRect().width}px`;
        element.textContent = format.format(0);

        const step = (now) => {
            const progress = Math.min(Math.max((now - start) / DURATION, 0), 1);
            // Ease out, so the last digits settle rather than stop dead.
            element.textContent = format.format(Math.round(target * (1 - (1 - progress) ** 3)));

            if (progress < 1) {
                window.requestAnimationFrame(step);
            }
        };

        window.requestAnimationFrame(step);
    };

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                observer.unobserve(entry.target);
                count(entry.target);
            }
        });
    }, { threshold: 0.6 });

    numbers.forEach((element) => observer.observe(element));
});
