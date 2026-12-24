// Shared labels / pill tones for the customer, delivery boy and seller "View" dashboards.
// A pill is { label, tone } where tone is one of the figma-status-pill colours:
// success | danger | warning | info | primary | secondary.
import { statusTone } from '../../utils/orderStatus.js';

const ORDER_STATUS_KEYS = {
    1: 'payment_pending', 2: 'received', 3: 'processed', 4: 'shipped', 5: 'out_for_delivery',
    6: 'delivered', 7: 'cancelled', 8: 'returned', 9: 'pending', 10: 'ready_for_pickup', 11: 'picked_up',
};
const TONE = { warn: 'warning', info: 'info', success: 'success', error: 'danger', primary: 'primary' };

export function orderStatusPill(id) {
    const key = ORDER_STATUS_KEYS[Number(id)];
    return { label: key ? __(key) : String(id ?? ''), tone: TONE[statusTone(id)] || 'secondary' };
}

// Sellers and delivery boys share these account status codes.
const ACCOUNT_STATUS = {
    0: ['registered', 'warning'], 1: ['active', 'success'], 2: ['rejected', 'warning'],
    3: ['deactivated', 'secondary'], 4: ['blocked', 'danger'], 7: ['removed', 'secondary'],
};
export function accountStatusPill(status) {
    const s = ACCOUNT_STATUS[Number(status)] || ['unknown', 'secondary'];
    return { label: __(s[0]), tone: s[1] };
}

export function customerStatusPill(status) {
    return Number(status) === 1 ? { label: __('active'), tone: 'success' } : { label: __('deactive'), tone: 'danger' };
}

const WITHDRAWAL = { 0: ['pending', 'warning'], 1: ['approved', 'success'], 2: ['rejected', 'danger'] };
export function withdrawalPill(status) {
    const s = WITHDRAWAL[Number(status)] || ['unknown', 'secondary'];
    return { label: __(s[0]), tone: s[1] };
}

const RETURN_STATUS = {
    1: ['pending', 'warning'], 2: ['approved', 'info'], 3: ['rejected', 'danger'], 4: ['delivery_boy_assigned', 'info'],
    5: ['out_for_pickup', 'primary'], 6: ['received', 'success'], 7: ['cancelled', 'secondary'], 8: ['return_to_seller', 'success'],
};
export function returnPill(status) {
    const s = RETURN_STATUS[Number(status)] || ['unknown', 'secondary'];
    return { label: __(s[0]), tone: s[1] };
}

/** credit / debit (any case) → green / red pill. */
export function txnTypePill(type) {
    const t = String(type || '').toLowerCase();
    if (t === 'credit') return { label: __('credit'), tone: 'success' };
    if (t === 'debit') return { label: __('debit'), tone: 'danger' };
    return { label: type || '—', tone: 'info' };
}

export function initials(name) {
    const n = String(name || '').trim();
    if (!n) return '?';
    return n.split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
}

/** "12 Mar 2026" / "12 Mar 2026, 10:15" in the browser locale. */
export function formatDate(value, withTime = false) {
    if (!value) return '—';
    const d = new Date(String(value).replace(' ', 'T'));
    if (isNaN(d)) return String(value);
    const opts = { day: '2-digit', month: 'short', year: 'numeric' };
    if (withTime) Object.assign(opts, { hour: '2-digit', minute: '2-digit' });
    return d.toLocaleString(undefined, opts);
}
