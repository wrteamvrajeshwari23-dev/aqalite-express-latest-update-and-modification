<template>
    <!-- Seller: POS sales per login (the seller itself and each seller user) for a date range. -->
    <div>
        <div class="page-heading">
            <page-header :title="__('pos_sales_by_user', 'POS sales by user')" home-to="/seller/dashboard" spacing="mb-2" />

            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="figma-filter-section">
                            <div class="row g-3 align-items-end">
                                <div class="col-md-5 col-lg-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('search') }}</label>
                                        <search-box v-model="search" :debounce="300" container-class="w-100" :placeholder="__('search_user_or_role', 'User or role')" />
                                    </div>
                                </div>
                                <div class="col-md-5 col-lg-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('date_range') }}</label>
                                        <AppDateRange v-model="dateRange" :max-date="maxDate" :clearable="false" @change="getReport" />
                                    </div>
                                </div>
                                <div class="col-md-2 col-lg-4 d-flex justify-content-md-end">
                                    <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getReport()" v-b-tooltip.hover :title="__('refresh')">
                                        <i class="fa fa-refresh"></i>
                                        <span>{{ __('refresh') }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive mb-0">
                            <table class="table figma-order-table pos-opr-table mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ __('user', 'User') }}</th>
                                        <th class="text-end">{{ __('orders') }}</th>
                                        <th class="text-end">{{ __('gross_sales', 'Gross sales') }}</th>
                                        <th class="text-end">{{ __('cash') }}</th>
                                        <th class="text-end">{{ __('card') }}</th>
                                        <th class="text-end">{{ __('upi') }}</th>
                                        <th class="text-end">{{ __('returns', 'Returns') }}</th>
                                        <th class="text-end">{{ __('returns_amount', 'Returns amount') }}</th>
                                        <th class="text-end">{{ __('net_sales', 'Net sales') }}</th>
                                        <th class="text-end">{{ __('registers_opened', 'Registers opened') }}</th>
                                        <th class="text-end">{{ __('cash_difference', 'Cash difference') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="isLoading">
                                        <td colspan="11" class="p-0"><skeleton-table :columns="11"></skeleton-table></td>
                                    </tr>
                                    <tr v-else-if="shownRows.length === 0">
                                        <td colspan="11" class="p-0">
                                            <empty-state v-if="search && rows.length" icon="search" compact :title="__('no_matches', 'No matches')"
                                                :text="__('try_other_search_or_filters', 'Try another search or filter.')"
                                                :action-label="__('clear_search', 'Clear search')" @action="search = ''" />
                                            <empty-state v-else icon="people" compact :title="__('no_records_to_show')"
                                                :text="__('pos_users_report_empty_text', 'POS sales of you and your seller users show here for the chosen dates.')" />
                                        </td>
                                    </tr>
                                    <template v-else>
                                        <tr v-for="row in shownRows" :key="row.admin_id">
                                            <td>
                                                <div class="fw-semibold">{{ row.name || '-' }}</div>
                                                <span class="figma-status-pill" :class="row.type === 'seller' ? 'bg-primary' : 'bg-info'">
                                                    {{ row.type === 'seller' ? __('seller') : (row.role_name || __('seller_user', 'Seller user')) }}
                                                </span>
                                                <span v-if="row.type !== 'seller' && Number(row.status) !== 1" class="figma-status-pill bg-danger ms-1">{{ __('disabled', 'Disabled') }}</span>
                                            </td>
                                            <td class="text-end">{{ row.orders_count || 0 }}</td>
                                            <td class="text-end">{{ money(row.gross_sales) }}</td>
                                            <td class="text-end">{{ money(method(row, 'cash')) }}</td>
                                            <td class="text-end">{{ money(method(row, 'card')) }}</td>
                                            <td class="text-end">{{ money(method(row, 'upi')) }}</td>
                                            <td class="text-end">{{ row.returns_count || 0 }}</td>
                                            <td class="text-end">
                                                <span v-if="Number(row.returns_amount) > 0" class="pos-opr-minus">- {{ money(row.returns_amount) }}</span>
                                                <span v-else>{{ money(0) }}</span>
                                            </td>
                                            <td class="text-end fw-semibold">{{ money(row.net_sales) }}</td>
                                            <td class="text-end">{{ row.registers_opened || 0 }}</td>
                                            <td class="text-end"><span :class="diffClass(row.cash_difference)">{{ signed(row.cash_difference) }}</span></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot v-if="!isLoading && shownRows.length">
                                    <tr class="pos-opr-total">
                                        <td>{{ __('total') }}</td>
                                        <td class="text-end">{{ totals.orders_count }}</td>
                                        <td class="text-end">{{ money(totals.gross_sales) }}</td>
                                        <td class="text-end">{{ money(totals.cash) }}</td>
                                        <td class="text-end">{{ money(totals.card) }}</td>
                                        <td class="text-end">{{ money(totals.upi) }}</td>
                                        <td class="text-end">{{ totals.returns_count }}</td>
                                        <td class="text-end">{{ totals.returns_amount > 0 ? '- ' : '' }}{{ money(totals.returns_amount) }}</td>
                                        <td class="text-end">{{ money(totals.net_sales) }}</td>
                                        <td class="text-end">{{ totals.registers_opened }}</td>
                                        <td class="text-end"><span :class="diffClass(totals.cash_difference)">{{ signed(totals.cash_difference) }}</span></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';

export default {
    name: 'PosUsersReport',
    data() {
        return {
            isLoading: false,
            rows: [],
            search: '',
            maxDate: new Date(),
            dateRange: { startDate: moment().startOf('day').toDate(), endDate: moment().endOf('day').toDate() },
        };
    },
    computed: {
        /** One row per login (the seller and its seller users), so the search filters in the browser; totals follow it. */
        shownRows() {
            const q = String(this.search || '').trim().toLowerCase();
            if (!q) return this.rows;
            return this.rows.filter(r => [r.name, r.role_name, r.type === 'seller' ? this.__('seller', 'Seller') : '']
                .some(v => String(v || '').toLowerCase().includes(q)));
        },
        totals() {
            const t = { orders_count: 0, gross_sales: 0, cash: 0, card: 0, upi: 0, returns_count: 0, returns_amount: 0, net_sales: 0, registers_opened: 0, cash_difference: 0 };
            this.shownRows.forEach(r => {
                t.orders_count += Number(r.orders_count) || 0;
                t.gross_sales += Number(r.gross_sales) || 0;
                t.cash += this.method(r, 'cash');
                t.card += this.method(r, 'card');
                t.upi += this.method(r, 'upi');
                t.returns_count += Number(r.returns_count) || 0;
                t.returns_amount += Number(r.returns_amount) || 0;
                t.net_sales += Number(r.net_sales) || 0;
                t.registers_opened += Number(r.registers_opened) || 0;
                t.cash_difference += Number(r.cash_difference) || 0;
            });
            return t;
        },
    },
    mounted() {
        this.getReport();
    },
    methods: {
        getReport() {
            const today = moment().format('YYYY-MM-DD');
            const start = this.dateRange && this.dateRange.startDate ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : today;
            const end = this.dateRange && this.dateRange.endDate ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : start;
            // An older answer (dates changed quickly) never replaces a newer one.
            const req = this.reportReq = (this.reportReq || 0) + 1;
            this.isLoading = true;
            axios.get(this.$sellerApiUrl + '/pos/reports/users', { params: { from: start, to: end } }).then(({ data }) => {
                if (req !== this.reportReq) return;
                if (data && data.status === 1) {
                    this.rows = (data.data && Array.isArray(data.data.rows)) ? data.data.rows : [];
                } else {
                    this.rows = [];
                    if (data && data.message) this.showError(data.message);
                }
            }).catch(e => {
                if (req !== this.reportReq) return;
                this.showError((e.response && e.response.data && e.response.data.message) || e.message);
            }).finally(() => {
                if (req === this.reportReq) this.isLoading = false;
            });
        },
        method(row, key) {
            return Number(row && row.sales_by_method && row.sales_by_method[key]) || 0;
        },
        money(v) {
            return this.$currency + ' ' + this.$money(Number(v) || 0);
        },
        signed(v) {
            const n = Number(v) || 0;
            return (n > 0 ? '+ ' : n < 0 ? '- ' : '') + this.money(Math.abs(n));
        },
        diffClass(v) {
            const n = Number(v) || 0;
            return n > 0 ? 'pos-opr-plus' : (n < 0 ? 'pos-opr-minus' : 'pos-opr-muted');
        },
    },
};
</script>

<style scoped>
.pos-opr-table th,
.pos-opr-table td {
    white-space: nowrap;
    vertical-align: middle;
    color: var(--ui-text);
    border-color: var(--ui-border);
}

.pos-opr-table thead th {
    background: var(--ui-surface-muted);
    color: var(--ui-heading);
}

.pos-opr-total td {
    font-weight: 700;
    color: var(--ui-heading);
    background: var(--ui-surface-muted);
    border-top: 1px solid var(--ui-border-strong);
}

.pos-opr-plus {
    color: var(--theme-success-500);
    font-weight: 600;
}

.pos-opr-minus {
    color: var(--theme-error-500);
    font-weight: 600;
}

.pos-opr-muted {
    color: var(--ui-text-muted);
}
</style>
