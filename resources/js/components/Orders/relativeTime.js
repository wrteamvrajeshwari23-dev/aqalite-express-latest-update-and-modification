// "5 minutes ago" style text for an ISO date (order notes / history). Falls back to '' for a bad date.
export function relativeTime(iso, locale) {
    const d = new Date(iso);
    if (!iso || isNaN(d.getTime())) return '';
    const sec = Math.round((d.getTime() - Date.now()) / 1000);
    const abs = Math.abs(sec);
    let rtf;
    try {
        rtf = new Intl.RelativeTimeFormat(locale || document.documentElement.lang || undefined, { numeric: 'auto' });
    } catch (e) {
        rtf = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
    }
    if (abs < 45) return rtf.format(0, 'second');
    if (abs < 3600) return rtf.format(Math.round(sec / 60), 'minute');
    if (abs < 86400) return rtf.format(Math.round(sec / 3600), 'hour');
    if (abs < 86400 * 30) return rtf.format(Math.round(sec / 86400), 'day');
    if (abs < 86400 * 365) return rtf.format(Math.round(sec / (86400 * 30)), 'month');
    return rtf.format(Math.round(sec / (86400 * 365)), 'year');
}
