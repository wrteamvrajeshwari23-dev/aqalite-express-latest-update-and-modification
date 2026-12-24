/**
 * One sign-in per panel in the same browser: the admin, seller and delivery boy panels each keep their own
 * signed-in user, token and active module (App\Support\PanelSession on the server keeps their own cookie and session).
 *
 * localStorage keys `user`, `token`, `loginCheck` and `active_module_id` are stored per panel ("seller:user", ...),
 * so the existing code that reads and writes those keys works unchanged. Imported first in app.js.
 */
const SCOPED = ['user', 'token', 'loginCheck', 'active_module_id'];

export function currentPanel(path) {
    const p = String(path || window.location.pathname || '/').toLowerCase();
    if (p === '/seller' || p.startsWith('/seller/')) return 'seller';
    if (p === '/delivery_boy' || p.startsWith('/delivery_boy/')) return 'delivery_boy';
    return 'admin';
}

/** Deletes a sign-in saved before panels had their own keys (unscoped `user`, `token`, `loginCheck`). */
export function removeLegacySignIn() {
    try {
        const raw = Storage.prototype.__rawRemove || Storage.prototype.removeItem;
        ['user', 'token', 'loginCheck'].forEach(k => raw.call(window.localStorage, k));
    } catch (e) { /* storage blocked */ }
}

function panelForRole(roleId) {
    const id = Number(roleId);
    return id === 3 ? 'seller' : (id === 4 ? 'delivery_boy' : 'admin');
}

(function install() {
    if (typeof window === 'undefined' || !window.localStorage || Storage.prototype.__panelScoped) return;
    const proto = Storage.prototype;
    const get = proto.getItem, set = proto.setItem, remove = proto.removeItem;
    const key = (store, k) => (store === window.localStorage && SCOPED.includes(k) ? currentPanel() + ':' + k : k);

    // Once: take over a sign-in saved before panels had their own keys, when it belongs to this panel, then delete
    // the old keys. They used to be copied and kept, so after a sign-out (which clears only "admin:user" ...) the old
    // sign-in was copied back on the next page load: an endless dashboard -> logout -> dashboard reload loop whenever
    // the server session no longer knew that user (another host name such as localhost vs 127.0.0.1, expired session).
    try {
        const ls = window.localStorage, panel = currentPanel();
        if (get.call(ls, 'user') !== null) {
            let legacy = null;
            try { legacy = JSON.parse(get.call(ls, 'user')); } catch (e) { legacy = null; }
            const owner = legacy ? panelForRole(legacy.role_id) : null;
            if (owner && get.call(ls, owner + ':user') === null) {
                ['user', 'token', 'loginCheck'].forEach(k => { const v = get.call(ls, k); if (v !== null) set.call(ls, owner + ':' + k, v); });
            }
            ['user', 'token', 'loginCheck'].forEach(k => remove.call(ls, k));
        }
        if (get.call(ls, panel + ':active_module_id') === null && get.call(ls, 'active_module_id') !== null) {
            set.call(ls, panel + ':active_module_id', get.call(ls, 'active_module_id'));
        }
    } catch (e) { /* storage blocked: nothing to migrate */ }

    proto.getItem = function (k) { return get.call(this, key(this, k)); };
    proto.setItem = function (k, v) { return set.call(this, key(this, k), v); };
    proto.removeItem = function (k) { return remove.call(this, key(this, k)); };
    Object.defineProperty(proto, '__panelScoped', { value: true });
    Object.defineProperty(proto, '__rawRemove', { value: remove });
})();
