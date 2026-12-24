<template>
    <div>
        <!-- Welcome header (same as the admin dashboard) -->
        <div class="page-heading mb-4 d-flex flex-wrap align-items-start justify-content-between gap-2">
            <div class="min-w-0">
                <h2 class="h4 font-weight-bold dash-heading mb-1">{{ __('Welcome') }}<template v-if="welcomeName">, {{ welcomeName }}</template></h2>
                <p class="text-muted small mb-0">{{ greetingMessage }} &bull; {{ welcomeDate }}</p>
            </div>
            <widget-customizer :widgets="widgetList" v-model="layout" />
        </div>
        <div class="page-content">
            <!-- Getting started (store owner): first steps, ticked from the dashboard and profile data; hidden when all
                 are done or after "Dismiss" (remembered per seller in this browser) -->
            <section v-if="showChecklist" class="dash-start mb-4" :aria-label="__('getting_started', 'Getting started')">
                <div class="dash-start__head">
                    <div class="min-w-0">
                        <h3 class="dash-start__title">{{ __('getting_started', 'Getting started') }}</h3>
                        <p class="dash-start__sub mb-0">{{ __('getting_started_progress', ':done of :total done').replace(':done', checklistDone).replace(':total', checklist.length) }}</p>
                    </div>
                    <button type="button" class="btn btn-sm dash-start__dismiss" @click="dismissChecklist">{{ __('dismiss', 'Dismiss') }}</button>
                </div>
                <div class="dash-start__bar" role="progressbar" :aria-valuenow="checklistDone" aria-valuemin="0" :aria-valuemax="checklist.length">
                    <span :style="{ width: Math.round(checklistDone / checklist.length * 100) + '%' }"></span>
                </div>
                <ul class="dash-start__list">
                    <li v-for="step in checklist" :key="step.key" :class="{ 'is-done': step.done }">
                        <i class="bi" :class="step.done ? 'bi-check-circle-fill' : 'bi-circle'" aria-hidden="true"></i>
                        <router-link :to="step.to" class="dash-start__link" @click="markStepVisited(step)">{{ step.label }}</router-link>
                        <span v-if="step.done" class="visually-hidden">({{ __('done', 'Done') }})</span>
                    </li>
                </ul>
            </section>
            <section class="row mx-0">

                <!-- Seller Dashboard Content -->
                <div class="col-12 px-0">

                <!-- Row 1: Dashboard Counter (KPI tiles, same look as the admin dashboard) -->
                <!-- Widgets: one flex row; order and visibility from the Customize menu (per login) -->
                <div class="row g-4 dash-widgets">
                <div class="col-12" v-if="shown('kpis')" :style="widgetStyle('kpis')">
                <div class="row g-3">
                    <div class="col-12 col-sm-6 col-lg-3">
                        <component :is="tileTag('order_list')" v-bind="tileTo('/seller/orders', 'order_list')" class="dash-stat-card figma-kpi-card-v2 w-100 h-100 text-decoration-none">
                            <div class="d-flex align-items-center gap-3">
                                <div class="figma-stat-icon-box bg-stat-blue">
                                    <i class="fa fa-shopping-cart"></i>
                                </div>
                                <div class="d-flex flex-column text-start min-w-0">
                                    <span class="figma-stat-label d-block">{{ __('orders') }}</span>
                                    <h4 class="figma-stat-value mb-0 text-nowrap">{{ record.order_count }}</h4>
                                    <span class="dash-stat-sub d-block text-truncate">{{ __('total_orders') }}</span>
                                </div>
                            </div>
                        </component>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <!-- Orders still to handle (not delivered / cancelled / returned / payment pending) -->
                        <component :is="tileTag('order_list')" v-bind="tileTo('/seller/orders', 'order_list')" class="dash-stat-card figma-kpi-card-v2 w-100 h-100 text-decoration-none">
                            <div class="d-flex align-items-center gap-3">
                                <div class="figma-stat-icon-box bg-stat-orange">
                                    <i class="fa fa-hourglass-half"></i>
                                </div>
                                <div class="d-flex flex-column text-start min-w-0">
                                    <span class="figma-stat-label d-block">{{ __('open_orders', 'Open orders') }}</span>
                                    <h4 class="figma-stat-value mb-0 text-nowrap">{{ record.pending_order_count || 0 }}</h4>
                                    <span class="dash-stat-sub d-block text-truncate">{{ __('open_orders_hint', 'Not delivered or closed yet') }}</span>
                                </div>
                            </div>
                        </component>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <component :is="tileTag('product_list')" v-bind="tileTo('/seller/manage_products', 'product_list')" class="dash-stat-card figma-kpi-card-v2 w-100 h-100 text-decoration-none">
                            <div class="d-flex align-items-center gap-3">
                                <div class="figma-stat-icon-box bg-stat-orange">
                                    <i class="fa fa-cubes"></i>
                                </div>
                                <div class="d-flex flex-column text-start min-w-0">
                                    <span class="figma-stat-label d-block">{{ __('products') }}</span>
                                    <h4 class="figma-stat-value mb-0 text-nowrap">{{ record.product_count }}</h4>
                                    <span class="dash-stat-sub d-block text-truncate">{{ __('total_products') }}</span>
                                </div>
                            </div>
                        </component>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <component :is="tileTag(['seller_withdrawal_list', 'seller_withdrawal_create'])" v-bind="tileTo('/seller/withdrawal_requests', ['seller_withdrawal_list', 'seller_withdrawal_create'])" class="dash-stat-card figma-kpi-card-v2 w-100 h-100 text-decoration-none">
                            <div class="d-flex align-items-center gap-3">
                                <div class="figma-stat-icon-box bg-stat-green">
                                    <i class="fa fa-money"></i>
                                </div>
                                <div class="d-flex flex-column text-start min-w-0">
                                    <span class="figma-stat-label d-block">{{ __('balance') }}</span>
                                    <h4 class="figma-stat-value mb-0 text-nowrap">{{ $currency }} {{ $money(record.balance) }}</h4>
                                    <span class="dash-stat-sub d-block text-truncate">{{ __('available_to_withdraw', 'Available to withdraw') }}</span>
                                </div>
                            </div>
                        </component>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-4">
                        <component :is="tileTag('category_list')" v-bind="tileTo('/seller/categories', 'category_list')" class="dash-stat-card figma-kpi-card-v2 w-100 h-100 text-decoration-none">
                            <div class="d-flex align-items-center gap-3">
                                <div class="figma-stat-icon-box bg-stat-purple">
                                    <i class="fa fa-bullseye"></i>
                                </div>
                                <div class="d-flex flex-column text-start min-w-0">
                                    <span class="figma-stat-label d-block">{{ __('category') }}</span>
                                    <h4 class="figma-stat-value mb-0 text-nowrap">{{ record.category_count }}</h4>
                                    <span class="dash-stat-sub d-block text-truncate">{{ __('total_categories') }}</span>
                                </div>
                            </div>
                        </component>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-4">
                        <router-link :to="stockLink('sold_out')" class="dash-stat-card figma-kpi-card-v2 w-100 h-100 text-decoration-none">
                            <div class="d-flex align-items-center gap-3">
                                <div class="figma-stat-icon-box bg-stat-red">
                                    <i class="fa fa-ban"></i>
                                </div>
                                <div class="d-flex flex-column text-start min-w-0">
                                    <span class="figma-stat-label d-block">{{ __('products_sold_out') }}</span>
                                    <h4 class="figma-stat-value mb-0 text-nowrap">{{ record.sold_out_count }}</h4>
                                    <span class="dash-stat-sub d-block text-truncate">{{ __('total_sold_out') }}</span>
                                </div>
                            </div>
                        </router-link>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-4">
                        <router-link :to="stockLink('low_stock')" class="dash-stat-card figma-kpi-card-v2 w-100 h-100 text-decoration-none">
                            <div class="d-flex align-items-center gap-3">
                                <div class="figma-stat-icon-box bg-stat-orange">
                                    <i class="fa fa-warning"></i>
                                </div>
                                <div class="d-flex flex-column text-start min-w-0">
                                    <span class="figma-stat-label d-block">{{ __('products_in_low_stock') }}</span>
                                    <h4 class="figma-stat-value mb-0 text-nowrap">{{ record.low_stock_count }}</h4>
                                    <span class="dash-stat-sub d-block text-truncate">{{ __('total_low_stock') }}</span>
                                </div>
                            </div>
                        </router-link>
                    </div>
                </div>
                </div>

                <!-- Row 2: Weekly Sales (8 cols) + Order Out Lines (4 cols), as on the admin dashboard -->

                    <div class="col-12 col-xl-8" v-if="shown('sales')" :style="widgetStyle('sales')">
                        <div class="card border rounded-4 h-100 mb-0 overflow-hidden figma-card">
                            <div class="card-header dash-card-head border-0 py-3 px-4 d-flex align-items-center justify-content-between flex-wrap gap-3">
                                <div class="d-flex flex-column">
                                    <h4 class="h6 font-weight-bold dash-heading mb-1">{{ __('weekly_sales') }}</h4>
                                    <span class="text-muted small">{{ __('total_sale_in_last_week') }} ({{ __('month') }}: {{ currentMonth }})</span>
                                </div>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="d-none d-sm-flex align-items-center gap-3 text-muted small">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="dot-sm bg-primary"></span>
                                            <span class="text-capitalize">{{ __('total_sale', 'Total Sale') }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body p-3 p-sm-4 pt-1">
                                <apexchart :options="options" :series="series" width="100%" height="350"
                                    ref="apexBarChart">
                                </apexchart>
                            </div>
                        </div>
                    </div>
                    <!-- Order Out Lines -->
                    <div class="col-12 col-xl-4" v-if="shown('order_status')" :style="widgetStyle('order_status')">
                        <div class="card border rounded-4 h-100 figma-card">
                            <div class="card-header dash-card-head dash-card-head--line py-3 px-4 d-flex align-items-center justify-content-between">
                                <h4 class="h6 font-weight-bold dash-heading mb-0">{{ __('order_out_lines') }}</h4>
                            </div>
                            <div class="card-body p-4 d-flex flex-column justify-content-center">
                                <div class="d-flex flex-column gap-3" v-if="orderStatusItems.length">
                                    <!-- Each status opens the orders list filtered on it (?status=<id>) -->
                                    <router-link class="d-flex align-items-center gap-3 dash-status-row text-decoration-none" v-for="(item, idx) in orderStatusItems" :key="'os-' + idx"
                                        :to="{ path: '/seller/orders', query: { status: item.id } }"
                                        :aria-label="__('view_orders', 'View Orders') + ': ' + item.label + ' (' + item.count + ')'">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center"
                                            :style="{ background: item.bgColor, width: '40px', height: '40px', borderRadius: '10px', flexShrink: 0 }">
                                            <base-icon v-if="item.icon" :name="item.icon" width="24" height="24" />
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="figma-order-status-label">{{ item.label }}</span>
                                                <span class="figma-order-status-count mb-0">{{ item.count }}</span>
                                            </div>
                                            <div class="rounded-pill overflow-hidden" :style="{ height: '6px', backgroundColor: item.bgColor }">
                                                <div class="h-100 rounded-pill"
                                                    :style="{ width: item.percent + '%', backgroundColor: item.color }"></div>
                                            </div>
                                        </div>
                                    </router-link>
                                </div>
                                <div v-else class="d-flex flex-column align-items-center justify-content-center text-center py-5 text-muted small">
                                    <i class="fa fa-inbox fa-2x mb-2 opacity-50"></i>
                                    <span>{{ __('No data found') }}</span>
                                </div>
                            </div>
                        </div>
                    </div>


                <!-- Row 3: Categorywise Product Count -->

                    <!-- Categorywise Product Count -->
                    <div class="col-12 product_category_count" v-if="shown('categories')" :style="widgetStyle('categories')">
                        <div class="card border rounded-4 h-100 figma-card">
                            <div class="card-header dash-card-head border-0 py-3 px-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <h4 class="h6 font-weight-bold dash-heading mb-0">
                                    {{ __('product_category_count') }}
                                    <span class="text-muted small font-weight-normal ms-1" v-if="options2.labels.length">({{ options2.labels.length }} {{ __('categories') }})</span>
                                </h4>
                            </div>
                            <div class="card-body p-3 p-sm-4">
                                <div v-if="series2.length > 0" class="row align-items-center">
                                    <div class="col-12 col-md-5 col-xl-4">
                                        <apexcharts width="100%" height="300" type="donut" :options="options2"
                                            :series="series2"></apexcharts>
                                    </div>
                                    <div class="col-12 col-md-7 col-xl-8">
                                        <div class="d-flex flex-column gap-3 pe-md-4 mt-4 mt-md-0 category-legend">
                                            <div v-for="(item, idx) in categoryChartDataFormatted" :key="'cat-' + idx" class="d-flex align-items-center">
                                                <div class="rounded-circle me-3 flex-shrink-0" :style="{ width: '12px', height: '12px', backgroundColor: item.color }"></div>
                                                <div class="dash-text small flex-shrink-0">{{ item.name }}</div>
                                                <div class="flex-grow-1 mx-3 dash-leader"></div>
                                                <div class="dash-heading small font-weight-bold flex-shrink-0">{{ item.value }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div v-else class="d-flex flex-column align-items-center justify-content-center text-center py-5 text-muted small">
                                    <i class="fa fa-inbox fa-2x mb-2 opacity-50"></i>
                                    <span>{{ __('no_product_found') }}</span>
                                </div>
                            </div>
                        </div>
                    </div>



                <!-- Latest Orders -->
                <div class="col-12" v-if="shown('latest_orders')" :style="widgetStyle('latest_orders')">
                <div class="card figma-card">
                    <div class="card-header">
                        <h4 class="dash-heading">{{ __('latest_orders', 'Latest Orders') }}</h4>
                        <div class="d-flex align-items-center gap-2">
                            <router-link to="/seller/orders" class="btn btn-sm px-3 view-order-btn">
                                <span class="small font-weight-bold">{{ __('view_orders', 'View Orders') }}</span>
                                <i class="fa fa-arrow-right ms-1 extra-small"></i>
                            </router-link>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="dash-orders-scroll">
                            <data-table :items="orders" :fields="orderFields"
                                 :filter="filter" :filter-included-fields="filterOn"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc"
                                :sort-direction="sortDirection" :busy="isLoading"
                                :stacked="false"
                                :total-rows="orderTotalRows" v-model:current-page="orderCurrentPage"
                                v-model:per-page="orderPerPage" :page-options="pageOptions"
                                :hide-footer="!(orderTotalRows > 0)">


                                <template #cell(id)="row">
                                    <div class="figma-link-blue">
                                        #{{ row.item.id }}
                                    </div>
                                </template>

                                <template #cell(user_name)="row">
                                    <div class="d-flex flex-column">
                                        <span class="figma-customer-name">{{ row.item.user_name }}</span>
                                        <span class="figma-customer-email">{{ row.item.email || row.item.mobile }}</span>
                                    </div>
                                </template>

                                <template #cell(total)="row">
                                    <div class="d-flex flex-column">
                                        <span class="figma-amount-bold">{{ $currency }}{{ $money(row.item.total) }}</span>
                                        <span class="figma-text-muted small">{{ row.item.payment_method }}</span>
                                    </div>
                                </template>

                                <template #cell(created_at)="row">
                                    <div class="d-flex flex-column">
                                        <span class="figma-date-bold">{{ formatDateBold(row.item.created_at || row.item.delivery_time) }}</span>
                                        <span class="figma-time-light">{{ getPeriodLabel(row.item.created_at || row.item.delivery_time) }}, <bdi dir="ltr">{{ formatTimeLight(row.item.created_at || row.item.delivery_time) }}</bdi></span>
                                    </div>
                                </template>

                                <template #cell(active_status)="row">
                                    <span class="figma-status-pill" :class="getStatusBadgeClass(row.item.active_status)">
                                        {{ getStatusLabelById(row.item.active_status) }}
                                    </span>
                                </template>

                                <template #cell(actions)="row">
                                    <div class="d-flex gap-2 justify-content-center">
                                        <router-link
                                            :to="{ name: 'SellerViewOrder', params: { id: row.item.id } }"
                                            class="figma-action-btn" :aria-label="__('view_order', 'View order') + ' #' + row.item.id" :title="__('view_order', 'View order')">
                                            <i class="fa fa-eye text-primary" aria-hidden="true"></i>
                                        </router-link>
                                    </div>
                                </template>
                            </data-table>
                        </div>
                    </div>
                </div><!-- end Latest Orders -->
                </div>
                </div><!-- end widgets row -->
                </div><!-- end col-12 wrapper -->
            </section>
        </div>
    </div>
</template>

<script>
import { payableFormatter } from '../../utils/orderTotals.js';
import axios from "axios";
import Auth from "../../Auth";
import { sellerUserCan } from "../../SellerUser.js";
import moment from "moment";
import VueApexCharts from '../../utils/apexcharts';
import WidgetCustomizer, { layoutOf } from '../../components/WidgetCustomizer.vue';

/** Seller dashboard widgets in their default order (record: fed by GET seller/dashboard). */
const SELLER_WIDGETS = [
    { key: 'kpis', labelKey: 'dashboard_widget_counters', label: 'Store counters', record: true },
    { key: 'sales', labelKey: 'weekly_sales', label: 'Weekly Sales', record: true },
    { key: 'order_status', labelKey: 'order_out_lines', label: 'Order Out Lines', record: true },
    { key: 'categories', labelKey: 'product_category_count', label: 'Categorywise Product Count', record: true },
    { key: 'latest_orders', labelKey: 'latest_orders', label: 'Latest Orders' },
];

export default {
    name: 'Chart',
    components: {
        apexcharts: VueApexCharts,
        apexchart: VueApexCharts,
        WidgetCustomizer,
    },
    data: function () {
        let startDate = new Date();
        let endDate = new Date();
        startDate.setDate(startDate.getDate() - 30);
        return {
            // Customize menu: widget order + hidden widgets of this login (read before the first paint)
            layout: layoutOf(SELLER_WIDGETS),
            recordLoaded: false,
            ordersLoaded: false,
            dateRange: { startDate, endDate },
            deliveryDateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            isLoading: false,
            record: [],
            currentMonth: "",

            // Dashboard preview: the key columns only; the full breakdown is on the Orders page.
            orderFields: [
                { key: 'id', label: __('oid'), sortable: true, sortDirection: 'desc', class: 'text-start' },
                { key: 'user_name', label: __('customer', 'Customer'), sortable: true, class: 'text-start' },
                { key: 'total', label: __('total'), sortable: true },
                { key: 'created_at', label: __('date', 'Date'), sortable: true },
                { key: 'active_status', label: __('status'), sortable: true, class: 'text-center' },
                { key: "actions", label: __('actions'), class: 'text-center' }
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


            graphOrders: [],
            isLoadingColumnChart: false,
            graphCategories: [],

            chartData: [],
            options: {
                chart: {
                    height: 350,
                    type: 'bar',
                    toolbar: { show: false },
                    fontFamily: 'Nunito, sans-serif'
                },
                plotOptions: {
                    bar: {
                        columnWidth: '40%',
                        borderRadius: 4,
                    }
                },
                colors: [this.$themeColor('primary-500')],
                dataLabels: {
                    enabled: false
                },
                xaxis: {
                    categories: [],
                    axisBorder: {
                        show: false
                    },
                    axisTicks: {
                        show: false
                    },
                    labels: {
                        style: { colors: this.$themeColor('neutral-500'), fontSize: '12px' }
                    }
                },
                yaxis: {
                    labels: {
                        style: { colors: this.$themeColor('neutral-500'), fontSize: '12px' },
                        formatter: (val) => (val || 0).toLocaleString()
                    }
                },
                grid: {
                    borderColor: this.$themeColor('neutral-200'),
                    strokeDashArray: 4
                },
                legend: {
                    show: false
                },
                tooltip: {
                    shared: true,
                    intersect: false,
                    custom: function ({ series, seriesIndex, dataPointIndex, w }) {
                        const cat = w.globals.categoryLabels[dataPointIndex] || w.config.xaxis.categories[dataPointIndex];
                        const sale = series[0] ? series[0][dataPointIndex] : 0;
                        return '<div style="background:var(--theme-neutral-900);color:var(--theme-neutral-50);padding:12px;border-radius:12px;font-size:13px;line-height:1.6;border:none;box-shadow:0 10px 15px -3px rgba(0,0,0,0.1)">' +
                            '<div style="margin-bottom:4px;font-weight:700">' + cat + '</div>' +
                            '<div style="display:flex;align-items:center;gap:8px"><span style="width:8px;height:8px;border-radius:50%;background:var(--theme-primary-500)"></span> ' + __('total_sale', 'Total Sale') + ' : <span style="font-weight:700">' + (sale || 0).toLocaleString() + '</span></div>' +
                            '</div>';
                    }
                },
                noData: {
                    text: __('no_data_found', 'No Data Found'),
                    align: 'center',
                }
            },

            series: [{
                name: __('total_sale', 'Total Sale'),
                data: []
            }],
            categoryChartColors: this.$themeChartColors(),
            options2: {
                chart: { type: 'donut', fontFamily: 'Nunito, sans-serif' },
                labels: [],
                colors: [],
                legend: { show: false },
                dataLabels: { enabled: false },
                plotOptions: { pie: { donut: { size: '75%' } } },
                stroke: { width: 4, colors: [this.$themeColor('neutral-50')] },
                tooltip: {
                    y: { formatter: (val) => (val || 0).toLocaleString() }
                },
            },
            series2: [],
            // Getting started checklist: profile (GET sellers/edit/{id}) + steps opened from the checklist
            startProfile: null,
            startState: { dismissed: false, visited: {} },
        };
    },
    computed: {
        sellerId() {
            return Auth.user && Auth.user.seller ? Auth.user.seller.id : null;
        },
        checklistKey() {
            return 'seller_getting_started_' + (this.sellerId || '0');
        },
        // Steps without a stored trace (bulk upload, withdrawals) count as done once opened from here.
        checklist() {
            const p = this.startProfile || {};
            const visited = this.startState.visited || {};
            const filled = v => v !== null && v !== undefined && String(v).trim() !== '' && String(v).trim() !== '[]' && String(v).trim() !== '{}';
            const timingsOk = Number(p.self_pickup_mode) !== 1 || filled(p.pickup_store_timings);
            return [
                { key: 'profile', label: this.__('checklist_store_profile', 'Add your store logo and timings'), to: '/seller/profile',
                    done: filled(p.logo) && timingsOk },
                { key: 'product', label: this.__('checklist_first_product', 'Add your first product'), to: '/seller/manage_products/create',
                    done: Number(this.record && this.record.product_count) > 0 },
                { key: 'bulk', label: this.__('checklist_bulk_upload', 'Try bulk upload for many products'), to: '/seller/bulk_upload',
                    done: !!visited.bulk },
                { key: 'invoice', label: this.__('checklist_invoice_settings', 'Set up your invoice'), to: '/seller/invoice_settings',
                    done: filled(p.invoice_logo) || !!visited.invoice },
                { key: 'withdrawal', label: this.__('checklist_withdrawals', 'Set up withdrawals of your earnings'), to: '/seller/withdrawal_requests',
                    done: !!visited.withdrawal },
            ];
        },
        checklistDone() {
            return this.checklist.filter(s => s.done).length;
        },
        // Store owner only (the steps open owner pages), once the dashboard and profile are loaded.
        showChecklist() {
            return !!this.sellerId && !window.IsSellerUser && !this.startState.dismissed && !!this.startProfile
                && this.recordLoaded && !this.isLoading && this.checklistDone < this.checklist.length;
        },
        widgetList() {
            return SELLER_WIDGETS.map(w => ({ key: w.key, label: this.__(w.labelKey, w.label) }));
        },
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
        orderPageStart() {
            if (this.orderTotalRows === 0) return 0;
            return (this.orderCurrentPage - 1) * this.orderPerPage + 1;
        },
        orderPageEnd() {
            return Math.min(this.orderCurrentPage * this.orderPerPage, this.orderTotalRows);
        },
        orderTotalPages() {
            return Math.ceil(this.orderTotalRows / this.orderPerPage);
        },
        categoryChartDataFormatted() {
            return this.options2.labels.map((label, index) => ({
                name: label,
                value: this.series2[index] || 0,
                color: this.categoryChartColors[index % this.categoryChartColors.length] || this.$themeColor('neutral-950')
            }));
        },
        orderStatusItems() {
            const statusOrderCount = (this.record && this.record.status_order_count) ? this.record.status_order_count : [];
            if (!statusOrderCount.length) return [];
            const allowedStatuses = ['Payment Pending', 'Pending', 'Received', 'Processed', 'Shipped', 'Out For Delivery', 'Delivered'];
            const filtered = statusOrderCount.filter(s => allowedStatuses.includes(s.status));
            const maxCount = Math.max(...filtered.map(s => s.order_count || 0), 1);
            const statusMap = {
                'Payment Pending': { color: 'var(--theme-warn-500)', bgColor: 'var(--theme-warn-50)', label: this.__('payment_pending', 'Payment Pending'), icon: 'Payment Pending' },
                'Pending':         { color: 'var(--theme-warn-500)', bgColor: 'var(--theme-warn-50)', label: this.__('pending', 'Pending'), icon: 'Pending' },
                'Received':        { color: 'var(--theme-info-500)', bgColor: 'var(--theme-info-50)', label: this.__('received', 'Received'), icon: 'Received' },
                'Processed':       { color: 'var(--theme-success-500)', bgColor: 'var(--theme-success-50)', label: this.__('processed', 'Processed'), icon: 'Processed' },
                'Shipped':         { color: 'var(--theme-info-600)', bgColor: 'var(--theme-info-100)', label: this.__('shipped', 'Shipped'), icon: 'Shipped' },
                'Out For Delivery':{ color: 'var(--theme-primary-500)', bgColor: 'var(--theme-primary-50)', label: this.__('out_for_delivery', 'Out for Delivery'), icon: 'Out for Delivery' },
                'Delivered':       { color: 'var(--theme-success-500)', bgColor: 'var(--theme-success-50)', label: this.__('delivered', 'Delivered'), icon: 'Delivered' },
            };
            return filtered.map(s => {
                const mapped = statusMap[s.status];
                return {
                    id: s.id,
                    label: mapped.label,
                    count: s.order_count || 0,
                    color: mapped.color,
                    bgColor: mapped.bgColor,
                    icon: mapped.icon || null,
                    percent: Math.round(((s.order_count || 0) / maxCount) * 100),
                };
            });
        }
    },
    watch: {
        // A widget shown again from the Customize menu loads its data then (hidden widgets never fetch).
        layout() {
            this.loadVisible();
        },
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
        let months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        let now = new Date();
        this.currentMonth = __(months[now.getMonth()].toLowerCase(), months[now.getMonth()]);

        // Dynamic chart translations
        const totalSaleText = this.__('total_sale', 'Total Sale');
        const noDataFoundText = this.__('no_data_found', 'No Data Found');

        this.options.noData.text = noDataFoundText;
        this.series[0].name = totalSaleText;

        const primaryColor = getComputedStyle(document.documentElement).getPropertyValue('--theme-primary-500').trim();
        this.options.colors = [primaryColor];

        this.options.tooltip.custom = ({ series, seriesIndex, dataPointIndex, w }) => {
            const cat = w.globals.categoryLabels[dataPointIndex] || w.config.xaxis.categories[dataPointIndex];
            const sale = series[0] ? series[0][dataPointIndex] : 0;
            return '<div style="background:var(--theme-neutral-900);color:var(--theme-neutral-50);padding:12px;border-radius:12px;font-size:13px;line-height:1.6;border:none;box-shadow:0 10px 15px -3px rgba(0,0,0,0.1)">' +
                '<div style="margin-bottom:4px;font-weight:700">' + cat + '</div>' +
                '<div style="display:flex;align-items:center;gap:8px"><span style="width:8px;height:8px;border-radius:50%;background:' + primaryColor + '"></span> ' + totalSaleText + ' : <span style="font-weight:700">' + (sale || 0).toLocaleString() + '</span></div>' +
                '</div>';
        };

        this.loadVisible();
        this.loadChecklist();
    },
    methods: {
        loadChecklist() {
            if (!this.sellerId || window.IsSellerUser) return;
            try {
                const saved = JSON.parse(window.localStorage.getItem(this.checklistKey) || 'null');
                if (saved && typeof saved === 'object') this.startState = { dismissed: !!saved.dismissed, visited: saved.visited || {} };
            } catch (e) { }
            if (this.startState.dismissed) return;
            axios.get(this.$apiUrl + '/sellers/edit/' + this.sellerId)
                .then(({ data }) => { if (data && data.status && data.data) this.startProfile = data.data; })
                .catch(() => {});
        },
        saveChecklist() {
            try { window.localStorage.setItem(this.checklistKey, JSON.stringify(this.startState)); } catch (e) { }
        },
        dismissChecklist() {
            this.startState = { ...this.startState, dismissed: true };
            this.saveChecklist();
        },
        markStepVisited(step) {
            this.startState = { ...this.startState, visited: { ...(this.startState.visited || {}), [step.key]: 1 } };
            this.saveChecklist();
        },
        // Low stock / sold out tiles: the seller's Stock management page with that filter (inline stock edit there);
        // a seller user without Stock management keeps the read-only product list.
        // KPI tiles: a link only when this login may open the page (seller users: role permission; owners: always),
        // else a plain tile (no link to a page that would refuse it).
        tileTag(permission) {
            return sellerUserCan(permission, Auth.user) ? 'router-link' : 'div';
        },
        tileTo(path, permission) {
            return sellerUserCan(permission, Auth.user) ? { to: path } : { class: 'dash-stat-card--static' };
        },
        stockLink(type) {
            if (sellerUserCan('stock_management', Auth.user)) {
                return { path: '/seller/manage_stock', query: { stock_status: type === 'sold_out' ? 'out' : 'low' } };
            }
            return { name: 'SellerProductInfo', params: { type } };
        },
        shown(key) {
            return !this.layout.hidden.includes(key);
        },
        widgetStyle(key) {
            return { order: this.layout.order.indexOf(key) };
        },
        loadVisible() {
            if (!this.recordLoaded && SELLER_WIDGETS.some(w => w.record && this.shown(w.key))) this.getRecord();
            if (!this.ordersLoaded && this.shown('latest_orders')) this.getLatestOrders();
        },
        /**
         * Status name for display. Backend returns status_name as string (app) or object by lang code (panel).
         * When object, use app_locale to pick the name; fallback to status.status.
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
        /**
         * Translation key for order status id (matches OrderStatusList keys in lang files).
         */
        getStatusTranslationKey(id) {
            const map = { 1: 'payment_pending', 2: 'received', 3: 'processed', 4: 'shipped', 5: 'outForDelivery', 6: 'delivered', 7: 'cancelled', 8: 'returned', 9: 'pending', 10: 'ready_for_pickup', 11: 'picked_up' };
            return map[Number(id)] || '';
        },
        /**
         * Lang-wise label for status dropdown (uses panel __() and current language).
         */
        getStatusLabel(status) {
            if (!status) return '';
            const key = this.getStatusTranslationKey(status.id);
            return key ? this.__(key) : (status.status || '');
        },
        /**
         * Normalize category name for display. Backend returns string (app) or object by lang code (panel).
         * When object, use app_locale (window.appLocale or localStorage lang) to pick the name; fallback to first non-empty.
         */
        getCategoryDisplayName(name) {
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
        getRecord: function () {
            let vm = this;
            this.recordLoaded = true;
            this.isLoading = true;
            axios.get(this.$sellerApiUrl + '/dashboard').then(res => {
                vm.isLoading = false;
                let data = res.data;
                if (data.status === 1) {
                    this.record = data.data;

                    // barChart / pie: name can be string or object by lang code – use helper so we never push [object Object]
                    this.graphCategories = data.data.category_product_count;
                    this.graphCategories.forEach((category) => {
                        if (category.product_count !== 0) {
                            this.options2.labels.push(this.getCategoryDisplayName(category.name));
                            this.series2.push(category.product_count);
                        }
                    });
                    
                    // Duplicate colors if needed
                    let totalColorsNeeded = this.options2.labels.length;
                    let colorsArray = [];
                    for(let i=0; i<totalColorsNeeded; i++){
                        colorsArray.push(this.categoryChartColors[i % this.categoryChartColors.length]);
                    }
                    this.options2.colors = colorsArray;
                    // pieChart
                    this.graphOrders = data.data.weekly_sales;
                    this.graphOrders.forEach((order) => {
                        this.options.xaxis.categories.push(moment(order.order_date).format('DD-MMM'));
                        this.series[0].data.push(order.total_sale);
                    });
                    // The chart is not there while its widget is hidden (it then mounts with this data).
                    if (this.$refs.apexBarChart) {
                        this.$refs.apexBarChart.updateSeries([{
                            data: this.series[0].data,
                        }], false, true);
                    }
                }
            }).catch(error => {
                vm.isLoading = false;
                if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        },
        getOrderStatus: function () {
            let vm = this;
            axios.get(this.$apiUrl + '/order_statuses').then((response) => {
                this.isLoading = false
                this.statuses = response.data.data;
            }).catch(error => {
                vm.isLoading = false;
                if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        },
        getLatestOrders: function () {
            this.ordersLoaded = true;
            this.isLoading = true;
            let vm = this;
            let param = {
                "startDate": (this.dateRange.startDate != null) ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                "endDate": (this.dateRange.endDate != null) ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                "status": this.status,
                startDeliveryDate: this.deliveryDateRange.startDate ? moment(this.deliveryDateRange.startDate).format('YYYY-MM-DD') : '',
                endDeliveryDate: this.deliveryDateRange.endDate ? moment(this.deliveryDateRange.endDate).format('YYYY-MM-DD') : '',
                limit: this.orderPerPage,
                offset: (this.orderCurrentPage - 1) * this.orderPerPage,
            }
            axios.get(this.$sellerApiUrl + '/orders', {
                params: param
            }).then((response) => {
                let data = response.data;
                if (data.status === 1) {

                    this.orders = response.data.data.orders;
                    this.orderTotalRows = response.data.total;
                    this.isLoading = false
                }
            }).catch(error => {
                vm.isLoading = false;
                if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        },

        getStatusIconBgClass(status) {
            if (!status) return 'bg-light-figma';
            const s = status.status;
            if (s == this.$pending || s == 'Pending') return 'bg-stat-orange-light';
            if (s == this.$received) return 'bg-stat-blue-light';
            if (s == this.$processed || s == 'Ready for Pickup') return 'bg-stat-green-light';
            if (s == this.$shipped) return 'bg-stat-purple-light';
            if (s == this.$outForDelivery) return 'bg-stat-blue-light';
            if (s == this.$delivered || s == 'Picked Up') return 'bg-stat-green-light';
            if (s == this.$cancelled || s == this.$returned) return 'bg-stat-red-light';
            return 'bg-light-figma';
        },

        getStatusBadgeClass(statusId) {
            const id = Number(statusId);
            const classMap = {
                1: 'status-pending',         // Payment Pending
                2: 'status-received',        // Received
                3: 'status-processed',       // Processed
                4: 'status-shipped',         // Shipped
                5: 'status-outfordelivery',  // Out For Delivery
                6: 'status-delivered',       // Delivered
                7: 'status-cancelled',       // Cancelled
                8: 'status-returned',        // Returned
                9: 'status-pending',         // Pending (Self Pickup)
                10: 'status-processed',      // Ready for Pickup (Self Pickup)
                11: 'status-delivered',      // Picked Up (Self Pickup)
            };
            return classMap[id] || 'status-default';
        },
        formatDateBold(date) {
            return moment(date).format('DD MMM YYYY');
        },
        getPeriodLabel(date) {
            if (!date) return '';
            const hour = moment(date).hour();
            if (hour >= 5 && hour < 12) {
                return this.__('Morning', 'Morning');
            } else if (hour >= 12 && hour < 17) {
                return this.__('Afternoon', 'Afternoon');
            } else if (hour >= 17 && hour < 21) {
                return this.__('Evening', 'Evening');
            } else {
                return this.__('Night', 'Night');
            }
        },
        formatTimeLight(date) {
            return moment(date).format('hh:mm A');
        },
        getStatusLabelById(val) {
            if (val == null || val === '') return '';
            const id = typeof val === 'number' ? val : parseInt(val, 10);
            if (!isNaN(id)) {
                const map = { 1: 'payment_pending', 2: 'received', 3: 'processed', 4: 'shipped', 5: 'outForDelivery', 6: 'delivered', 7: 'cancelled', 8: 'returned', 9: 'pending', 10: 'ready_for_pickup', 11: 'picked_up' };
                const key = map[id];
                return key ? this.__(key) : String(val);
            }
            return String(val);
        },

    },
};
</script>

<style scoped>
/* A widget grows into the space a hidden neighbour leaves (no half-empty rows). */
.dash-widgets > [class*="col-"] { flex-grow: 1; }

.btn_product_count {
    margin-bottom: 10px;
}

.chart-container {
    min-height: 300px;
    height: 60vh;
}

@media (max-width: 768px) {
    .chart-container {
        height: 40vh;
    }
}

/* KPI tiles use the shared .figma-kpi-card-v2 / .dash-stat-card look; only the padding and the
   router-link text colour are set here. */
.dash-stat-card {
    padding: 16px;
    color: inherit;
}

/* Tile without a link (no permission for its page): no pointer / hover lift */
.dash-stat-card--static {
    cursor: default;
}
.dash-stat-card--static:hover {
    transform: none;
}

/* Phones: two tiles per row are ~120px wide, so icon + text side by side cut the captions
   ("Total Or...") and pushed amounts to the edge. Stack the icon above the text, let the caption
   and the amount wrap, and keep the tiles top-aligned so a longer label doesn't change the look. */
@media (max-width: 575.98px) {
    .dash-stat-card {
        align-items: flex-start;
        padding: 12px;
    }

    .dash-stat-card > div {
        flex-direction: column;
        align-items: flex-start !important;
        gap: 8px !important;
        width: 100%;
    }

    .dash-stat-card .dash-stat-sub {
        white-space: normal !important;
        overflow: visible !important;
        text-overflow: clip !important;
    }

    .dash-stat-card .figma-stat-value {
        white-space: normal !important;
        overflow-wrap: anywhere;
    }
}

.min-w-0 {
    min-width: 0;
}

/* Order Out Lines: each status row is a link to the filtered orders list */
.dash-status-row {
    color: inherit;
    border-radius: 10px;
    margin: -4px;
    padding: 4px;
    transition: background-color .15s ease;
}
.dash-status-row:hover,
.dash-status-row:focus-visible {
    background-color: var(--ui-surface-muted);
}

.dash-leader {
    border-bottom: 1.5px dashed var(--ui-border-strong);
}

/* Latest orders: the table keeps its columns and scrolls inside the card on narrow screens
   (<data-table> provides the scroll box) */
.dash-orders-scroll :deep(.figma-order-table) {
    min-width: 640px;
}

.dash-orders-scroll :deep(.figma-order-table td),
.dash-orders-scroll :deep(.figma-order-table th) {
    white-space: nowrap;
}

/* Category legend: long category lists scroll inside the card instead of stretching it */
.category-legend {
    max-height: 300px;
    overflow-y: auto;
}

/* Getting started checklist */
.dash-start {
    padding: 16px 20px;
    border-radius: var(--ui-radius-lg, 16px);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface);
}
.dash-start__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
.dash-start__title { font-size: 15px; font-weight: 700; margin: 0 0 2px; color: var(--ui-heading); }
.dash-start__sub { font-size: 12px; color: var(--ui-text-muted); }
.dash-start__dismiss { background: var(--ui-surface); color: var(--ui-text); border: 1px solid var(--ui-border-strong); }
.dash-start__dismiss:hover,
.dash-start__dismiss:focus-visible { background: var(--ui-surface-muted); color: var(--ui-heading); }
.dash-start__bar { height: 6px; margin: 12px 0; border-radius: 999px; background: var(--ui-surface-muted); border: 1px solid var(--ui-border); overflow: hidden; }
.dash-start__bar > span { display: block; height: 100%; background: var(--theme-success-500); border-radius: 999px; transition: width .3s ease; }
.dash-start__list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 8px 16px; }
.dash-start__list li { display: flex; align-items: center; gap: 8px; font-size: 13px; }
.dash-start__list .bi { color: var(--ui-text-muted); font-size: 16px; flex-shrink: 0; }
.dash-start__list li.is-done .bi { color: var(--theme-success-500); }
.dash-start__link { color: var(--theme-primary-500); text-decoration: none; font-weight: 500; }
.dash-start__link:hover,
.dash-start__link:focus-visible { text-decoration: underline; }
.dash-start__list li.is-done .dash-start__link { color: var(--ui-text-muted); text-decoration: line-through; }
:global(body.theme-dark) .dash-start .dash-start__sub { color: var(--ui-text-muted) !important; }

/* Theme colours (were bg-white / text-dark / btn-light, light only) */
.dash-heading { color: var(--ui-heading); }
.dash-text { color: var(--ui-text); }
.dash-card-head { background: var(--ui-surface); }
.dash-card-head--line { border-bottom: 1px solid var(--ui-border); }

/* "View Orders" (secondary action): themed outline; the global hover fills it with primary, keep the label readable */
.view-order-btn {
    background: var(--ui-surface);
    color: var(--ui-text);
    border: 1px solid var(--ui-border-strong);
}
.view-order-btn:hover,
.view-order-btn:hover span,
.view-order-btn:hover i,
:global(body.theme-dark) .view-order-btn:hover,
:global(body.theme-dark) .view-order-btn:hover span,
:global(body.theme-dark) .view-order-btn:hover i {
    color: var(--theme-neutral-50) !important;
}
</style>
