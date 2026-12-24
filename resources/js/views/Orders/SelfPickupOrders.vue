<template>
    <div class="orders-page-container">
        <page-header :title="__('self_pickup_orders')" spacing="mb-4" />

        <!-- Status tiles: each one filters the list by its status (click again to show all) -->
        <order-status-tiles :tiles="statusTiles" :loading="statusCountsLoading" :model-value="status"
            :label="__('order_status', 'Order Status')" @update:model-value="setStatusFilter" />

        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div
                        class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="search"
                                :placeholder="__('search_by_property_name_or_id', 'Search by Order ID, User or Seller')"
                                @input="handleFilterChange()" />
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                <base-icon name="Funnel" width="16" height="16" useCurrentColor />
                                <span>{{ __('filters', 'Filters') }}</span>
                                <span v-if="activeFilterCount" class="filter-count-badge" :aria-label="activeFilterCount + ' ' + __('filters', 'Filters')">{{ activeFilterCount }}</span>
                                <i class="bi ms-1" :class="showFilters ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                            </button>

                            <saved-views storage-key="self_pickup_orders" :current="viewFilters" @apply="applyView" />
                            <export-csv-button v-if="!isSeller" path="/exports/orders/self_pickup" :params="exportParams"
                                filename="self-pickup-orders.csv" :title="__('self_pickup_orders')" />
                            <column-picker :fields="orderFields" storage-key="self_pickup_orders" />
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
                                            <AppDateRange v-model="dateRange" :max-date="maxDate" @change="handleFilterChange" />
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4" v-if="!isSeller">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('seller') }}</label>
                                        <AppSelect v-model="seller" :options="[{ id: '', name: __('all_sellers') }, ...(sellers || []).map(x => ({ id: x.id, name: getDisplayName(x.name) }))]"
                                            :allow-empty="false" :placeholder="__('all_sellers')" @update:model-value="$nextTick(handleFilterChange)" />
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('status') }}</label>
                                        <AppSelect v-model="status" @change="handleFilterChange()" :allow-empty="false" :placeholder="__('all_orders')"
                                            :options="[{ id: '', name: __('all_orders') }, ...(statuses || []).map(s => ({ id: s.id, name: getStatusDisplayName(s) }))]" />
                                    </div>
                                </div>
                            </div>
                            <div class="figma-filter-actions">
                                <button type="button" class="btn btn-sm btn-filter-clear" :disabled="!activeFilterCount" @click="clearFilters">
                                    <i class="bi bi-x-circle" aria-hidden="true"></i>
                                    <span>{{ __('clear_filters', 'Clear filters') }}</span>
                                </button>
                            </div>
                        </div>
                    </b-collapse>

                    <!-- On going (default) / Completed / All (admin only: the frozen seller endpoint has no stage filter) -->
                    <status-filter-chips v-if="!isSeller" :options="stageChips" :model-value="stage" :label="__('order_stage', 'Order stage')"
                        @update:model-value="setStage" />
                    <!-- Seller: quick status chips (no counts; the seller endpoint filters by status) -->
                    <status-filter-chips v-else :options="sellerStatusChips" :model-value="String(status || '')"
                        :label="__('order_status', 'Order Status')" @update:model-value="setStatusFilter" />

                    <!-- Bulk status change (admin): one update_self_pickup_status call per order, one after the other -->
                    <bulk-action-bar v-if="canBulkUpdate" class="orders-bulk" :count="selectedOrders.length" @clear="selectedOrders = []">
                        <div class="bulk-status-select">
                            <AppSelect v-model="bulkStatusId" size="sm" :options="bulkStatusOptions" :disabled="bulkBusy"
                                :placeholder="__('change_status_to', 'Change status to…')" />
                        </div>
                        <button type="button" class="btn btn-primary" :disabled="!bulkStatusId || bulkBusy" @click="bulkUpdateStatus">
                            <template v-if="bulkBusy"><b-spinner small></b-spinner> {{ bulkDone }} / {{ bulkTotal }}</template>
                            <template v-else>{{ __('apply', 'Apply') }}</template>
                        </button>
                        <span class="bulk-divider" aria-hidden="true"></span>
                        <!-- One invoice PDF for every selected order: download or print (self-pickup orders have no delivery receipt) -->
                        <order-docs-menu kind="invoice" :ids="selectedOrders" :seller="isSellerPanel" />
                    </bulk-action-bar>

                    <empty-state v-if="loadError" icon="exclamation-triangle" :title="__('orders_failed_to_load', 'The orders could not be loaded')"
                        :text="loadError" :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getSelfPickupOrders" />

                        <data-table v-show="!loadError" :items="orders" :fields="visibleFields"
                            :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                            v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                            :busy="isLoading" :total-rows="totalOrderRows" v-model:current-page="currentPage"
                            v-model:per-page="perPage" :page-options="pageOptions">

                            <template #head(select)>
                                <input type="checkbox" class="form-check-input m-0" :checked="allOrdersSelected"
                                    :aria-label="__('select_all', 'Select all')" @change="toggleAllOrders($event.target.checked)">
                            </template>
                            <template #cell(select)="row">
                                <input type="checkbox" class="form-check-input m-0" :value="row.item.id" v-model="selectedOrders"
                                    :aria-label="__('select', 'Select') + ' #' + row.item.id" @click.stop>
                            </template>
                            <template #cell(id)="row">
                                <router-link :to="{ name: viewRouteName, params: { id: row.item.id } }" class="figma-link-blue order-id-link">
                                    #{{ row.item.id }}
                                </router-link>
                            </template>

                            <template #cell(user_name)="row">
                                <div class="d-flex flex-column">
                                    <span class="figma-customer-name">{{ row.item.user_name }}</span>
                                    <span class="figma-customer-email">{{ row.item.email || $filters.mobileMask(row.item.mobile) }}</span>
                                </div>
                            </template>

                            <template #cell(seller_name)="row">
                                <div class="d-flex flex-column">
                                    <span class="figma-seller-name">{{ row.item.seller_name }}</span>
                                    <span class="figma-seller-id" v-if="row.item.seller_id">{{ __('id') }} - {{ row.item.seller_id }}</span>
                                </div>
                            </template>

                            <template #cell(total_items)="row">
                                <div class="d-flex align-items-center justify-content-center">
                                    <a href="javascript:void(0)" @click="openOrderModal(row.item)"
                                        class="figma-link-blue">
                                        {{ row.item.total_items || 0 }} {{ __('items') }}
                                        <i class="bi bi-box-arrow-up-right" style="font-size: 0.75rem;"></i>
                                    </a>
                                </div>
                            </template>

                            <template #cell(total)="row">
                                <div class="d-flex flex-column">
                                    <span class="figma-amount-bold text-dark">{{ $currency }}{{ $money(row.item.payable_total ?? row.item.total) }}</span>
                                    <span class="figma-text-muted small" v-if="row.item.payment_method">{{ paymentMethodLabel(row.item.payment_method) }}</span>
                                </div>
                            </template>

                            <template #cell(additional_charges)="row">
                                <div v-if="row.item.additional_charges && row.item.additional_charges.length > 0">
                                    <span>{{ $currency }}{{ formatAmount(getAdditionalChargesTotal(row.item.additional_charges)) }}</span>
                                    <i class="fa fa-info-circle text-primary ms-1" v-b-tooltip.hover
                                        :title="getAdditionalChargesTooltip(row.item.additional_charges)"></i>
                                </div>
                                <span v-else>{{ $currency }}0</span>
                            </template>

                            <template #cell(wallet_balance)="row">
                                {{ $currency }}{{ row.item.wallet_balance || 0 }}
                            </template>

                            <template #cell(remaining_final)="row">
                                <span class="figma-amount-bold">{{ $currency }}{{ payableTotal(row.item) }}</span>
                            </template>

                            <template #cell(created_at)="row">
                                <div class="d-flex flex-column">
                                    <span class="figma-date-bold">{{ formatDateBold(row.item.created_at) }}</span>
                                    <span class="figma-time-light"><bdi dir="ltr">{{ formatTimeLight(row.item.created_at) }}</bdi></span>
                                </div>
                            </template>

                            <template #cell(active_status)="row">
                                <span class="figma-status-pill" :class="getStatusBadgeClass(row.item.active_status)">
                                    {{ getStatusName(row.item.active_status) }}
                                </span>
                            </template>

                            <template #cell(actions)="row">
                                <row-actions :view-to="{ name: viewRouteName, params: { id: row.item.id } }"
                                    :can-delete="$can('self_pickup_order_delete') && !isSeller && isDeletableStatus(row.item.active_status)"
                                    @delete="deleteOrder(row.index, row.item.id)" />
                            </template>

                            <template #bottom-row>
                                <template v-if="orders.length > 0 && !isLoading">
                                    <b-td :colspan="beforeTotalColspan"
                                        class="figma-total-label-cell align-middle">{{ __('page_total', 'Page total') }}</b-td>
                                    <b-td class="figma-total-amount-cell align-middle">{{ $currency }}{{ $money(total_amount) }}</b-td>
                                    <b-td :colspan="afterTotalColspan"
                                        class="figma-total-empty-cell align-middle"></b-td>
                                </template>
                            </template>
                        </data-table>
                </div>
            </div>
        </section>
        <order-items-modal ref="order-details-modal" :order="selectedOrder" :loading="isModalLoading" />
    </div>
</template>
<script>
import OrderListViews from '../../mixins/OrderListViews';
import { sumPayable, payableTotal } from '../../utils/orderTotals.js';
import moment from "moment";
import axios from "axios";
import PanelContext from '../../mixins/PanelContext';
import OrderDocsMenu from '../../components/Orders/OrderDocsMenu.vue';
import OrderItemsModal from '../../components/OrderItemsModal.vue';
import OrderStatusTiles from '../../components/Orders/OrderStatusTiles.vue';
import OrderStageFilter from '../../mixins/OrderStageFilter';
import StatusFilterChips from '../../components/Orders/StatusFilterChips.vue';
import { readOrderFilter, writeOrderFilter } from '../../mixins/OrderFilterStorage';
import { saveOrderNav, fmtDate } from '../../utils/orderListTools.js';

export default {
    mixins: [OrderListViews, OrderStageFilter, PanelContext],
    name: "self_pickup_orders",
    components: { OrderItemsModal, OrderStatusTiles, StatusFilterChips, OrderDocsMenu },
    data: function () {
        return {
            dateRange: { startDate: null, endDate: null },
            deliveryDateRange: { startDate: null, endDate: null },

            maxDate: new Date(),
            seller: "",
            status: "",
            search: "",
            selectedOrders: [],
            bulkStatusId: '',
            bulkBusy: false,
            bulkDone: 0,
            bulkTotal: 0,
            loadError: '',
            orderFields: [
                { key: 'select', label: '', sortable: false, class: 'text-center col-select' },
                { key: 'id', label: __('order_id', 'Order ID'), sortable: false, class: 'text-start col-id' },
                { key: 'user_name', label: __('customer'), sortable: false, class: 'text-start col-customer' },
                { key: 'seller_name', label: __('seller'), sortable: false, class: 'text-start col-seller' },
                { key: 'total_items', label: __('total_items'), sortable: false, class: 'text-center col-items' },
                { key: 'total', label: __('payment'), sortable: false, class: 'text-start col-payment' },
                { key: 'additional_charges', label: __('a_charges'), sortable: false, class: 'text-start', hidden: true },
                { key: 'wallet_balance', label: __('wallet_used'), sortable: false, class: 'text-start', hidden: true },
                { key: 'remaining_final', label: __('ftotal'), sortable: false, class: 'text-start', hidden: true },
                { key: 'created_at', label: __('order_date_time'), sortable: false, class: 'text-start col-date' },
                { key: 'active_status', label: __('status'), sortable: false, class: 'text-center col-status' },
                { key: "actions", label: __('action'), class: 'col-actions' }
            ],
            showFilters: false,
            footClone: false,

            totalOrderRows: 1,

            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            page: 1,

            isLoading: false,
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            statuses: [],

            orders: [],
            total_amount: 0,
            delivery_charge: 0,
            remaining_final: 0,
            additional_charges_total: 0,

            sellers: null,
            itemCurrentPage: 1,
            itemPerPage: this.$perPage,
            itemPageOptions: this.$pageOptions,
            selectedTab: '',
            selectedOrder: null,
            isModalLoading: false,
            statusCounts: {},
            statusCountsLoading: true,

        }
    },
    computed: {
        // Filters are restored from localStorage, so the list can open already filtered. The count on the
        // Filters button shows that (an empty list with no visible filter looked like missing orders).
        activeFilterCount() {
            const isSet = (v) => v !== null && v !== undefined && v !== '' && v !== 'null' && v !== 'undefined';
            return [
                this.dateRange && this.dateRange.startDate,
                this.deliveryDateRange && this.deliveryDateRange.startDate,
                this.seller,
                this.status,
            ].filter(isSet).length;
        },
        sortOptions() {
            return this.orderFields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        // The seller panel (owner or seller staff with a custom role) from the URL, not the role name (PanelContext).
        isSeller() {
            return this.isSellerPanel;
        },
        visibleFields() {
            let fields = this.orderFields.filter(f => !f.hidden && (f.key !== 'select' || this.canBulkUpdate));
            if (this.isSeller) {
                return fields.filter(field => field.key !== 'seller_name');
            }
            return fields;
        },
        viewRouteName() {
            return this.isSeller ? 'SellerViewSelfPickupOrder' : 'ViewSelfPickupOrder';
        },
        canBulkUpdate() {
            return !this.isSeller && this.$can('self_pickup_order_update');
        },
        allOrdersSelected() {
            return (this.orders || []).length > 0 && this.orders.every(o => this.selectedOrders.includes(o.id));
        },
        // Pickup statuses only (Pending, Ready for pickup, Picked up, Cancelled), from /order_statuses/self_pickup.
        bulkStatusOptions() {
            return (this.statuses || []).filter(st => [7, 9, 10, 11].includes(Number(st.id)))
                .map(st => ({ id: st.id, name: this.getStatusDisplayName(st) }));
        },
        sellerStatusChips() {
            return [
                { value: '', label: this.__('all', 'All') },
                { value: '9', label: this.__('pending', 'Pending'), tone: 'warn' },
                { value: '10', label: this.__('ready_for_pickup', 'Ready for Pickup'), tone: 'info' },
                { value: '11', label: this.__('picked_up', 'Picked Up'), tone: 'success' },
                { value: '7', label: this.__('cancelled', 'Cancelled'), tone: 'error' },
            ];
        },
        statusTiles() {
            const count = ids => ids.reduce((sum, id) => sum + (Number(this.statusCounts[id]) || 0), 0);
            return [
                { key: 'pending', label: this.__('pending'), value: count([9]), status: 9, icon: 'Total order', iconBgClass: 'bg-stat-orange' },
                { key: 'ready', label: this.__('ready_for_pickup'), value: count([10]), status: 10, icon: 'Ready to ship', iconBgClass: 'bg-stat-blue' },
                { key: 'picked', label: this.__('picked_up'), value: count([11]), status: 11, icon: 'check', iconBgClass: 'bg-stat-green' },
                { key: 'cancelled', label: this.__('cancelled'), value: count([7]), status: 7, icon: 'total cancel', iconBgClass: 'bg-stat-red' },
            ];
        },
        beforeTotalColspan() {
            const index = this.visibleFields.findIndex(f => f.key === 'total');
            return index > -1 ? index : 4;
        },
        afterTotalColspan() {
            const index = this.visibleFields.findIndex(f => f.key === 'total');
            return index > -1 ? (this.visibleFields.length - index - 1) : 3;
        },
        pageStart() {
            if (this.totalOrderRows === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalOrderRows);
        },
    },
    // Opening an order: keep this page's order ids for the order page's Previous / Next.
    beforeRouteLeave(to, from, next) {
        if (to.name === this.viewRouteName) saveOrderNav('selfPickupNav', (this.orders || []).map(o => o.id), from.fullPath);
        next();
    },
    created: function () {
        this.loadFilter();
        this.getSelfPickupOrderStatus();
        this.getSelfPickupOrders();
    },
    watch: {
        currentPage() {
            this.getSelfPickupOrders();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getSelfPickupOrders();
            }
        },

    },
    methods: {
        payableTotal,
        // Current filters / search (no paging) for the CSV export (admin).
        exportParams() {
            const day = d => (d != null && moment(d).isValid()) ? moment(d).format('YYYY-MM-DD') : '';
            return {
                startDate: day(this.dateRange.startDate),
                endDate: day(this.dateRange.endDate),
                seller: this.seller,
                status: this.status,
                stage: this.status ? '' : this.stage,
                search: this.search,
            };
        },
        toggleAllOrders(on) {
            const ids = (this.orders || []).map(o => o.id);
            this.selectedOrders = on ? [...new Set([...this.selectedOrders, ...ids])] : this.selectedOrders.filter(id => !ids.includes(id));
        },
        // Same call as the order page (POST orders/update_self_pickup_status), once per selected order; the server checks
        // each one, refused orders are listed with its reason and stay selected.
        bulkUpdateStatus() {
            const ids = [...this.selectedOrders];
            const target = (this.bulkStatusOptions.find(o => Number(o.id) === Number(this.bulkStatusId)) || {}).name || '';
            this.$swal.fire({
                title: this.__('are_you_sure', 'Are you sure?'),
                text: this.__('bulk_change_order_status', 'Change the status of the selected orders to') + ' "' + target + '" (' + ids.length + ')',
                icon: 'warning', showCancelButton: true,
                confirmButtonText: this.__('yes_sure', 'Yes, sure'), cancelButtonText: this.__('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
            }).then(async result => {
                if (!result.value) return;
                this.bulkBusy = true;
                this.bulkDone = 0;
                this.bulkTotal = ids.length;
                const failed = [];
                let done = 0;
                for (const id of ids) {
                    try {
                        const { data } = await axios.post(this.$apiUrl + '/orders/update_self_pickup_status', { order_id: id, status_id: this.bulkStatusId });
                        if (data && data.status === 1) done++;
                        else failed.push({ id, message: (data && data.message) || this.__('something_went_wrong', 'Something went wrong!') });
                    } catch (e) {
                        failed.push({ id, message: (e && e.response && e.response.data && e.response.data.message) || e.message || this.__('something_went_wrong', 'Something went wrong!') });
                    }
                    this.bulkDone++;
                }
                this.bulkBusy = false;
                const esc = t => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;');
                const lines = failed.slice(0, 8).map(f => '#' + f.id + ': ' + esc(f.message));
                this.$swal.fire({
                    icon: failed.length ? (done ? 'warning' : 'error') : 'success',
                    title: this.__('bulk_status_summary', ':done updated, :failed failed').split(':done').join(done).split(':failed').join(failed.length),
                    html: lines.length ? '<div style="text-align:start;font-size:13px">' + lines.join('<br>') + (failed.length > 8 ? '<br>…' : '') + '</div>' : '',
                });
                this.selectedOrders = failed.map(f => f.id);
                this.bulkStatusId = '';
                this.getSelfPickupOrders();
            });
        },
        openOrderModal(order) {
            this.selectedOrder = order;
            this.$refs['order-details-modal'].show();
            if (this.selectedOrder.order_items && this.selectedOrder.order_items.length === 0) {
                this.isModalLoading = true;
                axios.get(this.$apiUrl + '/orders/view/' + order.id)
                    .then(res => {
                        this.selectedOrder.order_items = res.data.data.order_items || [];
                        this.isModalLoading = false;
                    })
                    .catch(() => {
                        this.isModalLoading = false;
                        this.showError(__('failed_to_load_order_items', 'Failed to load order items'));
                    });
            }
        },
        setStatusCounts(data) {
            this.statusCountsLoading = false;
            if (data.status_counts) {
                this.statusCounts = data.status_counts;
            } else if (Array.isArray(data.status_order_count)) {
                this.statusCounts = Object.fromEntries(data.status_order_count.map(row => [row.id, row.order_count]));
            }
        },
        getSelfPickupOrderStatus: function (tabTitle) {
            let vm = this;
            axios.get(this.$apiUrl + '/order_statuses/self_pickup').then((response) => {
                this.isLoading = false
                this.statuses = response.data.data;
            }).catch(error => {
                vm.isLoading = false;
                if (error?.request?.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
            });
        },
        onTabChange(tabTitle) {
            this.selectedTab = tabTitle;
        },
        // Reset every filter in the Filters panel (search keeps its own box) and reload page 1.
        clearFilters() {
            this.stage = 'ongoing';
            this.dateRange = { startDate: null, endDate: null };
            if (this.deliveryDateRange) this.deliveryDateRange = { startDate: null, endDate: null };
            this.seller = '';
            this.status = '';
            if ('currentPage' in this) this.currentPage = 1;
            this.handleFilterChange();
        },
        // A status tile was clicked: filter by its status ('' = all) from page 1.
        setStatusFilter(value) {
            this.status = value === null || value === undefined ? '' : value;
            this.saveFilters();
            if (this.currentPage !== 1) {
                this.currentPage = 1; // the page watcher reloads
            } else {
                this.getSelfPickupOrders();
            }
        },
        // Kept per panel (OrderFilterStorage): the admin and seller self-pickup lists no longer share filters.
        saveFilters() {
            this.saveStage();
            writeOrderFilter('selfPickupDateRangeStartDateFilter', this.dateRange.startDate);
            writeOrderFilter('selfPickupDateRangeEndDateFilter', this.dateRange.endDate);
            writeOrderFilter('selfPickupSellerFilter', this.seller);
            writeOrderFilter('selfPickupStatusFilter', this.status);
            writeOrderFilter('selfPickupSearchFilter', this.search);
        },
        handleFilterChange() {
            this.saveFilters();
            this.getSelfPickupOrders();
        },
        loadFilter() {
            this.loadStage('selfPickupStageFilter');
            const saveddateRangeStartDateFilter = readOrderFilter('selfPickupDateRangeStartDateFilter');
            if (saveddateRangeStartDateFilter && saveddateRangeStartDateFilter != null && moment(saveddateRangeStartDateFilter).isValid()) {
                this.dateRange.startDate = saveddateRangeStartDateFilter;
            }
            const saveddateRangeEndDateFilter = readOrderFilter('selfPickupDateRangeEndDateFilter');
            if (saveddateRangeEndDateFilter && saveddateRangeEndDateFilter != null && moment(saveddateRangeEndDateFilter).isValid()) {
                this.dateRange.endDate = saveddateRangeEndDateFilter;
            }
            const savedSeller = readOrderFilter('selfPickupSellerFilter');
            if (savedSeller) {
                this.seller = savedSeller;
            }
            const savedStatus = readOrderFilter('selfPickupStatusFilter');
            if (savedStatus) {
                this.status = savedStatus;
            }
            const savedSearchFilter = readOrderFilter('selfPickupSearchFilter');
            if (savedSearchFilter) {
                this.search = savedSearchFilter;
            }
        },
        getSelfPickupOrders() {
            let vm = this;
            this.isLoading = true

            const apiEndpoint = this.isSeller ? '/seller/self_pickup_orders' : '/orders/self_pickup';
            this.loadError = '';

            const param = {
                "startDate": (this.dateRange.startDate != null && moment(this.dateRange.startDate).isValid()) ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                "endDate": (this.dateRange.endDate != null && moment(this.dateRange.endDate).isValid()) ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                "seller": this.seller,
                "status": this.status,
                // admin only; a chosen status shows under every stage
                ...(this.isSeller ? {} : { stage: this.status ? '' : this.stage }),
                page: this.currentPage,
                per_page: this.perPage,
                item_page: this.itemCurrentPage,
                item_per_page: this.itemPerPage,
                search: this.search
            }

            axios.get(this.$apiUrl + apiEndpoint, {
                params: param
            }).then((response) => {
                if (!this.isSeller && response.data.data.sellers) {
                    this.sellers = response.data.data.sellers;
                }
                this.orders = response.data.data.orders.map(o => {
                    o.order_items = [];
                    o.itemsLoading = false;
                    return o;
                });
                this.totalOrderRows = response.data.data.orders_total;
                this.setStatusCounts(response.data.data);

                // Payable totals (after promo, wallet, cancels), the amount shown on each row.
                this.total_amount = this.orders.map(item => Number(item.payable_total ?? item.total)).reduce((prev, curr) => prev + curr, 0).toFixed(2);
                this.additional_charges_total = this.orders
                    .map(item => this.getAdditionalChargesTotal(item.additional_charges || []))
                    .reduce((prev, curr) => prev + curr, 0)
                    .toFixed(2);
                this.remaining_final = sumPayable(this.orders);

                this.isLoading = false;

            }).catch(error => {
                vm.isLoading = false;
                this.statusCountsLoading = false;
                // Error + Retry in place of the table (an empty "No records" looked like there were no orders).
                this.loadError = (error && error.response && error.response.data && error.response.data.message)
                    || (error && error.message) || this.__('something_went_wrong', 'Something went wrong!');
            });
        },
        // Only an unpaid, cancelled or returned order can be deleted; cancel a live one first (the server enforces it too).
        isDeletableStatus(statusId) {
            return [1, 7, 8].includes(Number(statusId));
        },
        deleteOrder(index, id) {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('you_want_be_able_to_revert_this'),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                if (result.value) {
                    this.isLoading = true
                    let postData = {
                        id: id
                    }
                    axios.post(this.$apiUrl + '/orders/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            let data = response.data;
                            // The server refuses a live or paid order / item (cancel it first): keep the row and say why.
                            if (data.status === 1) {
                                this.orders.splice(index, 1)
                                this.showSuccess(data.message)
                            } else {
                                this.showError(data.message)
                            }
                        })
                        .catch(() => {
                            this.isLoading = false
                            this.showError(__('something_went_wrong'))
                        });
                }
            });
        },
        getAdditionalChargesTotal(charges) {
            if (!charges || !Array.isArray(charges)) return 0;
            return charges.reduce((total, charge) => total + (parseFloat(charge.amount) || 0), 0);
        },
        getAdditionalChargesTooltip(charges) {
            if (!charges || !Array.isArray(charges) || charges.length === 0) return this.__('no_additional_charges') !== 'no_additional_charges' ? this.__('no_additional_charges') : 'No additional charges';

            return charges.map(charge =>
                `${this.__(charge.title)}: ${this.$currency}${this.formatAmount(charge.amount)}`
            ).join('\n');
        },
        formatAmount(amount) {
            if (typeof amount !== 'number') amount = parseFloat(amount);
            return Number.isInteger(amount) ? amount : amount.toFixed(2);
        },
        /**
         * Display value for name that can be string or object by lang code. Uses app locale; fallback to first non-empty.
         */
        getDisplayName(name) {
            if (name == null) return '';
            if (typeof name === 'string') return name;
            if (typeof name === 'object' && !Array.isArray(name)) {
                const appLocale = window.appLocale || window.localStorage.getItem('lang') || 'en';
                const forLocale = name[appLocale];
                if (forLocale != null && String(forLocale).trim() !== '') return String(forLocale).trim();
                const firstNonEmpty = Object.values(name).find(val => val != null && String(val).trim() !== '');
                return firstNonEmpty != null ? String(firstNonEmpty).trim() : '';
            }
            return '';
        },
        /**
         * Status label for dropdown. API returns status_name as object by lang code { en: "...", hi: "..." }.
         * Picks current app locale; fallback to status.status.
         */
        getStatusDisplayName(status) {
            if (!status) return '';
            const sn = status.status_name;
            if (sn == null) return status.status || '';
            if (typeof sn === 'string') return sn.trim() || status.status || '';
            if (typeof sn === 'object' && !Array.isArray(sn)) {
                const appLocale = window.appLocale || window.localStorage.getItem('lang') || 'en';
                const forLocale = sn[appLocale];
                if (forLocale != null && String(forLocale).trim() !== '') return String(forLocale).trim();
                const first = Object.values(sn).find(val => val != null && String(val).trim() !== '');
                return first != null ? String(first).trim() : (status.status || '');
            }
            return status.status || '';
        },
        paymentMethodLabel(method) {
            const key = 'txn_type_' + String(method).toLowerCase();
            const label = this.__(key);
            return label !== key ? label : String(method).replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
        },
        formatDateBold(date) {
            if (!date || !moment(date).isValid()) return date || 'N/A';
            return this.$date ? this.$date(date) : fmtDate(date);
        },
        getPeriodLabel(date) {
            if (!date || !moment(date).isValid()) return '';
            const hour = moment(date).hour();
            if (hour >= 5 && hour < 12) return this.__('morning', 'Morning');
            if (hour >= 12 && hour < 17) return this.__('afternoon', 'Afternoon');
            if (hour >= 17 && hour < 21) return this.__('evening', 'Evening');
            return this.__('night', 'Night');
        },
        formatTimeLight(date) {
            if (!date || !moment(date).isValid()) return '';
            return moment(date).format('hh:mm A');
        },
        getStatusName(statusId) {
            const status = this.statuses.find(s => s.id == statusId);
            return status ? this.getStatusDisplayName(status) : __('unknown');
        },
        getStatusBadgeClass(statusId) {
            switch (parseInt(statusId)) {
                case 1: return 'status-pending';
                case 9: return 'status-pending';
                case 10: return 'status-shipped';
                case 11: return 'status-delivered';
                case 7:
                case 8: return 'status-cancelled';
                default: return 'status-default';
            }
        },
    }
};
</script>

<style scoped>
/* Orders page styles migrated to global custom-egrocer.scss */

.figma-total-label-cell,
.figma-total-amount-cell,
.figma-total-empty-cell {
    background: var(--ui-surface-muted) !important;
    border-top: 1px solid var(--ui-border) !important;
    border-bottom: 1px solid var(--ui-border) !important;
    height: 48px !important;
    color: var(--ui-heading) !important;
}

.figma-total-label-cell {
    padding: 12px 20px !important;
    font-size: 12px !important;
    font-weight: 700 !important;
    text-transform: uppercase !important;
    letter-spacing: 0.04em;
    color: var(--ui-text-muted) !important;
}

.figma-total-amount-cell {
    padding: 12px 16px !important;
    font-size: 14px !important;
    font-weight: 700 !important;
}


@media (max-width: 767.98px) {

    /* Stacked (mobile) rows: total row reads as a label/value pair */
    .figma-total-empty-cell {
        display: none !important;
    }

    .figma-total-label-cell,
    .figma-total-amount-cell {
        height: auto !important;
    }
}

.table-responsive {
    margin-bottom: 0 !important;
    border-bottom: none !important;
}

.bulk-status-select { min-width: 200px; }
.bulk-divider { width: 1px; align-self: stretch; min-height: 28px; background: var(--ui-border-strong); }
@media (max-width: 575.98px) { .bulk-divider { display: none; } }
/* Bulk bar: every control one height (34px = AppSelect size="sm"), same padding, font and radius */
.orders-bulk :deep(.bulk-bar__actions) { align-items: center; }
.orders-bulk :deep(.bulk-bar__actions > .btn) {
    height: 34px; padding: 0 12px; font-size: 13px; line-height: 1;
    border-radius: var(--ui-radius); white-space: nowrap;
}
@media (max-width: 575.98px) { .bulk-status-select { min-width: 0; flex: 1 1 160px; } }
.order-id-link { font-weight: 600; text-decoration: none; }
.order-id-link:hover { text-decoration: underline; }
</style>
