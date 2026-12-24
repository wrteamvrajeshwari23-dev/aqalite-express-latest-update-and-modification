import { currentPanel } from '../PanelStorage';

/**
 * Keeps open tabs of the same panel in step (BroadcastChannel; nothing is sent to the server):
 *  - sign-out in one tab: the other tabs of that panel reload, which takes them to the login page;
 *  - module switched in one tab: the other tabs show a "Reload" notice (no forced reload: a half-filled form stays);
 *  - theme switched in one tab: every tab switches at once.
 * Call broadcast('logout' | 'module' | 'theme', data) where it happens; installTabSync(toast, eventBus) once in app.js.
 */
const CHANNEL = 'emarket-panel-sync';
let channel = null;
let tabId = Math.random().toString(36).slice(2);

function open() {
    if (channel || typeof window === 'undefined' || typeof window.BroadcastChannel !== 'function') return channel;
    try { channel = new window.BroadcastChannel(CHANNEL); } catch (e) { channel = null; }
    return channel;
}

export function broadcast(type, data = {}) {
    const ch = open();
    if (!ch) return;
    try { ch.postMessage({ type, panel: currentPanel(), from: tabId, ...data }); } catch (e) { /* ignore */ }
}

function t(key, fallback) {
    return typeof window.__ === 'function' ? window.__(key, fallback) : fallback;
}

export function installTabSync(toast, eventBus) {
    const ch = open();
    if (!ch) return;
    let moduleNoticeShown = false;
    ch.addEventListener('message', ({ data: msg }) => {
        if (!msg || msg.from === tabId) return;
        if (msg.type === 'theme' && (msg.theme === 'theme-dark' || msg.theme === 'theme-light')) {
            document.body.classList.remove('theme-light', 'theme-dark');
            document.body.classList.add(msg.theme);
            if (eventBus) eventBus.$emit('theme-synced', msg.theme);
            return;
        }
        if (msg.panel !== currentPanel()) return; // another panel signs in and out on its own
        if (msg.type === 'logout') {
            window.location.reload();
            return;
        }
        if (msg.type === 'module' && !moduleNoticeShown && toast) {
            moduleNoticeShown = true;
            toast.open({
                type: 'info',
                position: 'bottom-right',
                duration: 0,
                dismissible: true,
                message: t('module_changed_other_tab', 'The module was changed in another tab. Click to reload this tab.'),
                onClick: () => window.location.reload(),
                onDismiss: () => { moduleNoticeShown = false; },
            });
        }
    });
}
