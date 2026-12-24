import { getPref, setPref } from './panelPrefs';

/**
 * Recently viewed records (orders, products, sellers, customers), per login and panel, newest first. Recorded from
 * router navigation (trackRecent in router.afterEach) and from command-palette clicks (which know the record's name).
 * Shown at the top of the command palette (Ctrl / Cmd + K) when it opens.
 */
const KEY = 'recent:items';
const MAX = 10;

const PATTERNS = [
    { re: /^(\/seller)?\/(?:self_pickup_)?orders\/view\/(\d+)$/, type: 'orders', label: id => '#' + id, icon: 'bi bi-receipt' },
    { re: /^(\/seller)?\/manage_products\/(?:view|edit)\/(\d+)$/, type: 'products', label: id => '#' + id, icon: 'bi bi-box-seam' },
    { re: /^()\/sellers\/(?:view|edit)\/(\d+)$/, type: 'sellers', label: id => '#' + id, icon: 'bi bi-shop' },
    { re: /^()\/users\/view\/(\d+)$/, type: 'customers', label: id => '#' + id, icon: 'bi bi-person' },
];

export const RECENT_ICONS = { orders: 'bi bi-receipt', products: 'bi bi-box-seam', sellers: 'bi bi-shop', customers: 'bi bi-person' };

export function getRecent() {
    const list = getPref(KEY, []);
    return Array.isArray(list) ? list : [];
}

/** Adds or moves a record to the top. A known title is kept when the same record is visited again without one. */
export function addRecent({ type, id, url, title }) {
    if (!type || !id || !url) return;
    const list = getRecent();
    const old = list.find(r => r.url === url);
    const item = { type, id: String(id), url, title: title || (old && old.title) || '', at: Date.now() };
    setPref(KEY, [item, ...list.filter(r => r.url !== url)].slice(0, MAX));
}

/** Router hook: remembers record pages by their path. */
export function trackRecent(to) {
    const path = String((to && to.path) || '').replace(/\/$/, '');
    for (const p of PATTERNS) {
        const m = path.match(p.re);
        if (m) {
            addRecent({ type: p.type, id: m[2], url: path });
            return;
        }
    }
}
