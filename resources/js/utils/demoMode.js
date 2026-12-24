/**
 * Demo mode in the panels (DEMO_MODE=1 in .env, exposed as window.isDemo).
 *
 * The server refuses every add / edit / delete (BlockWritesInDemoMode) with { status: 0, message } and the header
 * X-Demo-Mode-Blocked: 1. Here every such response shows one warning toast (corner notification, like the panel's
 * other notices) explaining why, and the page's own error pop-up / toast for that same response is skipped.
 * Pages keep handling the response as a failed save, so spinners and buttons reset as usual.
 *
 * Downloads in demo mode (the server refuses them too, BlockWritesInDemoMode):
 *   demoBlocksExport()           list / report exports: only the Super Admin may export; others get the warning.
 *   demoBlocksDatabaseDownload() database downloads: refused for everyone.
 * Both show the demo warning and return true when the action must stop. A refused file download (blob) is rejected,
 * so no error file is ever saved.
 */

export const isDemoMode = () => window.isDemo === 1 || window.isDemo === '1' || window.isDemo === true;

const t = (key, fallback) => {
    const v = window.__ ? window.__(key) : key;
    return v && v !== key ? v : fallback;
};

const DEFAULT_MESSAGE = 'This is a demo, so changes are turned off. You can open every page and form, but adding, editing and deleting is disabled to keep the demo the same for everyone.';

export const demoMessage = () => t('demo_mode_action_blocked', DEFAULT_MESSAGE);

let serverMessage = '';    // the message text the server sent (may be in another language)
let shownAt = 0;
let originalFire = null;
let openToast = null;     // the panel toast (vue-toast-notification), unwrapped

const text = v => (v === null || v === undefined ? '' : String(v)).trim();

/** Is this message the demo refusal (from the server or our own text)? */
export function isDemoMessage(message) {
    const m = text(message);
    if (!m) return false;
    // Ours, or any other demo-mode refusal ("This function is not available in demo mode!" from older code).
    return m === text(serverMessage) || m === text(demoMessage()) || m === DEFAULT_MESSAGE || m === EXPORT_MESSAGE || m === DATABASE_MESSAGE
        || /\bdemo[\s_-]?mode\b/i.test(m) || /^This is a demo, so\b/.test(m);
}

const EXPORT_MESSAGE = 'This is a demo, so exports are turned off. Only the Super Admin can export.';
const DATABASE_MESSAGE = 'This is a demo, so the database cannot be downloaded.';

/** Super Admin of this panel (the server also checks DEMO_OWNER_EMAIL when it is set). */
const isSuperAdmin = () => window.Role === 'Super Admin';

/** List / report export: stop it (with the demo warning) in demo mode unless the user is the Super Admin. */
export function demoBlocksExport() {
    if (!isDemoMode() || isSuperAdmin()) return false;
    showDemoNotice(t('demo_mode_export_blocked', EXPORT_MESSAGE));
    return true;
}

/** Database download: stop it (with the demo warning) for everyone in demo mode. */
export function demoBlocksDatabaseDownload() {
    if (!isDemoMode()) return false;
    showDemoNotice(t('demo_mode_download_blocked', DATABASE_MESSAGE));
    return true;
}

/** Error thrown for a refused download; its message is the demo text, so pages that show it get the demo notice. */
export function demoDownloadError(message) {
    const e = new Error(message || t('demo_mode_export_blocked', EXPORT_MESSAGE));
    e.demoBlocked = true;
    return e;
}

export function showDemoNotice(text) {
    // One notice per action: a save that fires several requests (or also shows its own error) shows it once.
    if (Date.now() - shownAt < 2500) return Promise.resolve({ isDismissed: true });
    shownAt = Date.now();
    if (typeof text === 'string' && text) serverMessage = text;
    const message = serverMessage || demoMessage();
    if (openToast) {
        // Card toast (styled as .v-toast__item--demo): icon, bold title, short text.
        const esc = v => String(v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const html = '<span class="demo-toast__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg></span>'
            + '<span class="demo-toast__body"><strong class="demo-toast__title">' + esc(t('demo_mode_toast_title', 'Demo mode')) + '</strong>'
            + '<span class="demo-toast__text">' + esc(serverMessage && serverMessage !== demoMessage() && serverMessage !== DEFAULT_MESSAGE ? serverMessage : t('demo_mode_toast_text', 'Changes are turned off in the demo. You can open every page and form, but adding, editing and deleting is disabled.')) + '</span></span>';
        openToast({ type: 'demo', message: html, duration: 6000, dismissible: true, position: 'bottom-right' });
    } else if (originalFire) {
        originalFire({ icon: 'warning', text: message, toast: true, position: 'bottom-end', timer: 6000, showConfirmButton: false });
    }
    // Pages that await the pop-up they tried to open carry on as if it was closed.
    return Promise.resolve({ isDismissed: true });
}

function swalMentionsDemo(args) {
    const first = args[0];
    if (first && typeof first === 'object') {
        // Confirm dialogs (Cancel / Deny button) stay as they are, even when they mention demo mode.
        if (first.showCancelButton || first.showDenyButton) return false;
        return isDemoMessage(first.text) || isDemoMessage(first.title) || isDemoMessage(first.html);
    }
    return args.some(a => isDemoMessage(a));
}

export function installDemoMode({ axios, Swal, toast }) {
    if (!Swal || originalFire) return;
    originalFire = Swal.fire.bind(Swal);

    // A page showing the refusal message in its own pop-up gets the demo notice instead.
    Swal.fire = function (...args) {
        if (swalMentionsDemo(args)) return showDemoNotice();
        return originalFire(...args);
    };

    if (toast && typeof toast.open === 'function') {
        openToast = toast.open.bind(toast);
        toast.open = (opts) => (opts && isDemoMessage(opts.message) ? showDemoNotice() : openToast(opts));
    }
    if (window.toastr && typeof window.toastr.error === 'function') {
        const err = window.toastr.error.bind(window.toastr);
        window.toastr.error = (msg, ...rest) => (isDemoMessage(msg) ? showDemoNotice() : err(msg, ...rest));
    }

    if (axios) {
        axios.interceptors.response.use((response) => {
            const blocked = response && response.headers && response.headers['x-demo-mode-blocked'];
            // A refused file download arrives as a Blob holding the JSON refusal: show its text and reject, so the page
            // never saves it as a file.
            if (blocked && typeof Blob !== 'undefined' && response.data instanceof Blob) {
                return response.data.text().then((body) => {
                    let msg = '';
                    try { msg = (JSON.parse(body) || {}).message || ''; } catch (e) { /* not JSON */ }
                    showDemoNotice(msg || undefined);
                    throw demoDownloadError(msg || undefined);
                });
            }
            const data = response && response.data;
            const refused = data && typeof data === 'object' && (data.status === 0 || data.status === false) && isDemoMessage(data.message);
            if (blocked || refused) {
                // Our refusal (header) brings its own, possibly translated, text; older demo refusals get ours.
                if (blocked && data && data.message) serverMessage = data.message;
                showDemoNotice();
            }
            return response;
        });
    }
}
