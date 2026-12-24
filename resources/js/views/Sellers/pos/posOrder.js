/**
 * POS payment and saving (mixin for PointOfSale.vue): the Payment dialog, place order / update order, the payment
 * attempt id (client_ref, so a retry after a network error never saves the bill twice), prices the server corrected
 * (422 pos_total_changed) and printing the bill.
 */
import { getPosInvoiceUrl } from '../../../utils/posInvoice';
import { escapeHtml } from '../../../utils/escapeHtml';

const PRINT_TIMEOUT_MS = 20000;

function uuid() {
    const c = typeof window !== 'undefined' ? window.crypto : null;
    if (c && typeof c.randomUUID === 'function') return c.randomUUID();
    const b = new Uint8Array(16);
    if (c && c.getRandomValues) c.getRandomValues(b); else for (let i = 0; i < 16; i += 1) b[i] = Math.floor(Math.random() * 256);
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = Array.from(b, x => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

export default {
    data() {
        return {
            showPayment: false,   // payment dialog (Place order / F9)
            payNotice: null,      // { message, total }: the server worked out another total (prices changed)
            paying: false,        // a place / update request is running
        };
    },
    computed: {
        /** Place order needs the sell permission; saving an edited bill needs the bill edit permission. */
        canSubmitBill() {
            return this.viewingPreviousOrder ? this.canEditBill : this.canSell;
        },
    },
    methods: {
        /** Place order (F9): open the payment dialog with the bill breakdown. */
        openPayment() {
            if (!this.cart.length || !this.canSubmitBill) return;
            this.payNotice = null;
            this.showPayment = true;
            this.$nextTick(() => {
                const input = document.getElementById('posCashReceived');
                if (input) input.focus();
            });
        },
        closePayment() {
            this.showPayment = false;
            this.payNotice = null;
        },
        /** Pay now / Save & print from the payment dialog. */
        confirmPayment(print) {
            if (!this.cart.length || this.paying) return;
            this.closePayment();
            this.placeOrder(print);
        },

        /** What the server needs of each line (quantity always a whole number). */
        orderLines(cart, withIds) {
            return cart.map(item => {
                const line = {
                    product_id: item.product_id,
                    product_variant_id: item.product_variant_id,
                    quantity: Math.max(1, parseInt(item.quantity, 10) || 1),
                    selected_addon_ids: item.selected_addon_ids || [],
                };   // no name / prices: the server works out prices, and repeated names across rows trip the write guard
                if (withIds && item.pos_order_item_id) line.pos_order_item_id = Number(item.pos_order_item_id);
                return line;
            });
        },

        /**
         * Payment attempt id of the bill: the same while the bill is unchanged (a retry after a network error is
         * recognised by the server and not saved twice), a new one once anything in the bill changed.
         */
        payRef(tab, payload) {
            const sig = JSON.stringify(payload);
            if (tab.clientRef && tab.clientRefSig === sig) return tab.clientRef;
            tab.clientRef = uuid();
            tab.clientRefSig = sig;
            this.saveTabsToStorage();
            return tab.clientRef;
        },

        /** What the bill's money depends on (lines, discount, charges): a server total is reused only while it matches. */
        billSignature(bill) {
            return JSON.stringify([
                (bill.cart || []).map(i => [i.product_variant_id, Number(i.quantity), (i.selected_addon_ids || []).slice().sort()]),
                [Number(bill.discount && bill.discount.amount) || 0, Number(bill.discount && bill.discount.percentage) || 0],
                (bill.additionalCharges || []).map(c => Number(c.amount) || 0),
            ]);
        },

        /** The server's prices (422 pos_total_changed): unit and add-on prices of each line, in the order sent. */
        applyServerPrices(lines) {
            if (!Array.isArray(lines)) return;
            const cart = this.cart;
            const used = new Set();
            lines.forEach((l, n) => {
                const key = (l.selected_addon_ids || []).map(Number).sort().join(',');
                const same = item => item && !used.has(item) && Number(item.product_variant_id) === Number(l.product_variant_id)
                    && (item.selected_addon_ids || []).map(Number).sort().join(',') === key;
                const item = same(cart[n]) ? cart[n] : cart.find(same);
                if (!item) return;
                used.add(item);
                const unit = Number(l.unit_price);
                const addon = Number(l.addon_price) || 0;
                if (!Number.isFinite(unit)) return;
                item.base_price = unit;
                item.addon_price = addon;
                item.price = unit + addon;
                // Tax rate of the line as the server sees it (held bills from before tax support had none).
                if (l.tax_percentage !== undefined) item.tax_percentage = Number(l.tax_percentage) || 0;
                if (l.tax_included !== undefined) item.tax_included = !!Number(l.tax_included);
                if (item.variant) item.variant.discounted_price = unit;
            });
            this.saveTabsToStorage();
        },

        placeOrder(print = false) {
            const bill = this.getActiveTab;
            if (bill.cart.length === 0) {
                this.$swal.fire({
                    icon: 'error',
                    title: this.__('cart_empty', 'Cart is empty'),
                    text: this.__('please_add_items_to_cart_first', 'Please add items to cart first'),
                    confirmButtonText: this.__('ok', 'OK'),
                });
                return;
            }
            if (this.paying || !this.canSubmitBill) return;
            const isUpdate = this.viewingPreviousOrder && !!this.currentViewingOrder;

            // Stock of every line (for an edited bill, its own quantities are already taken from stock).
            for (const item of bill.cart) {
                if (item.is_unlimited_stock) continue;
                let originalQuantity = 0;
                if (isUpdate) {
                    const original = (this.currentViewingOrder.items || []).find(o => item.pos_order_item_id
                        ? Number(o.pos_order_item_id) === Number(item.pos_order_item_id)
                        : o.product_variant_id === item.product_variant_id);
                    if (original) originalQuantity = Number(original.quantity) || 0;
                }
                const stock = item.variant ? Number(item.variant.stock) : 0;
                if ((item.quantity - originalQuantity) > stock) {
                    this.$swal.fire({
                        icon: 'error',
                        title: this.__('not_enough_stock', 'Not enough stock'),
                        text: this.__('not_enough_stock_available_for_item', { name: item.name, stock }),
                        confirmButtonText: this.__('ok', 'OK'),
                    });
                    return;
                }
            }

            const t = this.totals;
            const orderData = {
                items: this.orderLines(bill.cart, isUpdate),
                payment_method: bill.paymentMethod,
                subtotal: t.subtotal,
                total: t.total,
                // The server's figure for this unchanged bill when it answered "total changed" and the screen still
                // differs (e.g. a rate it cannot see): a retry then never loops.
                final_total: (bill.serverTotal && bill.serverTotal.sig === this.billSignature(bill)) ? bill.serverTotal.total : t.total,
                discount_amount: Number(bill.discount.amount) || 0,
                discount_percentage: Number(bill.discount.percentage) || 0,
                additional_charges: bill.additionalCharges,
                tax_added: t.taxAdded,
            };
            if (bill.selectedUser) {
                orderData.user_id = bill.selectedUser.id;
                orderData.user_type = bill.selectedUser.user_type;
            }
            if (this.companyInvoiceEnabled && bill.business && bill.business.on) {
                const name = String(bill.business.name || '').trim();
                const taxId = String(bill.business.taxId || '').trim();
                if (!name || !taxId) {
                    this.$swal.fire({ icon: 'error', title: this.__('company_invoice', 'Company invoice'), text: this.__('pos_company_details_required', 'Enter the company name and the tax ID, or switch Company invoice off.'), confirmButtonText: this.__('ok', 'OK') });
                    return;
                }
                orderData.use_business_details = 1;
                orderData.business_legal_name = name;
                orderData.business_tax_id = taxId;
            }
            if (isUpdate) orderData.order_id = this.currentViewingOrder.id;
            else orderData.client_ref = this.payRef(bill, orderData);

            this.$swal.fire({
                title: isUpdate ? this.__('confirm_order_update', 'Confirm order update') : this.__('confirm_order_place', 'Confirm order placement'),
                text: isUpdate ? this.__('are_you_sure_update_order', 'Are you sure you want to update the order?') : this.__('are_you_sure_place_order', 'Are you sure you want to place the order?'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-primary-500)',
                                confirmButtonText: isUpdate ? this.__('yes_update_it', 'Yes, update it') : this.__('yes_place_it', 'Yes, place it'),
                cancelButtonText: this.__('cancel', 'Cancel'),
            }).then((result) => {
                if (!result.isConfirmed) return;
                this.sendOrder(bill, orderData, isUpdate, print);
            });
        },

        sendOrder(bill, orderData, isUpdate, print) {
            this.paying = true;
            this.$swal.fire({
                title: this.__('processing', 'Processing'),
                text: isUpdate ? this.__('processing_order_update', 'Processing order update...') : this.__('processing_order_place', 'Processing order placement...'),
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => { this.$swal.showLoading(); },
            });
            const failText = isUpdate ? this.__('error_updating_order', 'Error updating order') : this.__('error_placing_order', 'Error placing order');
            axios.post(isUpdate ? '/api/seller/pos/update_order' : '/api/seller/pos/place_order', orderData)
                .then(({ data }) => {
                    if (!data || !data.status) {
                        this.orderFailed((data && data.message) || failText);
                        return;
                    }
                    this.$swal.close(); // no success pop-up: the bill simply empties
                    const result = data.data || {};
                    const orderId = result.pos_order_id || orderData.order_id;
                    this.refreshRegisterTotals(); // shift totals (expected cash) include this sale
                    if (print) this.printBill(orderId);

                    if (!isUpdate) {
                        delete bill.clientRef;
                        delete bill.clientRefSig;
                        this.saveOrderToHistory(orderId, bill, result.items);
                        const index = this.tabs.indexOf(bill);
                        if (index > -1 && this.tabs.length > 1) this.doCloseTab(index);
                        else Object.assign(bill, { cart: [], selectedUser: null, discount: { percentage: 0, amount: 0 }, additionalCharges: [] });
                        this.saveTabsToStorage();
                    } else {
                        this.updateOrderInHistory(orderId, bill, result.items);
                        this.exitPreviousBillView();
                    }
                })
                .catch(error => {
                    const res = error && error.response;
                    const data = (res && res.data) || {};
                    if (res && res.status === 422 && data.data && Array.isArray(data.data.lines)) {
                        // The server worked out another total (prices changed): take its prices and pay again.
                        this.$swal.close();
                        this.applyServerPrices(data.data.lines);
                        bill.serverTotal = { sig: this.billSignature(bill), total: Number(data.data.expected_total) };
                        this.payNotice = {
                            message: data.message || this.__('pos_total_changed', 'Prices changed since the bill was started.'),
                            total: Number(data.data.expected_total) || this.totals.total,
                        };
                        this.showPayment = true;
                        return;
                    }
                    if (!res) {
                        // No answer: the bill may or may not be saved. Paying again sends the same attempt id, so the
                        // server returns the saved bill instead of saving it twice.
                        this.orderFailed(this.__('pos_network_retry', 'No answer from the server (network). Press Pay again: the bill will not be saved twice.'));
                        return;
                    }
                    this.orderFailed(data.message || failText);
                })
                .finally(() => { this.paying = false; });
        },

        orderFailed(message) {
            this.$swal.fire({
                icon: 'error',
                title: this.__('error', 'Error'),
                text: message,
                confirmButtonText: this.__('ok', 'OK'),
            });
        },

        /** Print a saved bill (signed invoice link, printed through a hidden frame); errors are shown. */
        printBill(orderId, showLink = true) {
            return getPosInvoiceUrl(this.$apiUrl, orderId)
                .then(url => {
                    this.printInvoice(orderId, url);
                    if (!showLink) return;
                    // A link as well, in case the print dialog does not appear.
                    this.$swal.fire({
                        position: 'top-end',
                        icon: 'info',
                        title: this.__('invoice_printing', 'Invoice Printing'),
                        html: this.__('if_print_dialog_doesnt_appear', 'If the print dialog doesn\'t appear,') + ' <a href="' + escapeHtml(url) + '" target="_blank" rel="noopener">' + this.__('click_here_to_open_the_invoice', 'click here to open the invoice') + '</a>',
                        showConfirmButton: false,
                        timer: 5000,
                        timerProgressBar: true,
                    });
                })
                .catch(err => this.orderFailed((err && err.message) || this.__('could_not_open_the_invoice', 'Could not open the invoice')));
        },

        /**
         * Print a page through a hidden frame (no pop-up window, so pop-up blockers do not stop it). When the frame
         * cannot print, the page opens in a new tab; when that is blocked too, a link is shown.
         */
        printInvoice(orderId, invoiceUrl) {
            let frame = null;
            let timer = null;
            const cleanup = () => {
                clearTimeout(timer);
                if (frame && frame.parentNode) frame.parentNode.removeChild(frame);
                frame = null;
            };
            return new Promise((resolve, reject) => {
                try {
                    frame = document.createElement('iframe');
                    frame.style.cssText = 'position:fixed;bottom:0;right:0;width:0;height:0;border:0;';
                    frame.setAttribute('aria-hidden', 'true');
                    frame.onload = () => {
                        try {
                            const win = frame && frame.contentWindow;
                            if (!win || !win.document || !win.document.body) throw new Error('frame');
                            clearTimeout(timer);
                            setTimeout(() => {
                                try {
                                    win.focus();
                                    win.print();
                                    setTimeout(cleanup, 1000);
                                    resolve();
                                } catch (e) { reject(e); }
                            }, 200);
                        } catch (e) { reject(e); }
                    };
                    frame.onerror = () => reject(new Error('frame'));
                    timer = setTimeout(() => reject(new Error('timeout')), PRINT_TIMEOUT_MS);
                    document.body.appendChild(frame);
                    frame.src = invoiceUrl;
                } catch (e) { reject(e); }
            }).catch(() => {
                cleanup();
                const win = window.open(invoiceUrl, '_blank');
                if (win) return;
                this.$swal.fire({
                    icon: 'warning',
                    title: this.__('invoice_printing', 'Invoice Printing'),
                    html: escapeHtml(this.__('pos_print_blocked', 'The bill could not be printed here.')) + ' <a href="' + escapeHtml(invoiceUrl) + '" target="_blank" rel="noopener">' + this.__('click_here_to_open_the_invoice', 'click here to open the invoice') + '</a>',
                    confirmButtonText: this.__('ok', 'OK'),
                });
            });
        },
    },
};
