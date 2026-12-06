// Small motion helpers for the dashboard (the lp-* classes in resources/css/app.css):
// - stat numbers ([data-count-to]) count up the first time they come into view
// - .lp-card borders light up around the cursor (sets --lp-x / --lp-y)
// Runs on the first load and again after every wire:navigate.

const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const numberFormat = new Intl.NumberFormat('id-ID');

function countUp(element) {
    const target = Number(element.dataset.countTo);
    if (!Number.isFinite(target) || target <= 0 || prefersReducedMotion()) return;
    const start = performance.now();
    const duration = 900;
    const step = (now) => {
        // The first rAF timestamp can be slightly earlier than `start`; clamp so no negative number shows
        const progress = Math.max(0, Math.min(1, (now - start) / duration));
        element.textContent = numberFormat.format(Math.round(target * (1 - Math.pow(1 - progress, 3))));
        if (progress < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}

function initCounters() {
    const counters = Array.from(document.querySelectorAll('[data-count-to]:not([data-counted])'));
    if (!counters.length) return;
    counters.forEach((element) => element.setAttribute('data-counted', ''));
    if (!('IntersectionObserver' in window)) return;
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            observer.unobserve(entry.target);
            countUp(entry.target);
        });
    }, { threshold: 0.4 });
    counters.forEach((element) => observer.observe(element));
}

// One listener for every card on every page (cards come and go with wire:navigate)
document.addEventListener('pointermove', (event) => {
    const card = event.target instanceof Element ? event.target.closest('.lp-card') : null;
    if (!card) return;
    const box = card.getBoundingClientRect();
    card.style.setProperty('--lp-x', `${event.clientX - box.left}px`);
    card.style.setProperty('--lp-y', `${event.clientY - box.top}px`);
}, { passive: true });

document.addEventListener('DOMContentLoaded', initCounters);
document.addEventListener('livewire:navigated', initCounters);
