<template>
    <order-doc-button size="sm" :label="title" :icon="kind === 'invoice' ? 'bi bi-receipt' : 'bi bi-truck'"
        :disabled="!ids.length" :action="run" />
</template>

<script>
import OrderDocButton from './OrderDocButton.vue';
import { fetchCombinedDocs, saveCombinedDocs, printPdfBlob, MAX_COMBINED_DOCS } from '../../utils/orderListTools.js';

/**
 * Bulk bar menu of the order lists: "Invoice ▾" / "Delivery receipt ▾" → Download | Print, for the selected orders as
 * ONE PDF (invoices-<date>.pdf, one order per page). Same 34px height as the bar's AppSelect (size="sm") and buttons.
 *   <order-docs-menu kind="invoice" :ids="selectedOrders" :seller="isSellerPanel" />
 * seller: the seller panel's routes (seller/orders/bulk_*: only the seller's own orders and items).
 */
export default {
    name: 'OrderDocsMenu',
    components: { OrderDocButton },
    props: {
        kind: { type: String, default: 'invoice' }, // invoice | receipt
        ids: { type: Array, default: () => [] },
        seller: { type: Boolean, default: false },
        deliveryBoy: { type: Boolean, default: false }, // the rider's routes: delivery_boy/orders/bulk_* (assigned orders only)
    },
    computed: {
        title() {
            return this.kind === 'invoice' ? this.__('invoice', 'Invoice') : this.__('delivery_receipt', 'Delivery receipt');
        },
    },
    methods: {
        async run(print) {
            const ids = [...this.ids];
            if (!ids.length) return;
            if (ids.length > MAX_COMBINED_DOCS) {
                this.$swal.fire({ icon: 'warning', title: this.__('bulk_documents_limit', 'You can print at most :max orders at a time. Select fewer orders.').split(':max').join(MAX_COMBINED_DOCS) });
                return;
            }
            try {
                const { blob, skipped } = await fetchCombinedDocs(this.$apiUrl, ids, this.kind, {
                    seller: this.seller, deliveryBoy: this.deliveryBoy, disposition: print ? 'inline' : 'download',
                });
                if (print) printPdfBlob(blob);
                else saveCombinedDocs(blob, this.kind);
                if (skipped.length) {
                    this.$swal.fire({
                        icon: 'warning',
                        title: this.__('documents_skipped_orders', 'Some orders were left out (not found or nothing to print)'),
                        text: skipped.slice(0, 20).map(id => '#' + id).join(', ') + (skipped.length > 20 ? ' …' : ''),
                    });
                }
            } catch (e) {
                this.showError((e && e.message) || this.__('something_went_wrong', 'Something went wrong!'));
            }
        },
    },
};
</script>
