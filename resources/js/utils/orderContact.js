/**
 * Customer contact helpers for one order, shared by the delivery boy screens
 * (views/Orders/ViewOrder.vue and components/Orders/DeliveryOrderCard.vue) so Call / Navigate behave the same.
 *
 *   orderPhone(order)   the number to call: the order's own checkout number (order_mobile / mobile), else the
 *                       customer's account number (user_mobile). Masked values ("******12") count as no number.
 *   orderTel(order)     a tel: link for orderPhone, with +country code when the number has none; '' when no number.
 *   orderMapsUrl(order) Google Maps search link: the pinned lat/lng when set, else the address text; '' when neither.
 *   isCodOrder(order)   true for cash on delivery.
 *
 * Works with a row of GET /api/delivery_boy/orders and with the `order` of GET /orders/view/:id.
 */

const clean = v => (v === null || v === undefined ? '' : String(v).trim());

export function orderPhone(order) {
    const o = order || {};
    for (const v of [o.order_mobile, o.mobile, o.user_mobile]) {
        const s = clean(v);
        if (s && !s.includes('*')) return s;
    }
    return '';
}

export function orderTel(order) {
    const phone = orderPhone(order);
    if (!phone) return '';
    const digits = phone.replace(/[^0-9+]/g, '');
    if (!digits) return '';
    if (digits.startsWith('+')) return 'tel:' + digits;
    const cc = clean((order || {}).user_country_code).replace(/[^0-9]/g, '');
    return 'tel:' + (cc ? '+' + cc : '') + digits;
}

export function orderMapsUrl(order) {
    const o = order || {};
    const lat = parseFloat(o.latitude ?? o.customer_latitude);
    const lng = parseFloat(o.longitude ?? o.customer_longitude);
    let query = '';
    if (!isNaN(lat) && !isNaN(lng) && (lat !== 0 || lng !== 0)) {
        query = lat + ',' + lng;
    } else {
        const address = clean(o.order_address) || clean(o.address);
        if (address && !address.startsWith('******')) query = address;
    }
    return query ? 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(query) : '';
}

export function isCodOrder(order) {
    return clean((order || {}).payment_method).toLowerCase() === 'cod';
}
