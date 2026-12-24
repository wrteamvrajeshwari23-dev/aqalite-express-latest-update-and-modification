<template>
    <!-- Seller: POS returns report (Reports > POS returns). Seller users with the POS report permission see their own returns. -->
    <div>
        <div class="page-heading">
            <page-header :title="__('pos_returns_report', 'POS returns report')" home-to="/seller/dashboard" spacing="mb-2" />

            <section class="section">
                <!-- Summary -->
                <div class="prr-cards mb-3">
                    <div class="prr-card">
                        <span class="prr-card-icon"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></span>
                        <div><small>{{ __('pos_returns_count', 'Returns') }}</small><strong>{{ summary.returns }}</strong></div>
                    </div>
                    <div class="prr-card">
                        <span class="prr-card-icon"><i class="bi bi-box-seam" aria-hidden="true"></i></span>
                        <div><small>{{ __('pos_items_returned', 'Items returned') }}</small><strong>{{ summary.items_returned }}</strong></div>
                    </div>
                    <div class="prr-card">
                        <span class="prr-card-icon is-neg"><i class="bi bi-cash-stack" aria-hidden="true"></i></span>
                        <div>
                            <small>{{ __('pos_total_refunded', 'Total refunded') }}</small><strong>{{ money(summary.refund_total) }}</strong>
                            <span class="prr-split">{{ __('cash') }} {{ money(byMethod('cash')) }} · {{ __('card') }} {{ money(byMethod('card')) }} · {{ __('upi') }} {{ money(byMethod('upi')) }}</span>
                        </div>
                    </div>
                    <div class="prr-card">
                        <span class="prr-card-icon is-ok"><i class="bi bi-arrow-repeat" aria-hidden="true"></i></span>
                        <div><small>{{ __('pos_restocked', 'Restocked') }}</small><strong>{{ summary.restocked }} / {{ summary.returns }}</strong></div>
                    </div>
                </div>

                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="figma-filter-section">
                            <div class="row g-3 align-items-end">
                                <div class="col-md-4 col-lg-3">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('date_range') }}</label>
                                        <AppDateRange v-model="dateRange" :max-date="maxDate" @change="reload" />
                                    </div>
                                </div>
                                <div class="col-md-3 col-lg-2">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('refund_method', 'Refund method') }}</label>
                                        <AppSelect v-model="refundMethod" :options="methodOptions" :allow-empty="false" @change="reload" />
                                    </div>
                                </div>
                                <div class="col-md-5 col-lg-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('search') }}</label>
                                        <search-box v-model="search" :debounce="350" :placeholder="__('pos_returns_search', 'Return no. or bill no.')" @update:model-value="reload" />
                                    </div>
                                </div>
                                <div class="col-lg-3 d-flex justify-content-lg-end gap-2">
                                    <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="reload()" v-b-tooltip.hover :title="__('refresh')">
                                        <i class="fa fa-refresh"></i><span>{{ __('refresh') }}</span>
                                    </button>
                                    <ExportMenu :load="exportData" filename="pos_returns_report" :title="__('pos_returns_report', 'POS returns report')" :disabled="!total" />
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive mb-0">
                            <table class="table figma-order-table prr-table mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ __('pos_return_no', 'Return no.') }}</th>
                                        <th>{{ __('date') }}</th>
                                        <th>{{ __('pos_bill_no', 'Bill no.') }}</th>
                                        <th class="text-end">{{ __('items') }}</th>
                                        <th>{{ __('refund_method', 'Refund method') }}</th>
                                        <th>{{ __('pos_restocked', 'Restocked') }}</th>
                                        <th>{{ __('pos_processed_by', 'Processed by') }}</th>
                                        <th>{{ __('reason', 'Reason') }}</th>
                                        <th class="text-end">{{ __('refund', 'Refund') }}</th>
                                        <th class="text-center">{{ __('actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="isLoading">
                                        <td colspan="10" class="p-0"><skeleton-table :columns="10"></skeleton-table></td>
                                    </tr>
                                    <tr v-else-if="rows.length === 0">
                                        <td colspan="10" class="text-center prr-empty">
                                            <div class="data-table__state">
                                                <i class="fa fa-inbox fa-2x d-block mb-2" aria-hidden="true"></i>
                                                <span>{{ __('no_records_to_show') }}</span>
                                            </div>
                                        </td>
                                    </tr>
                                    <template v-else>
                                        <tr v-for="row in rows" :key="row.id">
                                            <td class="fw-semibold">{{ row.return_number }}</td>
                                            <td>{{ formatDate(row.created_at) }}</td>
                                            <td>#{{ row.pos_order_id }}</td>
                                            <td class="text-end">{{ row.total_quantity }} <small class="prr-muted">({{ row.items_count }})</small></td>
                                            <td><span class="figma-status-pill bg-primary text-uppercase">{{ methodName(row.refund_method) }}</span></td>
                                            <td>
                                                <span class="figma-status-pill" :class="row.restocked ? 'bg-success' : 'bg-secondary'">{{ row.restocked ? __('yes') : __('no') }}</span>
                                            </td>
                                            <td>{{ row.processed_by && row.processed_by.name ? row.processed_by.name : '-' }}</td>
                                            <td class="prr-reason" :title="row.reason || ''">{{ row.reason || '-' }}</td>
                                            <td class="text-end prr-neg">- {{ money(row.refund_amount) }}</td>
                                            <td class="text-center">
                                                <div class="d-inline-flex gap-2">
                                                    <button type="button" class="btn btn-sm prr-act" @click="openDetail(row)" v-b-tooltip.hover :title="__('view')" :aria-label="__('view') + ' ' + row.return_number">
                                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm prr-act" :disabled="printingId === row.id" @click="printReturn(row)" v-b-tooltip.hover :title="__('print', 'Print')" :aria-label="__('print', 'Print') + ' ' + row.return_number">
                                                        <i class="bi bi-printer" aria-hidden="true"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>

                        <div v-if="total > perPage" class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-3 py-3">
                            <table-count :current-page="currentPage" :per-page="perPage" :total-rows="total"></table-count>
                            <app-pagination v-model="currentPage" :total-rows="total" :per-page="perPage" align="end" class="figma-pagination mb-0"
                                @update:model-value="getRows"></app-pagination>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Return detail -->
        <b-modal ref="detailModal" size="lg" :title="detail ? detail.return_number : ''" no-footer scrollable>
            <div v-if="detailLoading" class="text-center py-4"><b-spinner small></b-spinner></div>
            <template v-else-if="detail">
                <div class="prr-meta mb-3">
                    <span><small>{{ __('date') }}</small>{{ formatDate(detail.created_at) }}</span>
                    <span><small>{{ __('pos_bill_no', 'Bill no.') }}</small>#{{ detail.pos_order_id }}<template v-if="detail.order_total_amount !== null"> · {{ money(detail.order_total_amount) }}</template></span>
                    <span><small>{{ __('refund_method', 'Refund method') }}</small>{{ methodName(detail.refund_method) }}</span>
                    <span><small>{{ __('pos_processed_by', 'Processed by') }}</small>{{ detail.processed_by && detail.processed_by.name ? detail.processed_by.name : '-' }}</span>
                    <span><small>{{ __('pos_restocked', 'Restocked') }}</small>{{ detail.restocked ? __('yes') : __('no') }}</span>
                </div>
                <div v-if="detail.reason" class="prr-note mb-3"><i class="bi bi-chat-left-text me-2" aria-hidden="true"></i>{{ detail.reason }}</div>
                <table class="table figma-order-table prr-table mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('item') }}</th>
                            <th class="text-end">{{ __('qty') }}</th>
                            <th class="text-end">{{ __('pos_unit_refund', 'Refund / unit') }}</th>
                            <th class="text-end">{{ __('refund', 'Refund') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="it in detail.items" :key="it.id">
                            <td>
                                <div class="fw-semibold">{{ it.product_name }}</div>
                                <small class="prr-muted"><template v-if="it.variant_name">{{ it.variant_name }}</template><template v-if="it.addon_names && it.addon_names.length"> · + {{ it.addon_names.join(', ') }}</template></small>
                            </td>
                            <td class="text-end">{{ it.quantity }}</td>
                            <td class="text-end">{{ money(it.unit_refund) }}</td>
                            <td class="text-end">{{ money(it.total_refund) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="prr-total">
                            <td colspan="3">{{ __('pos_total_refunded', 'Total refunded') }}</td>
                            <td class="text-end">{{ money(detail.refund_amount) }}</td>
                        </tr>
                    </tfoot>
                </table>
                <div class="d-flex justify-content-end mt-3">
                    <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" :disabled="printingId === detail.id" @click="printReturn(detail)">
                        <i class="bi bi-printer" aria-hidden="true"></i>{{ __('pos_print_receipt', 'Print receipt') }}
                    </button>
                </div>
            </template>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';
import ExportMenu from '../../components/ExportMenu.vue';
import { fetchAllPages, cappedNotice } from '../../utils/fetchAllPages';

export default {
    name: 'PosReturnsReport',
    components: { ExportMenu },
    data() {
        return {
            isLoading: false,
            rows: [],
            total: 0,
            currentPage: 1,
            perPage: 20,
            search: '',
            refundMethod: 'all',
            maxDate: new Date(),
            dateRange: { startDate: moment().startOf('month').toDate(), endDate: moment().endOf('day').toDate() },
            summary: { returns: 0, refund_total: 0, items_returned: 0, restocked: 0, by_method: {} },
            detail: null,
            detailLoading: false,
            printingId: null,
        };
    },
    computed: {
        methodOptions() {
            return [
                { id: 'all', name: this.__('all', 'All') },
                { id: 'cash', name: this.__('cash', 'Cash') },
                { id: 'card', name: this.__('card', 'Card') },
                { id: 'upi', name: this.__('upi', 'UPI') },
            ];
        },
    },
    mounted() {
        this.getRows();
    },
    methods: {
        reload() {
            this.currentPage = 1;
            this.getRows();
        },
        /** Filters of the list (also used by the export). */
        filterParams() {
            const params = {};
            if (this.dateRange && this.dateRange.startDate) params.from = moment(this.dateRange.startDate).format('YYYY-MM-DD');
            if (this.dateRange && this.dateRange.endDate) params.to = moment(this.dateRange.endDate).format('YYYY-MM-DD');
            if (this.refundMethod && this.refundMethod !== 'all') params.refund_method = this.refundMethod;
            if (String(this.search || '').trim()) params.search = String(this.search).trim();
            return params;
        },
        /** Export (shared ExportMenu): every return matching the filters, not only this page. */
        async exportData(format) {
            const { rows, capped } = await fetchAllPages(this.$sellerApiUrl + '/pos_reports/returns', this.filterParams());
            if (capped) toastr.warning(cappedNotice());
            const raw = format === 'xlsx';
            return {
                columns: [__('pos_return_no', 'Return no.'), __('date'), __('pos_bill_no', 'Bill no.'), __('qty'), __('items'),
                    __('refund_method', 'Refund method'), __('pos_restocked', 'Restocked'), __('pos_processed_by', 'Processed by'),
                    __('reason', 'Reason'), __('refund', 'Refund')],
                rows: rows.map(r => [r.return_number, this.formatDate(r.created_at), '#' + r.pos_order_id, r.total_quantity, r.items_count,
                    this.methodName(r.refund_method), r.restocked ? __('yes') : __('no'), (r.processed_by && r.processed_by.name) || '',
                    r.reason || '', raw ? Number(r.refund_amount) || 0 : this.$currency + this.$money(r.refund_amount)]),
            };
        },
        /** One page of returns; an older answer (slow search / filter) never replaces a newer one. */
        getRows() {
            const req = this.listReq = (this.listReq || 0) + 1;
            const params = { page: this.currentPage, per_page: this.perPage, ...this.filterParams() };
            this.isLoading = true;
            axios.get(this.$sellerApiUrl + '/pos_reports/returns', { params }).then(({ data }) => {
                if (req !== this.listReq) return;
                if (data && data.status === 1) {
                    this.rows = Array.isArray(data.data) ? data.data : [];
                    this.total = Number(data.total) || 0;
                    if (data.summary) this.summary = data.summary;
                } else {
                    this.rows = [];
                    this.total = 0;
                    if (data && data.message) this.showError(data.message);
                }
            }).catch(e => {
                if (req === this.listReq) this.showError((e.response && e.response.data && e.response.data.message) || __('something_went_wrong', 'Something went wrong'));
            }).finally(() => { if (req === this.listReq) this.isLoading = false; });
        },
        openDetail(row) {
            this.detail = { ...row, items: [] };
            this.detailLoading = true;
            this.$refs.detailModal.show();
            axios.get(this.$sellerApiUrl + '/pos_reports/returns/' + row.id).then(({ data }) => {
                if (data && data.status === 1) this.detail = data.data;
                else this.showError((data && data.message) || __('pos_return_not_found', 'Return not found'));
            }).catch(e => this.showError((e.response && e.response.data && e.response.data.message) || __('pos_return_not_found', 'Return not found')))
                .finally(() => { this.detailLoading = false; });
        },
        /**
         * Printable return receipt (short-lived signed link), opened in a new tab for printing. The tab opens on the click
         * itself (before the link is fetched), so pop-up blockers allow it; it closes again when the link cannot be made.
         */
        printReturn(row) {
            this.printingId = row.id;
            const win = window.open('', '_blank');
            if (win) {
                try { win.opener = null; } catch (e) { /* cross-window rules */ }
                try { win.document.title = __('pos_print_receipt', 'Print receipt'); win.document.body.textContent = __('loading', 'Loading…'); } catch (e) { /* blank tab */ }
            }
            const fail = (msg) => {
                if (win && !win.closed) win.close();
                this.showError(msg || __('could_not_open_the_invoice', 'Could not open the invoice'));
            };
            axios.get(this.$sellerApiUrl + '/pos_reports/returns/invoice_link/' + row.id).then(({ data }) => {
                const url = data && data.status === 1 ? (data.data && (data.data.url || data.data.invoice_url || data.data)) : null;
                if (!url || typeof url !== 'string') { fail(data && data.message); return; }
                if (win && !win.closed) win.location.href = url;
                else if (!window.open(url, '_blank', 'noopener')) fail(__('pos_popup_blocked', 'The browser blocked the new tab. Allow pop-ups for this site and try again.'));
            }).catch(e => fail(e.response && e.response.data && e.response.data.message)).finally(() => { this.printingId = null; });
        },
        byMethod(key) {
            return Number(this.summary && this.summary.by_method && this.summary.by_method[key]) || 0;
        },
        methodName(id) {
            return { cash: __('cash', 'Cash'), card: __('card', 'Card'), upi: __('upi', 'UPI') }[id] || id || '-';
        },
        money(v) {
            return this.$currency + ' ' + this.$money(Number(v) || 0);
        },
        formatDate(v) {
            return v ? moment(v).format('DD MMM YYYY, hh:mm A') : '-';
        },
    },
};
</script>

<style scoped>
.prr-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.prr-card {
    display: flex; align-items: center; gap: 12px; padding: 14px 16px;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg);
}
.prr-card small { display: block; font-size: 12px; color: var(--ui-text-muted); }
.prr-card strong { display: block; font-size: 20px; line-height: 1.2; color: var(--ui-heading); }
.prr-split { display: block; margin-top: 2px; font-size: 11.5px; color: var(--ui-text-muted); }
.prr-card-icon {
    width: 42px; height: 42px; flex: none; display: inline-flex; align-items: center; justify-content: center; border-radius: 12px;
    background: var(--ui-primary-soft); color: var(--theme-primary-600); font-size: 19px;
}
.prr-card-icon i, .prr-act i { line-height: 1; }
.prr-card-icon i::before, .prr-act i::before { vertical-align: 0; }
.prr-card-icon.is-neg { background: color-mix(in srgb, var(--theme-error-500) 12%, var(--ui-surface)); color: var(--theme-error-500); }
.prr-card-icon.is-ok { background: color-mix(in srgb, var(--theme-success-500) 12%, var(--ui-surface)); color: var(--theme-success-500); }
.prr-table th, .prr-table td { white-space: nowrap; vertical-align: middle; color: var(--ui-text); border-color: var(--ui-border); }
.prr-table thead th { background: var(--ui-surface-muted); color: var(--ui-heading); }
.prr-reason { max-width: 220px; overflow: hidden; text-overflow: ellipsis; }
.prr-muted { color: var(--ui-text-muted) !important; }
.prr-neg { color: var(--theme-error-500) !important; font-weight: 600; }
.prr-empty { color: var(--ui-text-muted) !important; padding: 32px 16px !important; }
.prr-empty i { font-size: 28px; color: var(--ui-text-subtle); }
.prr-act {
    width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; padding: 0;
    border: 1px solid var(--ui-border-strong); border-radius: 8px; background: var(--ui-surface); color: var(--ui-text);
}
.prr-act:hover:not(:disabled) { border-color: var(--theme-primary-500); color: var(--theme-primary-600); }
.prr-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
.prr-meta span { padding: 8px 12px; border: 1px solid var(--ui-border); border-radius: 10px; background: var(--ui-surface-muted); color: var(--ui-heading); font-weight: 600; font-size: 13px; }
.prr-meta small { display: block; font-weight: 500; font-size: 11.5px; color: var(--ui-text-muted); }
.prr-note { padding: 10px 12px; border: 1px solid var(--ui-border); border-radius: 10px; color: var(--ui-text); background: var(--ui-surface); }
.prr-total td { font-weight: 700; color: var(--ui-heading); background: var(--ui-surface-muted); border-top: 1px solid var(--ui-border-strong); }
</style>
