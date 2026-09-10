export function cardTilt(x, y) {
    const clamp = (value) => Math.max(-0.5, Math.min(0.5, value - 0.5));
    return `perspective(900px) rotateX(${-clamp(y) * 10}deg) rotateY(${clamp(x) * 10}deg) translateY(-6px)`;
}

export default function landingEffects() {
    let observer, preference, onPreference, onMotion;
    let enabled = true;
    const animations = new Map();
    const listeners = [];
    const seen = new Set();
    const stop = () => {
        animations.forEach(animation => animation.cancel());
        animations.clear();
    };

    return {
        init() {
            preference = window.matchMedia('(prefers-reduced-motion: reduce)');
            enabled = !preference.matches;
            onPreference = () => { enabled = !preference.matches; if (!enabled) stop(); };
            onMotion = (event) => { enabled = event.detail && !preference.matches; if (!enabled) stop(); };
            preference.addEventListener('change', onPreference);
            window.addEventListener('iimba:motion', onMotion);
            observer = new IntersectionObserver(entries => {
                entries.forEach(entry => {
                    if (!entry.isIntersecting || seen.has(entry.target)) return;
                    seen.add(entry.target);
                    if (!enabled) return;
                    const animation = entry.target.animate([
                        { opacity: 0, transform: 'perspective(1000px) translateY(60px) rotateX(6deg)' },
                        { opacity: 1, transform: 'perspective(1000px) translateY(0) rotateX(0)' },
                    ], { duration: 850, delay: Number(entry.target.dataset.reveal || 0), easing: 'cubic-bezier(0.16, 1, 0.3, 1)', fill: 'backwards' });
                    animations.set(entry.target, animation);
                });
            }, { threshold: 0.12 });
            this.$el.querySelectorAll('[data-reveal]').forEach(element => observer.observe(element));
            this.$el.querySelectorAll('[data-landing-tilt]').forEach(element => {
                const move = (event) => {
                    if (!enabled || event.pointerType !== 'mouse') return;
                    const bounds = element.getBoundingClientRect();
                    const transform = getComputedStyle(element).transform;
                    animations.get(element)?.cancel();
                    animations.set(element, element.animate([
                        { transform },
                        { transform: cardTilt((event.clientX - bounds.left) / bounds.width, (event.clientY - bounds.top) / bounds.height) },
                    ], { duration: 220, fill: 'forwards', easing: 'ease-out' }));
                };
                const leave = () => {
                    const transform = getComputedStyle(element).transform;
                    animations.get(element)?.cancel();
                    if (!enabled) return;
                    animations.set(element, element.animate([{ transform }, { transform: 'none' }], { duration: 450, easing: 'ease-out' }));
                };
                element.addEventListener('pointermove', move, { passive: true });
                element.addEventListener('pointerleave', leave);
                element.addEventListener('focusout', leave);
                listeners.push(() => {
                    element.removeEventListener('pointermove', move);
                    element.removeEventListener('pointerleave', leave);
                    element.removeEventListener('focusout', leave);
                });
            });
        },
        destroy() {
            stop();
            observer?.disconnect();
            preference?.removeEventListener('change', onPreference);
            window.removeEventListener('iimba:motion', onMotion);
            listeners.forEach(remove => remove());
        },
    };
}
