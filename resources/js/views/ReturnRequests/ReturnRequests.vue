<template>
    <div>
        <page-header :title="__('return_requests')" spacing="mb-4"
            :home-to="isSellerRoute ? '/seller/dashboard' : (isDeliveryBoyRoute ? '/delivery_boy/dashboard' : '/dashboard')" />

        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" />
                        </div>
                        <div class="d-flex gap-2 align-items-center flex-wrap">
                            <ExportMenu v-if="!isDeliveryBoyRoute" :load="exportData" filename="return_requests"
                                :title="__('return_requests')" :disabled="!totalRows" />
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="getReturnRequests()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                        </div>
                    </div>
                    <!-- Admin / seller: Open / Completed / All chips (admin also Pending) and a request date range -->
                    <div v-if="!isDeliveryBoyRoute" class="rr-filters">
                        <status-filter-chips v-model="statusChip" :options="statusChips"
                            :label="__('return_status_filter', 'Return status filter')" @change="onFilterChange" />
                        <div class="rr-date">
                            <AppDateRange v-model="dateRange" :max-date="maxDate" @change="onFilterChange" />
                        </div>
                    </div>
                    <bulk-action-bar v-if="canBulk" :count="selected.length" @clear="selected = []">
                        <button type="button" class="btn btn-primary" :disabled="bulkBusy" @click="bulkStatus(2)">
                            <i class="bi bi-check-circle"></i> {{ __('approve', 'Approve') }}
                        </button>
                        <button type="button" class="btn btn-outline-danger" :disabled="bulkBusy" @click="bulkStatus(3)">
                            <i class="bi bi-x-circle"></i> {{ __('reject', 'Reject') }}
                        </button>
                    </bulk-action-bar>

                        <data-table :items="returnRequestsForTable" :fields="visibleFields" :local-paging="!isPaginatedApi"
                            :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage"
                            :page-options="pageOptions" :sort-direction="sortDirection" :busy="isLoading">

                            <template #head(select)>
                                <input type="checkbox" class="form-check-input" :checked="pageAllSelected" :aria-label="__('select_all', 'Select all')"
                                    @change="selected = togglePage(selected, returnRequests.map(r => r.id), $event.target.checked)">
                            </template>
                            <template #cell(select)="row">
                                <input type="checkbox" class="form-check-input" v-model="selected" :value="row.item.id" :aria-label="__('select', 'Select')">
                            </template>
                            <template #empty>
                                <empty-state v-if="filter || hasExtraFilter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else icon="arrow-return-left" compact :title="__('no_return_requests_yet', 'No return requests')"
                                    :text="__('no_return_requests_text', 'Return requests that customers send for delivered items appear here.')" />
                            </template>

                            <template #head(price)="row">
                                {{ __('price') + ' (' + $currency + ')' }}
                            </template>
                            <template #head(discounted_price)="row">
                                {{ __('discounted_price') + ' (' + $currency + ')' }}
                            </template>

                            <!-- One distinct pill per return status (colour family + icon, see statusPill) -->
                            <template #cell(status)="row">
                                <span class="figma-status-pill" :class="statusPill(row.item.status).cls">
                                    <i class="bi" :class="statusPill(row.item.status).icon" aria-hidden="true"></i>
                                    {{ statusLabel(row.item.status) || __('undefined') }}
                                </span>
                            </template>
                            <template #cell(created_at)="row">
                                {{ $dateTime(row.item.created_at) }}
                            </template>
                            <template #cell(reason)="row">
                                <div class="reason-cell-text">{{ row.item.reason }}</div>
                            </template>
                            <!-- Resolve name, product_name, variant_name when API sends object by lang code -->
                            <template #cell(order_number)="row">
                                <router-link v-if="orderLink(row.item)" :to="orderLink(row.item)" class="rr-order-link">
                                    #{{ orderNo(row.item) }}
                                </router-link>
                                <span v-else>{{ orderNo(row.item) ? '#' + orderNo(row.item) : '-' }}</span>
                            </template>
                            <template #cell(customer)="row">
                                <div class="rr-customer">
                                    <span class="rr-customer__name">{{ row.item.customer_name || row.item.name || '-' }}</span>
                                    <!-- masked numbers (seller without customer details) are shown but not dialable -->
                                    <a v-if="dialable(row.item.customer_mobile)" :href="'tel:' + row.item.customer_mobile"
                                        class="rr-customer__phone">{{ row.item.customer_mobile }}</a>
                                    <span v-else-if="row.item.customer_mobile" class="rr-customer__phone">{{ row.item.customer_mobile }}</span>
                                </div>
                            </template>
                            <template #cell(product_name)="row">
                                {{ row.item.product_name }}
                            </template>
                            <template #cell(variant_name)="row">
                                <bdi>{{ row.item.variant_name }}</bdi>
                            </template>
                            <template #cell(actions)="row">
                                <row-actions :can-edit="$can('return_request_update')"
                                    :can-delete="$can('return_request_delete')" @edit="edit_record = row.item"
                                    @delete="deleteReturnRequests(row.item)" />
                            </template>

                        </data-table>

                </div>
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>

<script>
import EditRecord from './Edit';
import Auth from '../../Auth.js';
import ExportMenu from '../../components/ExportMenu.vue';
import StatusFilterChips from '../../components/Orders/StatusFilterChips.vue';
import moment from 'moment';
import { runBulk, togglePage } from '../../utils/panelBulk';
import { undoableDelete } from '../../utils/undoDelete';

export default {
    components: {
        'app-edit-record': EditRecord,
        ExportMenu,
        StatusFilterChips,
    },
    data: function () {
        return {
            login_user: Auth.user,
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'order_number', label: __('order_id', 'Order'), class: 'text-center' },
                { key: 'customer', label: __('customer', 'Customer'), class: 'text-center' },
                { key: 'product_name', label: __('product_name'), sortable: true, class: 'text-center' },
                { key: 'variant_name', label: __('variant'), sortable: true, class: 'text-center' },
                { key: 'quantity', label: __('quantity'), sortable: true, class: 'text-center' },
                { key: 'sub_total', label: __('total'), sortable: true, class: 'text-center', formatter: (v) => window.$money(v) },
                ...(Auth.user.role_id == 4 ? [{ key: 'delivery_boy_bonus_amount', label: __('bonus', 'Bonus'), sortable: true, class: 'text-center' }] : []),
                { key: 'status', label: __('status'), sortable: true, class: 'text-center' },
                { key: 'reason', label: __('reason'), sortable: true, class: 'text-center' },
                { key: 'created_at', label: __('date'), sortable: true, class: 'text-center' },
                { key: "actions", label: __("actions") }
            ],
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            page: 1,

            isLoading: false,
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            create_new: null,
            edit_record: null,
            returnRequests: [],
            selected: [],
            bulkBusy: false,
            // Open (still in progress) is the default view; '' = all
            statusChip: 'open',
            dateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
        }
    },
    computed: {
        // Seller: Open / Completed / All (is_completed). Admin adds Pending (status=1) for the bulk approve / reject work.
        statusChips() {
            const chips = [{ value: 'open', label: this.__('open', 'Open'), tone: 'warn' }];
            if (!this.isSellerRoute) chips.push({ value: 'pending', label: this.__('pending', 'Pending'), tone: 'info' });
            chips.push({ value: 'completed', label: this.__('completed', 'Completed'), tone: 'success' });
            chips.push({ value: '', label: this.__('all', 'All') });
            return chips;
        },
        hasExtraFilter() {
            return !this.isDeliveryBoyRoute && (this.statusChip !== '' || !!(this.dateRange && this.dateRange.startDate));
        },
        // Bulk approve / reject: admin panel only (sellers and riders have their own status steps)
        canBulk() {
            return !this.isSellerRoute && !this.isDeliveryBoyRoute && ![3, 4].includes(Number(this.login_user.role_id))
                && this.$can('return_request_update');
        },
        visibleFields() {
            return this.canBulk ? [{ key: 'select', label: '', class: 'text-center' }, ...this.fields] : this.fields;
        },
        pageAllSelected() {
            return this.returnRequests.length > 0 && this.returnRequests.every(r => this.selected.includes(r.id));
        },
        isSellerRoute() {
            return this.$route.path.startsWith('/seller/');
        },
        isDeliveryBoyRoute() {
            return this.$route.path.startsWith('/delivery_boy/');
        },
        // every role (admin, seller, delivery boy) loads one page at a time
        isPaginatedApi() {
            return true;
        },
        pageStart() {
            if (this.totalRows === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
        appLocale() {
            return (typeof window !== 'undefined' && (window.appLocale || (window.localStorage && window.localStorage.getItem('lang')))) || 'en';
        },
        returnRequestsForTable() {
            return this.returnRequests || [];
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
    mounted() {
        // totalRows set in getReturnRequests when data loads
    },
    created: function () {
        this._handleReturnRequestSaved = (message) => {
            this.showMessage("success", message);
            this.getReturnRequests();
            this.create_new = null;
        };
        this.$eventBus.$on('returnRequestSaved', this._handleReturnRequestSaved);
        this.getReturnRequests();
    },
    beforeUnmount() {
        this.$eventBus.$off('returnRequestSaved', this._handleReturnRequestSaved);
    },
    watch: {
        filter() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getReturnRequests();
            }
        },
        currentPage() {
            this.getReturnRequests();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getReturnRequests();
            }
        }
    },
    methods: {
        togglePage,
        // Query params for the chips + date range (sellerIndex and the admin index accept the same names)
        filterParams() {
            if (this.isDeliveryBoyRoute) return {};
            const day = (d) => (d ? moment(d).format('YYYY-MM-DD') : '');
            const p = {};
            if (this.statusChip === 'open') p.is_completed = 0;
            else if (this.statusChip === 'completed') p.is_completed = 1;
            else if (this.statusChip === 'pending') p.status = 1;
            const r = this.dateRange || {};
            if (r.startDate) { p.startDate = day(r.startDate); p.endDate = day(r.endDate || r.startDate); }
            return p;
        },
        onFilterChange() {
            this.selected = [];
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getReturnRequests();
        },
        clearFilters() {
            this.filter = '';
            this.statusChip = '';
            this.dateRange = { startDate: null, endDate: null };
            this.onFilterChange();
        },
        orderNo(item) {
            return item.order_number || item.order_id || '';
        },
        // Order page of the current panel (delivery boys open orders from their own lists, so plain text there)
        orderLink(item) {
            const id = item.order_id || item.order_number;
            if (!id || this.isDeliveryBoyRoute) return null;
            return (this.isSellerRoute ? '/seller/orders/view/' : '/orders/view/') + id;
        },
        dialable(phone) {
            return !!phone && !String(phone).includes('*');
        },
        statusPill(s) {
            const map = {
                1: { cls: 'bg-warning', icon: 'bi-hourglass-split' },
                2: { cls: 'bg-success', icon: 'bi-check-circle' },
                3: { cls: 'bg-danger', icon: 'bi-x-circle' },
                4: { cls: 'bg-info rr-pill--outline', icon: 'bi-person' },
                5: { cls: 'bg-primary rr-pill--outline', icon: 'bi-truck' },
                6: { cls: 'bg-info', icon: 'bi-box-seam' },
                7: { cls: 'bg-secondary rr-pill--dashed', icon: 'bi-slash-circle' },
                8: { cls: 'bg-primary', icon: 'bi-shop' },
            };
            return map[Number(s)] || { cls: 'bg-secondary', icon: 'bi-question-circle' };
        },
        apiEndpoint() {
            if (this.login_user.role_id == 3) return '/seller/return_requests';
            if (this.login_user.role_id == 4) return '/delivery_boy/return_requests';
            return '/return_requests';
        },
        statusLabel(s) {
            const map = { 1: 'pending', 2: 'approved', 3: 'rejected', 4: 'delivery_boy_assigned', 5: 'out_for_pickup',
                6: 'received_from_customer', 7: 'cancelled', 8: 'return_to_seller' };
            return map[Number(s)] ? this.__(map[Number(s)]) : String(s ?? '');
        },
        // Every row matching the search (the API pages with offset / limit, at most 100 a page).
        async exportData() {
            const all = [];
            const limit = 100;
            for (let offset = 0; offset < 10000; offset += limit) {
                const { data } = await axios.get(this.$apiUrl + this.apiEndpoint(), { params: { ...this.filterParams(), search: this.filter || '', offset, limit } });
                const rows = Array.isArray(data && data.data) ? data.data : [];
                all.push(...rows);
                if (rows.length < limit || all.length >= (Number(data.total) || 0)) break;
            }
            const cols = this.fields.filter(f => f.key !== 'actions');
            return {
                columns: cols.map(f => f.label),
                rows: all.map(r => cols.map(f => {
                    if (f.key === 'status') return this.statusLabel(r.status);
                    if (f.key === 'customer') return [r.customer_name || r.name || '', r.customer_mobile || ''].filter(Boolean).join(' / ');
                    if (f.key === 'order_number') return this.orderNo(r);
                    return r[f.key] ?? '';
                })),
            };
        },
        // Approve (2) / reject (3) the selected requests, each through the single status update (refund on approval).
        bulkStatus(status) {
            const n = this.selected.length;
            this.bulkBusy = true;
            runBulk(this, {
                url: '/return_requests/bulk_status', ids: this.selected, payload: { status },
                text: (status === 2
                    ? this.__('approve_selected_returns', 'Approve :count return requests? Each approved item is refunded to the customer wallet.')
                    : this.__('reject_selected_returns', 'Reject :count return requests?')).replace(':count', n),
                danger: status === 3,
                remark: 'optional',
            }).then(changed => {
                if (changed) { this.selected = []; this.getReturnRequests(); }
            }).finally(() => { this.bulkBusy = false; });
        },

        getReturnRequests() {
            this.isLoading = true

            const apiEndpoint = this.apiEndpoint();

            const isPaginatedApi = this.isPaginatedApi;
            const offset = isPaginatedApi ? (this.currentPage - 1) * this.perPage : 0;
            const limit = isPaginatedApi ? this.perPage : 1000;

            let url = this.$apiUrl + apiEndpoint + "?search=" + encodeURIComponent(this.filter || "");
            if (isPaginatedApi) {
                url += "&offset=" + offset + "&limit=" + limit;
            }
            const extra = new URLSearchParams(this.filterParams()).toString();
            if (extra) url += "&" + extra;

            axios.get(url)
                .then((response) => {
                    this.returnRequests = response.data.data || [];
                    this.totalRows = (isPaginatedApi && response.data.total) ? response.data.total : this.returnRequests.length;
                    this.isLoading = false;
                })
                .catch(() => {
                    this.isLoading = false;
                    this.showError(this.__('something_went_wrong', 'Something went wrong!'));
                });
        },
        // One row: hidden at once with an Undo toast, deleted on the server after a few seconds.
        deleteReturnRequests(item) {
            const endpoint = this.login_user.role_id == 3 ? '/seller/return_requests_delete' : '/return_requests/delete';
            undoableDelete({
                message: this.__('return_request_deleted', 'Return request deleted'),
                hide: () => {
                    this.returnRequests = this.returnRequests.filter(r => r.id !== item.id);
                    this.selected = this.selected.filter(id => id !== item.id);
                },
                restore: () => this.getReturnRequests(),
                commit: () => axios.post(this.$apiUrl + endpoint, { id: item.id }),
            }).then(done => { if (done) this.getReturnRequests(); });
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
        },
    }
};
</script>
<style scoped>
.reason-cell-text {
    white-space: normal;
    word-break: break-word;
    max-width: 320px;
    text-align: start;
    font-size: 13px;
}

/* Chips + date range row */
.rr-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    border-top: 1px solid var(--ui-border);
}
.rr-filters :deep(.sfc) {
    flex: 1 1 auto;
    min-width: 0;
}
.rr-date {
    padding: 0 20px 8px;
    min-width: 260px;
}

/* Status pills: same family twice is told apart by fill vs outline (and the icon).
   Outline = no tint, coloured border; dashed = cancelled (neutral, not the red of rejected). */
.figma-status-pill {
    gap: 4px;
}
.figma-status-pill.rr-pill--outline {
    background: transparent !important;
}
.figma-status-pill.rr-pill--dashed {
    border-style: dashed !important;
    border-color: var(--ui-border-strong) !important;
}
body.theme-dark .figma-status-pill.rr-pill--dashed {
    border: 1px dashed var(--ui-border-strong) !important;
}

.rr-order-link {
    font-weight: 600;
    white-space: nowrap;
}
.rr-customer {
    display: flex;
    flex-direction: column;
    align-items: center;
    line-height: 1.3;
}
.rr-customer__phone {
    font-size: 12px;
}
span.rr-customer__phone {
    color: var(--ui-text-muted);
}
body.theme-dark span.rr-customer__phone {
    color: var(--ui-text-muted) !important;
}


@media (max-width: 767.98px) {

    .reason-cell-text {
        max-width: none;
    }
    .rr-date {
        width: 100%;
        min-width: 0;
    }
}
</style>
