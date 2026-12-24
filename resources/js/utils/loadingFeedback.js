import { reactive } from 'vue';

/*
 * Immediate "something is happening" feedback for the whole panel:
 *
 *  - a thin progress bar at the top of the window (and a progress cursor) while a route chunk
 *    loads or a request the user started takes longer than REQUEST_DELAY;
 *  - navigationState.pending, which the layout containers use to swap the old (frozen-looking)
 *    page for a page skeleton while the next page's code is still downloading.
 *
 * Requests are counted, so the bar stays until the last one settles. Every start returns a
 * one-shot "done" with a safety timeout, so an error, a cancelled navigation or a request that
 * never answers cannot leave the bar stuck on screen.
 *
 * Background polling (pending counts, notifications, live maps...) does not move the bar: only
 * requests started shortly after a click / key press / navigation, or while another tracked
 * request is still running, are tracked. A single request can opt out with { progress: false }.
 */

const REQUEST_DELAY = 250;       // ms before a slow request shows the bar
const ROUTE_SKELETON_DELAY = 120; // ms before a slow route swap shows the page skeleton
const INTENT_WINDOW = 2000;      // ms after a user action in which new requests count as "theirs"
const SAFETY_TIMEOUT = 60000;    // ms after which a start is closed no matter what

export const navigationState = reactive({ pending: false, variant: 'list' });

/* ---------------- progress bar ---------------- */

let root = null;
let bar = null;
let active = 0;
let value = 0;
let trickleTimer = null;
let hideTimer = null;

function ensureBar() {
    if (root || typeof document === 'undefined' || !document.body) return !!root;
    root = document.createElement('div');
    root.className = 'app-progress';
    root.setAttribute('aria-hidden', 'true');
    bar = document.createElement('div');
    bar.className = 'app-progress__bar';
    root.appendChild(bar);
    document.body.appendChild(root);
    return true;
}

function render() {
    if (bar) bar.style.transform = 'scaleX(' + value + ')';
}

function show() {
    if (!ensureBar()) return;
    clearTimeout(hideTimer);
    if (!root.classList.contains('is-active')) {
        value = 0;
        render();
        // flush so the jump to the first step animates from 0
        void bar.offsetWidth;
        root.classList.add('is-active');
    }
    value = Math.max(value, 0.12);
    render();
    document.documentElement.classList.add('app-busy');
    clearInterval(trickleTimer);
    trickleTimer = setInterval(() => {
        // creep towards 90% ever more slowly; never reaches the end on its own
        value = Math.min(0.92, value + (0.92 - value) * 0.08);
        render();
    }, 300);
}

function finish() {
    clearInterval(trickleTimer);
    trickleTimer = null;
    document.documentElement.classList.remove('app-busy');
    if (!root) return;
    value = 1;
    render();
    clearTimeout(hideTimer);
    hideTimer = setTimeout(() => {
        root.classList.remove('is-active');
        hideTimer = setTimeout(() => {
            if (active === 0) {
                value = 0;
                render();
            }
        }, 450);
    }, 200);
}

/** Start the bar; returns an idempotent function that ends this start. */
export function startProgress() {
    active++;
    if (active === 1) show();
    let closed = false;
    const safety = setTimeout(() => done(), SAFETY_TIMEOUT);
    function done() {
        if (closed) return;
        closed = true;
        clearTimeout(safety);
        active = Math.max(0, active - 1);
        if (active === 0) finish();
    }
    return done;
}

/* ---------------- user intent ---------------- */

let lastIntent = typeof performance !== 'undefined' ? performance.now() : 0; // first load counts
let trackedInFlight = 0;

function now() {
    return typeof performance !== 'undefined' ? performance.now() : Date.now();
}

function markIntent() {
    lastIntent = now();
}

function isUserInitiated() {
    return trackedInFlight > 0 || now() - lastIntent < INTENT_WINDOW;
}

/* ---------------- axios ---------------- */

function installAxios(axios) {
    axios.interceptors.request.use((config) => {
        if (config && config.progress !== false && isUserInitiated()) {
            trackedInFlight++;
            const state = { done: null, timer: null };
            state.timer = setTimeout(() => {
                state.timer = null;
                state.done = startProgress();
            }, REQUEST_DELAY);
            Object.defineProperty(config, '__loadingFeedback', { value: state, enumerable: false, configurable: true });
        }
        return config;
    });

    const settle = (config) => {
        const state = config && config.__loadingFeedback;
        if (!state || state.settled) return;
        state.settled = true;
        trackedInFlight = Math.max(0, trackedInFlight - 1);
        clearTimeout(state.timer);
        if (state.done) state.done();
        // follow-up requests (save -> reload list) still belong to the same user action
        markIntent();
    };

    axios.interceptors.response.use(
        (response) => {
            settle(response && response.config);
            return response;
        },
        (error) => {
            settle(error && error.config);
            return Promise.reject(error);
        },
    );
}

/* ---------------- router ---------------- */

function skeletonVariantFor(path) {
    const p = (path || '').toLowerCase();
    if (/(^|\/)dashboard\/?$/.test(p) || p === '/' || p === '/seller' || p === '/delivery_boy') return 'dashboard';
    if (/\/(view|invoice)\//.test(p)) return 'detail';
    if (/\/(edit|create|clone)(\/|$)/.test(p) || /settings|profile|details/.test(p)) return 'form';
    return 'list';
}

function installRouter(router) {
    let navDone = null;
    let skeletonTimer = null;

    const end = () => {
        clearTimeout(skeletonTimer);
        skeletonTimer = null;
        navigationState.pending = false;
        if (navDone) {
            navDone();
            navDone = null;
        }
    };

    router.beforeEach((to, from) => {
        markIntent();
        // query-only changes (paging, filters written to the URL) never need a page skeleton
        const samePage = from && from.matched.length && to.path === from.path;
        if (!navDone) navDone = startProgress();
        if (!samePage && !skeletonTimer && !navigationState.pending) {
            navigationState.variant = skeletonVariantFor(to.path);
            skeletonTimer = setTimeout(() => {
                skeletonTimer = null;
                if (navDone) navigationState.pending = true;
            }, ROUTE_SKELETON_DELAY);
        }
        return true;
    });

    // afterEach also runs for aborted / cancelled / duplicated navigations; onError covers a
    // failed chunk download or a throwing guard.
    router.afterEach(end);
    router.onError(end);
}

let installed = false;

export function installLoadingFeedback({ router, axios }) {
    if (installed) return;
    installed = true;

    if (typeof window !== 'undefined') {
        ['pointerdown', 'keydown', 'submit'].forEach((type) => {
            window.addEventListener(type, markIntent, { capture: true, passive: true });
        });
    }
    if (axios) installAxios(axios);
    if (router) installRouter(router);
}
