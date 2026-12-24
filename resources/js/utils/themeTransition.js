/**
 * Runs a light / dark class swap with a circular reveal expanding from the clicked toggle (View Transitions API).
 * Without a click event, on browsers lacking the API, or with reduced motion, the swap runs directly and the CSS
 * colour fade (custom-egrocer.scss) applies.
 */
export function switchThemeWithReveal(applyThemeClass, event) {
    if (!event || !document.startViewTransition || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
        applyThemeClass();
        return;
    }

    let x = event.clientX;
    let y = event.clientY;
    // A keyboard "click" has no pointer position: reveal from the button itself.
    if (!x && !y && event.currentTarget && event.currentTarget.getBoundingClientRect) {
        const box = event.currentTarget.getBoundingClientRect();
        x = box.left + box.width / 2;
        y = box.top + box.height / 2;
    }
    const endRadius = Math.hypot(
        Math.max(x, window.innerWidth - x),
        Math.max(y, window.innerHeight - y)
    );
    const timing = { duration: 650, easing: 'cubic-bezier(0.65, 0, 0.35, 1)' };

    const transition = document.startViewTransition(applyThemeClass);
    transition.ready.then(() => {
        document.documentElement.animate(
            { clipPath: [`circle(0px at ${x}px ${y}px)`, `circle(${endRadius}px at ${x}px ${y}px)`] },
            { ...timing, pseudoElement: '::view-transition-new(root)' }
        );
        // The old theme recedes (fade + scale) underneath the reveal, giving the swap some depth.
        document.documentElement.animate(
            { opacity: [1, 0], transform: ['scale(1)', 'scale(1.03)'] },
            { ...timing, pseudoElement: '::view-transition-old(root)' }
        );
    }).catch(() => { /* the browser skipped the animation; the theme is already applied */ });
}
