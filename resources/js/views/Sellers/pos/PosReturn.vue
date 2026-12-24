<template>
    <pos-dialog :title="__('pos_return_title', 'Return / refund')" icon="bi bi-arrow-counterclockwise" width="760px" @close="$emit('close')">
        <!-- 1. Pick the bill -->
        <template v-if="step === 'pick'">
            <div class="pr-search">
                <input type="search" class="form-control" v-model="search" @input="debouncedLoad" ref="search"
                    :placeholder="__('pos_return_search', 'Bill number or customer name / phone')" :aria-label="__('search', 'Search')">
                <input type="date" class="form-control pr-date" v-model="date" @change="loadOrders" :aria-label="__('date', 'Date')">
            </div>
            <div v-if="loading" class="pr-empty">{{ __('loading', 'Loading…') }}</div>
            <div v-else-if="!orders.length" class="pr-empty">{{ __('pos_no_bills', 'No bills found') }}</div>
            <div v-else class="pr-list">
                <button v-for="o in orders" :key="o.id" type="button" class="pr-bill" :disabled="o.returned_amount >= o.total_amount"
                    @click="openOrder(o.id)">
                    <span class="pr-bill-no">#{{ o.id }}</span>
                    <span class="pr-bill-meta">
                        <strong>{{ o.customer_name || __('walk_in_customer', 'Walk-in customer') }}</strong>
                        <small>{{ formatTime(o.created_at) }} · {{ o.items_count }} {{ __('items', 'items') }} · {{ methodName(o.payment_method) }}<template v-if="o.sold_by"> · {{ o.sold_by.name }}</template></small>
                    </span>
                    <span class="pr-bill-amt">
                        <strong>{{ $currency }}{{ $money(o.total_amount) }}</strong>
                        <small v-if="o.returned_amount > 0" class="pd-neg">-{{ $currency }}{{ $money(o.returned_amount) }}</small>
                    </span>
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                </button>
            </div>
        </template>

        <!-- 2. Choose items and refund -->
        <template v-else-if="step === 'items' && order">
            <div class="pr-order-head">
                <button type="button" class="pd-btn" @click="step = 'pick'; submitError = ''" :aria-label="__('back', 'Back')" v-b-tooltip.hover :title="__('back', 'Back')"><i class="bi bi-arrow-left" aria-hidden="true"></i></button>
                <div>
                    <strong>{{ __('bill', 'Bill') }} #{{ order.id }}</strong>
                    <small>{{ formatTime(order.created_at) }} · {{ order.customer_name || __('walk_in_customer', 'Walk-in customer') }} · {{ methodName(order.payment_method) }}</small>
                </div>
                <button type="button" class="pd-btn ms-auto" @click="returnAll">{{ __('pos_return_all', 'Return all') }}</button>
            </div>
            <div class="pr-items">
                <div v-for="it in order.items" :key="it.id" class="pr-item" :class="{ 'is-done': it.returnable_quantity <= 0 }">
                    <div class="pr-item-info">
                        <strong>{{ it.product_name }}</strong>
                        <small>{{ it.variant_name }} · {{ $currency }}{{ $money(it.unit_refund) }} {{ __('pos_each_refund', 'refund each') }}
                            · {{ __('sold', 'Sold') }} {{ it.quantity }}<template v-if="it.returned_quantity"> · {{ __('returned', 'Returned') }} {{ it.returned_quantity }}</template></small>
                    </div>
                    <div v-if="it.returnable_quantity > 0" class="pk-step">
                        <button type="button" @click="setQty(it, (qty[it.id] || 0) - 1)" :aria-label="__('decrease', 'Decrease')">−</button>
                        <span>{{ qty[it.id] || 0 }}</span>
                        <button type="button" @click="setQty(it, (qty[it.id] || 0) + 1)" :aria-label="__('increase', 'Increase')">+</button>
                    </div>
                    <span v-else class="pr-done">{{ __('returned', 'Returned') }}</span>
                    <span class="pr-item-amt">{{ $currency }}{{ $money((qty[it.id] || 0) * it.unit_refund) }}</span>
                </div>
            </div>
            <!-- The server refused the return (e.g. more cash than the drawer holds): shown here, not as a passing toast -->
            <div v-if="submitError" class="pr-error" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>{{ submitError }}</span></div>
            <div class="pr-form">
                <div class="pd-field">
                    <span class="pd-label">{{ __('pos_refund_method', 'Refund method') }}</span>
                    <div class="pd-seg" role="radiogroup">
                        <button v-for="m in methods" :key="m.id" type="button" role="radio" :aria-checked="refundMethod === m.id"
                            :class="{ active: refundMethod === m.id }" @click="refundMethod = m.id; submitError = ''">{{ m.name }}</button>
                    </div>
                </div>
                <div class="pd-field">
                    <label class="pd-label" for="prReason">{{ __('reason', 'Reason') }}</label>
                    <input id="prReason" type="text" class="form-control" v-model="reason" maxlength="190"
                        :placeholder="__('pos_return_reason_hint', 'Damaged, wrong item, changed mind… (optional)')">
                </div>
                <div class="form-check form-switch">
                    <input id="prRestock" type="checkbox" class="form-check-input" v-model="restock">
                    <label class="form-check-label" for="prRestock">{{ __('pos_restock', 'Put the items back in stock') }}</label>
                </div>
            </div>
        </template>

        <!-- 3. Done -->
        <template v-else-if="step === 'done' && result">
            <div class="pr-done-box">
                <i class="bi bi-check-circle" aria-hidden="true"></i>
                <strong>{{ __('pos_return_saved', 'Return saved') }}</strong>
                <span>{{ result.return_number }}</span>
                <span class="pr-refund">{{ __('pos_refund', 'Refund') }}: {{ $currency }}{{ $money(result.refund_amount) }} · {{ methodName(refundMethod) }}</span>
            </div>
        </template>

        <template #footer>
            <template v-if="step === 'items'">
                <span class="pr-total">{{ __('pos_refund', 'Refund') }}: <strong>{{ $currency }}{{ $money(refundTotal) }}</strong></span>
                <button type="button" class="pd-btn pd-primary" :disabled="saving || refundUnits === 0" @click="submit">
                    {{ saving ? __('saving', 'Saving…') : __('pos_confirm_return', 'Confirm return') }}
                </button>
            </template>
            <template v-else-if="step === 'done'">
                <button type="button" class="pd-btn" @click="$emit('close')">{{ __('close', 'Close') }}</button>
                <button type="button" class="pd-btn pd-primary" @click="printReceipt"><i class="bi bi-printer me-1" aria-hidden="true"></i>{{ __('pos_print_receipt', 'Print receipt') }}</button>
            </template>
            <button v-else type="button" class="pd-btn" @click="$emit('close')">{{ __('cancel', 'Cancel') }}</button>
        </template>
    </pos-dialog>
</template>

<script>
import PosDialog from './PosDialog.vue';

const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export default {
    name: 'PosReturn',
    components: { PosDialog },
    props: {
        orderId: { type: Number, default: null }, // open this bill straight away (Bills list > Return)
    },
    emits: ['close', 'print', 'returned'],
    data() {
        return {
            step: 'pick', search: '', date: today(), orders: [], loading: false,
            order: null, qty: {}, refundMethod: 'cash', reason: '', restock: true, saving: false, result: null, timer: null,
            submitError: '', listReq: 0, opening: null,
        };
    },
    computed: {
        methods() {
            return [
                { id: 'cash', name: this.__('cash', 'Cash') },
                { id: 'card', name: this.__('card_payment', 'Card') },
                { id: 'upi', name: this.__('upi', 'UPI') },
            ];
        },
        refundUnits() {
            return Object.values(this.qty).reduce((s, n) => s + Number(n || 0), 0);
        },
        refundTotal() {
            if (!this.order) return 0;
            return Math.round(this.order.items.reduce((s, it) => s + (this.qty[it.id] || 0) * Number(it.unit_refund || 0), 0) * 100) / 100;
        },
    },
    mounted() {
        if (this.orderId) this.openOrder(this.orderId);
        this.loadOrders();
    },
    beforeUnmount() {
        clearTimeout(this.timer);
        this.listReq = -1;
    },
    methods: {
        methodName(id) {
            const m = this.methods.find(x => x.id === id);
            return m ? m.name : (id || '');
        },
        formatTime(value) {
            if (!value) return '';
            const d = new Date(String(value).replace(' ', 'T'));
            return isNaN(d) ? value : d.toLocaleString([], { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
        },
        debouncedLoad() {
            clearTimeout(this.timer);
            this.timer = setTimeout(this.loadOrders, 350);
        },
        /** Bills to pick from; an older answer (slow search) never replaces a newer one. */
        loadOrders() {
            const req = this.listReq = this.listReq + 1;
            this.loading = true;
            const params = { per_page: 30 };
            if (this.search.trim()) params.search = this.search.trim();
            else if (this.date) params.date = this.date;
            axios.get('/api/seller/pos/orders', { params }).then(({ data }) => {
                if (req !== this.listReq) return;
                this.orders = data && data.status ? (data.data || []) : [];
                if (data && !data.status && data.message) toastr.error(data.message);
            }).catch(err => {
                if (req !== this.listReq) return;
                this.orders = [];
                this.showFail(err, this.__('pos_bills_load_failed', 'Could not load the bills. Check the connection and try again.'));
            }).finally(() => { if (req === this.listReq) this.loading = false; });
        },
        openOrder(id) {
            this.opening = id;
            axios.get('/api/seller/pos/orders/' + id).then(({ data }) => {
                if (this.opening !== id) return;
                if (!data || !data.status) { toastr.error((data && data.message) || this.__('pos_order_not_found', 'Bill not found')); return; }
                this.order = data.data;
                this.qty = {};
                this.submitError = '';
                // Refund the way the bill was paid (the cashier can change it).
                this.refundMethod = ['cash', 'card', 'upi'].includes(this.order.payment_method) ? this.order.payment_method : 'cash';
                this.step = 'items';
            }).catch(err => {
                if (this.opening === id) this.showFail(err, this.__('pos_order_not_found', 'Bill not found'));
            });
        },
        showFail(err, fallback) {
            const msg = err && err.response && err.response.data && err.response.data.message;
            toastr.error(msg || fallback);
        },
        setQty(it, n) {
            this.qty = { ...this.qty, [it.id]: Math.max(0, Math.min(Number(it.returnable_quantity), n)) };
        },
        returnAll() {
            const next = {};
            this.order.items.forEach(it => { if (it.returnable_quantity > 0) next[it.id] = Number(it.returnable_quantity); });
            this.qty = next;
        },
        submit() {
            const items = Object.entries(this.qty).filter(([, n]) => n > 0).map(([id, n]) => ({ pos_order_item_id: Number(id), quantity: n }));
            if (!items.length) return;
            this.saving = true;
            this.submitError = '';
            axios.post('/api/seller/pos/returns', {
                pos_order_id: this.order.id, items, refund_method: this.refundMethod, reason: this.reason || null, restock: this.restock,
            }).then(({ data }) => {
                if (data && data.status) {
                    this.result = data.data;
                    this.step = 'done';
                    this.$emit('returned', this.result);
                } else {
                    this.submitError = (data && data.message) || this.__('something_went_wrong', 'Something went wrong');
                }
            }).catch(err => {
                const msg = err && err.response && err.response.data && err.response.data.message;
                this.submitError = msg || (err && !err.response
                    ? this.__('pos_return_network_error', 'No answer from the server. Check the connection, then look in the returns report before trying again.')
                    : this.__('something_went_wrong', 'Something went wrong'));
            }).finally(() => { this.saving = false; });
        },
        printReceipt() {
            axios.get('/api/seller/pos/returns/invoice_link/' + this.result.id).then(({ data }) => {
                const url = data && data.data && data.data.url;
                if (url) this.$emit('print', url);
                else toastr.error((data && data.message) || this.__('could_not_open_the_invoice', 'Could not open the invoice'));
            }).catch(err => this.showFail(err, this.__('could_not_open_the_invoice', 'Could not open the invoice')));
        },
    },
};
</script>

<style scoped>
.pr-error {
    display: flex; align-items: flex-start; gap: 8px; margin: 10px 0 0; padding: 10px 12px; border-radius: 10px; font-size: 13px; font-weight: 600;
    color: var(--ui-heading); background: color-mix(in srgb, var(--theme-error-500) 12%, var(--ui-surface));
    border: 1px solid color-mix(in srgb, var(--theme-error-500) 45%, var(--ui-border));
}
.pr-error i { color: var(--theme-error-500); font-size: 16px; line-height: 1.2; flex: none; }
.pr-search { display: flex; gap: 8px; margin-bottom: 12px; }
/* Pinned so global input rules (the dark theme stretches date inputs to 100%) cannot squeeze the search box */
.pd .pr-search input.form-control { flex: 1 1 auto; width: auto !important; min-width: 0; }
.pd .pr-search input.form-control.pr-date { flex: 0 0 170px; width: 170px !important; max-width: 170px; }
.pd .pr-search input.form-control { border-color: var(--ui-border-strong); background-color: var(--ui-surface); color: var(--ui-text); }
body.theme-dark .pd .pr-search input.pr-date::-webkit-calendar-picker-indicator { filter: invert(1) brightness(1.6); }
.pr-empty { padding: 30px; text-align: center; color: var(--ui-text-muted); }
.pr-list { display: flex; flex-direction: column; gap: 6px; max-height: 52vh; overflow: auto; }
.pr-bill {
    display: flex; align-items: center; gap: 12px; padding: 10px 12px; text-align: start; width: 100%;
    border: 1px solid var(--ui-border); border-radius: 12px; background: var(--ui-surface); color: var(--ui-text);
}
.pr-bill:hover:not(:disabled) { border-color: var(--theme-primary-500); }
.pr-bill:disabled { opacity: .5; }
.pr-bill-no { font-weight: 700; color: var(--theme-primary-600); min-width: 56px; }
.pr-bill-meta { flex: 1; display: flex; flex-direction: column; min-width: 0; }
.pr-bill-meta small, .pr-order-head small, .pr-item-info small { color: var(--ui-text-muted); font-size: 12px; }
.pr-bill-amt { display: flex; flex-direction: column; align-items: flex-end; }
.pr-order-head { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
.pr-order-head > div { display: flex; flex-direction: column; }
.pr-items { border: 1px solid var(--ui-border); border-radius: 12px; overflow: hidden; margin-bottom: 14px; }
.pr-item { display: grid; grid-template-columns: minmax(0, 1fr) auto 90px; align-items: center; gap: 12px; padding: 10px 12px; border-bottom: 1px solid var(--ui-border); }
.pr-item:last-child { border-bottom: 0; }
.pr-item.is-done { opacity: .55; }
.pr-item-info { display: flex; flex-direction: column; min-width: 0; }
.pr-item-info strong { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--ui-heading); }
.pr-item-amt { text-align: end; font-weight: 700; color: var(--ui-heading); }
.pr-done { font-size: 12px; color: var(--ui-text-muted); }
.pr-total { margin-inline-end: auto; align-self: center; color: var(--ui-text-muted); }
.pr-total strong { font-size: 18px; color: var(--ui-heading); }
.pr-done-box { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 24px; text-align: center; }
.pr-done-box i { position: static !important; display: block; width: 48px; height: 48px; margin: 0 auto 6px; font-size: 44px; line-height: 48px; color: var(--theme-success-500); transform: none !important; }
.pr-done-box i::before { vertical-align: 0; }
.pr-done-box strong { font-size: 18px; color: var(--ui-heading); }
.pr-refund { font-size: 15px; font-weight: 600; }
.pk-step { display: inline-flex; align-items: center; height: 32px; border: 1px solid var(--ui-border-strong); border-radius: 10px; overflow: hidden; }
.pk-step button { width: 30px; height: 100%; border: 0; background: transparent; color: var(--theme-primary-600); font-size: 16px; font-weight: 700; }
.pk-step span { min-width: 30px; text-align: center; font-weight: 700; color: var(--ui-heading); }
</style>
