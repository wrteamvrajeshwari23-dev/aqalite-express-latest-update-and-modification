/**
 * Interval poll that sleeps while the browser tab is hidden.
 *
 *   const poller = createVisiblePoller(() => this.load(), 40000);
 *   poller.start();   // runs `task` now (unless { immediate: false }) and then every 40 s
 *   poller.stop();    // in beforeUnmount
 *
 * While `document.hidden` no request is sent (no load on the server for background tabs, no battery use on
 * phones). When the tab comes back the task runs at once and the interval starts again from there.
 */
export function createVisiblePoller(task, intervalMs, { immediate = true } = {}) {
    let timer = null;
    let running = false;

    const hidden = () => typeof document !== 'undefined' && document.hidden;
    const run = () => {
        try { task(); } catch (e) { /* the task reports its own errors */ }
    };
    const clear = () => {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    };
    const schedule = () => {
        clear();
        timer = setInterval(() => { if (!hidden()) run(); }, intervalMs);
    };
    const onVisibility = () => {
        if (!running) return;
        if (hidden()) {
            clear();
        } else {
            run(); // refresh at once on return
            schedule();
        }
    };

    return {
        start() {
            if (running) return;
            running = true;
            document.addEventListener('visibilitychange', onVisibility);
            if (hidden()) return; // starts when the tab becomes visible
            if (immediate) run();
            schedule();
        },
        stop() {
            running = false;
            clear();
            document.removeEventListener('visibilitychange', onVisibility);
        },
        get running() {
            return running;
        },
    };
}
