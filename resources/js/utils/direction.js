// Text direction of the panel (RTL languages such as Arabic).
// The language's type ('rtl' / 'ltr') comes from supported_languages; VerticalHeader stores the result in
// localStorage.is_rtl and the page template turns on the "rtl" class on <html>/<body> on first paint.
// These helpers also keep <html dir="…" lang="…"> in step, so [dir=rtl] rules, :dir() and the browser's
// own bidi handling (inputs, selects, scrollbars) follow the language without template changes.

/** True when the current panel language is right-to-left. */
export function isRtl() {
    if (typeof document === 'undefined') return false;
    if (document.documentElement.classList.contains('rtl') || (document.body && document.body.classList.contains('rtl'))) {
        return true;
    }
    try { return localStorage.getItem('is_rtl') === '1'; } catch (e) { return false; }
}

/** Current panel language code (en, ar, ...). */
export function currentLang() {
    try { return localStorage.getItem('lang') || window.appLocale || 'en'; } catch (e) { return window.appLocale || 'en'; }
}

/**
 * Apply a direction to the document: the "rtl" class on <html> and <body>, plus dir and lang on <html>.
 * rtl omitted -> use the remembered choice (isRtl()).
 */
export function applyDirection(rtl, langCode) {
    if (typeof document === 'undefined') return;
    const on = rtl === undefined ? isRtl() : !!rtl;
    const root = document.documentElement;
    root.classList.toggle('rtl', on);
    if (document.body) document.body.classList.toggle('rtl', on);
    root.setAttribute('dir', on ? 'rtl' : 'ltr');
    const code = langCode || currentLang();
    if (code) root.setAttribute('lang', String(code));
}

/** "Next / then" arrow character for text: → in LTR, ← in RTL (arrow characters are not mirrored by the browser). */
export function forwardArrow() {
    return isRtl() ? '←' : '→';
}
