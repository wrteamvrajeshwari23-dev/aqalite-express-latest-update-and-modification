<template>
    <div>
        <page-header :title="__('delivery_boy_salary')" spacing="mb-4"
            :home-to="isSellerRoute ? '/seller/dashboard' : (isDeliveryBoyRoute ? '/delivery_boy/dashboard' : '/dashboard')" />
        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                        </div>
                        <div class="d-flex gap-2 flex-wrap salary-actions">
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2" :class="{'active': showFilters}" @click="showFilters = !showFilters">
                                <base-icon name="Funnel" width="24" height="24" useCurrentColor />
                                <span>{{ __('filters', 'Filters') }}</span>
                            </button>
                            <ExportMenu :load="exportData" filename="delivery_boy_salary" :title="__('delivery_boy_salary')" :disabled="!totalRows" />
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getSalaries()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh" aria-hidden="true"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="create_new = true" v-if="!isDeliveryBoyRoute && (isSellerRoute ? $sellerCan('seller_delivery_salary_create') : $can('salary_create'))">
                                <i class="fa fa-plus" aria-hidden="true"></i>
                                <span>{{ __('add_salary') }}</span>
                            </button>
                        </div>
                    </div>

                    <b-collapse v-model="showFilters">
                        <div class="figma-filter-section">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('from_to_date') }}</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <AppDateRange v-model="dateRange" :max-date="maxDate" @change="onFilterChange" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </b-collapse>

                        <data-table :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions" :items="salaries" :fields="visibleFields"
                            :filter="filter" server-search :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                            v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                            :busy="isLoading">

                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getSalaries()" />
                                <empty-state v-else-if="dateRange.startDate || filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else icon="cash-coin" compact :title="__('no_salary_records_yet', 'No salary payments yet')"
                                    :text="isDeliveryBoyRoute ? __('no_own_salary_text', 'Salary paid to you appears here.') : __('no_salary_text', 'Salary paid to delivery boys appears here.')" />
                            </template>

                            <template #head(amount)="data">
                                {{ __('salary') }}{{ ' (' + $currency + ')' }}
                            </template>
                            <template #cell(paid_on)="row">
                                {{ isDeliveryBoyRoute ? row.item.paid_on : formatDate(row.item.paid_on) }}
                            </template>
                            <template #cell(actions)="row">
                                <row-actions center :can-edit="isSellerRoute ? $sellerCan('seller_delivery_salary_update') : $can('salary_update')" :can-delete="isSellerRoute ? $sellerCan('seller_delivery_salary_delete') : $can('salary_delete')"
                                    @edit="editRecord(row.item)" @delete="deleteRecord(row.item.id)" />
                            </template>
                        </data-table>
                </div>
            </div>
        </section>

        <!-- Add / Edit -->
        <edit-salary v-if="create_new || edit_record" :record="edit_record" :deliveryBoys="deliveryBoys"
            @modalClose="hideModal()"></edit-salary>
    </div>
</template>

<script>
import EditSalary from './EditSalary';
import moment from "moment";
import ExportMenu from '../../../components/ExportMenu.vue';
import { loadPagedRows } from '../../../utils/pagedRows';

export default {
    name: 'DeliveryBoySalary',
    components: {
        'edit-salary': EditSalary,
        ExportMenu,
    },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'delivery_boy_name', label: __('delivery_boy'), sortable: true },
                { key: 'amount', label: __('salary'), sortable: true, formatter: (v) => window.$money(v) },
                { key: 'message', label: __('message'), sortable: true },
                { key: 'paid_on', label: __('date'), sortable: true },
                { key: 'actions', label: __('actions'), class: 'text-center' }
            ],
            dateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            deliveryBoys: [],
            deliveryBoy: "",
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
            loadError: false,
            create_new: null,
            edit_record: null,
            salaries: [],
            showFilters: false,
            dateFormat: 'DD-MM-YYYY',
        }
    },
    computed: {
        isSellerRoute() {
            return this.$route.path.startsWith('/seller/');
        },
        isDeliveryBoyRoute() {
            return this.$route.path.startsWith('/delivery_boy/');
        },
        // A delivery boy only sees their own salary: no name column, no edit / delete column
        visibleFields() {
            return this.isDeliveryBoyRoute
                ? this.fields.filter(f => !['delivery_boy_name', 'actions'].includes(f.key))
                : this.fields;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },
    watch: {
        currentPage() {
            this.getSalaries();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getSalaries();
            }
        },
    },
    created: function () {
        this.$eventBus.$on('salarySaved', this.onSaved);
        this.getSalaries();
    },
    beforeUnmount() {
        this.$eventBus.$off('salarySaved', this.onSaved);
    },
    methods: {
        onSaved(message) {
            this.showMessage("success", message);
            this.getSalaries();
            this.create_new = null;
        },
        clearFilters() {
            this.dateRange = { startDate: null, endDate: null };
            this.filter = '';
            this.onFilterChange();
        },
        // URL + params of this panel's salary list (admin / seller page by `page`, the delivery boy by `offset`)
        listRequest(limit, page) {
            const param = {
                startDate: this.dateRange.startDate ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                endDate: this.dateRange.endDate ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                delivery_boy_id: this.deliveryBoy,
                search: this.filter || undefined,
                limit,
                page,
            };
            // The delivery boy's own endpoint: the admin one refuses a delivery boy's token ("Unauthorized access!").
            // It pages by offset, answers with the date already formatted and has no delivery boy list.
            let url = this.$apiUrl + '/delivery_boys/delivery_boy_salary';
            if (this.isSellerRoute) {
                url = this.$sellerApiUrl + '/delivery_fleet/salary';
            } else if (this.isDeliveryBoyRoute) {
                url = this.$deliveryBoyApiUrl + '/my_salary';
                param.offset = (page - 1) * limit;
                delete param.delivery_boy_id;
                delete param.page;
            }
            return { url, param };
        },
        // Every salary row matching the date filter (paged requests of 200)
        async exportData() {
            const rows = await loadPagedRows(async ({ limit, page }) => {
                const { url, param } = this.listRequest(limit, page);
                const { data } = await axios.get(url, { params: param });
                const d = (data && data.data) || {};
                return { rows: d.salaries || [], total: this.isDeliveryBoyRoute ? d.total : data.total };
            });
            const cols = this.visibleFields.filter(f => f.key !== 'actions');
            return {
                columns: cols.map(f => (f.key === 'amount' ? __('salary') + ' (' + this.$currency + ')' : f.label)),
                rows: rows.map(r => cols.map(f => {
                    if (f.key === 'amount') return this.$money(r.amount);
                    if (f.key === 'paid_on') return this.isDeliveryBoyRoute ? r.paid_on : this.formatDate(r.paid_on);
                    return r[f.key] ?? '';
                })),
            };
        },
        convertFormat(format) {
            if (!format) return 'DD-MM-YYYY';
            const map = { 'd': 'DD', 'm': 'MM', 'M': 'MMM', 'Y': 'YYYY' };
            return format.replace(/d|m|M|Y/g, match => map[match] || match);
        },

        formatDate(date) {
            if (!date) return '';
            return moment(date).format(this.dateFormat);
        },
        // Filters start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getSalaries();
            }
        },
        getSalaries() {
            this.isLoading = true;
            this.loadError = false;
            const { url, param } = this.listRequest(this.perPage, this.currentPage);

            axios.get(url, {
                params: param
            }).then((response) => {
                const data = response.data.data || {};
                this.salaries = data.salaries || [];
                if (this.isDeliveryBoyRoute) {
                    this.totalRows = data.total || 0;
                } else {
                    this.deliveryBoys = data.deliveryBoys;
                    this.dateFormat = this.convertFormat(data.date_format);
                    this.totalRows = response.data.total;
                }
                this.isLoading = false;
            }).catch((error) => {
                this.isLoading = false;
                this.salaries = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            });
        },
        editRecord(record) {
            this.edit_record = record;
        },
        deleteRecord(id) {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('you_wont_be_able_to_revert_this'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                                confirmButtonText: __('yes_delete_it'),
                cancelButtonText: __('cancel'),
            }).then((result) => {
                if (result.isConfirmed) {
                    axios.post(this.isSellerRoute ? this.$sellerApiUrl + '/delivery_fleet/salary/delete' : this.$apiUrl + '/delivery_boys/salary/delete', { id: id })
                        .then((response) => {
                            if (response.data.status === 1) {
                                this.showMessage("success", response.data.message);
                                this.getSalaries();
                            } else {
                                this.showError(response.data.message);
                            }
                        })
                        .catch((error) => {
                            this.showError((error && error.response && error.response.data && error.response.data.message)
                                || this.__('something_went_wrong', 'Something went wrong!'));
                        });
                }
            });
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
        },
    }
};
</script>


<style scoped>
/* Delivery boys open this on a phone: the toolbar buttons share the row instead of running out of the card */
@media (max-width: 767.98px) {
    .salary-actions { width: 100%; }
    .salary-actions > * { flex: 1 1 auto; }
    .salary-actions :deep(.btn-figma-filter) { justify-content: center; white-space: nowrap; }
}
</style>
