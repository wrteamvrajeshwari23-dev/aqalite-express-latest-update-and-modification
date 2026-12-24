<template>
    <div>
        <page-header :title="__('commission_reports')" />
        <section class="section">
            <div class="row g-3 mb-3 report-kpis justify-content-start">
                <div class="col-6 col-md-4 col-xl-3">
                    <div class="figma-kpi-card-v2 w-100">
                        <div class="figma-kpi-icon-v2 bg-stat-green"><i class="bi bi-percent"></i></div>
                        <div class="figma-kpi-content-v2">
                            <span class="figma-kpi-label-v2">{{ __('total_commission') }}</span>
                            <span class="figma-kpi-value-v2">{{ $currency }} {{ total_commission.toFixed(2) }}</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="figma-main-section-card mb-3" v-if="byCategory.length">
                <div class="card-body">
                    <h6 class="mb-2">{{ __('commission_by_category') }}</h6>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>{{ __('category') }}</th>
                                    <th class="text-end">{{ __('order_item_amount') }}</th>
                                    <th class="text-end">{{ __('commission_amount') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in byCategory" :key="row.category_name">
                                    <td>{{ row.category_name }}</td>
                                    <td class="text-end">{{ $currency }} {{ Number(row.order_item_amount).toFixed(2) }}</td>
                                    <td class="text-end">{{ $currency }} {{ Number(row.commission_amount).toFixed(2) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" type="search" :placeholder="__('search_order_or_seller', 'Search order ID or seller...')" @input="getCommissionReports()" />
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                <base-icon name="Funnel" width="24" height="24" useCurrentColor />
                                <span>{{ __('filters', 'Filters') }}</span>
                                <i class="bi ms-1" :class="showFilters ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="getCommissionReports()">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh', 'Refresh') }}</span>
                            </button>
                            <ExportMenu :load="exportData" filename="commission_report" :title="__('commission_reports', 'Commission Reports')"
                                :disabled="!totalRows" />
                        </div>
                    </div>

                    <!-- Expandable Filter Section -->
                    <b-collapse v-model="showFilters">
                        <div class="figma-filter-section">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('date_range', 'Date Range') }}</label>
                                        <div class="modern-datepicker-container">
                                            <AppDateRange v-model="dateRange" :max-date="maxDate" @change="getCommissionReports" />
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('select_seller') }}</label>
                                        <AppSelect v-model="seller" @change="getCommissionReports()" :allow-empty="false"
                                            :options="[{ id: '', name: __('select_seller') }, ...(sellers || []).map(s => ({ id: s.id, name: s.name }))]" />
                                    </div>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                        @click="dateRange.startDate = null; dateRange.endDate = null; seller = ''; getCommissionReports()">
                                        <i class="fa fa-eraser"></i>
                                        <span>{{ __('clear', 'Clear') }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </b-collapse>

                        <data-table :items="commissionReports" :fields="fields"
                             :filter="filter" server-search
                            v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                            :busy="isLoading" :empty-text="__('no_records_to_show')" :empty-filtered-text="__('no_records_matching_your_request')"
                            :total-rows="totalRows" v-model:current-page="currentPage" @update:current-page="onPageChange"
                            v-model:per-page="perPage" @update:per-page="Number(currentPage) === 1 && onPageChange(1)" :page-options="pageOptions">
                            <template #head()="data">
                                <span class="figma-th">{{ data.label }}</span>
                            </template>
                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="fetchPage()" />
                                <empty-state v-else-if="filter || seller || dateRange.startDate" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                <empty-state v-else icon="percent" compact :title="__('no_records_to_show')" />
                            </template>
                        </data-table>
                </div>
            </div>
        </section>
    </div>
    
</template>
<script>
import moment from "moment";
import ExportMenu from "../../components/ExportMenu.vue";

export default {
    name: "commission_reports",
    components: { ExportMenu },
        data: function () {
        return {
            showFilters: false,
            dateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            seller: "",
            fields: [
                { key: 'order_id', label: __('order_id'), sortable: true, sortDirection: 'desc' },
                { key: 'order_item_id', label: __('order_item_id'), sortable: true, class: 'text-center' },
                { key: 'seller_name', label: __('seller'), sortable: true, class: 'text-center' },
                { key: 'category_name', label: __('category'), sortable: true, class: 'text-center' },
                { key: 'type_label', label: __('type'), sortable: true, class: 'text-center' },
                { key: 'order_item_amount', label: __('order_item_amount') + ' (' + this.$currency + ')', sortable: true, class: 'text-center' },
                { key: 'seller_commission_percentage', label: __('commission') + ' (%)', sortable: true, class: 'text-center' },
                { key: 'commission_amount', label: __('commission_amount') + ' (' + this.$currency + ')', sortable: true, class: 'text-center', formatter: (v) => window.$money(v) },
                { key: 'added_date', label: __('date'), sortable: true, class: 'text-center', formatter: (o) => window.$dateTime((o && o.item && o.item.created_at) || (o && o.value)) }
            ],
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            isLoading: false,
            commissionReports: [],
            total_commission: 0,
            byCategory: [],
            sellers: null,
            loadError: false,
        }
    },
    computed: {
        sortOptions() {
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },
    mounted() {
        this.totalRows = this.commissionReports.length
    },
    created: function () {
        this.getCommissionReports();
    },
    methods: {
        getCommissionReports() {
            this.currentPage = 1;
            this.fetchPage();
        },
        onPageChange(page) {
            this.currentPage = page;
            this.fetchPage();
        },
        filterParams() {
            return {
                "startDate": (this.dateRange.startDate != null) ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                "endDate": (this.dateRange.endDate != null) ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                "seller": this.seller,
                "search": this.filter || undefined,
            };
        },
        // Every row for the selected period and seller (all pages), for the export menu.
        async exportData() {
            const all = [];
            const perPage = 200;
            for (let page = 1; page <= 100; page++) {
                const res = await axios.get(this.$apiUrl + '/commission_reports', { params: { ...this.filterParams(), page, per_page: perPage } });
                const rows = (res.data && res.data.data && Array.isArray(res.data.data.commissionReports)) ? res.data.data.commissionReports : [];
                all.push(...rows);
                if (rows.length < perPage || all.length >= (Number(res.data.total) || 0)) break;
            }
            return { columns: this.fields.map(f => f.label), rows: all.map(r => this.fields.map(f => r[f.key] ?? '')) };
        },
        fetchPage() {
            this.isLoading = true;
            this.loadError = false;
            let param = {
                "page": this.currentPage,
                "per_page": this.perPage,
                ...this.filterParams(),
            }
            axios.get(this.$apiUrl + '/commission_reports', {
                params: param
            }).then((response) => {
                this.isLoading = false;
                this.sellers = response.data.data.sellers;
                this.commissionReports = response.data.data.commissionReports;
                this.total_commission = response.data.data.total_commission || 0;
                this.byCategory = response.data.data.by_category || [];
                this.totalRows = response.data.total;
            }).catch((error) => {
                this.isLoading = false;
                this.commissionReports = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            });
        },
    }
};
</script>

<style scoped>

</style>
