<template>
    <div class="p-2 dash-page">
        <!-- Section 1: Welcome header + quick actions -->
        <div
            class="page-heading mb-3 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-2">
            <div class="min-w-0">
                <h2 class="h4 font-weight-bold dash-welcome-title mb-0">{{ __('Welcome') }}, {{ userName }}</h2>
                <p class="text-muted small mb-0">{{ greetingMessage }} &bull; {{ formattedDate }}</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 dash-quick-actions">
                <widget-customizer :widgets="widgetList" v-model="layout" />
                <router-link v-if="$can('order_list')" to="/orders" class="btn-figma-columns text-decoration-none">
                    <i class="fa fa-shopping-cart"></i>
                    <span>{{ __('view_orders') }}</span>
                </router-link>
                <router-link v-if="$can('product_create')" to="/manage_products/create"
                    class="btn-figma-filter text-decoration-none">
                    <i class="fa fa-plus"></i>
                    <span>{{ __('add_product') }}</span>
                </router-link>
            </div>
        </div>

        <!-- Setup progress: shown until the minimum setup of this module is complete -->
        <setup-progress-card />

        <!-- Section 2: Today strip (4 slim tiles) -->
        <!-- Widgets: one flex row; the order and visibility come from the Customize menu (per login) -->
        <div class="row g-3 dash-widgets">
            <div class="col-12" v-if="shown('today')" :style="widgetStyle('today')">
                <div class="row g-3">
                    <div class="col-6 col-md-3" v-for="(stat, index) in todayStats" :key="'today-' + index">
                        <component :is="stat.to ? 'router-link' : 'div'" v-bind="stat.to ? { to: stat.to } : {}"
                            class="figma-kpi-card-v2 dash-tile w-100 h-100 text-decoration-none"
                            :class="{ 'dash-link-tile': !!stat.to }">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <div class="figma-stat-icon-box dash-icon-36" :class="stat.iconBgClass">
                                    <base-icon v-if="stat.icon" :name="stat.icon" width="20" height="20" />
                                    <i v-else :class="stat.iconClass"></i>
                                </div>
                                <div class="d-flex flex-column text-start min-w-0">
                                    <span class="figma-stat-label mb-0 dash-tile-label">{{ stat.label }}</span>
                                    <h4 class="figma-stat-value mb-0 dash-value-wrap">
                                        <skeleton-value v-if="recordLoading" width="3.5em"></skeleton-value>
                                        <template v-else>{{ stat.value }}</template>
                                    </h4>
                                </div>
                            </div>
                        </component>
                    </div>
                </div>
            </div>

            <!-- Section 3: Sales Overview + Order Status -->

            <div class="col-12 col-xl-8" v-if="shown('sales')" :style="widgetStyle('sales')">
                <div class="card border rounded-4 h-100 mb-0 overflow-hidden figma-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">{{ __('sales_overview') }}</h4>
                        <div class="d-flex align-items-center gap-3 sales-header-controls">
                            <div class="d-flex align-items-center gap-3 text-muted small sales-legend">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="dot-sm bg-primary"></span>
                                    <span class="text-capitalize">{{ __('orders') }}</span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="dot-sm sales-dot-revenue"></span>
                                    <span class="text-capitalize">{{ __('revenue') }}</span>
                                </div>
                            </div>
                            <AppSelect v-model="salesPeriod"
                                :options="[{ id: 'yearly', name: __('yearly') }, { id: 'monthly', name: __('daily') }, { id: 'weekly', name: __('weekly') }]"
                                :allow-empty="false" size="sm" class="dash-period-select"
                                @change="updateSalesChart()" />
                        </div>
                    </div>
                    <div class="card-body dash-body dash-body--chart">
                        <skeleton-chart v-if="salesLoading" :height="salesChartHeight"
                            remember-as="dashboard-sales"></skeleton-chart>
                        <!-- Desktop / tablet: the original single chart. -->
                        <apexcharts v-else-if="!isPhone" ref="salesChart" width="100%" :height="salesChartHeight"
                            type="bar" :options="salesChartOptions" :series="salesChartSeries"></apexcharts>

                        <!-- Phones: the y-axis is its own fixed column (a second, invisible-bars chart that only
                             draws the rupee scale) so it never moves; only the plot + Jan-Dec scroll sideways.
                             Both charts share height, data and axis settings so the scale lines up with the grid. -->
                        <div v-else class="d-flex w-100 overflow-hidden sales-chart-wrapper">
                            <div class="flex-shrink-0 sales-y-axis" :style="{ width: salesAxisWidth + 'px' }">
                                <apexcharts :width="salesAxisWidth" :height="salesChartHeight" type="bar"
                                    :options="salesAxisChartOptions" :series="salesChartSeries"></apexcharts>
                            </div>
                            <div class="flex-grow-1 overflow-auto sales-chart-scroll">
                                <div class="sales-chart-inner" :style="{ minWidth: salesChartMinWidth + 'px' }">
                                    <apexcharts ref="salesChart" width="100%" :height="salesChartHeight" type="bar"
                                        :options="salesChartOptions" :series="salesChartSeries"></apexcharts>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-xl-4" v-if="shown('order_status')" :style="widgetStyle('order_status')">
                <div class="card border rounded-4 h-100 mb-0 figma-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">{{ __('order_status') }}</h4>
                        <AppSelect v-model="orderStatusPeriod"
                            :options="[{ id: 'yearly', name: __('yearly') }, { id: 'monthly', name: __('monthly') }]"
                            :allow-empty="false" size="sm" class="dash-period-select"
                            @change="mockDataRefresh('orderStatus')" />
                    </div>
                    <div class="card-body dash-body d-flex flex-column justify-content-center">
                        <div class="d-flex flex-column dash-os-list" v-if="orderStatusItems.length">
                            <component :is="item.to ? 'router-link' : 'div'" v-bind="item.to ? { to: item.to } : {}"
                                class="d-flex align-items-center gap-2 text-decoration-none dash-link-row"
                                v-for="(item, idx) in orderStatusItems" :key="'os-' + idx">
                                <div class="d-flex align-items-center justify-content-center flex-shrink-0 dash-os-icon"
                                    :style="{ '--os-color': item.color }">
                                    <i :class="item.iconClass"></i>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex justify-content-between align-items-center dash-row-head">
                                        <span class="figma-order-status-label dash-row-label text-truncate">{{
                                            item.label }}</span>
                                        <span class="figma-order-status-count mb-0">{{ item.count }}</span>
                                    </div>
                                    <div class="rounded-pill overflow-hidden dash-bar-track"
                                        :style="{ backgroundColor: item.bgColor }">
                                        <div class="h-100 rounded-pill transition-all"
                                            :style="{ width: item.percent + '%', backgroundColor: item.color }"></div>
                                    </div>
                                </div>
                            </component>
                        </div>
                        <div v-else-if="recordLoading" class="d-flex flex-column dash-os-list" aria-hidden="true">
                            <div v-for="n in 6" :key="'os-sk-' + n" class="d-flex align-items-center gap-2">
                                <div
                                    class="d-flex align-items-center justify-content-center flex-shrink-0 dash-os-icon">
                                    <skeleton-block width="100%" height="100%" radius="inherit"></skeleton-block>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex justify-content-between align-items-center dash-row-head">
                                        <span
                                            class="figma-order-status-label dash-row-label text-truncate"><skeleton-value
                                                width="7em"></skeleton-value></span>
                                        <span class="figma-order-status-count mb-0"><skeleton-value
                                                width="1.5em"></skeleton-value></span>
                                    </div>
                                    <div class="rounded-pill overflow-hidden dash-bar-track dash-bar-track--muted">
                                        <skeleton-block :width="(85 - n * 11) + '%'" height="100%"
                                            radius="999px"></skeleton-block>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-else class="dash-empty">
                            <i class="fa fa-inbox fa-2x mb-2"></i>
                            <span>{{ __('No data found') }}</span>
                        </div>
                    </div>
                </div>
            </div>


            <!-- Section 4: Business performance (all-time totals with trend pills), compact horizontal cards -->
            <div class="col-12" v-if="shown('performance')" :style="widgetStyle('performance')">
                <h5 class="dash-section-title mb-2">{{ __('business_performance') }}</h5>
                <div class="row g-3">
                    <div class="col-6 col-md-4 col-xl-2" v-for="(stat, index) in summaryStats" :key="'sum-' + index">
                        <div class="card border rounded-4 h-100 mb-0 figma-card-white dash-perf-card">
                            <div class="d-flex align-items-start gap-2 min-w-0 dash-perf-row">
                                <div class="figma-stat-icon-box dash-icon-32" :class="stat.iconBgClass">
                                    <base-icon v-if="stat.icon" :name="stat.icon" width="18" height="18" />
                                    <i v-else :class="[stat.iconClass, stat.iconTextClass]"></i>
                                </div>
                                <div class="d-flex flex-column flex-grow-1 min-w-0">
                                    <span class="dash-perf-label text-capitalize">{{ stat.label }}</span>
                                    <div class="d-flex align-items-center flex-wrap dash-perf-meta">
                                        <span class="dash-perf-value dash-value-wrap">
                                            <skeleton-value v-if="recordLoading" width="4em"></skeleton-value>
                                            <template v-else>{{ stat.value }}</template>
                                        </span>
                                        <!-- loading: a trend pill of the same size, so the card keeps its height -->
                                        <span v-if="recordLoading" class="dash-trend sk-trend" aria-hidden="true">
                                            <span class="sk-trend__icon"></span>
                                            <span>&#8203;</span>
                                        </span>
                                        <span v-else-if="stat.trendValue" class="dash-trend"
                                            :class="trendIsGood(stat) ? 'dash-trend--up' : 'dash-trend--down'">
                                            <base-icon :name="stat.trendUp ? 'TrendUp' : 'TrendDown'" width="12"
                                                height="12" />
                                            <span>{{ stat.trendValue }}</span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Module comparison: every module side by side for the selected dates -->
            <div class="col-12" v-if="shown('modules')" :style="widgetStyle('modules')">
                <module-comparison-card />
            </div>

            <!-- Section 5: Top sales by category (ranked list) + Catalog & inventory + Customers by platform -->

            <div class="col-12 col-lg-6 col-xl-4" v-if="shown('categories')" :style="widgetStyle('categories')">
                <div class="card border rounded-4 h-100 mb-0 figma-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">
                            {{ __('top_sales_by_category') }}
                            <span class="text-muted small font-weight-normal ms-1">({{ categoryChartLabels.length }} {{
                                __('categories') }})</span>
                        </h4>
                        <AppSelect v-model="categoryPeriod"
                            :options="[{ id: 'yearly', name: __('yearly') }, { id: 'monthly', name: __('monthly') }]"
                            :allow-empty="false" size="sm" class="dash-period-select"
                            @change="mockDataRefresh('category')" />
                    </div>
                    <div class="card-body dash-body d-flex flex-column">
                        <template v-if="categoryRanked.length">
                            <div class="d-flex align-items-baseline justify-content-between gap-2 dash-rank-summary">
                                <span class="figma-stat-label mb-0">{{ __('total_sales') }}</span>
                                <span class="dash-rank-total">{{ $currency }}{{ formatNumber(categoryTotalSales)
                                    }}</span>
                            </div>
                            <div class="d-flex flex-column dash-rank-list">
                                <div v-for="item in categoryRanked" :key="'cat-' + item.key"
                                    class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="dash-rank-chip flex-shrink-0"
                                        :class="{ 'dash-rank-chip--top': item.rank === 1, 'dash-rank-chip--other': item.isOther }">
                                        <i v-if="item.isOther" class="fa fa-ellipsis-h"></i>
                                        <template v-else>{{ item.rank }}</template>
                                    </span>
                                    <div class="flex-grow-1 min-w-0">
                                        <div
                                            class="d-flex justify-content-between align-items-center gap-2 dash-row-head">
                                            <span class="dash-rank-name text-truncate"
                                                :class="{ 'text-capitalize': item.isOther }">{{ item.name
                                                }}</span>
                                            <span class="dash-rank-amount flex-shrink-0">{{ item.value }} <span
                                                    class="dash-rank-share">{{
                                                    item.share }}%</span></span>
                                        </div>
                                        <div class="rounded-pill overflow-hidden dash-bar-track dash-bar-track--muted">
                                            <div class="h-100 rounded-pill transition-all"
                                                :style="{ width: item.share + '%', backgroundColor: item.color }"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <template v-else-if="recordLoading">
                            <div class="d-flex align-items-baseline justify-content-between gap-2 dash-rank-summary"
                                aria-hidden="true">
                                <span class="figma-stat-label mb-0">{{ __('total_sales') }}</span>
                                <span class="dash-rank-total"><skeleton-value width="5em"></skeleton-value></span>
                            </div>
                            <div class="d-flex flex-column dash-rank-list" aria-hidden="true">
                                <div v-for="n in 5" :key="'cat-sk-' + n"
                                    class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="dash-rank-chip flex-shrink-0"><skeleton-value
                                            width="0.6em"></skeleton-value></span>
                                    <div class="flex-grow-1 min-w-0">
                                        <div
                                            class="d-flex justify-content-between align-items-center gap-2 dash-row-head">
                                            <span class="dash-rank-name text-truncate"><skeleton-value
                                                    width="8em"></skeleton-value></span>
                                            <span class="dash-rank-amount flex-shrink-0"><skeleton-value
                                                    width="5em"></skeleton-value></span>
                                        </div>
                                        <div class="rounded-pill overflow-hidden dash-bar-track dash-bar-track--muted">
                                            <skeleton-block :width="(85 - n * 11) + '%'" height="100%"
                                                radius="999px"></skeleton-block>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <div v-else class="dash-empty">
                            <i class="fa fa-chart-bar fa-2x mb-2"></i>
                            <span>{{ __('No data found') }}</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-6 col-xl-4" v-if="shown('catalog')" :style="widgetStyle('catalog')">
                <div class="card border rounded-4 h-100 mb-0 figma-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">{{ __('catalog_inventory') }}</h4>
                    </div>
                    <div class="card-body dash-body">
                        <div class="row dash-cat-grid">
                            <div class="col-6" v-for="tile in catalogTiles" :key="'cat-tile-' + tile.key">
                                <component :is="tile.to ? 'router-link' : 'div'" v-bind="tile.to ? { to: tile.to } : {}"
                                    class="figma-kpi-card-v2 w-100 h-100 text-decoration-none dash-cat-tile"
                                    :class="[tile.tintClass, { 'dash-cat-tile--link': !!tile.to }]">
                                    <div class="d-flex align-items-center gap-2 w-100 min-w-0">
                                        <div class="figma-stat-icon-box figma-kpi-icon-v2 dash-icon-32"
                                            :class="tile.iconBgClass">
                                            <i :class="tile.iconClass"></i>
                                        </div>
                                        <div class="d-flex flex-column text-start flex-grow-1 min-w-0">
                                            <span class="figma-stat-label mb-0 dash-tile-label">{{ tile.label }}</span>
                                            <h4 class="figma-stat-value mb-0 dash-value-wrap">
                                                <skeleton-value v-if="recordLoading" width="2.5em"></skeleton-value>
                                                <template v-else>{{ tile.value }}</template>
                                            </h4>
                                        </div>
                                        <span v-if="tile.to && tile.showView" class="dash-cat-view flex-shrink-0">
                                            <span class="dash-cat-view-text">{{ __('view') }}</span>
                                            <i class="fa fa-chevron-right"></i>
                                        </span>
                                        <i v-else-if="tile.to"
                                            class="fa fa-chevron-right dash-cat-chevron flex-shrink-0"></i>
                                    </div>
                                </component>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-xl-4" v-if="shown('platform')" :style="widgetStyle('platform')">
                <div class="card border rounded-4 h-100 mb-0 figma-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">{{ __('customers_by_platform') }}</h4>
                        <AppSelect v-model="platformPeriod"
                            :options="[{ id: 'yearly', name: __('yearly') }, { id: 'monthly', name: __('monthly') }]"
                            :allow-empty="false" size="sm" class="dash-period-select"
                            @change="mockDataRefresh('platform')" />
                    </div>
                    <div class="card-body dash-body d-flex flex-column">
                        <div class="d-flex align-items-baseline justify-content-between gap-2 dash-rank-summary">
                            <span class="figma-stat-label mb-0">{{ __('Total Users') }}</span>
                            <span class="dash-platform-total">
                                <skeleton-value v-if="recordLoading" width="3em"></skeleton-value>
                                <template v-else>{{ formatNumber(totalUsers) }}</template>
                            </span>
                        </div>
                        <div v-if="recordLoading" class="d-flex flex-column dash-os-list" aria-hidden="true">
                            <div v-for="n in 3" :key="'plat-sk-' + n" class="d-flex align-items-center gap-2">
                                <div class="dash-platform-icon flex-shrink-0"><skeleton-block width="100%" height="100%"
                                        radius="inherit"></skeleton-block></div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex justify-content-between align-items-center gap-2 dash-row-head">
                                        <span
                                            class="figma-order-status-label dash-row-label text-truncate"><skeleton-value
                                                width="5em"></skeleton-value></span>
                                        <span class="dash-platform-count flex-shrink-0"><skeleton-value
                                                width="4em"></skeleton-value></span>
                                    </div>
                                    <div class="rounded-pill overflow-hidden dash-bar-track dash-bar-track--muted">
                                        <skeleton-block :width="(85 - n * 11) + '%'" height="100%"
                                            radius="999px"></skeleton-block>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-else class="d-flex flex-column dash-os-list">
                            <div v-for="p in platformItems" :key="'plat-' + p.key"
                                class="d-flex align-items-center gap-2">
                                <div class="dash-platform-icon flex-shrink-0">
                                    <i :class="p.iconClass"></i>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex justify-content-between align-items-center gap-2 dash-row-head">
                                        <span class="figma-order-status-label dash-row-label text-truncate">{{ p.label
                                            }}</span>
                                        <span class="dash-platform-count flex-shrink-0">{{ p.count }} <span
                                                class="text-muted">&middot; {{ p.percent }}%</span></span>
                                    </div>
                                    <div class="rounded-pill overflow-hidden dash-bar-track dash-bar-track--muted">
                                        <div class="h-100 rounded-pill transition-all"
                                            :style="{ width: p.percent + '%', backgroundColor: p.color }"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


            <!-- Section 6: Top Selling Products + Top Rated Products + Highest Revenue Sellers -->

            <div class="col-12 col-lg-6 col-xl-4" v-if="shown('top_selling')" :style="widgetStyle('top_selling')">
                <div class="card border rounded-4 h-100 mb-0 figma-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">{{ __('top_selling_products') }}</h4>
                        <AppSelect v-model="sellingPeriod"
                            :options="[{ id: 'yearly', name: __('yearly') }, { id: 'monthly', name: __('monthly') }]"
                            :allow-empty="false" size="sm" class="dash-period-select"
                            @change="mockDataRefresh('selling')" />
                    </div>
                    <div class="card-body p-0 d-flex flex-column">
                        <div class="dash-list" v-if="paginatedSellingProducts.length">
                            <component :is="productLink(prod) ? 'router-link' : 'div'"
                                v-bind="productLink(prod) ? { to: productLink(prod) } : {}"
                                class="d-flex align-items-center gap-2 border-bottom figma-hover-light dash-list-row text-decoration-none dash-link-row"
                                v-for="(prod, idx) in paginatedSellingProducts" :key="'selling-' + idx">
                                <div class="figma-avatar-42 dash-avatar overflow-hidden dash-avatar-soft flex-shrink-0">
                                    <img v-if="prod.image" :src="prod.image" class="w-100 h-100 object-fit-cover"
                                        alt="" />
                                </div>
                                <div class="flex-grow-1 text-start min-w-0">
                                    <h6 class="dash-list-title dash-list-name mb-0 text-truncate">{{
                                        getDisplayName(prod.name) }}
                                    </h6>
                                    <!-- No real quantity from the API: the revenue on the right is shown alone (no invented count). -->
                                    <div v-if="prod.sold_count != null" class="d-flex align-items-center gap-1">
                                        <img :src="$baseUrl + '/images/icons/sold.svg'" class="dash-sold-icon" alt="" />
                                        <span class="text-muted extra-small">{{ __('sold') }} : {{
                                            formatNumber(prod.sold_count)
                                            }}</span>
                                    </div>
                                </div>
                                <span class="dash-list-title dash-list-amount flex-shrink-0">{{ $currency }}{{
                                    formatNumber(prod.total_revenue || 0) }}</span>
                            </component>
                        </div>
                        <div v-else-if="recordLoading" class="dash-list" aria-hidden="true">
                            <div v-for="n in 5" :key="'list-sk-' + n"
                                class="d-flex align-items-center gap-2 border-bottom dash-list-row">
                                <div class="figma-avatar-42 dash-avatar overflow-hidden dash-avatar-soft flex-shrink-0">
                                    <skeleton-block width="100%" height="100%" radius="inherit"></skeleton-block>
                                </div>
                                <div class="flex-grow-1 text-start min-w-0">
                                    <h6 class="dash-list-title dash-list-name mb-0 text-truncate"><skeleton-value
                                            width="9em"></skeleton-value></h6>
                                    <div class="d-flex align-items-center gap-1">
                                        <img :src="$baseUrl + '/images/icons/sold.svg'" class="dash-sold-icon" alt="" />
                                        <span class="text-muted extra-small"><skeleton-value
                                                width="5em"></skeleton-value></span>
                                    </div>
                                </div>
                                <span class="dash-list-title dash-list-amount flex-shrink-0"><skeleton-value
                                        width="4em"></skeleton-value></span>
                            </div>
                        </div>
                        <div v-else class="dash-empty">
                            <i class="fa fa-box-open fa-2x mb-2"></i>
                            <span>{{ __('No data found') }}</span>
                        </div>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-auto border-top bg-light-soft rounded-bottom-4 dash-pager dash-pager--compact"
                            v-if="topSellingProducts.length || recordLoading">
                            <div class="d-flex align-items-center gap-2">
                                <label class="showing-results-text mb-0">{{ __('per_page') }}</label>
                                <AppSelect v-model="sellingPerPage" :options="pageSizeOptions" :allow-empty="false"
                                    size="sm" class="dash-per-page-select" @change="sellingPage = 1" />
                            </div>
                            <app-pagination v-model="sellingPage" :total-rows="topSellingProducts.length"
                                :per-page="sellingPerPage" align="end" class="figma-pagination mb-0" :limit="3"
                                no-ellipsis></app-pagination>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-6 col-xl-4" v-if="shown('top_rated')" :style="widgetStyle('top_rated')">
                <div class="card border rounded-4 h-100 mb-0 figma-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">{{ __('top_rated_products') }}</h4>
                        <AppSelect v-model="ratedPeriod"
                            :options="[{ id: 'yearly', name: __('yearly') }, { id: 'monthly', name: __('monthly') }]"
                            :allow-empty="false" size="sm" class="dash-period-select"
                            @change="mockDataRefresh('rated')" />
                    </div>
                    <div class="card-body p-0 d-flex flex-column">
                        <div class="dash-list" v-if="paginatedRatedProducts.length">
                            <component :is="productLink(prod) ? 'router-link' : 'div'"
                                v-bind="productLink(prod) ? { to: productLink(prod) } : {}"
                                class="d-flex align-items-center gap-2 border-bottom figma-hover-light dash-list-row text-decoration-none dash-link-row"
                                v-for="(prod, idx) in paginatedRatedProducts" :key="'rated-' + idx">
                                <div class="figma-avatar-42 dash-avatar overflow-hidden dash-avatar-soft flex-shrink-0">
                                    <img v-if="prod.image" :src="prod.image" class="w-100 h-100 object-fit-cover"
                                        alt="" />
                                </div>
                                <div class="flex-grow-1 text-start min-w-0">
                                    <h6 class="dash-list-title dash-list-name mb-0 text-truncate">{{
                                        getDisplayName(prod.name) }}
                                    </h6>
                                    <span class="text-muted extra-small">{{ formatNumber(prod.review_count || 0) }} {{
                                        __('reviews')
                                        }}</span>
                                </div>
                                <div class="d-flex align-items-center gap-1 dash-rating flex-shrink-0">
                                    <i class="fa fa-star small"></i>
                                    <span class="font-weight-bold small">{{ (prod.rating || 0).toFixed(1) }}</span>
                                </div>
                            </component>
                        </div>
                        <div v-else-if="recordLoading" class="dash-list" aria-hidden="true">
                            <div v-for="n in 5" :key="'list-sk-' + n"
                                class="d-flex align-items-center gap-2 border-bottom dash-list-row">
                                <div class="figma-avatar-42 dash-avatar overflow-hidden dash-avatar-soft flex-shrink-0">
                                    <skeleton-block width="100%" height="100%" radius="inherit"></skeleton-block>
                                </div>
                                <div class="flex-grow-1 text-start min-w-0">
                                    <h6 class="dash-list-title dash-list-name mb-0 text-truncate"><skeleton-value
                                            width="9em"></skeleton-value></h6>
                                    <span class="text-muted extra-small"><skeleton-value
                                            width="5em"></skeleton-value></span>
                                </div>
                                <div class="d-flex align-items-center gap-1 dash-rating flex-shrink-0">
                                    <i class="fa fa-star small"></i>
                                    <span class="font-weight-bold small"><skeleton-value
                                            width="1.6em"></skeleton-value></span>
                                </div>
                            </div>
                        </div>
                        <div v-else class="dash-empty">
                            <i class="fa fa-star fa-2x mb-2"></i>
                            <span>{{ __('No data found') }}</span>
                        </div>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-auto border-top bg-light-soft rounded-bottom-4 dash-pager dash-pager--compact"
                            v-if="topRatedProducts.length || recordLoading">
                            <div class="d-flex align-items-center gap-2">
                                <label class="showing-results-text mb-0">{{ __('per_page') }}</label>
                                <AppSelect v-model="ratedPerPage" :options="pageSizeOptions" :allow-empty="false"
                                    size="sm" class="dash-per-page-select" @change="ratedPage = 1" />
                            </div>
                            <app-pagination v-model="ratedPage" :total-rows="topRatedProducts.length"
                                :per-page="ratedPerPage" align="end" class="figma-pagination mb-0" :limit="3"
                                no-ellipsis></app-pagination>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-xl-4" v-if="shown('top_sellers')" :style="widgetStyle('top_sellers')">
                <div class="card border rounded-4 h-100 mb-0 figma-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">
                            {{ __('highest_revenue_sellers') }}
                            <span class="text-muted small font-weight-normal ms-1">({{ sellers.length }} {{
                                __('sellers') }})</span>
                        </h4>
                        <AppSelect v-model="sellerPeriod"
                            :options="[{ id: 'yearly', name: __('yearly') }, { id: 'monthly', name: __('monthly') }]"
                            :allow-empty="false" size="sm" class="dash-period-select"
                            @change="mockDataRefresh('sellers')" />
                    </div>
                    <div class="card-body p-0 d-flex flex-column">
                        <div class="dash-list" v-if="paginatedSellers.length">
                            <component :is="sellerLink(seller) ? 'router-link' : 'div'"
                                v-bind="sellerLink(seller) ? { to: sellerLink(seller) } : {}"
                                class="d-flex align-items-center gap-2 border-bottom figma-hover-light dash-list-row text-decoration-none dash-link-row"
                                v-for="(seller, idx) in paginatedSellers" :key="'seller-' + idx">
                                <div class="figma-avatar-42 dash-avatar overflow-hidden dash-avatar-soft flex-shrink-0">
                                    <img v-if="seller.logo_url" :src="seller.logo_url"
                                        class="w-100 h-100 object-fit-cover" alt="" />
                                </div>
                                <div class="flex-grow-1 text-start min-w-0">
                                    <h6 class="dash-list-title dash-list-name mb-0 text-truncate">{{
                                        getDisplayName(seller.store_name) || getDisplayName(seller.name) }}</h6>
                                    <span class="text-muted extra-small">{{ __('orders') }} : {{ seller.order_count ||
                                        '—' }}</span>
                                </div>
                                <span class="dash-list-title dash-list-amount flex-shrink-0">{{ $currency }}{{
                                    formatNumber(seller.total_revenue) }}</span>
                            </component>
                        </div>
                        <div v-else-if="recordLoading" class="dash-list" aria-hidden="true">
                            <div v-for="n in 5" :key="'list-sk-' + n"
                                class="d-flex align-items-center gap-2 border-bottom dash-list-row">
                                <div class="figma-avatar-42 dash-avatar overflow-hidden dash-avatar-soft flex-shrink-0">
                                    <skeleton-block width="100%" height="100%" radius="inherit"></skeleton-block>
                                </div>
                                <div class="flex-grow-1 text-start min-w-0">
                                    <h6 class="dash-list-title dash-list-name mb-0 text-truncate"><skeleton-value
                                            width="9em"></skeleton-value></h6>
                                    <span class="text-muted extra-small"><skeleton-value
                                            width="5em"></skeleton-value></span>
                                </div>
                                <span class="dash-list-title dash-list-amount flex-shrink-0"><skeleton-value
                                        width="4em"></skeleton-value></span>
                            </div>
                        </div>
                        <div v-else class="dash-empty">
                            <i class="fa fa-store fa-2x mb-2"></i>
                            <span>{{ __('No data found') }}</span>
                        </div>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-auto border-top bg-light-soft rounded-bottom-4 dash-pager dash-pager--compact"
                            v-if="sellers.length || recordLoading">
                            <div class="d-flex align-items-center gap-2">
                                <label class="showing-results-text mb-0">{{ __('per_page') }}</label>
                                <AppSelect v-model="sellerPerPage" :options="pageSizeOptions" :allow-empty="false"
                                    size="sm" class="dash-per-page-select" @change="sellerPage = 1" />
                            </div>
                            <app-pagination v-model="sellerPage" :total-rows="sellers.length" :per-page="sellerPerPage"
                                align="end" class="figma-pagination mb-0" :limit="3" no-ellipsis></app-pagination>
                        </div>
                    </div>
                </div>
            </div>


            <!-- Section 7: Latest Orders -->
            <!-- (widget: latest_orders) -->
            <div class="col-12" v-if="shown('latest_orders')" :style="widgetStyle('latest_orders')">
                <div class="card figma-card mb-0">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 class="h6 mb-0">{{ __('recent_orders') }}</h4>
                        <div class="d-flex align-items-center gap-2">
                            <router-link to="/orders" class="btn btn-light btn-sm px-3 view-order-btn">
                                <span class="small font-weight-bold">{{ __('view_orders') }}</span>
                                <i class="fa fa-arrow-right ms-1 extra-small"></i>
                            </router-link>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="dash-orders-scroll">
                            <data-table :items="orders" :fields="orderFields" :filter-included-fields="filterOn"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :busy="isLoading" :stacked="false" table-class="text-dark" hide-footer>

                                <template #cell(id)="row">
                                    <div class="figma-link-blue">
                                        {{ row.item.id }}
                                    </div>
                                </template>

                                <template #cell(user_name)="row">
                                    <div class="d-flex flex-column">
                                        <span class="figma-customer-name">{{ row.item.user_name }}</span>
                                        <span class="figma-customer-email">{{ row.item.email || row.item.mobile
                                            }}</span>
                                    </div>
                                </template>

                                <template #cell(seller_name)="row">
                                    <div class="d-flex flex-column">
                                        <span class="figma-seller-name">{{ row.item.seller_name }}</span>
                                        <span class="figma-seller-id">{{ __('id', 'ID') }} - {{ row.item.seller_id ||
                                            '-' }}</span>
                                    </div>
                                </template>

                                <template #cell(total_items)="row">
                                    <div class="d-flex align-items-center justify-content-center">
                                        <a href="javascript:void(0)" @click="openOrderModal(row.item)"
                                            class="figma-link-blue">
                                            {{ row.item.total_items || 0 }} {{ __('items', 'Items') }}
                                            <i class="bi bi-box-arrow-up-right dash-ext-icon"></i>
                                        </a>
                                    </div>
                                </template>



                                <template #cell(total)="row">
                                    <div class="d-flex flex-column">
                                        <span class="figma-amount-bold">{{ $currency }}{{ $money(row.item.total)
                                            }}</span>
                                        <span class="figma-text-muted small">{{ row.item.payment_method }}</span>
                                    </div>
                                </template>

                                <template #cell(created_at)="row">
                                    <div class="d-flex flex-column">
                                        <span class="figma-date-bold">{{ formatDateBold(row.item.created_at) }}</span>
                                        <span class="figma-time-light">{{ getPeriodLabel(row.item.created_at) }}, <bdi
                                                dir="ltr">{{ formatTimeLight(row.item.created_at) }}</bdi></span>
                                    </div>
                                </template>

                                <template #cell(active_status)="row">
                                    <span class="figma-status-pill"
                                        :class="getStatusBadgeClass(row.item.active_status)">
                                        {{ getStatusLabelById(row.item.active_status) }}
                                    </span>
                                </template>

                                <template #cell(actions)="row">
                                    <div class="d-flex gap-2 justify-content-center">
                                        <router-link :to="{ name: 'ViewOrder', params: { id: row.item.id } }"
                                            class="dash-view-btn" v-b-tooltip.hover :title="__('view')"
                                            :aria-label="__('view')">
                                            <i class="bi bi-eye"></i>
                                        </router-link>
                                    </div>
                                </template>


                                <template #row-details="row">
                                    <div class="bg-light p-4 rounded-bottom-4 border-top">
                                        <div class="mb-3">
                                            <span class="text-muted font-weight-bold extra-small tracking-wider">{{
                                                __('order_items', 'Order Items') }}</span>
                                        </div>
                                        <div v-if="row.item.order_items && row.item.order_items.length"
                                            class="d-flex flex-column gap-2">
                                            <div v-for="(item, index) in row.item.order_items" :key="index"
                                                class="bg-white p-3 rounded-3 d-flex align-items-center gap-3 border">
                                                <img :src="item.image" class="rounded-3 dash-item-thumb" alt="" />
                                                <div class="flex-grow-1">
                                                    <span class="text-dark font-weight-bold d-block small mb-1">{{
                                                        item.product_name }}</span>
                                                    <span class="text-muted extra-small">{{ item.variant_name || '-'
                                                        }}</span>
                                                </div>
                                                <div class="text-dark font-weight-bold small">x {{ item.quantity }}
                                                </div>
                                                <div class="text-dark font-weight-bold small ms-3">{{ $currency }}{{
                                                    item.sub_total }}</div>
                                                <div class="ms-3">
                                                    <span class="figma-status-pill scale-75"
                                                        :class="getStatusBadgeClass(item.active_status)">{{
                                                            item.status_name
                                                        }}</span>
                                                </div>
                                            </div>
                                        </div>
                                        <skeleton-list v-else-if="row.item.itemsLoading" :rows="2"
                                            class="px-3"></skeleton-list>
                                    </div>
                                </template>
                            </data-table>
                        </div>

                        <table-pager v-if="orderTotalRows" v-model:current-page="orderCurrentPage"
                            v-model:per-page="orderPerPage" :total-rows="orderTotalRows" :page-options="pageOptions" />

                    </div>
                </div>
            </div>
        </div>

        <order-items-modal ref="order-details-modal" :order="selectedOrder" :loading="isModalLoading" />
    </div>
</template>

<script>
import OrderItemsModal from '../components/OrderItemsModal.vue';
import SetupProgressCard from '../components/SetupProgressCard.vue';
import ModuleComparisonCard from '../components/ModuleComparisonCard.vue';
import WidgetCustomizer, { layoutOf } from '../components/WidgetCustomizer.vue';
import axios from "axios";
import moment from "moment";
import VueApexCharts from '../utils/apexcharts';

/**
 * Dashboard widgets in their default order. record: fed by GET /dashboard; section: the part of /dashboard only this
 * widget uses (skipped on the server while the widget is hidden).
 */
const DASHBOARD_WIDGETS = [
    { key: 'today', labelKey: 'dashboard_widget_today', label: "Today's numbers", record: true },
    { key: 'sales', labelKey: 'sales_overview', label: 'Sales Overview' },
    { key: 'order_status', labelKey: 'order_status', label: 'Order Status', record: true, section: 'status_counts' },
    { key: 'performance', labelKey: 'business_performance', label: 'Business Performance', record: true },
    { key: 'modules', labelKey: 'module_comparison', label: 'Module comparison' },
    { key: 'categories', labelKey: 'top_sales_by_category', label: 'Top Sales by Category', record: true, section: 'top_categories' },
    { key: 'catalog', labelKey: 'catalog_inventory', label: 'Catalog & Inventory', record: true },
    { key: 'platform', labelKey: 'customers_by_platform', label: 'Customers by Platform', record: true, section: 'platform' },
    { key: 'top_selling', labelKey: 'top_selling_products', label: 'Top Selling Products', record: true, section: 'top_selling' },
    { key: 'top_rated', labelKey: 'top_rated_products', label: 'Top Rated Products', record: true, section: 'top_rated' },
    { key: 'top_sellers', labelKey: 'highest_revenue_sellers', label: 'Highest Revenue Sellers', record: true, section: 'top_sellers' },
    { key: 'latest_orders', labelKey: 'recent_orders', label: 'Recent Orders' },
];

export default {
    name: 'Dashboard',
    components: {
        SetupProgressCard,
        ModuleComparisonCard,
        OrderItemsModal,
        WidgetCustomizer,
        apexcharts: VueApexCharts
    },
    data() {
        return {
            // Customize menu: widget order + hidden widgets of this login (read before the first paint)
            layout: layoutOf(DASHBOARD_WIDGETS),
            recordLoaded: false,
            recordSkipped: '',
            salesLoaded: false,
            ordersLoaded: false,
            record: {},
            recordLoading: true,
            salesLoading: true,
            sellers: [],
            categories: [],
            statusOrderCount: [],

            // Periods
            salesPeriod: 'yearly',
            categoryPeriod: 'yearly',
            orderStatusPeriod: 'yearly',
            sellerPeriod: 'yearly',
            platformPeriod: 'yearly',
            ratedPeriod: 'yearly',
            sellingPeriod: 'yearly',

            // Pagination
            sellerPage: 1,
            sellerPerPage: 5,
            ratedPage: 1,
            sellingPage: 1,
            ratedPerPage: 5,
            sellingPerPage: 5,
            pageOptions: this.$pageOptions,

            // Viewport width, kept current so charts can switch to their phone sizing
            viewportWidth: window.innerWidth,

            // Chart data
            salesChartCategories: [],
            salesOrdersData: [],
            salesRevenueData: [],

            // Category chart
            categoryChartLabels: [],
            categoryChartSeries: [],

            // Top products (derived from categories/orders data)
            topRatedProducts: [],
            topSellingProducts: [],

            // Platform data (from record.platform_usage)
            totalUsers: 0,
            platformUsage: { web: 0, android: 0, ios: 0 },

            // Latest Orders Data
            isLoading: false,
            isModalLoading: false,
            selectedOrder: null,
            orders: [],
            orderFields: [
                { key: 'id', label: __('Order ID') || 'Order ID', sortable: true, class: 'text-start col-id' },
                { key: 'user_name', label: __('Customer', 'Customer'), sortable: true, class: 'text-start col-customer' },
                { key: 'seller_name', label: __('Seller', 'Seller'), sortable: true, class: 'text-start col-seller' },
                { key: 'total_items', label: __('Total Items') || 'Total Items', sortable: true, class: 'text-center col-items' },
                { key: 'total', label: __('Payment', 'Payment'), sortable: true, class: 'text-start col-payment' },
                { key: 'created_at', label: __('Order Date & Time') || 'Order Date & Time', sortable: true, class: 'text-start col-date' },
                { key: 'active_status', label: __('Status', 'Status'), sortable: true, class: 'text-center col-status' },
                { key: "actions", label: __('Action', 'Action'), class: 'text-center col-actions' }
            ],
            orderTotalRows: 1,
            orderCurrentPage: 1,
            orderPerPage: 5,
            status: "",
            seller: "",
            filterSellers: [],
            dateRange: { startDate: moment().subtract(30, 'days').toDate(), endDate: moment().toDate() },
            deliveryDateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filterOn: [],
        };
    },
    computed: {
        widgetList() {
            return DASHBOARD_WIDGETS.map(w => ({ key: w.key, label: this.__(w.labelKey, w.label) }));
        },
        // Sections of /dashboard no visible widget needs: the server skips them (faster), see buildDashboardData().
        skipSections() {
            return DASHBOARD_WIDGETS.filter(w => w.section && !this.shown(w.key)).map(w => w.section).join(',');
        },
        needsRecord() {
            return DASHBOARD_WIDGETS.some(w => w.record && this.shown(w.key));
        },
        // Page sizes as dropdown options; entries may be numbers or { value, text }.
        pageSizeOptions() {
            return (this.pageOptions || this.$pageOptions || []).map(o =>
                (o && typeof o === 'object') ? { id: o.value, name: String(o.text ?? o.value) } : { id: o, name: String(o) });
        },
        userName() {
            try {
                const user = this.$auth ? this.$auth.user() : null;
                if (user && user.name) return user.name;
            } catch (e) { }
            return this.__('admin', 'Admin');
        },
        greetingMessage() {
            const hour = new Date().getHours();
            if (hour < 12) return this.__('Good morning');
            if (hour < 17) return this.__('Good afternoon');
            return this.__('Good evening');
        },
        formattedDate() {
            return this.formatDateBold(new Date());
        },
        todayStats() {
            const todayOrders = this.record.today_order_count || 0;
            const todayRevenue = this.record.today_revenue || 0;
            const todayReturns = this.record.today_return_count || 0;
            const todayCancelled = this.record.today_cancelled_count || 0;
            // Each tile opens the list behind it (Orders filtered to today, the cancelled ones, return requests).
            const today = moment().format('YYYY-MM-DD');
            const orders = this.$can('order_list') ? { path: '/orders', query: { start: today, end: today } } : null;
            const cancelled = this.$can('order_list') ? { path: '/orders', query: { status: '7', start: today, end: today } } : null;
            const returns = this.$can('return_request_list') ? '/return_requests' : null;
            return [
                { label: this.__('today_order'), value: this.formatNumber(todayOrders), cardBg: 'var(--ui-surface)', iconBgClass: 'bg-stat-blue', icon: 'Total order', to: orders },
                { label: this.__('today_revenue'), value: this.$currency + this.$money(todayRevenue), cardBg: 'var(--ui-surface)', iconBgClass: 'bg-stat-green', icon: 'total rev', to: orders },
                { label: this.__('today_returns'), value: this.formatNumber(todayReturns), cardBg: 'var(--ui-surface)', iconBgClass: 'bg-stat-orange', icon: 'total return', to: returns },
                { label: this.__('today_cancelled'), value: this.formatNumber(todayCancelled), cardBg: 'var(--ui-surface)', iconBgClass: 'bg-stat-red', icon: 'total cancel', to: cancelled },
            ];
        },
        summaryStats() {
            const r = this.record || {};
            const orderCount = Number(r.order_count) || 0;
            const revenue = Number(r.revenue) || 0;
            const customers = r.customer_count || 0;
            const pendingOrders = r.pending_orders || 0;
            const deliveredOrders = r.delivered_orders || 0;
            // Average order value: revenue / the orders that make the revenue (not cancelled or returned), the same rule as
            // the Module comparison table. Older servers do not send revenue_order_count: fall back to all orders.
            const revenueOrders = r.revenue_order_count !== undefined ? Number(r.revenue_order_count) || 0 : orderCount;
            const avgOrderValue = revenueOrders > 0 ? Math.round((revenue / revenueOrders) * 100) / 100 : 0;
            // Trend pills are only shown when the API sends a trend for that stat
            const trend = (key, defaultUp) => ({
                trendUp: r[key + '_up'] !== undefined ? r[key + '_up'] : defaultUp,
                trendValue: r[key] || null,
            });
            return [
                { label: this.__('total_orders'), value: this.formatNumber(orderCount), iconBgClass: 'bg-stat-blue-light', iconTextClass: 'text-stat-blue', iconClass: 'fa fa-shopping-bag', ...trend('total_orders_trend', true) },
                { label: this.__('revenue'), value: this.$currency + this.$money(revenue), iconBgClass: 'bg-stat-green-light', iconTextClass: 'text-stat-green', iconClass: 'fa fa-wallet', ...trend('revenue_trend', true) },
                { label: this.__('average_order_value'), value: this.$currency + this.$money(avgOrderValue), iconBgClass: 'bg-stat-purple-light', iconTextClass: 'text-stat-purple', iconClass: 'fa fa-receipt', trendValue: null },
                { label: this.__('active_customers'), value: this.formatNumber(customers), iconBgClass: 'bg-stat-pink-light', iconTextClass: 'text-stat-pink', iconClass: 'fa fa-users', ...trend('customers_trend', true) },
                { label: this.__('pending_orders'), value: this.formatNumber(pendingOrders), iconBgClass: 'bg-stat-red-light', iconTextClass: 'text-stat-red', iconClass: 'fa fa-hourglass-half', ...trend('pending_orders_trend', false), lowerIsBetter: true },
                { label: this.__('delivered_orders'), value: this.formatNumber(deliveredOrders), iconBgClass: 'bg-stat-green-light', iconTextClass: 'text-stat-green', iconClass: 'fa fa-truck', ...trend('delivered_orders_trend', true) },
            ];
        },
        // Catalog & inventory tiles: counts the dashboard API already returns. Each tile links to its
        // list page only when the user may open it (same permissions as the sidebar).
        catalogTiles() {
            const r = this.record || {};
            const link = (perm, to) => (this.$can(perm) ? to : null);
            return [
                { key: 'products', label: this.__('products'), value: this.formatNumber(r.product_count || 0), iconClass: 'fa fa-cubes', iconBgClass: 'bg-stat-purple', tintClass: '', to: link('product_list', '/manage_products') },
                { key: 'sellers', label: this.__('sellers'), value: this.formatNumber(r.seller_count || 0), iconClass: 'fa fa-store', iconBgClass: 'bg-stat-blue', tintClass: '', to: link('seller_list', '/sellers') },
                { key: 'categories', label: this.__('categories'), value: this.formatNumber(r.category_count || 0), iconClass: 'fa fa-th-large', iconBgClass: 'bg-stat-green', tintClass: '', to: link('category_list', '/manage_categories') },
                { key: 'brands', label: this.__('brands'), value: this.formatNumber(r.brand_count || 0), iconClass: 'fa fa-tags', iconBgClass: 'bg-stat-pink', tintClass: '', to: link('brands', '/brands') },
                { key: 'sold_out', label: this.__('sold_out'), value: this.formatNumber(r.sold_out_count || 0), iconClass: 'fa fa-times-circle', iconBgClass: 'bg-stat-red', tintClass: 'card-kpi-out', to: link('stock_management', '/manage_stock'), showView: true },
                { key: 'low_stock', label: this.__('low_stock'), value: this.formatNumber(r.low_stock_count || 0), iconClass: 'fa fa-exclamation-triangle', iconBgClass: 'bg-stat-orange', tintClass: 'card-kpi-processing', to: link('stock_management', '/manage_stock'), showView: true },
            ];
        },
        orderStatusItems() {
            if (!this.statusOrderCount || !this.statusOrderCount.length) return [];

            const allowedStatuses = [
                'Payment Pending',
                'Received',
                'Processed',
                'Shipped',
                'Out For Delivery',
                'Delivered'
            ];

            const filteredStatuses = this.statusOrderCount.filter(s =>
                allowedStatuses.includes(s.status)
            );

            const maxCount = Math.max(...filteredStatuses.map(s => s.order_count || 0), 1);

            const statusMap = {
                'Payment Pending': { color: 'var(--theme-warn-500)', bgColor: 'var(--theme-warn-50)', label: this.__('payment_pending', 'Pending'), iconClass: 'fa fa-credit-card' },
                'Pending': { color: 'var(--theme-warn-500)', bgColor: 'var(--theme-warn-50)', label: this.__('pending', 'Pending'), iconClass: 'fa fa-clock' },
                'Received': { color: 'var(--theme-info-500)', bgColor: 'var(--theme-info-50)', label: this.__('received', 'Received'), iconClass: 'fa fa-inbox' },
                'Processed': { color: 'var(--theme-success-500)', bgColor: 'var(--theme-success-50)', label: this.__('processed', 'Processed'), iconClass: 'fa fa-cog' },
                'Shipped': { color: 'var(--theme-info-600)', bgColor: 'var(--theme-info-100)', label: this.__('shipped', 'Shipped'), iconClass: 'fa fa-box' },
                'Out For Delivery': { color: 'var(--theme-primary-500)', bgColor: 'var(--theme-primary-50)', label: this.__('out_for_delivery', 'Out for Delivery'), iconClass: 'fa fa-truck' },
                'Delivered': { color: 'var(--theme-success-500)', bgColor: 'var(--theme-success-50)', label: this.__('delivered', 'Delivered'), iconClass: 'fa fa-check-circle' },
            };

            // A row opens Orders with that status over the widget's period (last 30 / 365 days).
            const days = this.orderStatusPeriod === 'monthly' ? 30 : 365;
            const start = moment().subtract(days, 'days').format('YYYY-MM-DD');
            const end = moment().format('YYYY-MM-DD');
            return filteredStatuses.map(s => {
                const mapped = statusMap[s.status];
                return {
                    to: this.$can('order_list') && s.id ? { path: '/orders', query: { status: String(s.id), start, end } } : null,
                    label: mapped.label,
                    count: s.order_count || 0,
                    color: mapped.color,
                    bgColor: mapped.bgColor,
                    iconClass: mapped.iconClass,
                    percent: Math.round(((s.order_count || 0) / maxCount) * 100),
                };
            });
        },
        isPhone() {
            return this.viewportWidth < 576;
        },
        // Sales Overview chart height: compact on every screen (desktop 260, tablet 220, phone 200).
        salesChartHeight() {
            if (this.viewportWidth < 576) return 200;
            if (this.viewportWidth < 992) return 220;
            return 260;
        },
        // Phone chart width: ~28px per category plus the y-axis, never narrower than 300px.
        salesChartMinWidth() {
            return Math.max(300, (this.salesChartCategories || []).length * 28 + 56);
        },
        // Phones: width of the fixed y-axis column - grows with the longest rupee label so big
        // values (e.g. ₹1,234,567) are never cut, and stays at 64px for small ones.
        salesAxisWidth() {
            const orders = this.salesOrdersData || [];
            const revenue = this.salesRevenueData || [];
            let max = 15000;
            for (let i = 0; i < Math.max(orders.length, revenue.length); i++) {
                max = Math.max(max, (parseFloat(orders[i]) || 0) + (parseFloat(revenue[i]) || 0));
            }
            const longest = (this.$currency + this.formatNumber(Math.round(max))).length;
            return Math.max(64, Math.ceil(longest * 6.4) + 18);
        },
        // Phones: options for the fixed y-axis column. Same data / scale / label heights as the
        // scrolling chart, but bars, grid, x labels and tooltip are invisible - only the rupee
        // labels remain, lined up with the scrolling chart's gridlines.
        salesAxisChartOptions() {
            const o = this.salesChartOptions;
            return {
                ...o,
                chart: { ...o.chart, animations: { enabled: false }, zoom: { enabled: false } },
                colors: ['transparent', 'transparent'],
                xaxis: {
                    ...o.xaxis,
                    labels: { ...o.xaxis.labels, style: { colors: 'transparent', fontSize: '10px' } },
                    crosshairs: { show: false },
                    tooltip: { enabled: false }
                },
                yaxis: { ...o.yaxis, show: true },
                grid: { show: false, padding: { left: 0, right: 0 } },
                tooltip: { enabled: false },
                legend: { show: false }
            };
        },
        salesChartOptions() {
            return {
                chart: { type: 'bar', stacked: true, toolbar: { show: false }, fontFamily: 'Nunito, sans-serif' },
                plotOptions: {
                    bar: {
                        columnWidth: this.isPhone ? '60%' : '40%',
                        borderRadius: this.isPhone ? 3 : 4,
                        // ApexCharts 7.4+ rounds both ends of a stack by default; keep only the top rounded
                        borderRadiusWhenStacked: 'last',
                    }
                },
                // revenue uses a lighter shade than orders, but not -100 (near-white in light themes)
                colors: [this.$themeColor('primary-500'), this.$themeColor('primary-300')],
                dataLabels: { enabled: false },
                xaxis: {
                    categories: this.salesChartCategories,
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    // Phones: horizontal 10px labels, all shown - the chart gets enough width
                    // (see salesChartMinWidth) and scrolls inside its wrapper instead of squeezing.
                    labels: this.isPhone
                        ? { rotate: 0, rotateAlways: false, hideOverlappingLabels: false, trim: false, minHeight: 24, maxHeight: 24, style: { colors: this.$themeColor('neutral-500'), fontSize: '10px' } }
                        : { style: { colors: this.$themeColor('neutral-500'), fontSize: '12px' } },
                    crosshairs: {
                        show: true,
                        fill: {
                            type: 'solid',
                            color: this.$themeColor('neutral-200'),
                            opacity: 0.8
                        },
                        stroke: {
                            color: this.$themeColor('neutral-200'),
                            width: 0,
                        }
                    }
                },
                yaxis: {
                    // Phones: the rupee scale lives in the fixed column beside the scrolling plot.
                    show: !this.isPhone,
                    min: 0,
                    // Round the top of the scale up to a "nice" step so the 5 ticks are even values
                    // (the raw maximum gave ticks like 3,007.419 / 9,022.257).
                    max: (max) => {
                        const top = Math.max(max, 15000);
                        const raw = top / 5;
                        const mag = Math.pow(10, Math.floor(Math.log10(raw)));
                        const step = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].map(m => m * mag).find(v => v >= raw);
                        return step * 5;
                    },
                    tickAmount: 5,
                    labels: {
                        style: { colors: this.$themeColor('neutral-500'), fontSize: this.isPhone ? '10px' : '12px' },
                        // Whole rupees: decimals on the scale ticks (e.g. 71,791.96) are noise.
                        formatter: (val) => this.$currency + this.formatNumber(Math.round(val))
                    }
                },
                grid: { borderColor: this.$themeColor('neutral-200'), strokeDashArray: 4 },
                legend: { show: false },
                states: {
                    hover: {
                        filter: {
                            type: 'none'
                        }
                    },
                    active: {
                        filter: {
                            type: 'none'
                        }
                    }
                },
                tooltip: {
                    shared: true,
                    intersect: false,
                    followCursor: true,
                    custom: ({ series, seriesIndex, dataPointIndex, w }) => {
                        const cat = w.globals.categoryLabels[dataPointIndex] || w.config.xaxis.categories[dataPointIndex];
                        const orders = series[0] ? series[0][dataPointIndex] : 0;
                        const revenue = series[1] ? series[1][dataPointIndex] : 0;
                        const ordersLabel = this.__('orders', 'Orders');
                        const revenueLabel = this.__('revenue', 'Revenue');
                        // Phones: a smaller card (tighter padding / font) that never wraps.
                        const phone = this.isPhone;
                        const box = phone
                            ? 'background:var(--theme-neutral-900);color:var(--theme-neutral-50);padding:8px 10px;border-radius:8px;font-size:11px;line-height:1.5;white-space:nowrap;border:none;box-shadow:0 10px 15px -3px rgba(0,0,0,0.1)'
                            : 'background:var(--theme-neutral-900);color:var(--theme-neutral-50);padding:12px;border-radius:12px;font-size:13px;line-height:1.6;border:none;box-shadow:0 10px 15px -3px rgba(0,0,0,0.1)';
                        const gap = phone ? 6 : 8;
                        return '<div class="sales-tooltip-box" style="' + box + '">' +
                            '<div style="margin-bottom:4px;font-weight:700">' + cat + '</div>' +
                            '<div style="display:flex;align-items:center;gap:' + gap + 'px"><span style="width:8px;height:8px;border-radius:50%;background:var(--theme-primary-500)"></span> ' + ordersLabel + ' : <span style="font-weight:700">' + orders + '</span></div>' +
                            '<div style="display:flex;align-items:center;gap:' + gap + 'px"><span style="width:8px;height:8px;border-radius:50%;background:var(--theme-primary-300)"></span> ' + revenueLabel + ' : <span style="font-weight:700">' + this.$currency + (revenue || 0).toLocaleString() + '</span></div>' +
                            '</div>';
                    }
                },
            };
        },
        salesChartSeries() {
            return [
                { name: this.__('orders', 'Orders'), data: this.salesOrdersData },
                { name: this.__('revenue', 'Revenue'), data: this.salesRevenueData },
            ];
        },
        // Top sales by category: total of every category with sales in the selected period.
        categoryTotalSales() {
            return (this.categoryChartSeries || []).reduce((sum, v) => sum + (parseFloat(v) || 0), 0);
        },
        // Top sales by category as a ranked bar list: top 5 by sales, then one "Others" row with
        // the rest. Bar width = share of the total; #1 uses the strongest primary shade.
        categoryRanked() {
            const total = this.categoryTotalSales;
            if (!total) return [];
            const shades = ['var(--theme-primary-500)', 'var(--theme-primary-400)', 'var(--theme-primary-300)', 'var(--theme-primary-300)', 'var(--theme-primary-200)'];
            const share = (v) => {
                const pct = (v / total) * 100;
                return pct >= 10 ? Math.round(pct) : Math.round(pct * 10) / 10;
            };
            const items = this.categoryChartLabels
                .map((label, index) => ({ name: label, amount: parseFloat(this.categoryChartSeries[index]) || 0 }))
                .sort((x, y) => y.amount - x.amount);
            const rows = items.slice(0, 5).map((item, idx) => ({
                key: 'r' + idx,
                rank: idx + 1,
                name: item.name,
                value: this.$currency + this.$money(item.amount),
                share: share(item.amount),
                color: shades[idx],
                isOther: false,
            }));
            const rest = items.slice(5);
            if (rest.length) {
                const restTotal = rest.reduce((sum, item) => sum + item.amount, 0);
                rows.push({
                    key: 'others',
                    rank: null,
                    name: this.__('others') + ' (' + rest.length + ')',
                    value: this.$currency + this.formatNumber(restTotal),
                    share: share(restTotal),
                    color: 'var(--theme-neutral-400)',
                    isOther: true,
                });
            }
            return rows;
        },
        // Customers by platform: one progress bar per platform with its share of all users.
        platformItems() {
            const u = this.platformUsage || {};
            const web = Number(u.web) || 0;
            const android = Number(u.android) || 0;
            const ios = Number(u.ios) || 0;
            const unknown = Number(u.unknown) || 0; // customers whose app platform was never recorded
            const total = web + android + ios + unknown;
            const pct = (n) => (total > 0 ? Math.round((n / total) * 100) : 0);
            const items = [
                { key: 'web', label: this.__('Web'), count: this.formatNumber(web), percent: pct(web), iconClass: 'bi bi-globe', color: 'var(--theme-primary-500)' },
                { key: 'android', label: this.__('Android (App)'), count: this.formatNumber(android), percent: pct(android), iconClass: 'fab fa-android', color: 'var(--theme-primary-400)' },
                { key: 'ios', label: this.__('iOS (App)'), count: this.formatNumber(ios), percent: pct(ios), iconClass: 'fab fa-apple', color: 'var(--theme-primary-300)' },
            ];
            if (unknown > 0) {
                items.push({ key: 'unknown', label: this.__('unknown_platform', 'Unknown'), count: this.formatNumber(unknown), percent: pct(unknown), iconClass: 'bi bi-question-circle', color: 'var(--theme-neutral-400, var(--theme-primary-200))' });
            }
            return items;
        },
        // Seller pagination
        sellerTotalPages() { return Math.ceil(this.sellers.length / this.sellerPerPage); },
        sellerPageStart() { return Math.min((this.sellerPage - 1) * this.sellerPerPage + this.sellerPerPage, this.sellers.length); },
        paginatedSellers() {
            const start = (this.sellerPage - 1) * this.sellerPerPage;
            return this.sellers.slice(start, start + this.sellerPerPage);
        },
        // Top rated pagination
        ratedTotalPages() { return Math.ceil(this.topRatedProducts.length / this.ratedPerPage); },
        ratedPageStart() { return Math.min((this.ratedPage - 1) * this.ratedPerPage + this.ratedPerPage, this.topRatedProducts.length); },
        paginatedRatedProducts() {
            const start = (this.ratedPage - 1) * this.ratedPerPage;
            return this.topRatedProducts.slice(start, start + this.ratedPerPage);
        },
        // Top selling pagination
        sellingTotalPages() { return Math.ceil(this.topSellingProducts.length / this.sellingPerPage); },
        sellingPageStart() { return Math.min((this.sellingPage - 1) * this.sellingPerPage + this.sellingPerPage, this.topSellingProducts.length); },
        paginatedSellingProducts() {
            const start = (this.sellingPage - 1) * this.sellingPerPage;
            return this.topSellingProducts.slice(start, start + this.sellingPerPage);
        },
        // Latest Orders pagination
        orderTotalPages() { return Math.ceil(this.orderTotalRows / this.orderPerPage); },
        orderPageStart() { return Math.min((this.orderCurrentPage - 1) * this.orderPerPage + this.orderPerPage, this.orderTotalRows); },
        sellerPageEnd() { return Math.min(this.sellerPage * this.sellerPerPage, this.sellers.length); },
        ratedPageEnd() { return Math.min(this.ratedPage * this.ratedPerPage, this.topRatedProducts.length); },
        sellingPageEnd() { return Math.min(this.sellingPage * this.sellingPerPage, this.topSellingProducts.length); },
        orderPageEnd() { return Math.min(this.orderCurrentPage * this.orderPerPage, this.orderTotalRows); },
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
    mounted() {
        window.addEventListener('resize', this.onViewportResize);
        // Phones: the tooltip lives inside the scrolling chart, so near the visible edge it gets
        // cut off. Nudge it back inside after every pointer/touch update.
        ['mousemove', 'touchstart', 'touchmove', 'click'].forEach(evt => this.$el.addEventListener(evt, this.keepSalesTooltipInView, { passive: true }));
    },
    beforeUnmount() {
        window.removeEventListener('resize', this.onViewportResize);
        ['mousemove', 'touchstart', 'touchmove', 'click'].forEach(evt => this.$el.removeEventListener(evt, this.keepSalesTooltipInView));
    },
    created() {
        this.loadVisible();
    },
    methods: {
        // Colour of a trend pill: the theme colour for good news, red for bad. More orders / revenue / customers is good; for
        // Pending Orders (lowerIsBetter) fewer is good, so a drop is not shown in red. The arrow still follows the direction.
        trendIsGood(stat) {
            if (!stat.lowerIsBetter) return stat.trendUp;
            return !stat.trendUp || parseFloat(stat.trendValue) === 0;
        },
        // Top selling / top rated rows open the product, top sellers rows the seller (when this login may see them).
        productLink(prod) {
            return prod && prod.id && this.$can('product_list') ? { name: 'ViewProduct', params: { id: prod.id } } : null;
        },
        sellerLink(seller) {
            const id = seller && (seller.seller_id || seller.id);
            return id && this.$can('seller_list') ? { name: 'ViewSeller', params: { id } } : null;
        },
        shown(key) {
            return !this.layout.hidden.includes(key);
        },
        widgetStyle(key) {
            return { order: this.layout.order.indexOf(key) };
        },
        loadVisible() {
            // The record is reloaded when a widget whose section was skipped comes back.
            if (this.needsRecord && (!this.recordLoaded || this.recordSkipped.split(',').some(s => s && !this.skipSections.split(',').includes(s)))) {
                this.getRecord();
            }
            if (this.shown('sales') && !this.salesLoaded) this.getSalesData();
            if (this.shown('latest_orders') && !this.ordersLoaded) this.getLatestOrders();
        },
        keepSalesTooltipInView(e) {
            if (!this.isPhone || !e.target.closest || !e.target.closest('.sales-chart-scroll')) return;
            requestAnimationFrame(() => {
                const scroller = this.$el.querySelector('.sales-chart-scroll');
                const tip = scroller && scroller.querySelector('.apexcharts-tooltip');
                if (!tip) return;
                tip.style.marginLeft = '0px';
                const t = tip.getBoundingClientRect();
                const r = scroller.getBoundingClientRect();
                let shift = 0;
                if (t.right > r.right) shift = r.right - t.right - 4;
                if (t.left + shift < r.left) shift = r.left - t.left + 4;
                tip.style.marginLeft = shift + 'px';
            });
        },
        onViewportResize() {
            this.viewportWidth = window.innerWidth;
        },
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
        formatNumber(num) {
            if (num == null || isNaN(num)) return '0';
            return Number(num).toLocaleString();
        },
        getSellerInitial(seller) {
            const name = this.getDisplayName(seller.store_name) || this.getDisplayName(seller.name) || '?';
            return name.charAt(0).toUpperCase();
        },
        getRecord() {
            let params = {
                orderStatusPeriod: this.orderStatusPeriod,
                categoryPeriod: this.categoryPeriod,
                sellerPeriod: this.sellerPeriod,
                platformPeriod: this.platformPeriod,
                ratedPeriod: this.ratedPeriod,
                sellingPeriod: this.sellingPeriod,
                skip: this.skipSections || undefined,
            };
            this.recordLoaded = true;
            this.recordSkipped = this.skipSections;
            this.recordLoading = true;
            axios.get(this.$apiUrl + '/dashboard', { params: params }).then(res => {
                this.recordLoading = false;
                let data = res.data;
                if (data.status === 1) {
                    this.record = data.data;
                    this.sellers = data.data.top_sellers || [];
                    this.categories = data.data.top_categories || [];
                    this.statusOrderCount = data.data.status_order_count || [];
                    this.platformUsage = data.data.platform_usage || { web: 0, android: 0, ios: 0 };
                    this.totalUsers = Number(data.data.platform_total_customers) || ['web', 'android', 'ios', 'unknown'].reduce((t, k) => t + (Number(this.platformUsage[k]) || 0), 0);

                    // Build top_selling_products
                    const topSelling = data.data.top_selling_products || [];
                    if (topSelling.length) {
                        this.topSellingProducts = topSelling.map(c => ({
                            id: c.product_id,
                            name: c.product_name,
                            // Real units sold (SUM of order_items.quantity); null when the API does not send it -> the row shows revenue only.
                            sold_count: c.total_quantity != null ? Number(c.total_quantity) : null,
                            total_revenue: c.total_revenue,
                            image: c.image_url || c.image || null,
                        }));
                    } else {
                        this.topSellingProducts = [];
                    }

                    // Build top_rated_products
                    const topRated = data.data.top_rated_products || [];
                    if (topRated.length) {
                        this.topRatedProducts = topRated.map(c => ({
                            id: c.product_id,
                            name: c.product_name,
                            review_count: parseInt(c.review_count || 0),
                            rating: parseFloat(c.average_rating || 0.0),
                            image: c.image_url || c.image || null,
                        }));
                    } else {
                        this.topRatedProducts = [];
                    }

                    // Populate the category ranked list with real sales from top_categories_sales
                    const catSales = data.data.top_categories_sales || [];
                    const filtered = catSales.filter(c => parseFloat(c.total_revenue) > 0);
                    this.categoryChartLabels = filtered.map(c => this.getDisplayName(c.category_name));
                    this.categoryChartSeries = filtered.map(c => parseFloat(c.total_revenue));
                }
            }).catch(error => {
                this.recordLoading = false;
                console.error('Dashboard error:', error);
            });
        },
        getSalesData() {
            this.salesLoaded = true;
            axios.get(this.$apiUrl + '/orders/weekly_sales', { params: { period: this.salesPeriod } }).then(response => {
                const orders = response.data.data || [];
                // For yearly view, generate month-based data
                if (this.salesPeriod === 'yearly') {
                    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                    const monthData = {};
                    months.forEach((m, idx) => {
                        monthData[idx + 1] = { name: m, orders: 0, revenue: 0 };
                    });
                    orders.forEach(o => {
                        const m = parseInt(o.order_month);
                        if (monthData[m]) {
                            monthData[m].orders = parseInt(o.total_orders || 0);
                            monthData[m].revenue = parseFloat(o.total_sale || 0);
                        }
                    });
                    this.salesChartCategories = months.map(m => this.__(m));
                    this.salesOrdersData = months.map((m, idx) => monthData[idx + 1].orders);
                    this.salesRevenueData = months.map((m, idx) => monthData[idx + 1].revenue);
                } else {
                    const daysCount = this.salesPeriod === 'weekly' ? 7 : 30;
                    const categories = [];
                    const ordersData = [];
                    const revenueData = [];

                    // Create a map of existing data by date (YYYY-MM-DD)
                    const dataMap = {};
                    orders.forEach(o => {
                        const dateKey = moment(o.order_date).format('YYYY-MM-DD');
                        dataMap[dateKey] = {
                            orders: parseInt(o.total_orders || 0),
                            revenue: parseFloat(o.total_sale || 0)
                        };
                    });

                    // Generate last N days
                    for (let i = daysCount - 1; i >= 0; i--) {
                        const date = moment().subtract(i, 'days');
                        const dateKey = date.format('YYYY-MM-DD');
                        const day = date.format('DD');
                        const month = date.format('MMM');
                        const label = this.salesPeriod === 'weekly' ? (this.__(month) + ' ' + day) : day;

                        categories.push(label);
                        if (dataMap[dateKey]) {
                            ordersData.push(dataMap[dateKey].orders);
                            revenueData.push(dataMap[dateKey].revenue);
                        } else {
                            ordersData.push(0);
                            revenueData.push(0);
                        }
                    }
                    this.salesChartCategories = categories;
                    this.salesOrdersData = ordersData;
                    this.salesRevenueData = revenueData;
                }
                this.salesLoading = false;
            }).catch(err => {
                this.salesLoading = false;
                console.error('Sales data error:', err);
            });
        },
        getPieChartData() {
            // Deprecated in favor of real category sales loaded from getRecord()
        },
        updateSalesChart() {
            this.getSalesData();
        },
        mockDataRefresh(section) {
            // Each period dropdown must only refresh its own widget - re-running the full
            // getRecord() (as this used to do) reassigns every widget's state at once, which
            // makes ApexCharts re-render cards whose own filter never changed (e.g. changing
            // the Sellers period visibly "refreshed" the unrelated Category list too).
            let params = {
                orderStatusPeriod: this.orderStatusPeriod,
                categoryPeriod: this.categoryPeriod,
                sellerPeriod: this.sellerPeriod,
                platformPeriod: this.platformPeriod,
                ratedPeriod: this.ratedPeriod,
                sellingPeriod: this.sellingPeriod,
            };
            // Only this widget's part of /dashboard is needed: skip the other heavy sections on the server.
            const own = { category: 'top_categories', orderStatus: 'status_counts', sellers: 'top_sellers', platform: 'platform', rated: 'top_rated', selling: 'top_selling' }[section];
            if (own) params.skip = ['status_counts', 'top_categories', 'platform', 'top_selling', 'top_rated', 'top_sellers'].filter(x => x !== own).join(',');
            axios.get(this.$apiUrl + '/dashboard', { params: params }).then(res => {
                const data = res.data;
                if (data.status !== 1) return;
                const d = data.data;

                if (section === 'category') {
                    const catSales = d.top_categories_sales || [];
                    const filtered = catSales.filter(c => parseFloat(c.total_revenue) > 0);
                    this.categoryChartLabels = filtered.map(c => this.getDisplayName(c.category_name));
                    this.categoryChartSeries = filtered.map(c => parseFloat(c.total_revenue));
                } else if (section === 'orderStatus') {
                    this.statusOrderCount = d.status_order_count || [];
                } else if (section === 'sellers') {
                    this.sellers = d.top_sellers || [];
                } else if (section === 'platform') {
                    this.platformUsage = d.platform_usage || { web: 0, android: 0, ios: 0 };
                    this.totalUsers = Number(d.platform_total_customers) || ['web', 'android', 'ios', 'unknown'].reduce((t, k) => t + (Number(this.platformUsage[k]) || 0), 0);
                } else if (section === 'rated') {
                    const topRated = d.top_rated_products || [];
                    this.topRatedProducts = topRated.map(c => ({
                        id: c.product_id,
                        name: c.product_name,
                        review_count: parseInt(c.review_count || 0),
                        rating: parseFloat(c.average_rating || 0.0),
                        image: c.image_url || c.image || null,
                    }));
                } else if (section === 'selling') {
                    const topSelling = d.top_selling_products || [];
                    this.topSellingProducts = topSelling.map(c => ({
                        id: c.product_id,
                        name: c.product_name,
                        // Real units sold (SUM of order_items.quantity); null when the API does not send it -> the row shows revenue only.
                        sold_count: c.total_quantity != null ? Number(c.total_quantity) : null,
                        total_revenue: c.total_revenue,
                        image: c.image_url || c.image || null,
                    }));
                } else {
                    this.getRecord();
                }
            }).catch(error => {
                console.error('Dashboard error:', error);
            });
        },

        getLatestOrders() {
            this.ordersLoaded = true;
            this.isLoading = true;
            let param = {
                "startDate": (this.dateRange.startDate != null) ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                "endDate": (this.dateRange.endDate != null) ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                "seller": this.seller,
                "status": this.status,
                startDeliveryDate: this.deliveryDateRange.startDate ? moment(this.deliveryDateRange.startDate).format('YYYY-MM-DD') : '',
                endDeliveryDate: this.deliveryDateRange.endDate ? moment(this.deliveryDateRange.endDate).format('YYYY-MM-DD') : '',
                per_page: this.orderPerPage,
                page: this.orderCurrentPage,
            }
            axios.get(this.$apiUrl + '/orders', { params: param }).then((response) => {
                let data = response.data;
                if (data.status === 1) {
                    this.filterSellers = response.data.data.sellers;
                    this.orders = response.data.data.orders.map(o => {
                        o.order_items = [];
                        o.itemsLoading = false;
                        return o;
                    });
                    this.orderTotalRows = response.data.data.orders_total;
                    this.isLoading = false
                }
            }).catch(error => {
                this.isLoading = false;
                console.error(error);
            });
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
                    let postData = { id: id }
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
        toggleOrder(itemOrRow) {
            const item = itemOrRow.item || itemOrRow;
            const isRow = !!itemOrRow.toggleDetails;
            const isShowing = isRow ? itemOrRow.detailsShowing : !!item._showDetails;
            if (!isShowing) {
                this.orders.forEach(order => { order['_showDetails'] = false; });
            }
            if (isRow) { itemOrRow.toggleDetails(); } else { item['_showDetails'] = !isShowing; }
            if (item.order_items.length > 0 || item.itemsLoading) { return; }
            item.itemsLoading = true;
            axios.get(this.$apiUrl + '/orders/view/' + item.id)
                .then(res => {
                    item.order_items = res.data.data.order_items || [];
                    item.itemsLoading = false;
                })
                .catch(() => {
                    item.itemsLoading = false;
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
                    });
            }
        },
        getStatusBadgeClass(statusId) {
            const id = Number(statusId);
            const classMap = {
                1: 'status-pending', // Payment Pending
                2: 'status-received', // Received
                3: 'status-processed', // Processed
                4: 'status-shipped', // Shipped
                5: 'status-outfordelivery', // Out For Delivery
                6: 'status-delivered', // Delivered
                7: 'status-cancelled', // Cancelled
                8: 'status-returned', // Returned
                9: 'status-received', // Pending
                10: 'status-processed', // Ready for Pickup
                11: 'status-delivered', // Picked Up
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
/* Widgets share one flex row (order from the Customize menu); the module comparison card brings its own bottom margin. */
.dash-widgets :deep(.module-compare) {
    margin-bottom: 0 !important;
}

/* A widget grows into the space a hidden neighbour leaves (no half-empty rows). */
.dash-widgets>[class*="col-"] {
    flex-grow: 1;
}

/* Same colour as the Revenue bars and tooltip dot; bg-light-primary was almost white, so the dot vanished. */
.sales-dot-revenue {
    background-color: var(--theme-primary-300);
}

/* Modernized styles are now central in global SCSS */

/* Recent orders: view action as a tinted primary tile (same pattern as the Order Status icons) */
.dash-view-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: var(--ui-radius);
    color: var(--theme-primary-600);
    background: color-mix(in srgb, currentColor 12%, transparent);
    font-size: 16px;
    text-decoration: none;
    transition: background-color 0.15s ease;
}

.dash-view-btn:hover {
    color: var(--theme-primary-700);
    background: color-mix(in srgb, currentColor 20%, transparent);
}

body.theme-dark .dash-view-btn,
body.theme-dark .dash-view-btn i {
    color: var(--theme-primary-400) !important;
}

/* Page never scrolls sideways: long values wrap / truncate inside their cards */
.dash-page {
    max-width: 100%;
    overflow-x: hidden;
}

.min-w-0 {
    min-width: 0;
}

.dash-welcome-title {
    color: var(--ui-heading);
}

.dash-section-title {
    font-family: var(--ui-font);
    font-size: 16px;
    font-weight: 700;
    color: var(--ui-heading);
}

.dash-value-wrap {
    overflow-wrap: anywhere;
    line-height: 1.25;
}

.dash-list-title {
    color: var(--ui-heading);
}

.dash-rating {
    color: var(--theme-warn-500);
}

.dash-os-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    font-size: 14px;
    /* icon in the status colour, tile tinted from it; follows the theme in light and dark mode */
    color: var(--os-color);
    background: color-mix(in srgb, var(--os-color) 14%, transparent);
}

/* the global dark-mode text reset forces div/i colours with !important; keep the status colour */
body.theme-dark .dash-os-icon,
body.theme-dark .dash-os-icon i {
    color: var(--os-color) !important;
}

.dash-bar-track {
    height: 6px;
}

.dash-bar-track--muted {
    background-color: var(--ui-surface-muted);
}

/* Empty / loading state inside a card */
.dash-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    flex-grow: 1;
    padding: 24px 16px;
    font-size: 13px;
    color: var(--ui-text-muted);
}

.dash-empty i {
    color: var(--ui-text-subtle);
    opacity: 0.6;
}


/* Dashboard links (Today tiles, order status rows, top lists): plain text colours, a hover hint only */
.dash-link-tile,
.dash-link-row {
    color: inherit;
}

.dash-link-tile:hover,
.dash-link-tile:focus-visible {
    text-decoration: none;
    border-color: var(--theme-primary-300) !important;
}

a.dash-link-row:hover {
    text-decoration: none;
    background: var(--ui-surface-muted);
}

a.dash-link-row:focus-visible,
.dash-link-tile:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 1px;
}

/* Catalog & inventory tiles */
.dash-cat-tile {
    color: inherit;
    box-shadow: none !important;
    /* flat tiles inside a card (global KPI tile adds a shadow) */
}

.dash-cat-tile--link:hover,
.dash-cat-tile--link:focus {
    text-decoration: none;
    border-color: var(--theme-primary-300) !important;
    /* global tile border is !important */
}

.dash-cat-view {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    font-weight: 600;
    color: var(--ui-text-muted);
}

.dash-cat-view i,
.dash-cat-chevron {
    font-size: 10px;
    color: var(--ui-text-subtle);
}

.dash-cat-tile--link:hover .dash-cat-view,
.dash-cat-tile--link:hover .dash-cat-view i,
.dash-cat-tile--link:hover .dash-cat-chevron {
    color: var(--theme-primary-600);
}

/* Customers by platform */
.dash-platform-total {
    font-size: 22px;
    font-weight: 700;
    line-height: 1.2;
    color: var(--ui-heading);
}

.dash-platform-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    background: var(--ui-primary-soft);
    color: var(--theme-primary-600);
}

.dash-platform-count {
    font-size: 13px;
    font-weight: 700;
    color: var(--ui-heading);
}

.dash-platform-count .text-muted {
    font-weight: 400;
}

@media (max-width: 575.98px) {
    .dash-quick-actions {
        width: 100%;
    }

    .dash-quick-actions>* {
        flex: 1 1 0;
        justify-content: center;
    }

    .dash-platform-total {
        font-size: 20px;
    }
}

/* "View Orders" (secondary action): global hover fills it with primary, keep the label readable */
.view-order-btn:hover,
.view-order-btn:hover span,
.view-order-btn:hover i {
    color: var(--theme-neutral-50) !important;
    /* beats .btn-light text colour on the filled hover */
}

/* Recent orders: the table keeps its columns and scrolls inside the card on narrow screens */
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

.dash-avatar-soft {
    background-color: var(--theme-info-50);
}

.dash-sold-icon {
    width: 17px;
    height: 17px;
}

.dash-ext-icon {
    font-size: 12px;
}

.dash-item-thumb {
    width: 44px;
    height: 44px;
    object-fit: cover;
}

.dash-modal-scroll {
    max-height: 500px;
    overflow-y: auto;
}

/* Sales Overview on phones (<576px). Desktop and tablet are untouched. */
@media (max-width: 575.98px) {

    /* Header: title + period select share the first row, the legend drops to a compact
       second row. The controls wrapper is flattened so its children can be reordered. */
    .sales-header-controls {
        display: contents;
    }

    .sales-header-controls .figma-select-pill {
        order: 2;
        width: auto;
    }

    .sales-header-controls .sales-legend {
        order: 3;
        width: 100%;
    }

    /* Fixed y-axis column + scrollable plot. The scroll bar belongs to the plot only. */
    .sales-y-axis {
        pointer-events: none;
    }

    .sales-chart-scroll {
        min-width: 0;
        overflow-y: hidden;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: thin;
        scrollbar-color: var(--theme-neutral-300) transparent;
    }

    .sales-chart-scroll::-webkit-scrollbar {
        height: 6px;
    }

    .sales-chart-scroll::-webkit-scrollbar-thumb {
        background: var(--theme-neutral-300);
        border-radius: 999px;
    }
}

/* ===== Compact dashboard (second pass) =====
   Global card / tile rules use "#main ..." + !important, so these overrides are scoped under
   "#main .dash-page" to win on specificity. */
.dash-welcome-title {
    font-size: 20px;
    line-height: 1.3;
}

#main .dash-page .figma-card>.card-header {
    min-height: 0 !important;
    padding: 12px 16px !important;
}

#main .dash-page .figma-card>.card-header .figma-select-pill {
    min-height: 36px !important;
    height: 36px !important;
    font-size: 13px !important;
    font-weight: 500 !important;
    padding-top: 0 !important;
    padding-bottom: 0 !important;
    padding-left: 14px !important;
    padding-right: 34px !important;
    line-height: normal !important;
}

#main .dash-page .figma-card>.card-body.dash-body {
    padding: 14px 16px !important;
}

#main .dash-page .figma-card>.card-body.dash-body--chart {
    padding: 4px 12px 8px !important;
}

/* Today strip: slim 64px tiles with a 36px icon */
#main .dash-page .figma-kpi-card-v2.dash-tile {
    min-height: 64px !important;
    padding: 10px 14px !important;
}

/* Label wraps (max 2 lines) instead of cutting to "Today ..." on narrow screens */
#main .dash-page .dash-tile-label {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    white-space: normal;
    line-height: 1.2;
}

@media (max-width: 575.98px) {
    #main .dash-page .figma-kpi-card-v2.dash-tile {
        padding: 10px !important;
    }
}

#main .dash-page .dash-tile .figma-stat-value {
    font-size: 18px !important;
    line-height: 1.25;
}

#main .dash-page .dash-icon-36 {
    width: 36px !important;
    height: 36px !important;
    min-width: 36px;
    border-radius: 9px !important;
    font-size: 15px;
}

#main .dash-page .dash-icon-32 {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px;
    border-radius: 8px !important;
    font-size: 14px;
}

/* Rows of label + count + thin bar (order status, platforms, categories) */
.dash-os-list {
    gap: 10px;
}

.dash-row-head {
    margin-bottom: 4px;
    line-height: 18px;
}

#main .dash-page .dash-row-label {
    font-size: 13px;
    line-height: 18px;
}

#main .dash-page .dash-row-head .figma-order-status-count {
    font-size: 13px !important;
    line-height: 18px !important;
}

.dash-section-title {
    font-size: 15px;
}

/* Business performance: compact horizontal cards (icon left, label, value + trend pill) */
#main .dash-page .figma-card-white.dash-perf-card {
    padding: 10px 12px !important;
}

.dash-perf-label {
    font-size: 12px;
    line-height: 16px;
    color: var(--ui-text-muted);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    overflow-wrap: normal;
    word-break: normal;
}

/* Phones: icon sits above the text so the label gets the full card width (no mid-word breaks) */
@media (max-width: 575.98px) {
    .dash-perf-row {
        flex-direction: column;
        gap: 6px !important;
    }

    .dash-perf-row>.flex-grow-1 {
        width: 100%;
    }
}

.dash-perf-meta {
    gap: 4px 6px;
    margin-top: 2px;
}

/* The trend pill always sits on its own line below the amount, on every card and screen size */
.dash-perf-meta.d-flex {
    flex-direction: column;
    align-items: flex-start !important;
}

.dash-perf-value {
    font-size: 16px;
    font-weight: 700;
    color: var(--ui-heading);
}

.dash-trend {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    height: 18px;
    padding: 0 6px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.dash-trend--up {
    background: var(--theme-primary-50);
    color: var(--theme-primary-600);
}

.dash-trend--down {
    background: var(--theme-error-50);
    color: var(--theme-error-500);
}

/* Top sales by category: ranked bar list */
.dash-rank-summary {
    padding-bottom: 10px;
    margin-bottom: 12px;
    border-bottom: 1px dashed var(--ui-border);
}

.dash-rank-total {
    font-size: 20px;
    font-weight: 700;
    line-height: 1.2;
    color: var(--ui-heading);
    overflow-wrap: anywhere;
}

.dash-rank-list {
    gap: 12px;
}

.dash-rank-chip {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 700;
    background: var(--theme-primary-50);
    color: var(--theme-primary-700);
}

.dash-rank-chip--top {
    background: var(--theme-primary-500);
    color: var(--theme-neutral-50);
}

.dash-rank-chip--other {
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 10px;
}

.dash-rank-name {
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-heading);
}

.dash-rank-amount {
    font-size: 13px;
    font-weight: 700;
    color: var(--ui-heading);
}

.dash-rank-share {
    font-weight: 400;
    color: var(--ui-text-muted);
    margin-left: 2px;
}

/* Catalog & inventory: 6 compact tiles, 2 per row */
.dash-cat-grid {
    margin: -5px;
}

.dash-cat-grid>[class*="col"] {
    padding: 5px;
}

#main .dash-page .figma-kpi-card-v2.dash-cat-tile {
    min-height: 56px !important;
    padding: 8px 10px !important;
}

#main .dash-page .dash-cat-tile .figma-stat-value {
    font-size: 16px !important;
    line-height: 1.25;
}

#main .dash-page .dash-cat-tile .figma-stat-label {
    font-size: 11px !important;
}

/* Phones: the whole tile is the link, so drop the chevron to give the label room */
@media (max-width: 575.98px) {
    .dash-cat-tile .dash-cat-chevron {
        display: none;
    }
}

/* The tile is a link already; the "View" word only shows when the tile is wide enough */
@media (min-width: 1200px) and (max-width: 1599.98px),
(max-width: 400px) {
    .dash-cat-view-text {
        display: none;
    }
}

/* Product / seller lists */
.dash-list {
    padding: 0 16px;
}

.dash-list-row {
    padding: 8px 0;
}

.dash-list-row:last-child {
    border-bottom: 0 !important;
}

.dash-avatar.figma-avatar-42 {
    width: 36px;
    height: 36px;
    border-radius: 9px;
}

.dash-list-name {
    font-size: 13px;
    font-weight: 600;
    line-height: 18px;
}

.dash-list-amount {
    font-size: 13px;
    font-weight: 700;
}

.dash-pager--compact {
    padding: 8px 12px;
}

@media (max-width: 575.98px) {
    #main .dash-page .figma-card>.card-header {
        padding: 10px 12px !important;
    }

    #main .dash-page .figma-card>.card-body.dash-body {
        padding: 12px !important;
    }

    #main .dash-page .figma-kpi-card-v2.dash-tile {
        padding: 8px 10px !important;
        min-height: 58px !important;
    }

    #main .dash-page .dash-tile .figma-stat-value {
        font-size: 16px !important;
    }

    .dash-list {
        padding: 0 12px;
    }

    .dash-perf-value {
        font-size: 15px;
    }

    .dash-rank-total {
        font-size: 18px;
    }
}

/* Period and page-size dropdowns in the dashboard cards */
.dash-period-select {
    min-width: 112px;
}

.dash-per-page-select {
    width: 84px;
}
</style>
