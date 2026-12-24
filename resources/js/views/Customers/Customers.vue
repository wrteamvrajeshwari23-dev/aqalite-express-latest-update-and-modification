<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('customers_list')" />
            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                <search-box v-model="filter" @input="addFilter()" />
                                <AppDateRange v-model="joinedRange" class="customers-joined-range" :max-date="maxDate"
                                    :placeholder="__('joined_date', 'Joined date')" :aria-label="__('joined_date', 'Joined date')" @change="addFilter()" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <div class="view-toggle" role="group" :aria-label="__('view')">
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                                </div>
                                <export-csv-button path="/exports/customers" :params="() => ({ search: filter, ...listFilterParams() })" filename="customers.csv" />
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="getCustomers()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                            </div>
                        </div>
                        <!-- Status quick filter (sent to the API) -->
                        <div class="customers-chips-row">
                            <status-filter-chips v-model="status" :label="__('filter_by_status')" :options="statusChipOptions" @change="addFilter()" />
                        </div>
                        <bulk-action-bar :count="selected.length" @clear="selected = []">
                            <button type="button" class="btn btn-primary" :disabled="bulkBusy" @click="bulkStatus(1)">
                                <i class="bi bi-check-circle"></i> {{ __('activate', 'Activate') }}
                            </button>
                            <button type="button" class="btn btn-outline-secondary" :disabled="bulkBusy" @click="bulkStatus(0)">
                                <i class="bi bi-slash-circle"></i> {{ __('deactivate', 'Deactivate') }}
                            </button>
                        </bulk-action-bar>
                        <!-- Grid view -->
                        <div v-if="viewMode === 'grid'">
                            <skeleton-grid v-if="isLoading"></skeleton-grid>
                            <empty-state v-else-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getCustomers()" />
                            <template v-else-if="!gridCustomers.length">
                                <empty-state v-if="filtersActive" icon="search" :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearSearch">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else icon="people" :title="__('no_customers_yet', 'No customers yet')"
                                    :text="__('no_customers_yet_text', 'Customers appear here when they sign up in the app or on the website.')" />
                            </template>
                            <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid item-grid--single-xs">
                                <div v-for="item in pagedItems(gridCustomers)" :key="item.id" class="item-card">
                                    <div class="item-card-badges">
                                        <span v-if="item.status == 1" class="figma-status-pill status-delivered">{{ __('active') }}</span>
                                        <span v-else class="figma-status-pill status-cancelled">{{ __('deactive') }}</span>
                                    </div>
                                    <div class="item-card-media item-card-media--avatar">
                                        <span class="item-card-avatar">{{ initial(item.name || item.email) }}</span>
                                    </div>
                                    <div class="item-card-body">
                                        <div class="item-card-title">{{ item.name || '-' }}</div>
                                        <div class="item-card-meta" v-if="item.email"><i class="bi bi-envelope"></i><span>{{ $filters.emailMask(item.email) }}</span></div>
                                        <div class="item-card-meta" v-if="item.mobile"><i class="bi bi-telephone"></i><span>{{ $filters.mobileMask(item.mobile) }}</span></div>
                                        <div class="item-card-stats">
                                            <span class="item-card-chip">#{{ item.id }}</span>
                                            <span class="item-card-chip">{{ __('balance') }}: {{ item.balance }}</span>
                                            <span class="item-card-chip" v-if="item.type">
                                                <img :src="$baseUrl + '/images/phone.svg'" height="12" :alt="__('phone')" v-if="item.type == 'phone'" />
                                                <img :src="$baseUrl + '/images/google.svg'" height="12" alt="google" v-if="item.type == 'google'" />
                                                <img :src="$baseUrl + '/images/apple.svg'" height="12" alt="apple" v-if="item.type == 'apple'" />
                                                <i class="fa fa-envelope" v-if="item.type == 'email'"></i>
                                                {{ item.type }}
                                            </span>
                                            <span class="item-card-chip" v-if="item.created_at"><i class="bi bi-calendar3"></i>{{ $dateTime(item.created_at) }}</span>
                                        </div>
                                    </div>
                                    <div class="item-card-footer">
                                        <div>
                                            <button v-if="$can('customer_update')" type="button"
                                                class="btn btn-sm p-0 figma-hover-light" :class="item.status == 1 ? 'text-success' : 'text-danger'"
                                                :aria-label="statusToggleLabel(item)" :aria-pressed="item.status == 1 ? 'true' : 'false'"
                                                v-b-tooltip.hover :title="statusToggleLabel(item)"
                                                @click="updateStatusCustomer(item.id)">
                                                <i class="fa fs-5" :class="item.status == 1 ? 'fa-toggle-on' : 'fa-toggle-off'" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                        <div class="item-card-actions">
                                            <row-actions :view-to="{ name: 'ViewCustomer', params: { id: item.id } }" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <data-table v-else :items="customers" :fields="visibleFields" :busy="isLoading" hide-footer server-search
                                :filter="filter" :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                                v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                no-local-sorting @sort-changed="onSortChanged">

                                <template #head(select)>
                                    <input type="checkbox" class="form-check-input" :checked="pageAllSelected" :aria-label="__('select_all', 'Select all')"
                                        @change="selected = togglePage(selected, customers.map(c => c.id), $event.target.checked)">
                                </template>
                                <template #cell(select)="row">
                                    <input type="checkbox" class="form-check-input" v-model="selected" :value="row.item.id" :aria-label="__('select', 'Select')">
                                </template>
                                <template #empty>
                                    <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                        :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getCustomers()" />
                                    <empty-state v-else-if="filtersActive" icon="search" compact :title="__('no_matches', 'No matches')"
                                        :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearSearch">{{ __('clear_filters', 'Clear filters') }}</button>
                                    </empty-state>
                                    <empty-state v-else icon="people" compact :title="__('no_customers_yet', 'No customers yet')"
                                        :text="__('no_customers_yet_text', 'Customers appear here when they sign up in the app or on the website.')" />
                                </template>

                                <template #cell(name)="row">
                                    <div class="d-inline-flex align-items-center gap-2">
                                        <span class="figma-avatar-42 customer-avatar flex-shrink-0">{{ (row.item.name || row.item.email || '?').toString().charAt(0).toUpperCase() }}</span>
                                        <span class="font-weight-bold text-start">{{ row.item.name || '-' }}</span>
                                    </div>
                                </template>

                                <template #cell(email)="row">
                                    {{ $filters.emailMask(row.item.email) }}
                                </template>

                                <template #cell(mobile)="row">
                                    {{ $filters.mobileMask(row.item.mobile) }}
                                </template>

                                <template #cell(type)="row">
                                    <img :src="$baseUrl + '/images/phone.svg'" height="28" :alt="__('phone')"
                                        v-if="row.item.type == 'phone'" />
                                    <img :src="$baseUrl + '/images/google.svg'" height="28" alt="google"
                                        v-if="row.item.type == 'google'" />
                                    <img :src="$baseUrl + '/images/apple.svg'" height="28" alt="apple"
                                        v-if="row.item.type == 'apple'" />
                                    <i class="fa fa-envelope fa-lg text-muted" :title="__('email')" :alt="__('email')"
                                        v-if="row.item.type == 'email'"></i>
                                </template>

                                <template #cell(status)="row">
                                    <span v-if="row.item.status == 1" class='figma-status-pill status-delivered'>{{ __('active') }}</span>
                                    <span v-else class='figma-status-pill status-cancelled'>{{ __('deactive') }}</span>
                                </template>

                                <template #cell(created_at)="row">
                                    {{ $dateTime(row.item.created_at) }}
                                </template>
                                <template #cell(actions)="row">
                                    <row-actions :view-to="{ name: 'ViewCustomer', params: { id: row.item.id } }">
                                        <template #before>
                                            <button v-if="$can('customer_update')" type="button"
                                                class="btn btn-sm figma-hover-light" :class="row.item.status == 1 ? 'text-success' : 'text-danger'"
                                                :aria-label="statusToggleLabel(row.item)" :aria-pressed="row.item.status == 1 ? 'true' : 'false'"
                                                v-b-tooltip.hover :title="statusToggleLabel(row.item)"
                                                @click="updateStatusCustomer(row.item.id)">
                                                <i class="fa fs-5" :class="row.item.status == 1 ? 'fa-toggle-on' : 'fa-toggle-off'" aria-hidden="true"></i>
                                            </button>
                                        </template>
                                    </row-actions>
                                </template>

                            </data-table>
                        <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                            :total-rows="totalRows" :page-options="pageOptions" />
                    </div>
                </div>
            </section>
        </div>


    </div>
</template>
<script>
import ViewModeMixin from '../../mixins/ViewModeMixin';
import { runBulk, togglePage } from '../../utils/panelBulk';
import StatusFilterChips from '../../components/Orders/StatusFilterChips.vue';
import moment from 'moment';

export default {
    mixins: [ViewModeMixin],
    components: { StatusFilterChips },
    data: function () {
        return {
            isLoading: false,
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), sortable: true },
                { key: 'email', label: __('email'), sortable: true },
                { key: 'mobile', label: __('mobile_no'), sortable: true },
                { key: 'balance', label: __('balance'), sortable: true, formatter: (v) => window.$money(v) },
                { key: 'status', label: __('status'), sortable: true },
                { key: 'type', label: __('type'), sortable: true },
                { key: 'created_at', label: __('date_time'), sortable: true },
                { key: 'actions', label: __('actions') }
            ],
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,

            sortBy: 'id',
            sortDesc: true,
            sortDirection: 'desc',
            filter: null,
            filterOn: [],
            customers: [],
            selected: [],
            bulkBusy: false,
            loadError: false,
            status: '', // '' all, '1' active, '0' inactive
            joinedRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            // getCustomers() loads one page from the API (limit/page), so the grid shows the array as is
            serverPagination: true,
        }
    },
    computed: {
        statusChipOptions() {
            return [
                { value: '', label: this.__('all', 'All') },
                { value: '1', label: this.__('active', 'Active'), tone: 'success' },
                { value: '0', label: this.__('inactive', 'Inactive'), tone: 'error' },
            ];
        },
        filtersActive() {
            return !!(this.filter || this.status !== '' || this.joinedRange.startDate);
        },
        // Row checkboxes only for logins that may change a customer's status
        visibleFields() {
            return this.$can('customer_update') ? [{ key: 'select', label: '', class: 'text-center' }, ...this.fields] : this.fields;
        },
        pageAllSelected() {
            return this.customers.length > 0 && this.customers.every(c => this.selected.includes(c.id));
        },
        // Grid view: same records, client-side search and order (id desc by default) as the table.
        // Grid view: the server already searched and sorted this page (sort_by / sort_dir), show it as is.
        gridCustomers() {
            return this.customers;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        }
    },
    watch: {
        currentPage() {
            this.getCustomers();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getCustomers();
            }
        },
    },
    created: function () {
        this.$eventBus.$on('customersSaved', (message) => {
            this.showMessage("success", message);
            this.getCustomers();
            this.create_new = null;
        });
        this.getCustomers();
    },
    methods: {
        togglePage,
        clearSearch() {
            this.filter = '';
            this.status = '';
            this.joinedRange = { startDate: null, endDate: null };
            this.addFilter();
        },
        // Status chip and joined-date range, as the customers API reads them
        listFilterParams() {
            const r = this.joinedRange || {};
            return {
                status: this.status !== '' ? this.status : undefined,
                start_date: r.startDate ? moment(r.startDate).format('YYYY-MM-DD') : undefined,
                end_date: r.endDate ? moment(r.endDate).format('YYYY-MM-DD') : (r.startDate ? moment(r.startDate).format('YYYY-MM-DD') : undefined),
            };
        },
        // Activate (1) / deactivate (0) every selected customer, same change as the row toggle.
        bulkStatus(status) {
            const n = this.selected.length;
            this.bulkBusy = true;
            runBulk(this, {
                url: '/customers/bulk_status', ids: this.selected, payload: { status },
                text: (status ? this.__('activate_selected_customers', 'Activate :count customers?') : this.__('deactivate_selected_customers', 'Deactivate :count customers? They are signed out of the app.')).replace(':count', n),
            }).then(changed => {
                if (changed) { this.selected = []; this.getCustomers(); }
            }).finally(() => { this.bulkBusy = false; });
        },
        // Column sort: the API orders the whole list (sort_by / sort_dir), so reload from page 1.
        onSortChanged(ctx) {
            this.sortBy = ctx.sortBy || 'id';
            this.sortDesc = ctx.sortBy ? !!ctx.sortDesc : true;
            if (this.currentPage !== 1) {
                this.currentPage = 1; // the page watcher reloads
            } else {
                this.getCustomers();
            }
        },
        statusToggleLabel(item) {
            return item.status == 1
                ? this.__('deactivate_customer', 'Deactivate customer')
                : this.__('activate_customer', 'Activate customer');
        },
        addFilter() {
            this.customers = [];
            this.totalRows = 1;
            this.currentPage = 1;
            this.offset = 0;
            this.getCustomers();
        },
        getCustomers() {
            let vm = this;
            this.isLoading = true;
            this.loadError = false;
            // The list is paged on the server, so the search text goes to the server too (it only searched the loaded page).
            axios.get(this.$apiUrl + '/customers', { params: { limit: this.perPage, page: this.currentPage, search: this.filter || undefined, ...this.listFilterParams(), sort_by: this.sortBy || 'id', sort_dir: this.sortDesc ? 'desc' : 'asc' } })
                .then((response) => {
                    this.isLoading = false;
                    vm.isLoading = false;

                    this.customers = response.data.data;

                    this.totalRows = response.data.total;

                }).catch(error => {

                    vm.isLoading = false;
                    this.customers = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    if (error.request?.statusText) {
                        this.showError(error.request?.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong'));
                    }
                });

        },
        updateStatusCustomer(id) {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('you_want_to_change_status'),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-primary-500)',
                            }).then(result => {

                if (result.value) {
                    this.isLoading = true
                    let postData = {
                        id: id
                    }
                    axios.post(this.$apiUrl + '/customers/change', postData)
                        .then((response) => {
                            this.isLoading = false
                            this.getCustomers();
                            this.showMessage("success", response.data.message);
                        }).catch((error) => {
                            this.isLoading = false;
                            this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
                        });
                }
            });
        },

    }
};
</script>

<style scoped>
.customers-chips-row {
    padding: 12px 16px;
    border-bottom: 1px solid var(--ui-border);
}

.customers-joined-range {
    min-width: 220px;
    max-width: 280px;
}

/* Initial avatar in the name column */
.customer-avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: var(--ui-primary-soft);
    color: var(--theme-primary-600);
    font-size: 13px;
}
</style>
