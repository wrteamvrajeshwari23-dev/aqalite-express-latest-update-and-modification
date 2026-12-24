// Desktop side menu mode: 'show' (full menu), 'mini' (icon rail; hovering it slides the full menu out over the page)
// or 'hide'. Remembered for the current browser session only (sessionStorage), per tab.
// Below DESKTOP_MIN the sidebar stays the off-canvas drawer opened by the burger button, whatever the mode.

const KEY = 'panel_sidebar_mode';
export const SIDEBAR_MODES = ['show', 'mini', 'hide'];
export const DESKTOP_MIN = 1200;

export function getSidebarMode() {
    try {
        const m = sessionStorage.getItem(KEY);
        return SIDEBAR_MODES.includes(m) ? m : 'show';
    } catch (e) {
        return 'show';
    }
}

/** Puts the saved (or given) mode on the page: #sidebar.active and body.sidebar-mini. */
let miniTimer = null;

export function applySidebarMode(mode = getSidebarMode()) {
    const desktop = window.innerWidth >= DESKTOP_MIN;
    const body = document.body;
    const sidebar = document.getElementById('sidebar');
    clearTimeout(miniTimer);
    if (desktop && mode === 'hide' && body.classList.contains('sidebar-mini')) {
        // Minimize -> Hide: slide the narrow rail out as it is, and drop the rail width only once it is off screen
        // (dropping it first would widen the menu to full size before it hides).
        if (sidebar) sidebar.classList.remove('active');
        miniTimer = setTimeout(() => {
            if (getSidebarMode() === 'hide') body.classList.remove('sidebar-mini');
        }, 550); // after the 0.5s slide-out
        return;
    }
    body.classList.toggle('sidebar-mini', desktop && mode === 'mini');
    if (sidebar && desktop) sidebar.classList.toggle('active', mode !== 'hide');
}

/** Desktop menu button: show -> mini -> hide -> show ... Returns the new mode. */
export function cycleSidebarMode() {
    const next = SIDEBAR_MODES[(SIDEBAR_MODES.indexOf(getSidebarMode()) + 1) % SIDEBAR_MODES.length];
    setSidebarMode(next);
    return next;
}

export function isDesktopSidebar() {
    return window.innerWidth >= DESKTOP_MIN;
}

export function setSidebarMode(mode) {
    if (!SIDEBAR_MODES.includes(mode)) return;
    try { sessionStorage.setItem(KEY, mode); } catch (e) { /* private mode: applies to this page only */ }
    applySidebarMode(mode);
    window.dispatchEvent(new CustomEvent('sidebar-mode', { detail: mode }));
}
