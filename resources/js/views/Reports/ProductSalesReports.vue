<template>
    <div>
        <page-header :title="__('product_sales_reports')" :home-to="panelPath('/dashboard')" :spacing="isAdminPanel ? undefined : 'mb-2'" />
        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <!-- Admin: the API searches product / seller over every page. Seller / delivery boy: their API has
                                 no search, so this filters the loaded page only. -->
                            <search-box v-if="isAdminPanel" v-model="filter" type="search" :placeholder="__('search_product_or_seller', 'Search product or seller...')" @input="getProductSalesReports()" />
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
                                @click="getProductSalesReports()">
                                <i class="fa fa-refresh" aria-hidden="true"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <ExportMenu :load="exportData" filename="product_sales_reports"
                                :title="__('product_sales_reports')" :disabled="!totalRows || loadError" />
                        </div>
                    </div>

                    <b-collapse v-model="showFilters">
                        <div class="figma-filter-section">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('date_range', 'Date Range') }} <span v-if="isAdminPanel" class="text-danger">*</span></label>
                                        <div class="modern-datepicker-container">
                                            <AppDateRange v-model="dateRange" :max-date="maxDate" @change="getProductSalesReports" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </b-collapse>

                    <data-table :items="productSalesReports" :fields="fields"
                        :filter="filter" :server-search="isAdminPanel"
                        v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" sort-direction="asc"
                        :busy="isLoading" :empty-filtered-text="__('no_records_matching_your_request')"
                        :total-rows="totalRows" :current-page="currentPage" @update:current-page="onPageChange"
                        :per-page="perPage" @update:per-page="onPerPageChange" :page-options="pageOptions">
                        <template #head()="data">
                            <span class="figma-th">{{ data.label }}</span>
                        </template>
                        <template #empty>
                            <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="fetchPage()" />
                            <empty-state v-else-if="!isAdminPanel" icon="bar-chart" compact :title="__('no_sales_in_range', 'No sales in this period')"
                                :text="__('no_sales_in_range_text', 'Try a wider date range.')" />
                            <empty-state v-else-if="filter || dateRange.startDate" icon="search" compact :title="__('no_matches', 'No matches')"
                                :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                            <empty-state v-else icon="bar-chart" compact :title="__('no_records_to_show')" />
                        </template>
                        <!-- Money: currency and 2 decimals, like the other reports (was 1051.3799999999997). -->
                        <template #cell(total_price)="row">{{ $currency }} {{ (Number(row.item.total_price) || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}</template>
                    </data-table>
                </div>
            </div>
        </section>
    </div>
</template>
<script>
import moment from "moment";
import ExportMenu from "../../components/ExportMenu.vue";
import PanelContext from "../../mixins/PanelContext";

/**
 * Product sales report, one page for every panel (PanelContext). Each panel keeps its own endpoint and params:
 *   admin         $apiUrl/product_sales_reports (startDate, endDate, search, page, per_page); seller columns
 *   seller        $sellerApiUrl/product_sales_reports       (startDate, endDate, page, per_page)
 *   delivery boy  $deliveryBoyApiUrl/product_sales_reports  (same; opens on the last 30 days)
 */
export default {
    name: "range_dates",
    mixins: [PanelContext],
    components: { ExportMenu },
    data: function () {
        const rider = /^\/delivery_boy(\/|$)/.test((this.$route && this.$route.path) || '');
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
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            filter: null,
            isLoading: false,
            productSalesReports: [],
            loadError: false,
        }
    },
    computed: {
        fields() {
            const center = this.isAdminPanel || this.isSellerPanel ? 'text-center' : undefined;
            const fields = [
                { key: 'product_name', label: __('product_name'), sortable: true, class: center },
            ];
            if (this.isAdminPanel) {
                fields.push(
                    { key: 'seller_name', label: __('seller_name'), sortable: true, class: 'text-center' },
                    { key: 'seller_id', label: __('seller_id'), sortable: true, sortDirection: 'desc', class: 'text-center' },
                );
            }
            fields.push(
                { key: 'product_variant_id', label: __('product_variant_id', 'Product Variant ID'), sortable: true, sortDirection: 'desc', class: this.isAdminPanel ? 'text-center' : undefined },
                // the delivery boy API names the unit unit_name; admin and seller rows carry variant_name
                { key: this.isDeliveryBoyPanel ? 'unit_name' : 'variant_name', label: __('unit_of_measure'), sortable: true, class: center },
                { key: 'total_sales', label: __('total_units_sold'), sortable: true, class: center },
                { key: 'total_price', label: __('total_sales'), sortable: true, class: center },
            );
            return fields;
        },
        reportUrl() {
            return this.panelApi + '/product_sales_reports';
        },
    },
    created: function () {
        this.getProductSalesReports();
    },
    methods: {
        dateParams() {
            const params = {
                "startDate": (this.dateRange.startDate != null) ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                "endDate": (this.dateRange.endDate != null) ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
            };
            if (this.isAdminPanel) params.search = this.filter || undefined;
            return params;
        },
        // Every row of the selected date range (all pages), for the export menu. The seller / delivery boy APIs page at most 100.
        async exportData() {
            const all = [];
            const perPage = this.isAdminPanel ? 200 : 100;
            for (let page = 1; page <= 100; page++) {
                const res = await axios.get(this.reportUrl, { params: { page, per_page: perPage, ...this.dateParams() } });
                const rows = (res.data && Array.isArray(res.data.data)) ? res.data.data : [];
                all.push(...rows);
                if (rows.length < perPage || all.length >= (Number(res.data.total) || 0)) break;
            }
            return {
                columns: this.fields.map(f => f.label),
                rows: all.map(r => this.fields.map(f => (!this.isAdminPanel && f.key === 'total_price' ? window.$money(r.total_price) : (r[f.key] ?? '')))),
            };
        },
        getProductSalesReports() {
            this.currentPage = 1;
            this.fetchPage();
        },
        onPageChange(page) {
            this.currentPage = page;
            this.fetchPage();
        },
        onPerPageChange(value) {
            this.perPage = value;
            this.getProductSalesReports();
        },
        fetchPage() {
            this.isLoading = true;
            this.loadError = false;
            const params = { "page": this.currentPage, "per_page": this.perPage, ...this.dateParams() };
            axios.get(this.reportUrl, { params }).then((response) => {
                this.productSalesReports = Array.isArray(response.data.data) ? response.data.data : [];
                this.totalRows = Number(response.data.total) || 0;
            }).catch((error) => {
                this.productSalesReports = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            }).finally(() => {
                this.isLoading = false;
            });
        },
    }
};
</script>
