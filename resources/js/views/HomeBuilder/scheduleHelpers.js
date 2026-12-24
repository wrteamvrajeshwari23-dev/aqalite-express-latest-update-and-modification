// Date helpers for home page scheduling. The API stores and returns UTC; the admin
// enters and reads local time.

const pad = (n) => String(n).padStart(2, '0');

// Parse an API timestamp as UTC: "Y-m-d H:i:s" has no zone, ISO strings may.
export function parseUtc(value) {
    if (!value) return null;
    if (value instanceof Date) return value;
    let s = String(value).trim();
    if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/.test(s)) s = s.replace(' ', 'T') + 'Z';
    const d = new Date(s);
    return isNaN(d.getTime()) ? null : d;
}

// UTC value -> local "YYYY-MM-DDTHH:mm" for <input type="datetime-local">.
export function utcToLocalInput(value) {
    const d = parseUtc(value);
    if (!d) return '';
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

// Local "YYYY-MM-DDTHH:mm" -> UTC "YYYY-MM-DD HH:mm:ss".
export function localInputToUtc(local) {
    if (!local) return '';
    const d = new Date(local);
    if (isNaN(d.getTime())) return '';
    return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())} ${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:00`;
}

// Short local display, e.g. "03 Nov, 10:00".
export function formatUtc(value) {
    const d = parseUtc(value);
    if (!d) return '';
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const year = d.getFullYear() !== new Date().getFullYear() ? ' ' + d.getFullYear() : '';
    return `${pad(d.getDate())} ${__(months[d.getMonth()], months[d.getMonth()])}${year}, ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

// __() with {name} placeholders: trf('live_until_x', { until: '...' }).
export function trf(key, params = {}) {
    let s = __(key);
    Object.keys(params).forEach((k) => { s = s.split('{' + k + '}').join(params[k]); });
    return s;
}
