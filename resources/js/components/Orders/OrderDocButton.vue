<template>
    <BDropdown class="order-doc-btn-wrap" :disabled="disabled || !!busy" strategy="fixed" placement="bottom-start"
        :offset="4" no-caret lazy :variant="null" :toggle-class="toggleClass" menu-class="order-doc-menu" :aria-label="label">
        <template #button-content>
            <b-spinner v-if="busy" small></b-spinner>
            <i v-else :class="icon" aria-hidden="true"></i>
            <span>{{ label }}</span>
            <i class="bi bi-chevron-down order-doc-btn__caret" aria-hidden="true"></i>
        </template>
        <li role="presentation">
            <button type="button" class="dropdown-item order-doc-menu__item" role="menuitem" @click="run(false)">
                <i class="bi bi-download" aria-hidden="true"></i><span>{{ __('download', 'Download') }}</span>
            </button>
        </li>
        <li role="presentation">
            <button type="button" class="dropdown-item order-doc-menu__item" role="menuitem" @click="run(true)">
                <i class="bi bi-printer" aria-hidden="true"></i><span>{{ __('print', 'Print') }}</span>
            </button>
        </li>
    </BDropdown>
</template>

<script>
import axios from 'axios';
import { printPdfBlob } from '../../utils/orderListTools.js';

/**
 * Compact document dropdown: "Invoice ▾" / "Delivery receipt ▾" → Download | Print.
 *
 * Order page (one order): POST <path> { order_id } (e.g. /orders/invoice_download, /orders/delivery_receipt_download,
 * /delivery_boy/delivery_receipt_download). Print sends the PDF straight to the print dialog (hidden iframe, a new tab
 * when the browser cannot print it there). Errors come back as JSON { status: 0, message }.
 *   <order-doc-button :label="__('invoice')" icon="bi bi-receipt" path="/orders/invoice_download" :order-id="id" file-prefix="invoice-" />
 *
 * Other callers pass :action="async (print) => {...}" instead of path / order-id (bulk bars: OrderDocsMenu).
 * size: 'md' = the order page's 38px header buttons (od-print-btn); 'sm' = the 34px bulk bar controls (AppSelect size="sm").
 */
export default {
    name: 'OrderDocButton',
    props: {
        label: { type: String, required: true },
        icon: { type: String, default: 'bi bi-receipt' },
        path: { type: String, default: '' },
        orderId: { type: [Number, String], default: null },
        filePrefix: { type: String, default: 'document-' },
        action: { type: Function, default: null },
        size: { type: String, default: 'md' },
        disabled: { type: Boolean, default: false },
    },
    data() {
        return { busy: false };
    },
    computed: {
        toggleClass() {
            return 'btn btn-outline-primary order-doc-btn ' + (this.size === 'sm' ? 'order-doc-btn--sm' : 'od-print-btn');
        },
    },
    methods: {
        async run(print) {
            if (this.busy) return;
            this.busy = true;
            try {
                if (this.action) await this.action(print);
                else await this.fetchOne(print);
            } finally {
                this.busy = false;
            }
        },
        async fetchOne(print) {
            const fail = msg => this.showError(msg || this.__('something_went_wrong', 'Something went wrong!'));
            try {
                const response = await axios({ url: this.$apiUrl + this.path, method: 'post', responseType: 'blob', data: { order_id: this.orderId } });
                const type = (response.headers && response.headers['content-type']) || '';
                if (!type.includes('pdf')) {
                    let message = '';
                    try { message = JSON.parse(await response.data.text()).message; } catch (e) { message = ''; }
                    fail(message);
                    return;
                }
                const blob = new Blob([response.data], { type: 'application/pdf' });
                if (print) {
                    printPdfBlob(blob);
                    return;
                }
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.setAttribute('download', this.filePrefix + this.orderId + '.pdf');
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => window.URL.revokeObjectURL(url), 30000);
            } catch (e) {
                fail('');
            }
        },
    },
};
</script>

<style>
/* Toggle: the sibling buttons' look; icon, label and caret on one centre line. Not scoped: the menu is rendered by
   BDropdown, and the bulk bar's own .btn rule (padding 4px 10px) must lose to the fixed control height here. */
.order-doc-btn-wrap { display: inline-flex; }
.order-doc-btn-wrap .order-doc-btn {
    display: inline-flex !important;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}
.order-doc-btn-wrap .order-doc-btn i { display: inline-flex; align-items: center; line-height: 1; }
.order-doc-btn-wrap .order-doc-btn.order-doc-btn--sm {
    height: 34px;
    padding: 0 12px !important;
    font-size: 13px !important;
    line-height: 1 !important;
    border-radius: var(--ui-radius) !important;
}
.order-doc-btn__caret { font-size: 11px; opacity: .75; transition: transform .15s ease; }
.order-doc-btn-wrap .dropdown-toggle[aria-expanded="true"] .order-doc-btn__caret { transform: rotate(180deg); }

/* Menu: two short items, theme colours in light and dark */
.dropdown-menu.order-doc-menu {
    min-width: 150px;
    padding: 4px;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    box-shadow: var(--ui-shadow);
    z-index: 1070;
}
.dropdown-menu.order-doc-menu .order-doc-menu__item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 7px 10px;
    border-radius: var(--ui-radius-sm, 6px);
    font-size: 13px;
    color: var(--ui-text);
    background: transparent;
}
.dropdown-menu.order-doc-menu .order-doc-menu__item i { color: var(--theme-primary-600); font-size: 14px; line-height: 1; }
.dropdown-menu.order-doc-menu .order-doc-menu__item:hover,
.dropdown-menu.order-doc-menu .order-doc-menu__item:focus-visible { background: var(--ui-surface-muted); color: var(--ui-heading); }
body.theme-dark .dropdown-menu.order-doc-menu .order-doc-menu__item span { color: var(--ui-text) !important; }
body.theme-dark .dropdown-menu.order-doc-menu .order-doc-menu__item i { color: var(--theme-primary-300) !important; }
</style>
