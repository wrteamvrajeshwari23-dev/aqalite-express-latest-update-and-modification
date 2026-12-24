<template>
    <div>
        <div class="page-heading">
            <page-header :title="tr('pos_orders_report', 'POS Orders Report')" :home-to="panelPath('/dashboard')"
                :spacing="isAdminPanel ? undefined : 'mb-2'" />
            <section class="section">
                <div class="row g-3 mb-3 report-kpis justify-content-start">
                    <div class="col-6 col-md-4 col-xl-3">
                        <div class="figma-kpi-card-v2 w-100">
                            <div class="figma-kpi-icon-v2" :class="isAdminPanel ? 'bg-stat-blue' : 'bg-stat-green'"><i class="bi bi-receipt"></i></div>
                            <div class="figma-kpi-content-v2">
                                <span class="figma-kpi-label-v2">{{ __('total_amount') }}</span>
                                <span class="figma-kpi-value-v2">{{ $currency }} {{ $money(totalAmount) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <!-- Admin: the whole list is loaded and searched here. Seller: the API searches bill no.,
                                     customer and mobile over every page. -->
                                <search-box v-if="isAdminPanel" id="filter-input" v-model="filter" type="search" @input="onLocalSearch" />
                                <search-box v-else v-model="filter" :debounce="350" :placeholder="__('pos_report_search', 'Search bill no., customer or mobile')"
                                    @update:model-value="getPosOrders()" />
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                    <base-icon name="Funnel" width="24" height="24" useCurrentColor />
                                    <span>{{ __('filters') }}</span>
                                    <i class="bi ms-1" :class="showFilters ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                </button>
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2 btn_refresh" v-b-tooltip.hover
                                    :title="__('refresh')" @click="getPosOrders()">
                                    <i class="fa fa-refresh" aria-hidden="true"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                                <ExportMenu :load="exportData" filename="pos_report" :title="__('pos_reports', 'POS Reports')"
                                    :disabled="!rowCount" />
                            </div>
                        </div>

                        <b-collapse v-model="showFilters">
                            <div class="figma-filter-section">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ tr('from_and_to_date', 'From & To Date') }}</label>
                                            <AppDateRange v-model="dateRange" :max-date="maxDate" @change="getPosOrders" />
                                        </div>
                                    </div>
                                    <div v-if="isAdminPanel" class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ tr('store', 'Store') }}</label>
                                            <AppSelect v-model="selectedStore" :options="storeOptions" label-key="text" track-by="value"
                                                :allow-empty="false" :placeholder="tr('all_stores', 'All Stores')" @change="getPosOrders" />
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ tr('payment_method', 'Payment Method') }}</label>
                                            <AppSelect v-model="selectedPaymentMethod" :options="paymentMethodOptions" label-key="text" track-by="value"
                                                :allow-empty="false" :placeholder="tr('all_payment_methods', 'All Payment Methods')" @change="getPosOrders" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </b-collapse>

                        <div class="table-responsive mb-0">
                            <table class="table figma-table mb-0">
                                <thead>
                                    <tr>
                                        <!-- Seller: sorted by the server (every page, and the export). Admin: newest first. -->
                                        <th v-for="col in columns" :key="col.key" :class="col.thClass" :aria-sort="col.sortable ? ariaSort(col.key) : undefined">
                                            <button v-if="col.sortable" type="button" class="pr-sort" @click="sortOn(col.key)">
                                                {{ col.label }}<i :class="sortIcon(col.key)" aria-hidden="true"></i>
                                            </button>
                                            <template v-else>{{ col.label }}</template>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="isLoading">
                                        <td :colspan="columns.length" class="p-0"><skeleton-table :columns="columns.length"></skeleton-table></td>
                                    </tr>
                                    <tr v-else-if="loadError">
                                        <td :colspan="columns.length" class="report-empty">
                                            <empty-state icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                                :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="fetchPage()" />
                                        </td>
                                    </tr>
                                    <tr v-else-if="pageRows.length === 0">
                                        <td :colspan="columns.length" class="text-center report-empty">
                                            <div class="data-table__state">
                                                <i class="fa fa-inbox fa-2x d-block mb-2 report-empty-icon" aria-hidden="true"></i>
                                                <span>{{ tr('no_records_found', 'No records found') }}</span>
                                            </div>
                                        </td>
                                    </tr>
                                    <template v-else>
                                        <tr v-for="item in pageRows" :key="item.id">
                                            <td class="fw-semibold">#{{ item.id }}</td>
                                            <td v-if="isAdminPanel">{{ item.store_name || '-' }}</td>
                                            <td>{{ item.customer_name }}</td>
                                            <td>{{ item.customer_mobile || '-' }}</td>
                                            <td>{{ formatDate(item.created_at) }}</td>
                                            <td class="text-end">{{ $currency }} {{ $money(item.total_amount) }}</td>
                                            <td><span class="figma-status-pill bg-info">{{ item.payment_method }}</span></td>
                                            <td>
                                                <div class="d-flex gap-2 justify-content-center">
                                                    <button class="figma-action-btn" v-b-tooltip.hover :title="tr('invoice', 'Invoice')"
                                                        :aria-label="tr('invoice', 'Invoice')" @click="viewInvoice(item.id)">
                                                        <i :class="isAdminPanel ? 'fa fa-receipt' : 'fa fa-print'" aria-hidden="true"></i>
                                                    </button>
                                                    <!-- seller: receipt preview in the seller's thermal paper width -->
                                                    <button v-if="isSellerPanel" class="figma-action-btn" v-b-tooltip.hover :title="__('thermal_preview')"
                                                        :aria-label="__('thermal_preview')" @click="openThermalModal(item.id)">
                                                        <i class="fa fa-receipt" aria-hidden="true"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot>
                                    <tr class="report-total-row">
                                        <td>{{ tr('total', 'Total') }}</td>
                                        <td :colspan="totalColumnIndex - 1"></td>
                                        <td class="text-end">{{ $currency }} {{ $money(footerTotal) }}</td>
                                        <td colspan="2"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                            :total-rows="rowCount" :page-options="pageOptions" />
                    </div>
                </div>
            </section>
        </div>

        <!-- Invoice Modal -->
        <b-modal ref="invoice-modal" id="invoice-modal" size="xl" :title="tr('pos_invoice', 'POS Invoice')" no-footer>
            <div class="invoice-container">
                <iframe :src="invoiceUrl" frameborder="0" style="width: 100%; height: 80vh;"></iframe>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button class="btn btn-outline-secondary" @click="$refs['invoice-modal'].hide()">{{ tr('close', 'Close') }}</button>
                <button class="btn btn-primary" @click="printInvoice"><i class="fa fa-print me-1"></i>{{ tr('print', 'Print') }}</button>
            </div>
        </b-modal>

        <!-- Seller: thermal receipt (server-rendered; follows the seller's POS invoice settings) -->
        <b-modal v-if="isSellerPanel" ref="thermal-modal" id="thermal-modal" :title="__('thermal_preview')" no-footer centered>
            <div class="preview-wrapper">
                <iframe v-if="thermalUrl" ref="thermalFrame" :src="thermalUrl" class="thermal-frame"
                    :title="__('thermal_preview')" :style="{ width: ((sellerSettings.thermal_paper_width || 80) + 12) + 'mm' }"></iframe>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button class="btn btn-outline-secondary" @click="$refs['thermal-modal'].hide()">{{ __('close') }}</button>
                <button class="btn btn-primary" @click="printThermal">
                    <i class="fa fa-print" aria-hidden="true"></i> {{ __('print_now') }}
                </button>
            </div>
        </b-modal>
    </div>
</template>
<script>
import { getPosInvoiceUrl } from '../../utils/posInvoice';
import moment from "moment";
import ExportMenu from "../../components/ExportMenu.vue";
import PanelContext from "../../mixins/PanelContext";
import { fetchAllPages, cappedNotice } from '../../utils/fetchAllPages';

/**
 * POS orders report, for the admin and the seller panel (PanelContext). Each panel keeps its own endpoint:
 *   admin   $apiUrl/pos-reports (startDate, endDate, payment_method, store_id): every bill at once, searched and paged
 *           here; store column + filter
 *   seller  $sellerApiUrl/pos_reports (startDate, endDate, payment_method, search, sort_by, sort_dir, page, per_page):
 *           paged, searched and sorted on the server, summary total from the API; thermal receipt preview
 */
export default {
    name: "pos_reports",
    mixins: [PanelContext],
    components: { ExportMenu },
    data: function () {
        return {
            showFilters: false,
            dateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            invoiceUrl: '',
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            filter: '',
            isLoading: false,
            loadError: false,
            posOrders: [],
            selectedPaymentMethod: '',
            // admin
            selectedStore: null,
            stores: [],
            // seller
            serverTotal: 0,
            summaryTotal: '0.00',
            sortBy: '',      // '' = server default (newest first) | id | created_at | total_amount | payment_method
            sortDir: 'desc',
            thermalUrl: '',
            sellerSettings: { name: '', invoice_logo: null, thermal_paper_width: null },
        }
    },
    computed: {
        columns() {
            const seller = !this.isAdminPanel;
            const cols = [
                { key: 'id', label: this.tr('order_id', 'Order ID'), sortable: seller },
                { key: 'store_name', label: this.tr('store', 'Store'), admin: true },
                { key: 'customer_name', label: this.tr('customer', 'Customer') },
                { key: 'customer_mobile', label: this.tr('mobile_number', 'Mobile Number') },
                { key: 'created_at', label: this.tr('date', 'Date'), sortable: seller },
                { key: 'total_amount', label: this.tr('total_amount', 'Total Amount'), thClass: 'text-end', sortable: seller },
                { key: 'payment_method', label: this.tr('payment_method', 'Payment Method'), sortable: seller },
                { key: 'actions', label: this.tr('invoice', 'Invoice'), thClass: 'text-center' },
            ];
            return cols.filter(c => !c.admin || this.isAdminPanel);
        },
        totalColumnIndex() {
            return this.columns.findIndex(c => c.key === 'total_amount');
        },
        paymentMethodOptions() {
            return [
                { value: '', text: this.tr('all_payment_methods', 'All Payment Methods') },
                { value: 'cash', text: this.tr('cash', 'Cash') },
                { value: 'upi', text: this.tr('upi', 'UPI') },
                { value: 'card', text: this.tr('card', 'Card') },
            ];
        },
        storeOptions() {
            return [{ value: null, text: this.tr('all_stores', 'All Stores') }, ...this.stores];
        },
        // Admin: rows matching the search box (every bill is loaded)
        filteredItems() {
            if (!this.isAdminPanel || !this.filter) return this.posOrders;
            const q = String(this.filter).toLowerCase();
            return this.posOrders.filter(item => this.columns.some(c => {
                const v = item[c.key];
                return v && String(v).toLowerCase().includes(q);
            }));
        },
        rowCount() {
            return this.isAdminPanel ? this.filteredItems.length : this.serverTotal;
        },
        pageRows() {
            if (!this.isAdminPanel) return this.posOrders;
            const start = (this.currentPage - 1) * this.perPage;
            return this.filteredItems.slice(start, start + this.perPage);
        },
        // Admin: every row matching the search (all pages). Seller: the rows of this page (the server returns one page).
        footerTotal() {
            const rows = this.isAdminPanel ? this.filteredItems : this.posOrders;
            return rows.reduce((t, item) => t + parseFloat(item.total_amount || 0), 0).toFixed(2);
        },
        // KPI: admin = every loaded bill; seller = the API's summary over every matching bill
        totalAmount() {
            if (!this.isAdminPanel) return this.summaryTotal;
            return this.posOrders.reduce((t, item) => t + parseFloat(item.total_amount || 0), 0).toFixed(2);
        },
    },
    watch: {
        currentPage() {
            if (!this.isAdminPanel) this.fetchPage();
        },
        perPage() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else if (!this.isAdminPanel) this.fetchPage();
        },
    },
    created: function () {
        if (this.isAdminPanel) this.getStores();
        this.getPosOrders();
    },
    methods: {
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        formatDate(value) {
            return window.$dateTime(value);
        },
        getStores() {
            axios.get(this.$apiUrl + '/get-stores')
                .then((response) => {
                    if (response.data.status) {
                        this.stores = response.data.data.map(store => ({ value: store.id, text: store.name }));
                    }
                })
                .catch(error => console.error('Error fetching stores:', error));
        },
        /** Filters (seller: also search and sort) of the list, as each panel's API takes them. */
        filterParams() {
            const params = {
                startDate: this.dateRange.startDate != null ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : '',
                endDate: this.dateRange.endDate != null ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : '',
                payment_method: this.selectedPaymentMethod,
            };
            if (this.isAdminPanel) {
                params.store_id = this.selectedStore;
                return params;
            }
            const search = String(this.filter || '').trim();
            if (search) params.search = search;
            if (this.sortBy) {
                params.sort_by = this.sortBy;
                params.sort_dir = this.sortDir;
            }
            return params;
        },
        getPosOrders() {
            if (this.currentPage !== 1 && !this.isAdminPanel) {
                this.currentPage = 1; // the page watcher loads
                return;
            }
            this.currentPage = 1;
            this.fetchPage();
        },
        /** Admin: every bill. Seller: one page. An older answer (slow filter / page change) never replaces a newer one. */
        fetchPage() {
            const req = this.listReq = (this.listReq || 0) + 1;
            this.isLoading = true;
            this.loadError = false;
            const url = this.isAdminPanel ? this.$apiUrl + '/pos-reports' : this.$sellerApiUrl + '/pos_reports';
            const params = this.isAdminPanel ? this.filterParams() : { page: this.currentPage, per_page: this.perPage, ...this.filterParams() };
            axios.get(url, { params })
                .then((response) => {
                    if (req !== this.listReq) return;
                    if (!response.data.status) {
                        this.showError(response.data.message);
                        return;
                    }
                    this.posOrders = response.data.data || [];
                    if (!this.isAdminPanel) {
                        this.serverTotal = Number(response.data.total) || 0;
                        this.summaryTotal = parseFloat((response.data.summary || {}).total_amount || 0).toFixed(2);
                    }
                })
                .catch(() => {
                    if (req !== this.listReq) return;
                    this.posOrders = [];
                    this.serverTotal = 0;
                    this.loadError = true;
                    this.showError(this.tr('error_fetching_pos_orders', 'Error fetching POS orders'));
                })
                .finally(() => { if (req === this.listReq) this.isLoading = false; });
        },
        // Admin search: back to page 1 of the matching rows
        onLocalSearch() {
            this.currentPage = 1;
        },
        /** Seller header click: sort on that column (again: other direction). */
        sortOn(key) {
            if (this.sortBy === key) this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
            else { this.sortBy = key; this.sortDir = key === 'payment_method' ? 'asc' : 'desc'; }
            this.getPosOrders();
        },
        sortIcon(key) {
            if (this.sortBy !== key) return 'bi bi-arrow-down-up pr-sort-icon';
            return 'bi pr-sort-icon is-on ' + (this.sortDir === 'asc' ? 'bi-sort-up' : 'bi-sort-down');
        },
        ariaSort(key) {
            if (this.sortBy !== key) return 'none';
            return this.sortDir === 'asc' ? 'ascending' : 'descending';
        },
        /** Export: admin = the rows shown (after search); seller = every bill matching the filters, search and sort. */
        async exportData(format) {
            const cols = this.columns.filter(c => c.key !== 'actions');
            const raw = format === 'xlsx';
            let rows = this.filteredItems;
            if (!this.isAdminPanel) {
                const res = await fetchAllPages(this.$sellerApiUrl + '/pos_reports', this.filterParams());
                if (res.capped) toastr.warning(cappedNotice());
                rows = res.rows;
            }
            return {
                columns: cols.map(c => c.label),
                rows: rows.map(r => cols.map(c => {
                    if (c.key === 'created_at') return this.formatDate(r.created_at);
                    if (c.key === 'total_amount') return raw ? Number(r.total_amount) || 0 : this.$currency + this.$money(r.total_amount);
                    return r[c.key] ?? '';
                })),
            };
        },
        viewInvoice(orderId) {
            // The invoice opens through a short-lived signed link, shown in the modal.
            getPosInvoiceUrl(this.$apiUrl, orderId)
                .then(url => {
                    this.invoiceUrl = url;
                    this.$refs['invoice-modal'].show();
                })
                .catch(err => this.showError(err.message));
        },
        printInvoice() {
            const iframe = document.querySelector('#invoice-modal iframe');
            if (iframe) iframe.contentWindow.print();
        },
        openThermalModal(orderId) {
            axios.get(this.$sellerApiUrl + '/seller/reports/thermal-print', { params: { order_id: orderId } }).then(res => {
                if (res.data.status) {
                    this.sellerSettings = res.data.seller || this.sellerSettings;
                    this.thermalUrl = res.data.invoice_url || '';
                    this.$refs['thermal-modal'].show();
                } else {
                    this.showError(res.data.message || this.tr('error_fetching_pos_orders', 'Error fetching POS orders'));
                }
            }).catch(() => this.showError(this.tr('error_fetching_pos_orders', 'Error fetching POS orders')));
        },
        printThermal() {
            // The receipt page sets its own @page size from the seller's POS paper width.
            const frame = this.$refs.thermalFrame;
            if (frame && frame.contentWindow) {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            }
        },
    },
};
</script>

<style scoped>
/* Sortable column headers (seller: sorted by the server) */
.pr-sort {
    display: inline-flex; align-items: center; gap: 6px; padding: 0; border: 0; background: transparent;
    color: inherit; font: inherit; font-weight: inherit; text-transform: inherit; letter-spacing: inherit;
}
.pr-sort:hover { color: var(--theme-primary-600); }
.pr-sort:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; border-radius: 4px; }
.pr-sort-icon { font-size: 12px; line-height: 1; color: var(--ui-text-subtle); }
.pr-sort-icon.is-on { color: var(--theme-primary-600); }

.report-total-row td {
    font-weight: 700;
    color: var(--ui-heading);
    background: var(--ui-surface-muted);
    border-top: 1px solid var(--ui-border);
}

.report-empty {
    color: var(--ui-text-muted) !important;
    padding: 32px 16px !important;
}

.report-empty-icon {
    font-size: 28px;
    color: var(--ui-text-subtle);
}

/* Thermal receipt preview */
.preview-wrapper {
    display: flex;
    justify-content: center;
    overflow-x: auto;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    padding: 16px;
}

/* The receipt is a printed page: it keeps white paper in both themes. */
.thermal-frame {
    max-width: 100%;
    height: 65vh;
    border: 1px solid var(--ui-border);
    background: #fff;
}
</style>
