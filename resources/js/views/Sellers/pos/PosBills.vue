<template>
    <!-- Bills of the current cash register session (open -> close); today's bills when the register is not in use.
         View expands a bill; Print, Return and Edit act on it. Nothing is added to the cart unless Edit is chosen. -->
    <pos-dialog :title="__('pos_previous_bills', 'Previous bills')" icon="bi bi-receipt" width="760px" @close="$emit('close')">
        <div class="pb-head">
            <div class="pb-scope">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span v-if="registerId">{{ __('pos_bills_this_session', 'This register session') }}<template v-if="openedAt"> · {{ __('pos_opened', 'Opened') }} {{ openedAt }}</template></span>
                <span v-else>{{ __('pos_bills_today', "Today's bills") }}</span>
            </div>
            <div class="pb-stats">
                <span class="pb-stat"><small>{{ __('pos_bills', 'Bills') }}</small><strong>{{ stats.bills }}</strong></span>
                <span class="pb-stat"><small>{{ __('sales', 'Sales') }}</small><strong>{{ $currency }}{{ $money(stats.sales) }}</strong></span>
                <span v-if="stats.returned > 0" class="pb-stat"><small>{{ __('returns', 'Returns') }}</small><strong class="pb-neg">-{{ $currency }}{{ $money(stats.returned) }}</strong></span>
            </div>
        </div>

        <div class="pb-search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input ref="search" type="text" class="form-control pb-search-input" v-model="search" @input="debouncedLoad"
                :placeholder="__('pos_bills_search', 'Search bill no., customer or mobile')" :aria-label="__('search', 'Search')">
        </div>

        <div class="pb-list">
            <div v-if="loading && !bills.length" class="pb-empty"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span></div>
            <div v-else-if="!bills.length" class="pb-empty-simple" role="status">{{ __('pos_no_bills', 'No bills found') }}</div>
            <div v-for="bill in bills" :key="bill.id" class="pb-bill" :class="{ 'is-open': openId === bill.id }">
                <div class="pb-row" role="button" tabindex="0" :aria-expanded="openId === bill.id"
                    @click="toggle(bill)" @keydown.enter.self.prevent="toggle(bill)" @keydown.space.self.prevent="toggle(bill)">
                    <div class="pb-main">
                        <div class="pb-no">#{{ bill.id }} <span class="pb-time">{{ formatTime(bill.created_at) }}</span></div>
                        <div class="pb-sub">
                            {{ bill.customer_name }} · {{ bill.items_count }} {{ bill.items_count === 1 ? __('item', 'item') : __('items', 'items') }}
                            <span class="pb-method">{{ methodName(bill.payment_method) }}</span>
                            <span v-if="bill.sold_by && bill.sold_by.name && showSeller" class="pb-by"><i class="bi bi-person" aria-hidden="true"></i>{{ bill.sold_by.name }}</span>
                        </div>
                    </div>
                    <div class="pb-amount">
                        <strong>{{ $currency }}{{ $money(bill.total_amount) }}</strong>
                        <small v-if="bill.returned_amount > 0" class="pb-neg">{{ __('returned', 'Returned') }} -{{ $currency }}{{ $money(bill.returned_amount) }}</small>
                    </div>
                    <div class="pb-actions" @click.stop @keydown.stop>
                        <button type="button" class="pb-act" @click="$emit('print', bill.id)" v-b-tooltip.hover :title="__('print', 'Print')" :aria-label="__('print', 'Print') + ' #' + bill.id">
                            <i class="bi bi-printer" aria-hidden="true"></i>
                        </button>
                        <button v-if="canReturn" type="button" class="pb-act" @click="$emit('return', bill.id)" v-b-tooltip.hover :title="__('return', 'Return')" :aria-label="__('return', 'Return') + ' #' + bill.id">
                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                        </button>
                        <button v-if="editable(bill.id)" type="button" class="pb-act" @click="$emit('edit', bill.id)" v-b-tooltip.hover :title="__('edit', 'Edit')" :aria-label="__('edit', 'Edit') + ' #' + bill.id">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                        </button>
                        <i class="bi bi-chevron-down pb-chev" aria-hidden="true"></i>
                    </div>
                </div>

                <!-- Bill detail -->
                <div v-if="openId === bill.id" class="pb-detail">
                    <div v-if="!details[bill.id]" class="pb-empty py-3"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span></div>
                    <template v-else>
                        <div v-for="it in details[bill.id].items" :key="it.id" class="pb-line">
                            <div class="pb-line-name">
                                {{ it.product_name }}<small v-if="it.variant_name"> · {{ it.variant_name }}</small>
                                <small v-if="it.returned_quantity > 0" class="pb-neg"> · {{ __('returned', 'Returned') }} {{ it.returned_quantity }}</small>
                            </div>
                            <div class="pb-line-qty">{{ it.quantity }} × {{ $currency }}{{ $money(it.unit_price) }}</div>
                            <div class="pb-line-total">{{ $currency }}{{ $money(it.total_price) }}</div>
                        </div>
                        <div class="pb-sum">
                            <div><span>{{ __('subtotal') }}</span><span>{{ $currency }}{{ $money(details[bill.id].items_subtotal) }}</span></div>
                            <div v-if="discountOf(details[bill.id]) > 0"><span>{{ __('discount') }}<template v-if="details[bill.id].discount_percentage > 0"> ({{ details[bill.id].discount_percentage }}%)</template></span><span>-{{ $currency }}{{ $money(discountOf(details[bill.id])) }}</span></div>
                            <div v-if="bill.tax_amount > 0"><span>{{ __('tax', 'Tax') }}</span><span>{{ $currency }}{{ $money(bill.tax_amount) }}</span></div>
                            <div v-for="(c, i) in details[bill.id].additional_charges" :key="'c' + i"><span>{{ c.charge_name }}</span><span>{{ $currency }}{{ $money(c.amount) }}</span></div>
                            <div class="pb-total"><span>{{ __('total') }}</span><span>{{ $currency }}{{ $money(bill.total_amount) }}</span></div>
                        </div>
                    </template>
                </div>
            </div>
            <button v-if="bills.length < total" type="button" class="pd-btn pb-more" :disabled="loading" @click="loadMore">
                {{ __('load_more', 'Load more') }}
            </button>
        </div>
    </pos-dialog>
</template>

<script>
import PosDialog from './PosDialog.vue';

const PER_PAGE = 30;
const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export default {
    name: 'PosBills',
    components: { PosDialog },
    props: {
        registerId: { type: Number, default: null },   // open register session; null = today's bills
        openedAt: { type: String, default: '' },
        editableIds: { type: Array, default: () => [] }, // bills this device can load into the cart (local history)
        canReturn: { type: Boolean, default: true },
        canEdit: { type: Boolean, default: true },      // the login may edit bills (seller_pos_order_update)
        showSeller: { type: Boolean, default: false },   // owner: who sold each bill
    },
    emits: ['close', 'print', 'return', 'edit'],
    data() {
        return { bills: [], total: 0, summary: null, page: 1, search: '', loading: false, openId: null, details: {}, timer: null, req: 0 };
    },
    computed: {
        stats() {
            if (this.summary && !this.search) return this.summary;
            return {
                bills: this.total,
                sales: this.bills.reduce((s, b) => s + Number(b.total_amount || 0), 0),
                returned: this.bills.reduce((s, b) => s + Number(b.returned_amount || 0), 0),
            };
        },
    },
    mounted() {
        this.load();
        this.$nextTick(() => { if (this.$refs.search) this.$refs.search.focus(); });
    },
    beforeUnmount() { clearTimeout(this.timer); this.req = -1; },
    methods: {
        params(page) {
            const p = { page, per_page: PER_PAGE };
            if (this.registerId) p.register_id = this.registerId;
            else p.date = today();
            if (this.search.trim()) p.search = this.search.trim();
            return p;
        },
        /** First page (search changed): an older answer never replaces a newer one. */
        load() {
            const req = this.req = (this.req || 0) + 1;
            this.loading = true;
            this.page = 1;
            axios.get('/api/seller/pos/orders', { params: this.params(1) }).then(({ data }) => {
                if (req !== this.req) return;
                if (!data || !data.status) {
                    this.bills = [];
                    this.total = 0;
                    if (data && data.message) toastr.error(data.message);
                    return;
                }
                this.bills = data.data || [];
                this.total = Number(data.total) || 0;
                if (data.summary) this.summary = data.summary;
            }).catch(err => {
                if (req !== this.req) return;
                this.bills = [];
                this.total = 0;
                this.loadError(err);
            }).finally(() => { if (req === this.req) this.loading = false; });
        },
        /** Next page of the same list (dropped when the search changed meanwhile). */
        loadMore() {
            const req = this.req;
            const page = this.page + 1;
            this.loading = true;
            axios.get('/api/seller/pos/orders', { params: this.params(page) }).then(({ data }) => {
                if (req !== this.req) return;
                if (data && data.status) {
                    this.page = page;
                    this.bills = this.bills.concat(data.data || []);
                } else if (data && data.message) {
                    toastr.error(data.message);
                }
            }).catch(err => { if (req === this.req) this.loadError(err); })
                .finally(() => { if (req === this.req) this.loading = false; });
        },
        loadError(err) {
            const msg = err && err.response && err.response.data && err.response.data.message;
            toastr.error(msg || this.__('pos_bills_load_failed', 'Could not load the bills. Check the connection and try again.'));
        },
        debouncedLoad() {
            clearTimeout(this.timer);
            this.timer = setTimeout(this.load, 350);
        },
        toggle(bill) {
            this.openId = this.openId === bill.id ? null : bill.id;
            if (this.openId && !this.details[bill.id]) {
                axios.get('/api/seller/pos/orders/' + bill.id).then(({ data }) => {
                    if (data && data.status) this.details = { ...this.details, [bill.id]: data.data };
                    else {
                        toastr.error((data && data.message) || this.__('pos_order_not_found', 'Bill not found'));
                        if (this.openId === bill.id) this.openId = null;
                    }
                }).catch(err => {
                    this.loadError(err);
                    if (this.openId === bill.id) this.openId = null;
                });
            }
        },
        editable(id) {
            return this.canEdit && this.editableIds.includes(id);
        },
        discountOf(d) {
            const sub = Number(d.items_subtotal) || 0;
            return Math.min(sub, (Number(d.discount_amount) || 0) + sub * (Number(d.discount_percentage) || 0) / 100);
        },
        methodName(id) {
            return { cash: this.__('cash', 'Cash'), card: this.__('card', 'Card'), upi: this.__('upi', 'UPI') }[id] || id || '';
        },
        formatTime(value) {
            if (!value) return '';
            const d = new Date(String(value).replace(' ', 'T'));
            return isNaN(d) ? value : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        },
    },
};
</script>

<style>
.pb-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
.pb-scope { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: var(--ui-text-muted); }
.pb-stats { display: flex; gap: 8px; }
.pb-stat {
    display: flex; flex-direction: column; min-width: 92px; padding: 6px 12px; border: 1px solid var(--ui-border-strong);
    border-radius: 10px; background: var(--ui-surface-muted); line-height: 1.25;
}
.pb-stat small { font-size: 11px; color: var(--ui-text-muted); }
.pb-stat strong { font-size: 15px; color: var(--ui-heading); }
.pb-neg { color: var(--theme-error-500) !important; }
.pb-search { position: relative; margin-bottom: 10px; }
.pb-search i { position: absolute; top: 50%; inset-inline-start: 13px; z-index: 1; transform: translateY(-50%); line-height: 1; font-size: 15px; color: var(--ui-text-muted); pointer-events: none; }
.pb-search i::before { vertical-align: 0; }
.pd .pb-search input.form-control.pb-search-input {
    height: 40px; padding-left: 38px !important; padding-right: 12px !important;
    border-color: var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text);
}
[dir="rtl"] .pd .pb-search input.form-control.pb-search-input { padding-left: 12px !important; padding-right: 38px !important; }
.pb-list { max-height: min(56vh, 520px); overflow: auto; display: flex; flex-direction: column; gap: 8px; padding: 1px; }
.pb-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 32px 12px; color: var(--ui-text-muted); text-align: center; }
.pb-empty i { font-size: 28px; }
.pb-empty-simple { padding: 30px; text-align: center; color: var(--ui-text-muted); }
.pb-bill { border: 1px solid var(--ui-border-strong); border-radius: 12px; background: var(--ui-surface); overflow: hidden; }
.pb-row { display: flex; align-items: center; gap: 12px; padding: 10px 12px; cursor: pointer; }
.pb-row:hover { background: var(--ui-surface-muted); }
.pb-row:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
.pb-main { flex: 1; min-width: 0; }
.pb-no { font-size: 14px; font-weight: 700; color: var(--ui-heading); }
.pb-time { margin-inline-start: 6px; font-size: 12px; font-weight: 500; color: var(--ui-text-muted); }
.pb-sub { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 12.5px; color: var(--ui-text-muted); }
.pb-method {
    padding: 0 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: uppercase;
    border: 1px solid var(--ui-border-strong); color: var(--ui-text);
}
.pb-by { display: inline-flex; align-items: center; gap: 4px; }
.pb-amount { display: flex; flex-direction: column; align-items: flex-end; line-height: 1.2; }
.pb-amount strong { font-size: 16px; color: var(--ui-heading); }
.pb-amount small { font-size: 11.5px; }
.pb-actions { display: flex; align-items: center; gap: 6px; }
.pb-act {
    width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0;
    border: 1px solid var(--ui-border-strong); border-radius: 9px; background: var(--ui-surface); color: var(--ui-text); font-size: 15px;
}
.pb-act:hover { border-color: var(--theme-primary-500); color: var(--theme-primary-600); }
.pb-act:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.pb-act i { line-height: 1; }
.pb-chev { margin-inline-start: 2px; color: var(--ui-text-muted); transition: transform .2s ease; }
.pb-bill.is-open .pb-chev { transform: rotate(180deg); }
.pb-detail { padding: 8px 12px 12px; border-top: 1px dashed var(--ui-border-strong); background: var(--ui-surface-muted); }
.pb-line { display: grid; grid-template-columns: minmax(0, 1fr) auto 90px; gap: 10px; padding: 5px 0; font-size: 13px; border-bottom: 1px solid var(--ui-border); }
.pb-line-name { color: var(--ui-heading); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pb-line-name small { color: var(--ui-text-muted); }
.pb-line-qty { color: var(--ui-text-muted); white-space: nowrap; }
.pb-line-total { text-align: end; font-weight: 600; color: var(--ui-heading); }
.pb-sum { display: flex; flex-direction: column; gap: 3px; margin-top: 8px; margin-inline-start: auto; max-width: 280px; font-size: 13px; }
.pb-sum > div { display: flex; justify-content: space-between; gap: 12px; color: var(--ui-text-muted); }
.pb-sum > div span:last-child { color: var(--ui-text); }
.pb-sum .pb-total { padding-top: 5px; margin-top: 2px; border-top: 1px dashed var(--ui-border-strong); font-weight: 700; }
.pb-sum .pb-total span { color: var(--ui-heading) !important; }
.pb-more { align-self: center; margin-top: 4px; }
@media (max-width: 575.98px) {
    .pb-row { flex-wrap: wrap; }
    .pb-actions { width: 100%; justify-content: flex-end; }
    .pb-line { grid-template-columns: minmax(0, 1fr) auto; }
    .pb-line-total { grid-column: 2; }
}
@media (prefers-reduced-motion: reduce) { .pb-chev { transition: none; } }
</style>
