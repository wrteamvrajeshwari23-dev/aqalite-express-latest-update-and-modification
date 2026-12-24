<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('sales_reports')" :home-to="panelPath('/dashboard')" :spacing="isAdminPanel ? undefined : 'mb-2'" />
            <section class="section mt-3">
                <div class="row g-3 mb-3 report-kpis justify-content-start">
                    <!-- Admin (ADMIN-93): revenue (incl. tax) - tax = net revenue; margin = net - cost. -->
                    <template v-if="isAdminPanel">
                        <div class="col-6 col-md-4 col-xl">
                            <div class="figma-kpi-card-v2 w-100">
                                <div class="figma-kpi-icon-v2 bg-stat-blue"><i class="bi bi-cash-stack"></i></div>
                                <div class="figma-kpi-content-v2">
                                    <span class="figma-kpi-label-v2">{{ __('revenue_incl_tax', 'Revenue (incl. tax)') }}</span>
                                    <span class="figma-kpi-value-v2">{{ $currency }} {{ $money(total_revenue) }}</span>
                                </div>
                            </div>
                        </div>
                        <template v-if="salesReports.length > 0">
                            <div class="col-6 col-md-4 col-xl">
                                <div class="figma-kpi-card-v2 w-100">
                                    <div class="figma-kpi-icon-v2 bg-stat-blue"><i class="bi bi-receipt"></i></div>
                                    <div class="figma-kpi-content-v2">
                                        <span class="figma-kpi-label-v2">{{ __('tax', 'Tax') }}</span>
                                        <span class="figma-kpi-value-v2">{{ $currency }} {{ $money(total_tax) }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-xl">
                                <div class="figma-kpi-card-v2 w-100">
                                    <div class="figma-kpi-icon-v2 bg-stat-green"><i class="bi bi-graph-up"></i></div>
                                    <div class="figma-kpi-content-v2">
                                        <span class="figma-kpi-label-v2">{{ __('net_revenue_excl_tax', 'Net revenue (excl. tax)') }}</span>
                                        <span class="figma-kpi-value-v2">{{ $currency }} {{ $money(total_net) }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-xl">
                                <div class="figma-kpi-card-v2 w-100">
                                    <div class="figma-kpi-icon-v2 bg-stat-orange"><i class="bi bi-box-seam"></i></div>
                                    <div class="figma-kpi-content-v2">
                                        <span class="figma-kpi-label-v2">{{ __('total_cost') }}</span>
                                        <span class="figma-kpi-value-v2">{{ $currency }} {{ $money(total_cost) }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-xl">
                                <div class="figma-kpi-card-v2 w-100">
                                    <div class="figma-kpi-icon-v2" :class="total_margin >= 0 ? 'bg-stat-green' : 'bg-stat-red'"><i class="bi bi-wallet2"></i></div>
                                    <div class="figma-kpi-content-v2">
                                        <span class="figma-kpi-label-v2">{{ __('total_margin') }}</span>
                                        <span class="figma-kpi-value-v2">{{ $currency }} {{ $money(total_margin) }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-xl">
                                <div class="figma-kpi-card-v2 w-100">
                                    <div class="figma-kpi-icon-v2" :class="overall_margin_pct >= 0 ? 'bg-stat-green' : 'bg-stat-red'"><i class="bi bi-percent"></i></div>
                                    <div class="figma-kpi-content-v2">
                                        <span class="figma-kpi-label-v2">{{ __('overall_margin_pct') }}</span>
                                        <span class="figma-kpi-value-v2">{{ overall_margin_pct }}%</span>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </template>
                    <!-- Seller / delivery boy: total of every row in the period (the API's final_total_sum) -->
                    <div v-else class="col-12 col-md-4 col-xl-3 kpi-col-full-phone">
                        <div class="figma-kpi-card-v2 w-100">
                            <div class="figma-kpi-icon-v2 bg-stat-green"><i class="bi bi-cash-stack"></i></div>
                            <div class="figma-kpi-content-v2">
                                <span class="figma-kpi-label-v2">{{ __('total_amount') }}</span>
                                <span class="figma-kpi-value-v2">{{ $currency }} {{ $money(final_total_sum) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <!-- Admin: the API searches every page. Seller / delivery boy: their API has no search, so this
                                     filters the rows of the loaded page only. -->
                                <search-box v-if="isAdminPanel" v-model="filter" @input="onSearch" type="search" />
                                <search-box v-else v-model="filter" :placeholder="__('filter_this_page', 'Filter this page')"
                                    :aria-label="__('filter_this_page', 'Filter this page')" :debounce="0" />
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                    <base-icon name="Funnel" width="24" height="24" useCurrentColor />
                                    <span>{{ __('filters', 'Filters') }}</span>
                                    <i class="bi ms-1" :class="showFilters ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                </button>
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2" v-b-tooltip.hover :title="__('refresh')"
                                    @click="getSalesReports()">
                                    <i class="fa fa-refresh" aria-hidden="true"></i>
                                    <span>{{ __('refresh', 'Refresh') }}</span>
                                </button>
                                <ExportMenu :load="exportData" :filename="isAdminPanel ? 'sales_report' : 'sales_reports'" :title="__('sales_reports', 'Sales Reports')"
                                    :disabled="!totalRows || !!loadError" />
                            </div>
                        </div>

                        <b-collapse v-model="showFilters">
                            <div class="figma-filter-section">
                                <div class="row g-4">
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('date_range', 'Date Range') }}</label>
                                            <div class="modern-datepicker-container">
                                                <AppDateRange v-model="dateRange" :max-date="maxDate" @change="getSalesReports" />
                                            </div>
                                        </div>
                                    </div>
                                    <div v-if="isAdminPanel" class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('select_seller') }}</label>
                                            <AppSelect v-model="seller" @change="getSalesReports()" :allow-empty="false"
                                                :options="[{ id: '', name: __('select_seller') }, ...(sellers || []).map(s => ({ id: s.id, name: s.name }))]" />
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ isAdminPanel ? __('select_category') : __('category', 'Category') }}</label>
                                            <AppSelect v-model="category" @change="getSalesReports()" :allow-empty="false"
                                                :options="[{ id: '', name: __('select_category', 'Select Category') }, ...(categories || []).map(c => ({ id: c.id, name: c.name }))]" />
                                        </div>
                                    </div>
                                    <template v-if="isAdminPanel">
                                        <div class="col-md-4">
                                            <div class="figma-filter-group">
                                                <label class="figma-filter-label">{{ __('select_delivery_boys') }}</label>
                                                <AppSelect v-model="deliveryBoy" @change="getSalesReports()" :allow-empty="false"
                                                    :options="[{ id: '', name: __('select_delivery_boys') }, ...(deliveryBoys || []).map(d => ({ id: d.id, name: d.name }))]" />
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="figma-filter-group">
                                                <label class="figma-filter-label">{{ __('payment_type') }}</label>
                                                <AppSelect v-model="payment_type" @change="getSalesReports()" :allow-empty="false"
                                                    :options="[{ id: '', name: __('payment_type') }, { id: 1, name: __('cod') }, { id: 2, name: __('online') }]" />
                                            </div>
                                        </div>
                                    </template>
                                    <div class="col-md-4 d-flex align-items-end">
                                        <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="clearFilters">
                                            <i class="fa fa-eraser" aria-hidden="true"></i>
                                            <span>{{ __('clear', 'Clear') }}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </b-collapse>

                        <data-table :items="salesReports" :fields="fields"
                                :filter="filter" :server-search="isAdminPanel" :no-local-sorting="isAdminPanel"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" @sort-changed="onSortChanged"
                                :busy="isLoading" :empty-filtered-text="__('no_records_matching_your_request')"
                                :total-rows="totalRows" :current-page="currentPage" @update:current-page="onPageChange"
                                :per-page="perPage" @update:per-page="onPerPageChange" :page-options="pageOptions">
                                <template #head()="data">
                                    <span class="figma-th">{{ data.label }}</span>
                                </template>
                                <template #empty>
                                    <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                        :text="loadError" :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="fetchPage()" />
                                    <empty-state v-else-if="isAdminPanel" icon="bar-chart" compact :title="__('no_records_to_show')" />
                                    <empty-state v-else icon="bar-chart" compact :title="__('no_sales_in_range', 'No sales in this period')"
                                        :text="__('no_sales_in_range_text', 'Try a wider date range.')" />
                                </template>
                                <template #cell(created_at)="row">
                                    {{ $dateTime(row.item.created_at) }}
                                </template>
                                <!-- Margin % cell: colour-coded -->
                                <template #cell(margin_pct)="row">
                                    <span :class="row.item.margin_pct >= 0 ? 'text-success fw-semibold' : 'text-danger fw-semibold'">
                                        {{ row.item.margin_pct }}%
                                    </span>
                                </template>
                                <!-- Margin amount cell: colour-coded -->
                                <template #cell(margin_amount)="row">
                                    <span :class="row.item.margin_amount >= 0 ? 'text-success' : 'text-danger'">
                                        {{ $money(row.item.margin_amount) }}
                                    </span>
                                </template>
                                <template #cell(cost_price)="row">
                                    {{ $money(row.item.cost_price) }}
                                </template>
                                <template #cell(cost_total)="row">
                                    {{ $money(row.item.cost_total) }}
                                </template>
                        </data-table>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
<script>
import moment from "moment";
import ExportMenu from "../../components/ExportMenu.vue";
import PanelContext from "../../mixins/PanelContext";

/**
 * Sales report, one page for every panel (PanelContext). Each panel keeps its own endpoint and params:
 *   admin         $apiUrl/sales_reports: seller / category / delivery boy / payment filters, server search + sort,
 *                 revenue / tax / cost / margin KPIs and columns
 *   seller        $sellerApiUrl/sales_reports       (startDate, endDate, seller, category, page, per_page)
 *   delivery boy  $deliveryBoyApiUrl/sales_reports  (same params; opens on the last 30 days)
 * Seller / delivery boy: their APIs have no search or sort, so the search box filters and sorts the loaded page.
 */
export default {
    name: "range_dates",
    mixins: [PanelContext],
    components: { ExportMenu },
    data: function () {
        const path = (this.$route && this.$route.path) || '';
        const rider = /^\/delivery_boy(\/|$)/.test(path);
        const admin = !rider && !/^\/seller(\/|$)/.test(path);
        // the delivery boy page always opened on the last 30 days
        let startDate = null;
        let endDate = null;
        if (rider) {
            startDate = new Date();
            endDate = new Date();
            startDate.setDate(startDate.getDate() - 30);
        }
        return {
            showFilters: false,
            dateRange: { startDate, endDate },
            maxDate: new Date(),
            seller: "",
            category: "",
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: admin ? 'id' : '',
            sortDesc: admin,
            filter: '',
            searchTimer: null,
            isLoading: false,
            loadError: '',
            salesReports: [],
            total_revenue: 0,
            total_tax: 0,
            total_net: 0,
            total_cost: 0,
            total_margin: 0,
            overall_margin_pct: 0,
            final_total_sum: 0,
            sellers: null,
            categories: null,
            deliveryBoy: '',
            deliveryBoys: '',
            payment_type: '',
        }
    },
    computed: {
        fields() {
            const cur = ' (' + this.$currency + ')';
            const money = (v) => window.$money(v);
            if (!this.isAdminPanel) {
                return [
                    { key: 'id', label: __('order_item_id', 'Order Item ID'), sortable: true, sortDirection: 'desc' },
                    { key: 'user_name', label: __('user'), sortable: true, class: 'text-center' },
                    { key: 'product_name', label: __('product'), sortable: true, class: 'text-center' },
                    { key: 'mobile', label: __('mobile'), sortable: true, class: 'text-center' },
                    // seller rows: the seller's own line (sub_total); delivery boy rows: the order total (final_total)
                    { key: this.isSellerPanel ? 'sub_total' : 'final_total', label: __('total') + cur, sortable: true, class: 'text-center', formatter: money },
                    { key: 'added_date', label: __('date'), sortable: true, class: 'text-center' },
                ];
            }
            return [
                { key: 'id', label: __('order_item_id'), sortable: true, sortDirection: 'desc' },
                { key: 'user_name', label: __('user'), sortable: true, class: 'text-center' },
                { key: 'product_name', label: __('product'), sortable: true, class: 'text-center' },
                { key: 'mobile', label: __('mobile'), sortable: true, class: 'text-center' },
                { key: 'quantity', label: __('quantity'), sortable: true, class: 'text-center' },
                { key: 'sub_total', label: __('revenue_incl_tax', 'Revenue (incl. tax)') + cur, sortable: true, class: 'text-center', formatter: money },
                { key: 'tax_total', label: __('tax', 'Tax') + cur, sortable: true, class: 'text-center', formatter: money },
                { key: 'net_revenue', label: __('net_revenue_excl_tax', 'Net revenue (excl. tax)') + cur, sortable: true, class: 'text-center', formatter: money },
                { key: 'cost_price', label: __('cost_price') + cur, sortable: true, class: 'text-center' },
                { key: 'cost_total', label: __('cost_total') + cur, sortable: true, class: 'text-center' },
                { key: 'margin_amount', label: __('margin_amount') + cur, sortable: true, class: 'text-center' },
                { key: 'margin_pct', label: __('margin_pct'), sortable: true, class: 'text-center' },
                { key: 'added_date', label: __('date'), sortable: true, class: 'text-center' }
            ];
        },
        reportUrl() {
            return this.panelApi + '/sales_reports';
        },
    },
    created: function () {
        this.getSalesReports();
    },
    methods: {
        // Any filter change starts again from page 1; page / sort / search changes call fetchPage().
        getSalesReports() {
            this.currentPage = 1;
            this.fetchPage();
        },
        onPageChange(page) {
            this.currentPage = page;
            this.fetchPage();
        },
        onPerPageChange(value) {
            this.perPage = value;
            this.getSalesReports();
        },
        // Admin sorts on the server; the seller / delivery boy table sorts the loaded page itself.
        onSortChanged(ctx) {
            if (!this.isAdminPanel) return;
            this.sortBy = ctx.sortBy || 'id';
            this.sortDesc = ctx.sortBy ? ctx.sortDesc : true;
            this.getSalesReports();
        },
        onSearch() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => this.getSalesReports(), 400);
        },
        clearFilters() {
            this.dateRange = { startDate: null, endDate: null };
            this.seller = '';
            this.category = '';
            this.deliveryBoy = '';
            this.payment_type = '';
            this.getSalesReports();
        },
        // Filters (and for admin: search + sort) of the list, the same params each panel's API took before.
        requestParams() {
            const params = {
                "startDate": (this.dateRange.startDate != null) ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                "endDate": (this.dateRange.endDate != null) ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                "seller": this.seller,
                "category": this.category,
            };
            if (this.isAdminPanel) {
                Object.assign(params, {
                    "deliveryBoy": this.deliveryBoy,
                    "payment_type": this.payment_type,
                    "search": this.filter || "",
                    "sort_by": this.sortBy,
                    "sort_desc": this.sortDesc ? 1 : 0
                });
            }
            return params;
        },
        // Every row matching the filters (all pages), for the export menu. The seller / delivery boy APIs page at most 100.
        async exportData() {
            const all = [];
            const perPage = this.isAdminPanel ? 200 : 100;
            for (let page = 1; page <= 100; page++) {
                const res = await axios.get(this.reportUrl, { params: { ...this.requestParams(), page, per_page: perPage } });
                const d = (res.data && res.data.data) || {};
                const rows = Array.isArray(d.salesReports) ? d.salesReports : [];
                all.push(...rows);
                const total = this.isAdminPanel ? d.total_rows : res.data.total;
                if (rows.length < perPage || all.length >= (Number(total) || 0)) break;
            }
            return {
                columns: this.fields.map(f => f.label),
                rows: all.map(r => this.fields.map(f => (!this.isAdminPanel && f.formatter ? f.formatter(r[f.key]) : (r[f.key] ?? '')))),
            };
        },
        fetchPage() {
            this.isLoading = true;
            this.loadError = '';
            const params = { ...this.requestParams(), "page": this.currentPage, "per_page": this.perPage };
            axios.get(this.reportUrl, { params }).then((response) => {
                const data = (response.data && response.data.data) || {};
                this.sellers = data.sellers;
                this.categories = data.categories;
                this.salesReports = data.salesReports || [];
                if (this.isAdminPanel) {
                    this.deliveryBoys = data.deliveryBoys;
                    this.total_revenue = data.total_revenue || 0;
                    this.total_tax = data.total_tax || 0;
                    this.total_net = data.total_net || 0;
                    this.total_cost = data.total_cost || 0;
                    this.total_margin = data.total_margin || 0;
                    this.overall_margin_pct = data.overall_margin_pct || 0;
                    this.totalRows = Number(data.total_rows) || 0;
                } else {
                    this.final_total_sum = data.final_total_sum || 0;
                    this.totalRows = Number(response.data.total) || 0;
                }
            }).catch((error) => {
                this.salesReports = [];
                this.totalRows = 0;
                this.loadError = (error && error.response && error.response.data && error.response.data.message)
                    || (error && error.message) || this.__('something_went_wrong', 'Something went wrong!');
                this.showError(this.loadError);
            }).finally(() => {
                this.isLoading = false;
            });
        },
    }
};
</script>
