/*
 * Remembers how big real content was the last time it rendered (row heights, column widths,
 * card heights, item counts), so the next skeleton for the same place has the same size and
 * nothing jumps when the data arrives. Kept in localStorage, so it also holds after a reload.
 */
const STORAGE_KEY = 'skeleton_sizes_v1';
const MAX_ENTRIES = 300;

let cache = null;

function load() {
    if (cache) return cache;
    try {
        cache = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '{}') || {};
    } catch (e) {
        cache = {};
    }
    return cache;
}

let saveTimer = null;
function save() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => {
        try {
            const entries = Object.entries(cache);
            if (entries.length > MAX_ENTRIES) {
                entries.sort((a, b) => (b[1].t || 0) - (a[1].t || 0));
                cache = Object.fromEntries(entries.slice(0, MAX_ENTRIES));
            }
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(cache));
        } catch (e) { /* storage full / disabled: memory only */ }
    }, 300);
}

/** Current page, with record ids folded so /orders/view/1 and /orders/view/2 share sizes. */
export function pageKey() {
    return (window.location.pathname || '/').replace(/\/\d+(?=\/|$)/g, '/:id');
}

/** Narrow screens lay content out differently (stacked tables, one-column grids). */
export function widthBucket() {
    const w = window.innerWidth || 1200;
    return w < 576 ? 'xs' : w < 768 ? 'sm' : w < 992 ? 'md' : w < 1400 ? 'lg' : 'xl';
}

export function recall(key) {
    return load()[key] || null;
}

export function remember(key, value) {
    load()[key] = Object.assign({}, value, { t: Date.now() });
    save();
}
