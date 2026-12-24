<template>
    <div>
        <!-- Welcome header (same as the admin dashboard) -->
        <div class="page-heading mb-4">
            <h2 class="h4 font-weight-bold mb-1 db-welcome-title">{{ __('Welcome') }}<template v-if="welcomeName">, {{ welcomeName }}</template></h2>
            <p class="text-muted small mb-0">{{ greetingMessage }} &bull; {{ welcomeDate }}</p>
        </div>
        <div class="page-content">
            <section>
                <!-- KPI tiles -->
                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-4 db-kpi-col"
                        :class="{ 'db-kpi-col--wide': index === summaryStats.length - 1 && summaryStats.length % 2 === 1 }"
                        v-for="(stat, index) in summaryStats" :key="index">
                        <component :is="stat.url ? 'router-link' : 'div'" :to="stat.url"
                            class="figma-kpi-card-v2 db-kpi-tile text-decoration-none d-block w-100 h-100">
                            <div class="d-flex align-items-center gap-3">
                                <div class="figma-stat-icon-box flex-shrink-0" :class="stat.bgClass">
                                    <template v-if="stat.isSvg">
                                        <base-icon :name="stat.icon" width="22" height="22" class="text-white" />
                                    </template>
                                    <template v-else>
                                        <i :class="`fa fa-${stat.icon} text-white small`"></i>
                                    </template>
                                </div>
                                <div class="d-flex flex-column overflow-hidden w-100 text-start">
                                    <span class="figma-stat-label mb-0 text-truncate w-100">{{ stat.label }}</span>
                                    <h4 class="figma-stat-value mb-0 text-truncate w-100">{{ stat.value }}</h4>
                                </div>
                            </div>
                        </component>
                    </div>
                </div>

                <!-- Order status + wallet summary -->
                <div class="row g-4 mb-4">
                    <div class="col-12 col-lg-6">
                        <div class="card figma-card h-100 mb-0">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <h4 class="h6 mb-0">{{ __('order_status') }}</h4>
                            </div>
                            <div class="card-body">
                                <!-- Each row opens the list it counts. Pending = the orders still to deliver (the
                                     orders list's "To deliver" filter, type=1). -->
                                <router-link class="db-status-row" :to="{ path: '/delivery_boy/orders', query: { type: 'active' } }">
                                    <span class="db-status-dot db-status-dot--warn"></span>
                                    <span class="db-status-label">{{ __('pending') }}</span>
                                    <span class="db-status-value">{{ record.pending_orders || 0 }}</span>
                                    <i class="bi bi-chevron-right db-status-arrow" aria-hidden="true"></i>
                                </router-link>
                                <router-link class="db-status-row" :to="{ path: '/delivery_boy/orders', query: { status: '6' } }">
                                    <span class="db-status-dot db-status-dot--success"></span>
                                    <span class="db-status-label">{{ __('delivered') }}</span>
                                    <span class="db-status-value">{{ record.delivered_orders || 0 }}</span>
                                    <i class="bi bi-chevron-right db-status-arrow" aria-hidden="true"></i>
                                </router-link>
                                <router-link class="db-status-row" to="/delivery_boy/return_requests">
                                    <span class="db-status-dot db-status-dot--error"></span>
                                    <span class="db-status-label">{{ __('return_requests') }}</span>
                                    <span class="db-status-value">{{ record.return_requests || 0 }}</span>
                                    <i class="bi bi-chevron-right db-status-arrow" aria-hidden="true"></i>
                                </router-link>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="card figma-card h-100 mb-0">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <h4 class="h6 mb-0">{{ __('balance') }}</h4>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <!-- Balance opens the withdrawals, cash in hand the cash collection history -->
                                    <div class="col-6 db-wallet-col">
                                        <router-link to="/delivery_boy/withdrawal_requests" class="db-wallet-tile">
                                            <span class="figma-stat-label">{{ __('balance') }}</span>
                                            <span class="db-wallet-value">{{ $currency }} {{ $money(record.balance) }}</span>
                                            <span class="db-wallet-link">{{ __('withdraw', 'Withdraw') }} <i class="bi bi-chevron-right" aria-hidden="true"></i></span>
                                        </router-link>
                                    </div>
                                    <div class="col-6 db-wallet-col">
                                        <router-link to="/delivery_boy/cash_collection" class="db-wallet-tile">
                                            <span class="figma-stat-label">{{ __('cash_in_hand') }}</span>
                                            <span class="db-wallet-value">{{ $currency }} {{ $money(record.cash_in_hand) }}</span>
                                            <span class="db-wallet-link">{{ __('cash_collection', 'Cash collection') }} <i class="bi bi-chevron-right" aria-hidden="true"></i></span>
                                        </router-link>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="card figma-card">
                            <div
                                class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <h4 class="h6 mb-0">{{ phoneToDeliver ? __('to_deliver', 'To deliver') : __('latest_orders') }}</h4>
                                <div class="d-flex align-items-center gap-2">
                                    <router-link v-if="phoneToDeliver" :to="{ path: '/delivery_boy/orders', query: { type: 'active' } }"
                                        class="btn btn-outline-secondary btn-sm view-order-btn">
                                        <span>{{ __('see_all', 'See all') }}</span>
                                        <i class="fa fa-arrow-right ms-1" aria-hidden="true"></i>
                                    </router-link>
                                    <router-link v-else to="/delivery_boy/orders"
                                        class="btn btn-outline-secondary btn-sm view-order-btn">
                                        <span>{{ __('view_orders', 'View Orders') }}</span>
                                        <i class="fa fa-arrow-right ms-1" aria-hidden="true"></i>
                                    </router-link>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <!-- Phones: one card per order (the wide table only scrolled sideways) -->
                                <div class="dash-order-cards d-md-none">
                                    <skeleton-list v-if="isLoadingOrders" :rows="3"></skeleton-list>
                                    <template v-else>
                                        <delivery-order-card v-for="o in orders" :key="o.id" :order="o"
                                            :status-label="getStatusLabelById(o.active_status)" :status-class="getStatusBadgeClass(o.active_status)" />
                                        <empty-state v-if="!orders.length" compact :title="__('no_orders_found', 'No orders found')" action-icon="" />
                                    </template>
                                    <table-pager v-if="orderTotalRows > orderPerPage" v-model:current-page="orderCurrentPage" v-model:per-page="orderPerPage"
                                        :total-rows="orderTotalRows" hide-per-page />
                                </div>
                                <div class="dash-orders-scroll d-none d-md-block">
                                    <data-table :items="orders" :fields="orderFields"
                                        :filter="filter" :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                                        v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                        :busy="isLoadingOrders" :total-rows="orderTotalRows"
                                        v-model:current-page="orderCurrentPage" v-model:per-page="orderPerPage"
                                        :page-options="pageOptions">

                                        <template #head(total)="row">
                                            {{ __('total') + ' (' + $currency + ')' }}
                                        </template>
                                        <template #head(delivery_charge)="row">
                                            {{ __('dcharges') + ' (' + $currency + ')' }}
                                        </template>
                                        <template #head(tax)="row">
                                            {{ __('tax') + ' (' + $currency + ') (%)' }}
                                        </template>
                                        <template #head(discount)="row">
                                            {{ __('disc') + ' (' + $currency + ') (%)' }}
                                        </template>
                                        <template #head(promo_discount)="row">
                                            {{ __('promo_disc') + ' (' + $currency + ')' }}
                                        </template>
                                        <template #head(wallet_balance)="row">
                                            {{ __('wallet_used') + ' (' + $currency + ')' }}
                                        </template>
                                        <template #head(remaining_final)="row">
                                            {{ __('ftotal') + ' (' + $currency + ')' }}
                                        </template>

                                        <template #cell(id)="row">
                                            <span class="text-primary font-weight-bold small">#{{ row.item.id }}</span>
                                        </template>

                                        <template #cell(mobile)="row">
                                            <span class="text-muted small">{{ $filters.mobileMask(row.item.mobile) }}</span>
                                        </template>

                                        <template #cell(user_name)="row">
                                            <span class="font-weight-bold small">{{ row.item.user_name
                                                }}</span>
                                        </template>

                                        <template #cell(payment_method)="row">
                                            <span class="figma-payment-method-badge">{{ row.item.payment_method
                                                }}</span>
                                        </template>

                                        <template #cell(total)="row">
                                            <span class="font-weight-bold small">{{ $money(row.item.total) }}</span>
                                        </template>

                                        <template #cell(actions)="row">
                                            <router-link
                                                :to="{ name: 'DeliveryBoyOrder', params: { id: row.item.id } }"
                                                v-b-tooltip.hover :title="__('view', 'View')"
                                                class="figma-action-btn d-inline-flex align-items-center justify-content-center">
                                                <base-icon name="Eye" width="20"
                                                    height="20" />
                                            </router-link>
                                        </template>
                                    </data-table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<script>
import { fetchDeliveryDashboard } from '../../utils/deliveryDashboard';
import { payableFormatter } from '../../utils/orderTotals.js';
import DeliveryOrderCard from '../../components/Orders/DeliveryOrderCard.vue';
import axios from "axios";
import moment from "moment";
export default {
    name: "range_dates",
    components: { DeliveryOrderCard },
    data: function () {
        return {
            // No date limit: the page has no date picker, and the stats above count every order.
            dateRange: { startDate: null, endDate: null },
            deliveryDateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            // Separate flags: the dashboard numbers finishing first must not end the orders' loading state
            // (that flashed "No orders found" before the orders arrived).
            isLoadingRecord: false,
            isLoadingOrders: true,
            // Phones (< 768px) list the orders still to deliver (type=1) first; falls back to the latest orders
            // when there are none.
            phoneToDeliver: typeof window !== 'undefined' && !!window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches,
            record: {
                balance: 0,
                order_count: 0,
                pending_orders: 0,
                delivered_orders: 0,
                return_requests: 0,
                cash_in_hand: 0
            },
            orderFields: [
                { key: 'id', label: __('order_id'), sortable: true, sortDirection: 'desc' },
                { key: 'user_name', label: __('user'), sortable: true },
                { key: 'mobile', label: __('mobile'), sortable: true },
                { key: 'total', label: __('total'), sortable: true },
                { key: 'delivery_charge', label: __('dcharges'), sortable: true, formatter: (v) => window.$money(v) },
                { key: 'remaining_final', label: __('ftotal'), sortable: true, formatter: payableFormatter },
                { key: 'payment_method', label: __('p_method'), sortable: true },
                { key: 'delivery_time', label: __('d_time'), sortable: true },
                { key: "actions", label: __('actions') }
            ],

            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            page: 1,

            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,


            statuses: [],
            orders: [],
            orderTotalRows: 1,
            orderCurrentPage: 1,
            orderPerPage: this.$perPage,
            status: "",

        };
    },
    computed: {
        welcomeName() {
            // Same source as the header's user menu (Auth.js stores the signed-in user here).
            try {
                const user = JSON.parse(window.localStorage.getItem('user') || 'null');
                if (user) return user.username || user.name || '';
            } catch (e) { }
            return '';
        },
        greetingMessage() {
            const hour = new Date().getHours();
            if (hour < 12) return this.__('Good morning');
            if (hour < 17) return this.__('Good afternoon');
            return this.__('Good evening');
        },
        welcomeDate() {
            return moment().format('DD MMM YYYY');
        },
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        orderPageStart() {
            if (this.orderTotalRows === 0) return 0;
            return (this.orderCurrentPage - 1) * this.orderPerPage + 1;
        },
        orderTotalPages() {
            return Math.ceil(this.orderTotalRows / this.orderPerPage);
        },
        summaryStats() {
            return [
                { label: this.__('orders'), value: this.record.order_count, url: '/delivery_boy/orders', icon: 'Total order', isSvg: true, bgClass: 'bg-stat-blue' },
                { label: this.__('return_requests', 'Returns'), value: this.record.return_requests || 0, url: '/delivery_boy/return_requests', icon: 'total return', isSvg: true, bgClass: 'bg-stat-purple' },
                { label: this.__('balance'), value: this.$currency + " " + this.$money(this.record.balance), url: '/delivery_boy/withdrawal_requests', icon: 'total rev', isSvg: true, bgClass: 'bg-stat-green' },
            ];
        }
    },
    watch: {
        orderCurrentPage() {
            this.getLatestOrders();
        },
        orderPerPage() {
            if (this.orderCurrentPage !== 1) {
                this.orderCurrentPage = 1;
            } else {
                this.getLatestOrders();
            }
        },
    },
    created() {
        this.getRecord();
        this.getLatestOrders();
    },
    methods: {
        getRecord: function () {
            let vm = this;
            this.isLoadingRecord = true;
            fetchDeliveryDashboard(this.$deliveryBoyApiUrl).then(res => {
                vm.isLoadingRecord = false;
                let data = res.data;
                if (data.status === 1) {
                    this.record = data.data;
                }
            }).catch(error => {
                vm.isLoadingRecord = false;
                if (error?.request?.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
            });
        },
        getStatusBadgeClass(statusId) {
            const classMap = { 1: 'status-pending', 2: 'status-received', 3: 'status-processed', 4: 'status-shipped', 5: 'status-outfordelivery', 6: 'status-delivered', 7: 'status-cancelled', 8: 'status-returned' };
            return classMap[Number(statusId)] || 'status-default';
        },
        getStatusLabelById(id) {
            const map = { 1: 'payment_pending', 2: 'received', 3: 'processed', 4: 'shipped', 5: 'outForDelivery', 6: 'delivered', 7: 'cancelled', 8: 'returned' };
            const key = map[Number(id)];
            return key ? this.__(key) : String(id || '');
        },
        getLatestOrders: function () {
            this.isLoadingOrders = true;
            let vm = this;
            const toDeliver = this.phoneToDeliver;
            let param = toDeliver ? {
                // "To deliver" on phones: every active order, whatever its date
                type: 1,
                limit: this.orderPerPage,
                offset: (this.orderCurrentPage - 1) * this.orderPerPage,
            } : {
                "startDate": (this.dateRange.startDate != null) ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                "endDate": (this.dateRange.endDate != null) ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                "status": this.status,
                startDeliveryDate: this.deliveryDateRange.startDate ? moment(this.deliveryDateRange.startDate).format('YYYY-MM-DD') : '',
                endDeliveryDate: this.deliveryDateRange.endDate ? moment(this.deliveryDateRange.endDate).format('YYYY-MM-DD') : '',
                limit: this.orderPerPage,
                offset: (this.orderCurrentPage - 1) * this.orderPerPage,
            }
            axios.get(this.$deliveryBoyApiUrl + '/orders', {
                params: param
            }).then((response) => {
                let data = response.data;
                if (toDeliver && data.status === 1 && !(data.data.orders || []).length && this.orderCurrentPage === 1) {
                    // Nothing left to deliver: show the latest orders instead
                    this.phoneToDeliver = false;
                    this.getLatestOrders();
                    return;
                }
                this.isLoadingOrders = false;
                if (data.status === 1) {
                    this.orders = response.data.data.orders;
                    this.orderTotalRows = response.data.total;
                }
            }).catch(error => {
                vm.isLoadingOrders = false;
                if (error?.request?.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
            });
        },
    },
};
</script>

<style scoped>
.db-welcome-title {
    color: var(--ui-heading);
}




.btn_product_count {
    margin-bottom: 10px;
}

.view-order-btn {
    display: inline-flex;
    align-items: center;
    font-size: 13px;
    font-weight: 600;
}

.db-kpi-tile {
    color: inherit;
}

/* Latest orders: phones get cards; tablets and up keep the table, scrolling inside the card when narrow */
.dash-order-cards {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 12px;
}

@media (min-width: 768px) {
    .dash-orders-scroll {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .dash-orders-scroll :deep(.figma-order-table) {
        min-width: 880px;
    }

    .dash-orders-scroll :deep(.figma-order-table td),
    .dash-orders-scroll :deep(.figma-order-table th) {
        white-space: nowrap;
    }
}

.db-status-row {
    text-decoration: none;
    min-height: 44px;
    border-radius: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 0;
    border-bottom: 1px solid var(--ui-border);
    font-size: 13px;
}

.db-status-row:last-child {
    border-bottom: 0;
}

.db-status-row:hover .db-status-label,
.db-status-row:focus-visible .db-status-label {
    color: var(--theme-primary-600);
}

.db-status-row:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 2px;
}

.db-status-arrow {
    color: var(--ui-text-muted);
    font-size: 12px;
}

.db-status-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    flex-shrink: 0;
}

.db-status-dot--warn { background: var(--theme-warn-500); }
.db-status-dot--success { background: var(--theme-success-500); }
.db-status-dot--error { background: var(--theme-error-500); }

.db-status-label {
    flex: 1 1 auto;
    color: var(--ui-text);
}

.db-status-value {
    font-weight: 700;
    color: var(--ui-heading);
}

.db-wallet-tile {
    color: inherit;
    text-decoration: none;
    display: flex;
    flex-direction: column;
    gap: 4px;
    height: 100%;
    padding: 14px 16px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
}

.db-wallet-tile:hover { border-color: var(--theme-primary-500); }
.db-wallet-tile:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.db-wallet-link {
    margin-top: auto;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--theme-primary-600);
}
:global(body.theme-dark) .db-wallet-tile .db-wallet-link { color: var(--theme-primary-400) !important; }

.db-wallet-value {
    font-size: 18px;
    font-weight: 700;
    color: var(--ui-heading);
    overflow-wrap: anywhere;
}

/* Phones only: Balance and Cash In Hand stack full width so the amount stays on one line.
   Tablet and desktop keep the original two-column tiles. */
@media (max-width: 575.98px) {
    .db-wallet-col {
        flex: 0 0 100%;
        max-width: 100%;
    }

    .db-wallet-tile {
        height: auto;
    }

    .db-wallet-value {
        font-size: 20px;
        white-space: nowrap;
        overflow-wrap: normal;
    }
}

</style>
