/**
 * Chat notifier shared by the panel header (HeaderChatButton) and the Chat page.
 *
 * - chatEvents: tiny event bus. 'new' = a new message arrived (the Chat page refreshes at once), 'read' = the user read
 *   something (the header badge re-counts). `viewing` = id of the conversation open on the Chat page (no alert for it
 *   while the tab is in front).
 * - Sound: a short chime (public/assets/chat_sound.wav), on by default, can be muted per browser.
 * - Desktop notifications: shown when the tab is hidden or the window is not focused; a click focuses the panel and opens
 *   the conversation. Same tag as the server's web push ("chat-<conversation id>"), so the browser shows one, not two.
 */
const listeners = {};

export const chatEvents = {
    viewing: null,
    on(name, fn) {
        (listeners[name] = listeners[name] || []).push(fn);
        return () => { listeners[name] = (listeners[name] || []).filter(f => f !== fn); };
    },
    emit(name, data) {
        (listeners[name] || []).slice().forEach(fn => { try { fn(data); } catch (e) { /* a listener must not break others */ } });
    },
};

/** Chat API and page per panel. */
export const CHAT_PANELS = {
    admin: { api: '/chat', path: '/chat' },
    seller: { api: '/seller/chat', path: '/seller/chat' },
    delivery_boy: { api: '/delivery_boy/chat', path: '/delivery_boy/chat' },
};

export function panelFromPath(path) {
    if (path === '/seller' || path.startsWith('/seller/')) return 'seller';
    if (path === '/delivery_boy' || path.startsWith('/delivery_boy/')) return 'delivery_boy';
    return 'admin';
}

/* ---------------------------------------------------------------- sound */

const SOUND_KEY = 'chat_sound';
let audio = null;

export function soundOn() {
    try { return localStorage.getItem(SOUND_KEY) !== 'off'; } catch (e) { return true; }
}

export function setSoundOn(on) {
    try { localStorage.setItem(SOUND_KEY, on ? 'on' : 'off'); } catch (e) { /* private mode */ }
}

/** Plays the chime (browsers allow it once the user has clicked anywhere on the page). */
export function playChime(force = false) {
    if (!force && !soundOn()) return;
    try {
        if (!audio) {
            audio = new Audio((window.baseUrl || '') + '/assets/chat_sound.wav');
            audio.preload = 'auto';
        }
        audio.currentTime = 0;
        const p = audio.play();
        if (p && p.catch) p.catch(() => {});
    } catch (e) { /* no audio support */ }
}

/* ---------------------------------------------------------------- desktop notifications */

export function notifySupported() {
    return typeof window !== 'undefined' && 'Notification' in window;
}

export function notifyPermission() {
    return notifySupported() ? Notification.permission : 'unsupported';
}

export function askNotifyPermission() {
    if (!notifySupported() || Notification.permission !== 'default') return Promise.resolve(notifyPermission());
    try {
        const r = Notification.requestPermission();
        return r && r.then ? r : Promise.resolve(Notification.permission);
    } catch (e) {
        return Promise.resolve(notifyPermission());
    }
}

/**
 * Shows a system notification for `msg` ({conversation_id, title, body}); `open(url)` runs on click.
 * Falls back to the service worker where `new Notification()` is not allowed (Android Chrome).
 */
export function showDesktop(msg, url, open) {
    if (notifyPermission() !== 'granted') return;
    const icon = (window.baseUrl || '') + '/images/favicon.png';
    const opts = { body: msg.body || '', tag: 'chat-' + msg.conversation_id, renotify: true, icon, data: { url } };
    try {
        const n = new Notification(msg.title || 'Chat', opts);
        n.onclick = (e) => {
            e.preventDefault();
            try { window.focus(); } catch (err) { /* ignore */ }
            open(url);
            n.close();
        };
        setTimeout(() => n.close(), 15000);
    } catch (e) {
        if (navigator.serviceWorker && navigator.serviceWorker.getRegistration) {
            navigator.serviceWorker.getRegistration().then(reg => { if (reg) reg.showNotification(msg.title || 'Chat', opts); }).catch(() => {});
        }
    }
}

/* ---------------------------------------------------------------- once per message across tabs */

/** True the first time any tab of this browser sees message `id` for `panel` (so two open tabs alert once). */
export function claimMessage(panel, id) {
    const key = 'chat_notified_' + panel;
    try {
        const last = Number(localStorage.getItem(key) || 0);
        if (id <= last) return false;
        localStorage.setItem(key, String(id));
        return true;
    } catch (e) {
        return true;
    }
}

/** Marks `id` as seen without alerting (page load: messages that were already waiting). */
export function baseline(panel, id) {
    const key = 'chat_notified_' + panel;
    try {
        if (Number(localStorage.getItem(key) || 0) < id) localStorage.setItem(key, String(id));
    } catch (e) { /* ignore */ }
}
