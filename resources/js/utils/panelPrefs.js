import axios from 'axios';
import { currentPanel } from '../PanelStorage';

/**
 * Per-login panel preferences (list columns and filters, saved views, dashboard layout).
 *
 * Reads are instant and synchronous (memory, then localStorage), so a page never waits for them. Writes go to
 * localStorage at once and to the server (admin_preferences) shortly after, so the choice follows the login to other
 * browsers. syncPrefs(keys) pulls the server copy in the background and calls back only when it differs.
 *
 *   const cols = getPref('list:orders:columns', null);
 *   setPref('list:orders:columns', ['id', 'customer']);
 *   syncPrefs(['list:orders:columns']).then(v => ...);
 *
 * Keys: lower case letters, digits and _ : . - (up to 120 characters).
 */
const memory = new Map();
const timers = new Map();
const DEBOUNCE_MS = 700;

function userId() {
    try { return (JSON.parse(window.localStorage.getItem('user') || 'null') || {}).id || 0; } catch (e) { return 0; }
}

function storeKey(key) {
    return 'pp:' + currentPanel() + ':' + userId() + ':' + key;
}

function apiBase() {
    const panel = currentPanel();
    return (window.baseUrl || '') + '/api' + (panel === 'admin' ? '' : '/' + panel);
}

function clone(value) {
    return value === undefined || value === null || typeof value !== 'object' ? value : JSON.parse(JSON.stringify(value));
}

export function getPref(key, fallback = null) {
    const k = storeKey(key);
    if (memory.has(k)) {
        const v = memory.get(k);
        return v === null ? clone(fallback) : clone(v);
    }
    let value = null;
    try {
        const raw = window.localStorage.getItem(k);
        value = raw === null ? null : JSON.parse(raw);
    } catch (e) { value = null; }
    memory.set(k, value);
    return value === null ? clone(fallback) : clone(value);
}

/** Saves a value (null removes it). The server write is debounced per key. */
export function setPref(key, value) {
    const k = storeKey(key);
    const v = value === undefined ? null : clone(value);
    memory.set(k, v);
    try {
        if (v === null) window.localStorage.removeItem(k);
        else window.localStorage.setItem(k, JSON.stringify(v));
    } catch (e) { /* storage full or blocked: the server copy still saves */ }
    clearTimeout(timers.get(k));
    timers.set(k, setTimeout(() => {
        timers.delete(k);
        axios.post(apiBase() + '/panel_prefs', { key, value: v }).catch(() => { /* kept locally */ });
    }, DEBOUNCE_MS));
}

/**
 * Pulls the server copy of some keys. Resolves to { key: value } for the keys whose server value differs from the
 * local one (and updates the local copy), so a page re-applies only when another device changed something.
 */
export function syncPrefs(keys) {
    if (!keys || !keys.length || !userId()) return Promise.resolve({});
    return axios.get(apiBase() + '/panel_prefs', { params: { keys } }).then(res => {
        const data = (res.data && res.data.data) || {};
        const changed = {};
        keys.forEach(key => {
            const k = storeKey(key);
            if (timers.has(k) || !(key in data)) return; // a local change is on its way up
            const server = data[key];
            if (JSON.stringify(server) !== JSON.stringify(getPref(key, null))) {
                memory.set(k, clone(server));
                try { window.localStorage.setItem(k, JSON.stringify(server)); } catch (e) { /* ignore */ }
                changed[key] = clone(server);
            }
        });
        return changed;
    }).catch(() => ({}));
}
