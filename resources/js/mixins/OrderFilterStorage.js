import { currentPanel } from '../PanelStorage';

/**
 * Saved filters of the order lists (admin orders, admin / seller self-pickup orders, seller orders, delivery boy
 * orders), kept per panel. The lists used to share plain keys ("statusFilter", "searchFilter", "dateRange…"), so a
 * filter set in one panel pre-filtered the list in another panel of the same browser. Keys are now
 * "<panel>:orders:<name>" (panel from currentPanel(): admin / seller / delivery_boy).
 *
 *   import { readOrderFilter, writeOrderFilter } from '../../mixins/OrderFilterStorage';
 *   writeOrderFilter('statusFilter', this.status);
 *   const saved = readOrderFilter('statusFilter');
 *
 * The admin panel reads the old un-prefixed key once when its own key is missing (so an admin keeps the filter that
 * was set before this change); the old key is then removed so the seller / delivery boy panels never see it.
 */
const key = name => currentPanel() + ':orders:' + name;

export function readOrderFilter(name) {
    try {
        const ls = window.localStorage;
        const own = ls.getItem(key(name));
        if (own !== null) return own;
        if (currentPanel() !== 'admin') return null;
        const legacy = ls.getItem(name);
        if (legacy !== null) {
            ls.setItem(key(name), legacy);
            ls.removeItem(name);
        }
        return legacy;
    } catch (e) {
        return null; // storage blocked: start without saved filters
    }
}

export function writeOrderFilter(name, value) {
    try {
        window.localStorage.setItem(key(name), value);
    } catch (e) { /* storage blocked or full: filters are just not remembered */ }
}

/** On logout: forget this panel's order filters, so the next sign-in opens unfiltered lists. */
export function clearOrderFilters() {
    try {
        const prefix = key('');
        Object.keys(window.localStorage)
            .filter(k => k.startsWith(prefix))
            .forEach(k => window.localStorage.removeItem(k));
    } catch (e) { /* storage blocked: nothing was saved */ }
}
