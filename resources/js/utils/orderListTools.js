import axios from 'axios';
import moment from 'moment';

/**
 * Shared helpers of the order lists (admin Orders, Self-pickup orders, seller Orders).
 *
 * - fmtDateTime / fmtDate: the panel's one date format ('DD MMM YYYY, hh:mm A' / 'DD MMM YYYY'). Components prefer the
 *   global $dateTime / $date helpers when the app provides them and fall back to these.
 * - saveOrderNav(key, ids, list): sessionStorage `orderNav` / `selfPickupNav` = { ids: [...], list: '<route path>' },
 *   read by the order page to show Previous / Next.
 * - downloadOrderDocs(ids, kind, onProgress): invoices or delivery receipts of several orders, one after the other,
 *   through the same POST calls the order page uses (orders/invoice_download, orders/delivery_receipt_download).
 * - fetchCombinedDocs(apiUrl, ids, kind, { seller, disposition }): invoices or delivery receipts of several orders as
 *   ONE PDF (POST orders/bulk_invoices | orders/bulk_delivery_receipts, seller: seller/orders/...). Resolves
 *   { blob, skipped: [ids] } or throws an Error with the server's message.
 * - saveCombinedDocs(blob, kind): saves it as invoices-<date>.pdf / delivery-receipts-<date>.pdf.
 * - printPdfBlob(blob): opens the print dialog for a PDF (hidden iframe; a new tab when the browser cannot print it).
 * - PENDING_COUNTS_EVENT: window event TheContainer dispatches after each menu badge poll (detail = the counts).
 */
export const PENDING_COUNTS_EVENT = 'panel-pending-counts';

export function fmtDateTime(v) {
    if (!v) return '';
    const m = moment(v);
    return m.isValid() ? m.format('DD MMM YYYY, hh:mm A') : String(v);
}

export function fmtDate(v) {
    if (!v) return '';
    const m = moment(v);
    return m.isValid() ? m.format('DD MMM YYYY') : String(v);
}

export function saveOrderNav(key, ids, list) {
    try {
        sessionStorage.setItem(key, JSON.stringify({ ids: (ids || []).map(Number).filter(Boolean), list: list || '' }));
    } catch (e) { /* private mode: no Prev / Next */ }
}

const DOCS = {
    invoice: { path: '/orders/invoice_download', prefix: 'Invoice-' },
    receipt: { path: '/orders/delivery_receipt_download', prefix: 'Delivery-Receipt-' },
};

/** Error text of a blob response that is JSON ({status: 0, message}) instead of a PDF. */
async function blobMessage(data) {
    try {
        const text = data && data.text ? await data.text() : '';
        return (JSON.parse(text) || {}).message || '';
    } catch (e) {
        return '';
    }
}

function save(blob, name) {
    const url = window.URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }));
    const a = document.createElement('a');
    a.href = url;
    a.setAttribute('download', name);
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => window.URL.revokeObjectURL(url), 30000);
}

/**
 * Downloads one PDF per order id, in sequence. Returns { done, failed: [{ id, message }] }.
 * onProgress(doneCount, total) runs after each order.
 */
export async function downloadOrderDocs(apiUrl, ids, kind, onProgress, fallbackError) {
    const doc = DOCS[kind] || DOCS.invoice;
    const failed = [];
    let done = 0;
    let n = 0;
    for (const id of ids) {
        try {
            const res = await axios({ url: apiUrl + doc.path, method: 'post', responseType: 'blob', data: { order_id: id } });
            const type = (res.headers && res.headers['content-type']) || '';
            if (type.includes('pdf')) {
                save(res.data, doc.prefix + id + '.pdf'); // no ':' in file names (Windows refuses them)
                done++;
            } else {
                failed.push({ id, message: (await blobMessage(res.data)) || fallbackError });
            }
        } catch (e) {
            const msg = e && e.response ? await blobMessage(e.response.data) : '';
            failed.push({ id, message: msg || (e && e.message) || fallbackError });
        }
        n++;
        if (onProgress) onProgress(n, ids.length);
        // A short pause between files: browsers may block many downloads started at the same moment.
        await new Promise(r => setTimeout(r, 350));
    }
    return { done, failed };
}

/** Most orders one combined PDF may hold (the server refuses more: OrderDocumentsApiController::MAX_ORDERS). */
export const MAX_COMBINED_DOCS = 100;

const COMBINED = {
    invoice: { path: '/orders/bulk_invoices', name: 'invoices-' },
    receipt: { path: '/orders/bulk_delivery_receipts', name: 'delivery-receipts-' },
};

export async function fetchCombinedDocs(apiUrl, ids, kind, { seller = false, deliveryBoy = false, disposition = 'download' } = {}) {
    const doc = COMBINED[kind] || COMBINED.invoice;
    let res;
    try {
        res = await axios({ url: apiUrl + (seller ? '/seller' : (deliveryBoy ? '/delivery_boy' : '')) + doc.path, method: 'post', responseType: 'blob',
            data: { ids, disposition } });
    } catch (e) {
        const msg = e && e.response ? await blobMessage(e.response.data) : '';
        throw new Error(msg || (e && e.message) || '');
    }
    const type = (res.headers && res.headers['content-type']) || '';
    if (!type.includes('pdf')) {
        throw new Error((await blobMessage(res.data)) || '');
    }
    const skipped = String((res.headers && res.headers['x-skipped-orders']) || '').split(',').map(Number).filter(Boolean);
    return { blob: new Blob([res.data], { type: 'application/pdf' }), skipped };
}

export function saveCombinedDocs(blob, kind) {
    save(blob, (COMBINED[kind] || COMBINED.invoice).name + moment().format('YYYY-MM-DD') + '.pdf');
}

/**
 * Print dialog for a PDF blob: loaded into a hidden iframe and printed from there. Browsers that cannot print a PDF
 * inside a frame (some Safari / Firefox setups) get it in a new tab instead, where the reader prints it.
 */
export function printPdfBlob(blob) {
    const url = window.URL.createObjectURL(blob instanceof Blob ? blob : new Blob([blob], { type: 'application/pdf' }));
    const openTab = () => {
        const w = window.open(url, '_blank'); // no 'noopener': it makes open() return null
        if (!w) save(blob, 'print.pdf'); // pop-up blocked as well: at least hand the file over
    };
    const frame = document.createElement('iframe');
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0;pointer-events:none;';
    let done = false;
    const cleanup = () => setTimeout(() => { frame.remove(); window.URL.revokeObjectURL(url); }, 60000);
    frame.onload = () => {
        if (done) return;
        done = true;
        try {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        } catch (e) {
            openTab();
        }
        cleanup();
    };
    frame.src = url;
    document.body.appendChild(frame);
    // No load event (the browser hands PDFs in frames to a download): use a tab.
    setTimeout(() => { if (!done) { done = true; openTab(); cleanup(); } }, 8000);
}
