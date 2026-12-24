/**
 * Helpers for the order detail pages (ViewOrder.vue, ViewSelfPickupOrder.vue).
 *
 *   readOrderNav(key)          { ids: [...], list: '<path>' } saved in sessionStorage by the orders list
 *                              ('orderNav' for orders, 'selfPickupNav' for self-pickup orders); null when missing / bad.
 *   orderNavPosition(nav, id)  { index, total, prev, next } when id is in nav.ids, else null.
 *   formatOrderDateTime(v)     shared date-time format 'DD MMM YYYY, hh:mm A' ('' when empty, the raw value if unparsable).
 *   formatOrderDate(v)         shared date format 'DD MMM YYYY'.
 *   isTypingTarget(el)         true for inputs, textareas, selects and contenteditable (keyboard shortcuts stay off).
 */
import moment from 'moment';

const PARSE_FORMATS = [moment.ISO_8601, 'YYYY-MM-DD HH:mm:ss', 'YYYY-MM-DD', 'DD MMM YYYY hh:mm A', 'DD MMM YYYY, hh:mm A',
    'DD-MM-YYYY hh:mm A', 'DD-MM-YYYY HH:mm:ss', 'DD-MM-YYYY'];

function parse(v) {
    if (v === null || v === undefined || v === '') return null;
    const m = moment(v, PARSE_FORMATS, true);
    return m.isValid() ? m : null;
}

export function formatOrderDateTime(v) {
    if (v === null || v === undefined || v === '') return '';
    const m = parse(v);
    return m ? m.format('DD MMM YYYY, hh:mm A') : String(v);
}

export function formatOrderDate(v) {
    if (v === null || v === undefined || v === '') return '';
    const m = parse(v);
    return m ? m.format('DD MMM YYYY') : '';
}

export function readOrderNav(key) {
    try {
        const raw = window.sessionStorage.getItem(key);
        if (!raw) return null;
        const nav = JSON.parse(raw);
        if (!nav || !Array.isArray(nav.ids) || !nav.ids.length) return null;
        return { ids: nav.ids.map(String), list: typeof nav.list === 'string' && nav.list.startsWith('/') ? nav.list : '' };
    } catch (e) {
        return null;
    }
}

export function orderNavPosition(nav, id) {
    if (!nav || id === null || id === undefined || id === '') return null;
    const index = nav.ids.indexOf(String(id));
    if (index < 0) return null;
    return {
        index,
        total: nav.ids.length,
        prev: index > 0 ? nav.ids[index - 1] : null,
        next: index < nav.ids.length - 1 ? nav.ids[index + 1] : null,
    };
}

export function isTypingTarget(el) {
    if (!el) return false;
    const tag = (el.tagName || '').toLowerCase();
    return tag === 'input' || tag === 'textarea' || tag === 'select' || !!el.isContentEditable;
}
