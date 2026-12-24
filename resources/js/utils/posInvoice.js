// POS invoices open through a short-lived signed link (the invoice page is not public).
// GET api/pos/invoice_link/{id} returns it for admins (any order) and sellers (own orders).
import axios from 'axios';

export function getPosInvoiceUrl(apiUrl, orderId) {
    return axios.get(apiUrl + '/pos/invoice_link/' + orderId).then(({ data }) => {
        if (data && data.status === 1 && data.data && data.data.url) return data.data.url;
        throw new Error((data && data.message) || (window.__ ? window.__('could_not_open_the_invoice', 'Could not open the invoice') : 'Could not open the invoice'));
    });
}
