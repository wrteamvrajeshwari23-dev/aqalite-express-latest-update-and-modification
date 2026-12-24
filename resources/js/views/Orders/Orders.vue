<template>
    <!--
        One order list for the three panels (CLAUDE.md "One shared component per feature"), panel from the URL (PanelContext):
        - admin   /orders               : status tiles, new-orders notice, seller / rider / payment / zone filters, sort,
                                          stage chips, bulk status + assign rider, delete, row invoice. API GET /api/orders
        - seller  /seller/orders        : Orders + Order items tabs, status chips with counts, delivery-date presets,
                                          bulk status (one step forward), earning badge. API GET /api/seller/orders (unchanged)
        - rider   /delivery_boy/orders  : phone cards (DeliveryOrderCard), "To deliver" chips, server totals, no bulk.
                                          API GET /api/delivery_boy/orders (unchanged)
    -->
    <div :class="isAdminPanel ? 'orders-page-container' : 'page-heading'">
        <page-header v-if="isAdminPanel" :title="__('orders', 'Orders')" :current="__('order_list')" spacing="mb-4" />
        <page-header v-else :title="__('order_list')" :home-to="pick({ seller: '/seller/dashboard', delivery_boy: '/delivery_boy' })" spacing="mb-2" />

        <template v-if="isAdminPanel">
            <!-- Status tiles: each one filters the list by its status (click again to show all) -->
            <order-status-tiles :tiles="statusTiles" :loading="statusCountsLoading" :model-value="status"
                :label="__('order_status', 'Order Status')" @update:model-value="setStatusFilter" />

            <!-- New orders arrived while the list is open (menu badge count went up): refresh on demand -->
            <div v-if="newOrdersCount > 0" class="new-orders-notice" role="status" aria-live="polite">
                <button type="button" class="new-orders-pill" @click="refreshForNewOrders">
                    <i class="bi bi-bell-fill" aria-hidden="true"></i>
                    <span>{{ newOrdersLabel }}</span>
                    <span class="new-orders-pill__sep" aria-hidden="true">·</span>
                    <span class="new-orders-pill__action"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i><span class="new-orders-pill__text">{{ __('refresh', 'Refresh') }}</span></span>
                </button>
            </div>
        </template>

        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Action bar: search, filters, sort, saved views, export, columns -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="search"
                                :placeholder="isAdminPanel ? __('search_by_property_name_or_id', 'Search by Order ID, User or Seller') : __('search', 'Search orders...')"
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
                            <div v-if="isAdminPanel" class="orders-sort-select">
                                <AppSelect v-model="sortKey" :options="sortChoices" :allow-empty="false" size="sm"
                                    :aria-label="__('sort_by', 'Sort by')" @update:model-value="$nextTick(onSortChange)" />
                            </div>
                            <saved-views :storage-key="savedViewsKey" :current="savedViewCurrent" @apply="applySavedView" />
                            <export-csv-button v-if="isAdminPanel" path="/exports/orders" :params="orderExportParams" filename="orders.csv" />
                            <export-csv-button v-else-if="isSellerPanel && activeTab === 0" path="/seller/orders/export" :params="exportParams"
                                filename="orders.csv" :title="__('order_list')" />
                            <column-picker v-if="isSellerPanel && activeTab === 1" :fields="orderItemFields" storage-key="seller_order_items" />
                            <!-- Rider: columns only matter for the table (phones get cards) -->
                            <div v-else :class="{ 'd-none d-md-block': isDeliveryBoyPanel }">
                                <column-picker :fields="orderFields" :storage-key="columnsKey" />
                            </div>
                        </div>
                    </div>

                    <!-- Expandable filter section -->
                    <b-collapse v-model="showFilters">
                        <div class="figma-filter-section">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ isAdminPanel ? __('date_range', 'Date Range') : __('from_and_to_date') }}</label>
                                        <div class="modern-datepicker-container">
                                            <AppDateRange v-model="dateRange" :max-date="maxDate" @change="handleFilterChange" />
                                        </div>
                                    </div>
                                </div>
                                <div v-if="!isAdminPanel" class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('from_and_to_delivery_date') }}</label>
                                        <div class="modern-datepicker-container">
                                            <!-- No max date: upcoming delivery slots (today / tomorrow) are what is looked for -->
                                            <AppDateRange v-model="deliveryDateRange" @change="handleFilterChange" />
                                        </div>
                                        <div class="so-date-presets" role="group" :aria-label="__('from_and_to_delivery_date')">
                                            <button type="button" class="so-date-preset" :class="{ 'is-active': deliveryPreset === 'today' }"
                                                :aria-pressed="deliveryPreset === 'today' ? 'true' : 'false'" @click="setDeliveryPreset(0)">{{ __('today', 'Today') }}</button>
                                            <button type="button" class="so-date-preset" :class="{ 'is-active': deliveryPreset === 'tomorrow' }"
                                                :aria-pressed="deliveryPreset === 'tomorrow' ? 'true' : 'false'" @click="setDeliveryPreset(1)">{{ __('tomorrow', 'Tomorrow') }}</button>
                                        </div>
                                    </div>
                                </div>
                                <div v-if="isAdminPanel" class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('seller') }}</label>
                                        <AppSelect v-model="seller" :options="[{ id: '', name: __('all_sellers') }, ...(sellers || []).map(x => ({ id: x.id, name: getDisplayName(x.name) }))]"
                                            :allow-empty="false" :placeholder="__('all_sellers')" @update:model-value="$nextTick(handleFilterChange)" />
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('status') }}</label>
                                        <AppSelect v-model="status" @change="onStatusSelect()" :allow-empty="false" :placeholder="__('all_orders')"
                                            :options="[{ id: '', name: __('all_orders') }, ...(statuses || []).map(s => ({ id: s.id, name: getStatusDisplayName(s) }))]" />
                                    </div>
                                </div>
                                <template v-if="isAdminPanel">
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('delivery_boy', 'Delivery Boy') }}</label>
                                            <AppSelect v-model="deliveryBoyId" :options="deliveryBoyFilterOptions" :allow-empty="false"
                                                :placeholder="__('all_delivery_boys', 'All delivery boys')" @update:model-value="$nextTick(handleFilterChange)" />
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('payment_method', 'Payment Method') }}</label>
                                            <AppSelect v-model="paymentMethod" :options="paymentMethodOptions" :allow-empty="false"
                                                :placeholder="__('all_payment_methods', 'All Payment Methods')" @update:model-value="$nextTick(handleFilterChange)" />
                                        </div>
                                    </div>
                                    <div class="col-md-4" v-if="zones.length">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('zone', 'Zone') }}</label>
                                            <AppSelect v-model="zoneId" :options="[{ id: '', name: __('all_zones', 'All zones') }, ...zones]" :allow-empty="false"
                                                :placeholder="__('all_zones', 'All zones')" @update:model-value="$nextTick(handleFilterChange)" />
                                        </div>
                                    </div>
                                </template>
                            </div>
                            <div class="figma-filter-actions">
                                <button type="button" class="btn btn-sm btn-filter-clear" :disabled="!activeFilterCount" @click="clearFilters">
                                    <i class="bi bi-x-circle" aria-hidden="true"></i>
                                    <span>{{ __('clear_filters', 'Clear filters') }}</span>
                                </button>
                            </div>
                        </div>
                    </b-collapse>

                    <!-- Chips: admin On going / Out for delivery / Completed / All; seller every status with its count; rider To deliver / Out / Delivered / All -->
                    <status-filter-chips :options="chips.options" :model-value="chips.value" :loading="chips.loading"
                        :label="chips.label" @update:model-value="onChip" />

                    <empty-state v-if="loadError" icon="exclamation-triangle" :title="__('orders_failed_to_load', 'The orders could not be loaded')"
                        :text="loadError" :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getOrders" />

                    <!-- Seller: Orders / Order items tabs -->
                    <div v-if="isSellerPanel" v-show="!loadError" class="figma-tabs-container">
                        <div class="figma-modern-tabs">
                            <ul class="nav nav-pills" role="tablist">
                                <li v-for="(t, i) in sellerTabs" :key="i" class="nav-item" role="presentation">
                                    <button type="button" class="nav-link" role="tab" :class="{ active: activeTab === i }"
                                        :aria-selected="activeTab === i ? 'true' : 'false'" @click="setTab(i)">{{ t }}</button>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div v-show="!loadError && (!isSellerPanel || activeTab === 0)">
                        <bulk-action-bar class="orders-bulk" :count="selectedOrders.length" @clear="selectedOrders = []">
                            <!-- Admin: any status through the bulk endpoint; seller: one step forward, the order page's call per order -->
                            <template v-if="!isDeliveryBoyPanel && (isAdminPanel || canUpdateStatus)">
                                <div class="bulk-status-select">
                                    <AppSelect v-model="bulkStatusId" size="sm" :options="bulkStatusOptions" :disabled="bulkBusy"
                                        :placeholder="__('change_status_to', 'Change status to…')" />
                                </div>
                                <button type="button" class="btn btn-primary" :disabled="!bulkStatusId || bulkBusy" @click="bulkUpdateStatus">
                                    <template v-if="bulkBusy"><b-spinner small></b-spinner><template v-if="isSellerPanel"> {{ bulkDone }} / {{ bulkTotal }}</template></template>
                                    <template v-else>{{ __('apply', 'Apply') }}</template>
                                </button>
                                <small v-if="isSellerPanel" class="bulk-status-hint">
                                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                                    {{ __('bulk_delivered_hint', 'Delivered needs the customer\'s OTP: set it from each order page.') }}
                                </small>
                            </template>
                            <template v-if="isAdminPanel && $can('order_update')">
                                <span class="bulk-divider" aria-hidden="true"></span>
                                <div class="bulk-status-select">
                                    <AppSelect v-model="bulkRiderId" size="sm" :options="riderOptions" :disabled="assignBusy"
                                        :placeholder="__('assign_to', 'Assign to…')" />
                                </div>
                                <button type="button" class="btn btn-outline-primary" :disabled="!bulkRiderId || assignBusy" @click="bulkAssignRider">
                                    <template v-if="assignBusy"><b-spinner small></b-spinner> {{ assignDone }} / {{ assignTotal }}</template>
                                    <template v-else><i class="bi bi-person-check" aria-hidden="true"></i> {{ __('assign', 'Assign') }}</template>
                                </button>
                            </template>
                            <span v-if="!isDeliveryBoyPanel" class="bulk-divider" aria-hidden="true"></span>
                            <!-- One PDF for every selected order: download it or print it -->
                            <order-docs-menu kind="invoice" :ids="selectedOrders" :seller="isSellerPanel" :delivery-boy="isDeliveryBoyPanel" />
                            <order-docs-menu kind="receipt" :ids="selectedOrders" :seller="isSellerPanel" :delivery-boy="isDeliveryBoyPanel" />
                        </bulk-action-bar>

                        <!-- Rider phones: one card per order instead of the wide table -->
                        <div v-if="isDeliveryBoyPanel" class="dbo-cards d-md-none">
                            <skeleton-list v-if="isLoading" :rows="3"></skeleton-list>
                            <template v-else>
                                <delivery-order-card v-for="o in orders" :key="o.id" :order="o"
                                    :status-label="getStatusLabelById(o.active_status)" :status-class="getStatusBadgeClass(o.active_status)" />
                                <empty-state v-if="!orders.length" compact :title="__('no_orders_found', 'No orders found')" action-icon="" />
                            </template>
                        </div>

                        <div :class="{ 'd-none d-md-block': isDeliveryBoyPanel }">
                            <data-table :total-rows="totalOrderRows" v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions"
                                :hide-footer="!isAdminPanel" :items="orders" :fields="visibleFields" :filter-included-fields="filterOn"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection" :busy="isLoading" show-details>

                                <template #head(select)>
                                    <input type="checkbox" class="form-check-input m-0" :checked="allOrdersSelected"
                                        :aria-label="__('select_all', 'Select all')" @change="toggleAllOrders($event.target.checked)">
                                </template>
                                <template #cell(select)="row">
                                    <input type="checkbox" class="form-check-input m-0" :value="row.item.id" v-model="selectedOrders"
                                        :aria-label="__('select', 'Select') + ' #' + row.item.id" @click.stop>
                                </template>
                                <template #cell(id)="row">
                                    <div class="d-flex align-items-center gap-1" :class="{ 'justify-content-center': isSellerPanel }">
                                        <button v-if="!isAdminPanel" type="button" class="so-expand-btn" :class="{ 'so-expand-btn--lg': isDeliveryBoyPanel }"
                                            @click="toggleOrder(row)" :aria-expanded="row.detailsShowing ? 'true' : 'false'"
                                            :aria-label="(row.detailsShowing ? __('hide_order_items', 'Hide order items') : __('show_order_items', 'Show order items')) + ' #' + row.item.id">
                                            <i :class="row.detailsShowing ? 'bi bi-chevron-down' : 'bi bi-chevron-right'" aria-hidden="true"></i>
                                        </button>
                                        <span v-if="isDeliveryBoyPanel" class="figma-link-blue">#{{ row.item.id }}</span>
                                        <router-link v-else :to="{ name: viewRouteName, params: { id: row.item.id } }" class="figma-link-blue order-id-link">#{{ row.item.id }}</router-link>
                                    </div>
                                </template>

                                <template #cell(delivery_boy_name)="row">
                                    <span v-if="row.item.delivery_boy_name" class="figma-seller-name">{{ row.item.delivery_boy_name }}</span>
                                    <span v-else class="rider-unassigned">{{ __('unassigned', 'Unassigned') }}</span>
                                </template>

                                <template #cell(user_name)="row">
                                    <div class="d-flex flex-column" :class="{ 'align-items-center': isSellerPanel }">
                                        <span class="figma-customer-name">{{ row.item.user_name }}</span>
                                        <span class="figma-customer-email">{{ isDeliveryBoyPanel ? $filters.mobileMask(row.item.mobile) : (row.item.email || row.item.mobile) }}</span>
                                    </div>
                                </template>

                                <template #cell(seller_name)="row">
                                    <!-- One seller line; other sellers of a multi-seller order behind "+N more" (keeps the row short). -->
                                    <div v-if="rowSellers(row.item).length" class="order-sellers">
                                        <span class="figma-seller-name text-truncate" :title="rowSellers(row.item)[0].name">{{ rowSellers(row.item)[0].name }}</span>
                                        <span class="order-sellers__line">
                                            <span class="figma-seller-id">{{ __('id') }} - {{ rowSellers(row.item)[0].id }}</span>
                                            <button v-if="rowSellers(row.item).length > 1" type="button" class="order-sellers__more"
                                                v-b-tooltip.hover.focus="{ title: moreSellersText(row.item) }"
                                                :aria-label="moreSellersText(row.item)">
                                                +{{ rowSellers(row.item).length - 1 }} {{ __('more', 'more') }}
                                            </button>
                                        </span>
                                    </div>
                                </template>

                                <template #cell(total_items)="row">
                                    <div class="d-flex align-items-center justify-content-center">
                                        <a href="javascript:void(0)" @click="openOrderModal(row.item)" class="figma-link-blue">
                                            {{ row.item.total_items || 0 }} {{ __('items') }}
                                            <i class="bi bi-box-arrow-up-right" style="font-size: 0.75rem;"></i>
                                        </a>
                                    </div>
                                </template>

                                <template #cell(total)="row">
                                    <div class="d-flex flex-column" :class="{ 'align-items-center': isSellerPanel }">
                                        <span class="figma-amount-bold">{{ $currency }}{{ $money(isAdminPanel ? (row.item.payable_total ?? row.item.total) : row.item.total) }}</span>
                                        <span class="figma-text-muted small" v-if="row.item.payment_method">{{ isDeliveryBoyPanel ? row.item.payment_method : paymentLabel(row.item.payment_method) }}</span>
                                    </div>
                                </template>

                                <template #cell(created_at)="row">
                                    <div class="d-flex flex-column" :class="{ 'align-items-center': isSellerPanel }">
                                        <span class="figma-date-bold">{{ formatDateBold(row.item.created_at) }}</span>
                                        <span class="figma-time-light"><bdi dir="ltr">{{ formatTimeLight(row.item.created_at) }}</bdi></span>
                                    </div>
                                </template>

                                <template #cell(delivery_time)="row">
                                    <div class="d-flex flex-column so-slot" :class="{ 'align-items-center': isSellerPanel }">
                                        <span class="figma-date-bold">{{ slotParts(row.item.delivery_time).date }}</span>
                                        <span v-if="slotParts(row.item.delivery_time).slot" class="figma-time-light"><bdi dir="ltr">{{ slotParts(row.item.delivery_time).slot }}</bdi></span>
                                    </div>
                                </template>

                                <template #cell(payment_method)="row">
                                    <span v-if="row.item.payment_method">{{ isDeliveryBoyPanel ? row.item.payment_method : paymentLabel(row.item.payment_method) }}</span>
                                </template>

                                <template #cell(active_status)="row">
                                    <span class="figma-status-pill" :class="getStatusBadgeClass(row.item.active_status)">
                                        {{ getStatusLabelById(row.item.active_status) }}
                                    </span>
                                </template>

                                <template #cell(actions)="row">
                                    <row-actions v-if="isAdminPanel" :view-to="{ name: 'ViewOrder', params: { id: row.item.id } }"
                                        :can-delete="$can('order_delete') && isDeletableStatus(row.item.active_status)" @delete="deleteOrder(row.index, row.item.id)">
                                        <button type="button" class="figma-action-btn" :disabled="invoiceRowId === row.item.id"
                                            v-b-tooltip.hover :title="__('download_invoice', 'Download Invoice')"
                                            :aria-label="__('download_invoice', 'Download Invoice') + ' #' + row.item.id" @click="downloadRowInvoice(row.item.id)">
                                            <b-spinner v-if="invoiceRowId === row.item.id" small></b-spinner>
                                            <i v-else class="bi bi-receipt" aria-hidden="true"></i>
                                        </button>
                                    </row-actions>
                                    <row-actions v-else center :view-to="{ name: viewRouteName, params: { id: row.item.id } }" />
                                </template>

                                <template v-if="isAdminPanel" #bottom-row>
                                    <template v-if="orders.length > 0 && !isLoading">
                                        <b-td :colspan="beforeTotalColspan" class="figma-total-label-cell align-middle">{{ __('page_total', 'Page total') }}</b-td>
                                        <b-td class="figma-total-amount-cell align-middle">{{ $currency }}{{ $money(total_amount) }}</b-td>
                                        <b-td :colspan="afterTotalColspan" class="figma-total-empty-cell align-middle"></b-td>
                                    </template>
                                </template>

                                <!-- Expanded order (seller / rider): its items -->
                                <template #row-details="row">
                                    <div class="so-items">
                                        <skeleton-list v-if="row.item.itemsLoading" :rows="2" class="px-3"></skeleton-list>
                                        <template v-else>
                                            <div class="table-responsive d-none d-md-block">
                                                <table class="table table-sm mb-0 so-items-table">
                                                    <thead>
                                                        <tr>
                                                            <th>{{ __('product') }}</th>
                                                            <th>{{ __('image') }}</th>
                                                            <th>{{ __('variant') }}</th>
                                                            <th>{{ __('qty') }}</th>
                                                            <th>{{ __('subtotal') }}</th>
                                                            <th>{{ __('status') }}</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <tr v-for="item in row.item.order_items" :key="item.id">
                                                            <td>{{ item.product_name }}</td>
                                                            <td><img :src="item.image" alt="" height="40" class="rounded" /></td>
                                                            <td><bdi>{{ item.variant_name }}</bdi></td>
                                                            <td>{{ item.quantity }}</td>
                                                            <td>{{ $currency }} {{ $money(item.sub_total) }}</td>
                                                            <td>{{ item.status_name }}</td>
                                                        </tr>
                                                        <tr v-if="!row.item.order_items || row.item.order_items.length === 0">
                                                            <td colspan="6" class="text-center so-muted py-3">{{ __('no_products_found') }}</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                            <!-- Phone: one compact card per item (a 6-column table only scrolled sideways) -->
                                            <div class="d-md-none so-item-list">
                                                <div v-for="item in row.item.order_items" :key="item.id" class="so-item">
                                                    <img :src="item.image || $placeholderImage" alt="" class="so-item-img" />
                                                    <div class="so-item-info">
                                                        <div class="so-item-name">{{ item.product_name }}</div>
                                                        <div class="so-muted"><bdi>{{ item.variant_name }}</bdi> · {{ __('qty') }} {{ item.quantity }}</div>
                                                        <div class="so-item-foot">
                                                            <strong>{{ $currency }} {{ $money(item.sub_total) }}</strong>
                                                            <span v-if="item.status_name" class="so-item-status">{{ item.status_name }}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div v-if="!row.item.order_items || row.item.order_items.length === 0" class="text-center so-muted py-3">
                                                    {{ __('no_products_found') }}
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </data-table>
                        </div>

                        <!-- Seller: page totals; rider: totals of every matching order (from the server) -->
                        <table-pager v-if="!isAdminPanel" v-model:current-page="currentPage" v-model:per-page="perPage"
                            :total-rows="totalOrderRows" :page-options="pageOptions">
                            <template #start>
                                <div class="d-flex flex-wrap gap-3 figma-footer-totals">
                                    <span v-if="isSellerPanel" class="figma-footer-totals__title">{{ __('page_total', 'Page total') }}</span>
                                    <span>{{ __('total_amount') }}: <strong>{{ $currency }} {{ $money(total_amount) }}</strong></span>
                                    <span>{{ __('total_dchrg') }}: <strong>{{ $currency }} {{ $money(delivery_charge) }}</strong></span>
                                    <span>{{ __('total_final_amount') }}: <strong>{{ $currency }} {{ $money(remaining_final) }}</strong></span>
                                </div>
                            </template>
                        </table-pager>
                    </div>

                    <!-- Seller: Order items tab -->
                    <div v-if="isSellerPanel" v-show="!loadError && activeTab === 1">
                        <data-table :items="order_items" :fields="visibleOrderItemFields" :filter-included-fields="filterOn"
                            v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection" :busy="isLoading" hide-footer>
                            <template #cell(order_id)="row">
                                <router-link :to="{ name: 'SellerViewOrder', params: { id: row.item.order_id } }" class="figma-link-blue order-id-link">#{{ row.item.order_id }}</router-link>
                            </template>
                            <template #cell(id)="row">
                                <span class="figma-link-blue">#{{ row.item.id }}</span>
                            </template>
                            <template #cell(is_credited)="row">
                                <span v-if="row.item.is_credited" class="so-earning so-earning--paid">{{ __('earning_in_wallet', 'In wallet') }}</span>
                                <span v-else class="so-earning" :title="__('earning_pending_hint', 'Your earning is added to your wallet after the order is delivered and its return period ends.')">{{ __('earning_pending', 'Earning: pending') }}</span>
                            </template>
                            <template #cell(user_name)="row">
                                <div class="d-flex flex-column align-items-center">
                                    <span class="figma-customer-name">{{ row.item.user_name }}</span>
                                    <span class="figma-customer-email">{{ row.item.mobile }}</span>
                                </div>
                            </template>
                            <template #cell(product_name)="row">
                                <span class="figma-customer-name so-product-name">{{ row.item.product_name }}</span>
                            </template>
                            <template #cell(mobile)="row">
                                {{ $filters.mobileMask(row.item.mobile) }}
                            </template>
                            <template #cell(total)="row">
                                <span class="figma-amount-bold">{{ $currency }}{{ $money(row.item.total) }}</span>
                            </template>
                            <template #cell(payment_method)="row">
                                <span class="figma-payment-method-badge" v-if="row.item.payment_method">{{ paymentLabel(row.item.payment_method) }}</span>
                            </template>
                            <template #cell(created_at)="row">
                                <div class="d-flex flex-column align-items-center">
                                    <span class="figma-date-bold">{{ formatDateBold(row.item.created_at) }}</span>
                                    <span class="figma-time-light"><bdi dir="ltr">{{ formatTimeLight(row.item.created_at) }}</bdi></span>
                                </div>
                            </template>
                            <template #cell(delivery_time)="row">
                                <div class="d-flex flex-column align-items-center so-slot">
                                    <span class="figma-date-bold">{{ slotParts(row.item.delivery_time).date }}</span>
                                    <span class="figma-time-light">{{ slotParts(row.item.delivery_time).slot }}</span>
                                </div>
                            </template>
                            <template #cell(active_status)="row">
                                <span class="figma-status-pill" :class="getStatusBadgeClass(row.item.active_status)">
                                    {{ getStatusLabelById(row.item.active_status) }}
                                </span>
                            </template>
                            <template #cell(actions)="row">
                                <row-actions center :view-to="{ name: 'SellerViewOrder', params: { id: row.item.order_id } }" />
                            </template>
                        </data-table>
                        <table-pager v-model:current-page="itemCurrentPage" v-model:per-page="itemPerPage"
                            :total-rows="totalOrderItemRows" hide-per-page>
                            <template #start>
                                <div class="d-flex flex-wrap gap-3 figma-footer-totals">
                                    <span>{{ __('page_total', 'Page total') }}: <strong>{{ $currency }} {{ $money(order_items_total_sum) }}</strong></span>
                                </div>
                            </template>
                        </table-pager>
                    </div>
                </div>
            </div>
        </section>
        <order-items-modal v-if="isAdminPanel" ref="order-details-modal" :order="selectedOrder" :loading="isModalLoading" />
    </div>
</template>
<script>
import OrderListViews from '../../mixins/OrderListViews';
import OrderStageFilter from '../../mixins/OrderStageFilter';
import PanelContext from '../../mixins/PanelContext';
import { sumPayable, payableFormatter } from '../../utils/orderTotals.js';
import OrderItemsModal from '../../components/OrderItemsModal.vue';
import OrderStatusTiles from '../../components/Orders/OrderStatusTiles.vue';
import StatusFilterChips from '../../components/Orders/StatusFilterChips.vue';
import DeliveryOrderCard from '../../components/Orders/DeliveryOrderCard.vue';
import OrderDocsMenu from '../../components/Orders/OrderDocsMenu.vue';
import { readOrderFilter, writeOrderFilter } from '../../mixins/OrderFilterStorage';
import { downloadOrderDocs, saveOrderNav, fmtDate, PENDING_COUNTS_EVENT } from '../../utils/orderListTools.js';
import { playChime } from '../../utils/chatNotifier.js';
import moment from "moment";
import axios from "axios";

// Admin filters kept in the URL (replace, not push), so a link (dashboard tiles) opens the list filtered.
const URL_FILTERS = ['status', 'start', 'end', 'delivery_boy_id', 'payment_method'];
const SORTS = { newest: ['', ''], '': ['', ''], date_asc: ['date', 'asc'], total_desc: ['total', 'desc'], total_asc: ['total', 'asc'] };
// Delivery boy orders API: `type=1` = active orders (payment pending .. out for delivery), `status` = one status.
const ACTIVE_TYPE = '1';

// The panel for data() (PanelContext's computed values do not exist yet there); same rule as PanelContext.
function panelOf(route) {
    const path = (route && route.path) || '';
    if (path.startsWith('/seller/') || path === '/seller') return 'seller';
    if (path.startsWith('/delivery_boy/') || path === '/delivery_boy') return 'delivery_boy';
    return 'admin';
}

// Columns per panel. Not sortable on the seller list: it is paged on the server (newest first), sorting one page in
// the browser looked like a sort of every order.
function orderFieldsFor(panel, currency) {
    if (panel === 'seller') {
        return [
            { key: 'select', label: '', sortable: false, class: 'text-center col-select' },
            { key: 'id', label: __('order_id'), sortable: false, class: 'text-center' },
            { key: 'user_name', label: __('user'), sortable: false, class: 'text-center' },
            { key: 'mobile', label: __('mobile'), sortable: false, class: 'text-center' },
            { key: 'total', label: __('total') + '(' + currency + ')', sortable: false, class: 'text-center' },
            { key: 'delivery_charge', label: __('col_delivery_charge', 'Delivery charge') + ' (' + currency + ')', sortable: false, class: 'text-center', formatter: (v) => window.$money(v) },
            { key: 'wallet_balance', label: __('wallet_used') + '(' + currency + ')', sortable: false, class: 'text-center', formatter: (v) => window.$money(v) },
            { key: 'remaining_final', label: __('col_payable', 'Payable') + ' (' + currency + ')', sortable: false, class: 'text-center', formatter: payableFormatter },
            { key: 'payment_method', label: __('col_payment', 'Payment'), sortable: false, class: 'text-center' },
            { key: 'created_at', label: __('col_ordered', 'Ordered'), sortable: false, class: 'text-center' },
            { key: 'delivery_time', label: __('col_delivery_slot', 'Delivery slot'), sortable: false, class: 'text-center' },
            { key: 'active_status', label: __('status'), sortable: false, class: 'text-center' },
            { key: "actions", label: __('actions'), class: 'text-center' }
        ];
    }
    if (panel === 'delivery_boy') {
        return [
            { key: 'select', label: '', sortable: false, class: 'text-center col-select' },
            { key: 'id', label: __('order_id'), sortable: true, sortDirection: 'desc' },
            { key: 'user_name', label: __('user'), sortable: true, class: 'text-center' },
            { key: 'total', label: __('total') + ' (' + currency + ')', sortable: true, class: 'text-center' },
            { key: 'delivery_charge', label: __('dcharges') + ' (' + currency + ')', sortable: true, class: 'text-center', formatter: (v) => window.$money(v) },
            { key: 'wallet_balance', label: __('wallet_used') + '(' + currency + ')', sortable: true, class: 'text-center', formatter: (v) => window.$money(v) },
            { key: 'remaining_final', label: __('ftotal') + ' (' + currency + ')', sortable: true, class: 'text-center', formatter: payableFormatter },
            { key: 'payment_method', label: __('p_method'), sortable: true, class: 'text-center' },
            { key: 'delivery_time', label: __('d_time'), sortable: true, class: 'text-center' },
            { key: 'active_status', label: __('status'), sortable: true, class: 'text-center' },
            { key: "actions", label: __('actions') }
        ];
    }
    return [
        { key: 'select', label: '', sortable: false, class: 'text-center col-select' },
        { key: 'id', label: __('order_id', 'Order ID'), sortable: false, class: 'text-start col-id' },
        { key: 'user_name', label: __('customer'), sortable: false, class: 'text-start col-customer' },
        { key: 'seller_name', label: __('seller'), sortable: false, class: 'text-start col-seller' },
        { key: 'delivery_boy_name', label: __('delivery_boy', 'Delivery Boy'), sortable: false, class: 'text-start col-rider' },
        { key: 'total_items', label: __('total_items'), sortable: false, class: 'text-center col-items' },
        { key: 'total', label: __('payment'), sortable: false, class: 'text-start col-payment' },
        { key: 'created_at', label: __('order_date_time'), sortable: false, class: 'text-start col-date' },
        { key: 'active_status', label: __('status'), sortable: false, class: 'text-center col-status' },
        { key: "actions", label: __('action'), class: 'col-actions' }
    ];
}

export default {
    mixins: [OrderListViews, OrderStageFilter, PanelContext],
    name: "range_dates",
    components: { OrderItemsModal, OrderStatusTiles, StatusFilterChips, DeliveryOrderCard, OrderDocsMenu },
    // Opening an order: keep this page's order ids for the order page's Previous / Next.
    beforeRouteLeave(to, from, next) {
        if (to.name === this.viewRouteName) {
            const ids = this.isSellerPanel && this.activeTab === 1
                ? [...new Set((this.order_items || []).map(i => i.order_id))]
                : (this.orders || []).map(o => o.id);
            saveOrderNav('orderNav', ids, from.fullPath);
        }
        next();
    },
    data: function () {
        const panel = panelOf(this.$route);
        return {
            dateRange: { startDate: null, endDate: null },
            deliveryDateRange: { startDate: null, endDate: null },

            maxDate: new Date(),
            seller: "",
            status: "",
            type: "", // rider "To deliver" chip (ACTIVE_TYPE)
            search: "",
            deliveryBoyId: '',
            paymentMethod: '',
            zoneId: '',
            sortKey: 'newest',
            deliveryBoys: [],
            zones: [],
            paymentMethods: [],
            bulkRiderId: '',
            assignBusy: false,
            assignDone: 0,
            assignTotal: 0,
            invoiceRowId: null,
            newOrdersBaseline: null,
            newOrdersCount: 0,
            orderFields: orderFieldsFor(panel, this.$currency),
            orderItemFields: [
                { key: 'order_id', label: __('order_id'), sortable: false, class: 'text-center' },
                { key: 'id', label: __('order_item_id'), sortable: false, class: 'text-center' },
                { key: 'is_credited', label: __('col_earning', 'Earning'), sortable: false, class: 'text-center' },
                { key: 'user_name', label: __('user_name'), sortable: false, class: 'text-center' },
                { key: 'product_name', label: __('product'), sortable: false, class: 'text-center' },
                { key: 'mobile', label: __('mobile'), sortable: false, class: 'text-center' },
                { key: 'total', label: __('total') + '(' + this.$currency + ')', sortable: false, class: 'text-center' },
                { key: 'payment_method', label: __('col_payment', 'Payment'), sortable: false, class: 'text-center' },
                { key: 'created_at', label: __('col_ordered', 'Ordered'), sortable: false, class: 'text-center' },
                { key: 'delivery_time', label: __('col_delivery_slot', 'Delivery slot'), sortable: false, class: 'text-center' },
                { key: 'active_status', label: __('status'), sortable: false, class: 'text-center' },
                { key: "actions", label: __('actions'), class: 'text-center' }
            ],

            totalOrderRows: 1,
            totalOrderItemRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],

            isLoading: panel === 'delivery_boy', // the rider cards show a skeleton until the first answer
            loadError: '',
            statuses: [],
            selectedOrders: [],
            bulkStatusId: '',
            bulkBusy: false,
            bulkDone: 0,
            bulkTotal: 0,

            orders: [],
            total_amount: 0,
            delivery_charge: 0,
            remaining_final: 0,
            additional_charges_total: 0,

            order_items: [],
            order_items_total_sum: 0,
            activeTab: 0,

            sellers: null,
            itemCurrentPage: 1,
            itemPerPage: this.$perPage,
            showFilters: false,
            statusOrderCount: [],
            statusCountsLoading: true,
            isModalLoading: false,
            selectedOrder: null,
        }
    },
    computed: {
        viewRouteName() {
            return this.pick({ admin: 'ViewOrder', seller: 'SellerViewOrder', delivery_boy: 'DeliveryBoyOrder' });
        },
        columnsKey() {
            return this.pick({ admin: 'orders', seller: 'seller_orders', delivery_boy: 'delivery_boy_orders' });
        },
        savedViewsKey() {
            return this.columnsKey;
        },
        // What a saved view keeps: the seller list its own filter set, the admin list + stage, the rider list + type.
        savedViewCurrent() {
            if (this.isSellerPanel) return this.currentFilters;
            const view = { ...this.viewFilters };
            if (!this.isDeliveryBoyPanel) delete view.type;
            if (!this.isAdminPanel) delete view.stage;
            return view;
        },
        sellerTabs() {
            return [this.__('orders'), this.__('order_items')];
        },
        // Filters are restored from localStorage, so the list can open already filtered. The count on the
        // Filters button shows that (an empty list with no visible filter looked like missing orders).
        activeFilterCount() {
            const isSet = (v) => v !== null && v !== undefined && v !== '' && v !== 'null' && v !== 'undefined';
            return [
                this.dateRange && this.dateRange.startDate,
                this.deliveryDateRange && this.deliveryDateRange.startDate,
                this.seller,
                this.status,
                this.type,
                this.deliveryBoyId,
                this.paymentMethod,
                this.zoneId,
            ].filter(isSet).length;
        },
        sortChoices() {
            return [
                { id: 'newest', name: this.__('newest_first', 'Newest first') }, // not '': an empty value reads as "nothing chosen"
                { id: 'date_asc', name: this.__('oldest_first', 'Oldest first') },
                { id: 'total_desc', name: this.__('total_high_to_low', 'Total: high to low') },
                { id: 'total_asc', name: this.__('total_low_to_high', 'Total: low to high') },
            ];
        },
        // Riders on duty first (they can take the order now), then the rest.
        sortedRiders() {
            return [...(this.deliveryBoys || [])].sort((a, b) => (Number(!!b.is_online) - Number(!!a.is_online))
                || this.getDisplayName(a.name).localeCompare(this.getDisplayName(b.name)));
        },
        riderOptions() {
            return this.sortedRiders.map(b => ({
                id: b.id,
                name: this.getDisplayName(b.name) + (b.is_online ? ' · ' + this.__('on_duty_short', 'On duty') : ' · ' + this.__('off_duty_short', 'Off duty')),
            }));
        },
        deliveryBoyFilterOptions() {
            return [
                { id: '', name: this.__('all_delivery_boys', 'All delivery boys') },
                { id: 'none', name: this.__('unassigned', 'Unassigned') },
                ...this.sortedRiders.map(b => ({ id: String(b.id), name: this.getDisplayName(b.name) })),
            ];
        },
        paymentMethodOptions() {
            return [
                { id: '', name: this.__('all_payment_methods', 'All Payment Methods') },
                ...(this.paymentMethods || []).map(m => ({ id: m, name: this.paymentLabel(m) })),
            ];
        },
        newOrdersLabel() {
            return this.newOrdersCount === 1
                ? this.__('one_new_order', '1 new order')
                : this.__('n_new_orders', ':count new orders').split(':count').join(this.newOrdersCount);
        },
        allOrdersSelected() {
            return (this.orders || []).length > 0 && this.orders.every(o => this.selectedOrders.includes(o.id));
        },
        canUpdateStatus() {
            return this.panelCan('order_update', 'order_update');
        },
        // Admin: any status (the bulk endpoint applies the same rules as one order). Seller: one step forward
        // (Received -> Processed -> Shipped -> Out for delivery); Delivered needs the customer's OTP per order.
        bulkStatusOptions() {
            if (this.isSellerPanel) {
                return [3, 4, 5].map(id => {
                    const st = (this.statuses || []).find(s => Number(s.id) === id);
                    return { id, name: st ? this.getStatusDisplayName(st) : this.getStatusLabelById(id) };
                });
            }
            return (this.statuses || []).map(s => ({ id: s.id, name: this.getStatusDisplayName(s) }));
        },
        // The list API filters by one status, so a tile that counts two statuses filters by the delivery one:
        // "New" = Received (2) + self-pickup Pending (9) filters Received, "Ready" = Shipped (4) + Ready for Pickup (10)
        // filters Shipped. Self-pickup orders have their own list with their own tiles.
        statusTiles() {
            const selfPickupHint = this.__('tile_filters_delivery_status_hint', 'Shows delivery orders only; self-pickup orders are under Self-pickup orders');
            return [
                { key: 'new', label: this.__('new_orders', 'New Orders'), value: this.getStatusCount([2, 9]), icon: 'Total order', iconBgClass: 'bg-stat-green', status: 2, hint: selfPickupHint },
                { key: 'processing', label: this.__('processing_orders', 'Processing Orders'), value: this.getStatusCount([3]), icon: 'Processed white', iconBgClass: 'bg-stat-orange', status: 3 },
                { key: 'ready', label: this.__('ready_to_ship', 'Ready to Ship'), value: this.getStatusCount([4, 10]), icon: 'Ready to ship', iconBgClass: 'bg-stat-blue', status: 4, hint: selfPickupHint },
                { key: 'out', label: this.__('out_for_delivery', 'Out for Delivery'), value: this.getStatusCount([5]), icon: 'Vector white', iconBgClass: 'bg-stat-red', status: 5 },
            ];
        },
        // Seller chips: All + every delivery status the API counts (ids 1-8). "All" adds the counts up: the API's own
        // "All Orders" row is the filtered list total, so it would show the selected status' count.
        statusChips() {
            const rows = (this.statusOrderCount || []).filter(r => Number(r.id) > 0);
            const all = rows.reduce((sum, r) => sum + (Number(r.order_count) || 0), 0);
            return [
                { value: '', label: this.__('all_orders', 'All orders'), count: all },
                ...rows.map(r => ({ value: String(r.id), label: this.getStatusLabelById(r.id), count: Number(r.order_count) || 0 })),
            ];
        },
        quickChips() {
            return [
                { value: 'active', label: this.__('to_deliver', 'To deliver'), tone: 'warn' },
                { value: '5', label: this.__('outForDelivery', 'Out for delivery'), tone: 'info' },
                { value: '6', label: this.__('delivered', 'Delivered'), tone: 'success' },
                { value: '', label: this.__('all_orders', 'All orders') },
            ];
        },
        // Which rider chip matches the current filters ('custom' = a status picked in Filters that has no chip).
        quickFilter() {
            if (String(this.type) === ACTIVE_TYPE) return 'active';
            const st = String(this.status || '');
            if (st === '') return '';
            return ['5', '6'].includes(st) ? st : 'custom';
        },
        chips() {
            if (this.isSellerPanel) {
                return { options: this.statusChips, value: String(this.status || ''), loading: this.statusCountsLoading, label: this.__('order_status', 'Order Status') };
            }
            if (this.isDeliveryBoyPanel) {
                return { options: this.quickChips, value: this.quickFilter, loading: false, label: this.__('order_status', 'Order Status') };
            }
            // Admin: the stage chips plus "Out for delivery", which is the status filter (5) and not a stage.
            const [ongoing, ...rest] = this.stageChips;
            const out = { value: '5', label: this.__('outForDelivery', 'Out for delivery'), tone: 'info' };
            return { options: [ongoing, out, ...rest], value: String(this.status) === '5' ? '5' : this.stage, loading: false, label: this.__('order_stage', 'Order stage') };
        },
        // Today / Tomorrow preset that matches the delivery date range (highlights the chip).
        deliveryPreset() {
            const r = this.deliveryDateRange || {};
            if (!r.startDate || !r.endDate) return '';
            const s = moment(r.startDate), e = moment(r.endDate);
            if (!s.isSame(e, 'day')) return '';
            if (s.isSame(moment(), 'day')) return 'today';
            if (s.isSame(moment().add(1, 'day'), 'day')) return 'tomorrow';
            return '';
        },
        // Seller filters as plain values: what a saved view stores and the export sends (dates as YYYY-MM-DD).
        currentFilters() {
            const day = (d) => (d != null && moment(d).isValid() ? moment(d).format('YYYY-MM-DD') : '');
            return {
                startDate: day(this.dateRange.startDate),
                endDate: day(this.dateRange.endDate),
                startDeliveryDate: day(this.deliveryDateRange.startDate),
                endDeliveryDate: day(this.deliveryDateRange.endDate),
                status: this.status || '',
                search: this.search || '',
            };
        },
        visibleFields() {
            return this.orderFields.filter(f => !f.hidden);
        },
        visibleOrderItemFields() {
            return this.orderItemFields.filter(f => !f.hidden);
        },
        beforeTotalColspan() {
            const index = this.visibleFields.findIndex(f => f.key === 'total');
            return index > -1 ? index : 4;
        },
        afterTotalColspan() {
            const index = this.visibleFields.findIndex(f => f.key === 'total');
            return index > -1 ? (this.visibleFields.length - index - 1) : 3;
        }
    },
    mounted() {
        if (!this.isAdminPanel) return;
        // Menu badge poll (TheContainer, every 60 s) shares its counts: a rise of new_orders shows the notice.
        const known = window.__panelPendingCounts;
        if (known && known.new_orders !== undefined) this.newOrdersBaseline = Number(known.new_orders) || 0;
        window.addEventListener(PENDING_COUNTS_EVENT, this.onPendingCounts);
    },
    beforeUnmount() {
        window.removeEventListener(PENDING_COUNTS_EVENT, this.onPendingCounts);
    },
    created: function () {
        this.loadFilter();
        if (this.isAdminPanel) this.applyRouteQuery(); else this.applyRouteFilter();
        this.getOrderStatus();
        if (this.isAdminPanel) {
            this.loadFilterLists();
            this.getDashboardStats();
        }
        this.getOrders();
    },
    watch: {
        // Seller dashboard links (/seller/orders?status=<id>) while this page is already open.
        '$route.query.status'(value) {
            if (!this.isSellerPanel || value === undefined || value === null || value === '') return;
            this.applyRouteFilter();
            if (this.currentPage !== 1) this.currentPage = 1; else this.getOrders();
        },
        currentPage() {
            this.getOrders();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getOrders();
            }
        },
        itemCurrentPage() {
            if (this.isSellerPanel) this.getOrders();
        },
        itemPerPage() {
            if (this.isSellerPanel) this.getOrders();
        },
    },
    methods: {
        setTab(index) {
            this.activeTab = index;
            this.getOrders();
        },
        // Expand an order row (seller / rider): its items from the panel's own order API, loaded once.
        toggleOrder(itemOrRow) {
            const item = itemOrRow.item || itemOrRow;
            const isRow = !!itemOrRow.toggleDetails;
            const isShowing = isRow ? itemOrRow.detailsShowing : !!item._showDetails;
            if (!isShowing) {
                this.orders.forEach(order => { if (order.id !== item.id) order['_showDetails'] = false; });
            }
            if (isRow) itemOrRow.toggleDetails(); else item['_showDetails'] = !isShowing;
            if ((item.order_items && item.order_items.length > 0) || item.itemsLoading) return;

            item.itemsLoading = true;
            const request = this.isAdminPanel
                ? axios.get(this.$apiUrl + '/orders/view/' + item.id)
                : axios.get(this.panelApi + '/order_by_id', { params: { order_id: item.id } });
            request.then(res => {
                item.order_items = (res.data && res.data.data && res.data.data.order_items) || [];
                item.itemsLoading = false;
            }).catch(error => {
                item.itemsLoading = false;
                this.showError((error && error.message) || this.__('failed_to_fetch_order_items', 'Failed to fetch order items'));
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
        /** "Elite Shopping Hub (ID 27), Mega Mart Online (ID 28)": the sellers after the first, for the "+N more" tooltip. */
        moreSellersText(item) {
            return this.rowSellers(item).slice(1).map(x => x.name + ' (' + this.__('id') + ' ' + x.id + ')').join(', ');
        },
        rowSellers(order) {
            if (order.order_sellers && order.order_sellers.length) return order.order_sellers;
            return order.seller_id ? [{ id: order.seller_id, name: order.seller_name }] : [];
        },
        /** Display value for a name that can be a string or an object by language code (app locale, else the first). */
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
        /** Status label: status_name is an object by language code { en: "...", hi: "..." }; fallback status.status. */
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
        // Statuses only feed the filter and the bulk select: they do not touch isLoading (that flag belongs to the
        // orders request; clearing it here flashed "No orders found" while the orders were still loading).
        getOrderStatus() {
            axios.get(this.$apiUrl + '/order_statuses').then((response) => {
                this.statuses = response.data.data;
            }).catch(error => {
                if (error?.request?.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
            });
        },
        // Reset every filter in the Filters panel (search keeps its own box) and reload page 1.
        clearFilters() {
            if (this.isAdminPanel) this.stage = 'ongoing';
            this.dateRange = { startDate: null, endDate: null };
            this.deliveryDateRange = { startDate: null, endDate: null };
            this.seller = '';
            this.status = '';
            this.type = '';
            this.deliveryBoyId = '';
            this.paymentMethod = '';
            this.zoneId = '';
            this.handleFilterChange();
        },
        // A status tile (admin) or status chip (seller) was clicked: filter by it ('' = all) from page 1.
        setStatusFilter(value) {
            this.status = value === null || value === undefined ? '' : value;
            this.saveFilters();
            if (this.currentPage !== 1) {
                this.currentPage = 1; // the page watcher reloads
            } else {
                this.getOrders();
            }
        },
        onChip(value) {
            if (this.isSellerPanel) this.setStatusFilter(value || '');
            else if (this.isDeliveryBoyPanel) this.setQuickFilter(value);
            else if (value === '5') this.setStatusFilter(value);
            else this.setStage(value);
        },
        // Rider chips: "To deliver" is the API's type=1, the others one status.
        setQuickFilter(value) {
            if (value === 'active') {
                this.type = ACTIVE_TYPE;
                this.status = '';
            } else {
                this.type = '';
                this.status = value || '';
            }
            this.handleFilterChange();
        },
        // Status picked in Filters: on the rider list it replaces the "To deliver" chip (type) filter.
        onStatusSelect() {
            this.type = '';
            this.handleFilterChange();
        },
        // Filters are kept per panel (OrderFilterStorage), so another panel's list does not open pre-filtered.
        saveFilters() {
            writeOrderFilter('dateRangeStartDateFilter', this.dateRange.startDate);
            writeOrderFilter('dateRangeEndDateFilter', this.dateRange.endDate);
            writeOrderFilter('statusFilter', this.status);
            writeOrderFilter('dateRangeStartDeliveryDateFilter', this.deliveryDateRange.startDate);
            writeOrderFilter('dateRangeEndDeliveryDateFilter', this.deliveryDateRange.endDate);
            writeOrderFilter('searchFilter', this.search);
            if (this.isDeliveryBoyPanel) writeOrderFilter('typeFilter', this.type);
            if (!this.isAdminPanel) return;
            this.saveStage();
            writeOrderFilter('sellerFilter', this.seller);
            writeOrderFilter('deliveryBoyFilter', this.deliveryBoyId);
            writeOrderFilter('paymentMethodFilter', this.paymentMethod);
            writeOrderFilter('zoneFilter', this.zoneId);
            writeOrderFilter('sortFilter', this.sortKey);
            this.syncUrl();
        },
        // Admin: keep status / dates / rider / payment method in the address bar (replace: no extra history entries).
        syncUrl() {
            const day = d => (d != null && moment(d).isValid()) ? moment(d).format('YYYY-MM-DD') : '';
            const wanted = {
                status: this.status ? String(this.status) : '',
                start: day(this.dateRange.startDate),
                end: day(this.dateRange.endDate),
                delivery_boy_id: this.deliveryBoyId ? String(this.deliveryBoyId) : '',
                payment_method: this.paymentMethod || '',
            };
            const query = { ...(this.$route.query || {}) };
            URL_FILTERS.forEach(k => { if (wanted[k]) query[k] = wanted[k]; else delete query[k]; });
            const same = JSON.stringify(query) === JSON.stringify({ ...(this.$route.query || {}) });
            if (same) return;
            // The router scrolls to the top on every navigation: keep the reader's place on a filter change.
            const y = window.scrollY;
            this.$router.replace({ query }).then(() => this.$nextTick(() => requestAnimationFrame(() => window.scrollTo(0, y)))).catch(() => {});
        },
        // Admin links (dashboard tiles, /orders?status=6&start=2026-12-01&end=2026-12-08): the URL wins over saved filters.
        applyRouteQuery() {
            const q = (this.$route && this.$route.query) || {};
            if (!URL_FILTERS.some(k => q[k] !== undefined && q[k] !== '')) return;
            const date = v => (v && moment(v, 'YYYY-MM-DD', true).isValid() ? moment(v, 'YYYY-MM-DD').toDate() : null);
            this.status = q.status ? String(q.status) : '';
            this.dateRange = { startDate: date(q.start), endDate: date(q.end || q.start) };
            this.deliveryDateRange = { startDate: null, endDate: null };
            this.deliveryBoyId = q.delivery_boy_id ? String(q.delivery_boy_id) : '';
            this.paymentMethod = q.payment_method ? String(q.payment_method) : '';
            this.seller = '';
            this.zoneId = '';
            if (this.status) this.stage = '';
            this.showFilters = !!(this.dateRange.startDate || this.deliveryBoyId || this.paymentMethod);
            this.saveFilters();
        },
        // Seller links (/seller/orders?status=<id>): the status wins over the saved one and the saved date ranges are
        // cleared. Rider links (/delivery_boy/orders?type=active or ?status=6) likewise.
        applyRouteFilter() {
            const q = (this.$route && this.$route.query) || {};
            if (this.isDeliveryBoyPanel && q.type === 'active') {
                this.type = ACTIVE_TYPE;
                this.status = '';
                this.saveFilters();
                return;
            }
            if (q.status === undefined || q.status === null || q.status === '') return;
            this.status = String(q.status);
            this.type = '';
            if (this.isSellerPanel) {
                this.dateRange = { startDate: null, endDate: null };
                this.deliveryDateRange = { startDate: null, endDate: null };
            }
            this.saveFilters();
        },
        onSortChange() {
            this.saveFilters();
            if (this.currentPage !== 1) this.currentPage = 1; else this.getOrders();
        },
        // Admin: riders (fleet, active) for the filter and "Assign to…", zones (cities) for the zone filter.
        loadFilterLists() {
            axios.get(this.$apiUrl + '/delivery_boys', { params: { filterStatus: 1 } })
                .then(r => { this.deliveryBoys = (r.data && r.data.status === 1 && Array.isArray(r.data.data)) ? r.data.data : []; })
                .catch(() => { this.deliveryBoys = []; });
            axios.get(this.$apiUrl + '/cities')
                .then(r => {
                    const raw = r.data && r.data.data;
                    const list = raw && raw.cities ? raw.cities : raw;
                    this.zones = (Array.isArray(list) ? list : []).map(c => ({ id: String(c.id), name: this.getDisplayName(c.name) || ('#' + c.id) }));
                })
                .catch(() => { this.zones = []; });
        },
        paymentLabel(method) {
            const key = 'txn_type_' + String(method).toLowerCase();
            const label = this.__(key);
            return label !== key ? label : this.formattedName ? this.formattedName(method) : String(method);
        },
        sortParams() {
            const [by, dir] = SORTS[this.sortKey] || SORTS[''];
            return by ? { sort_by: by, sort_dir: dir } : {};
        },
        // Admin new orders notice ------------------------------------------------------------------------
        onPendingCounts(event) {
            const counts = (event && event.detail) || {};
            if (counts.new_orders === undefined) return;
            const n = Number(counts.new_orders) || 0;
            if (this.newOrdersBaseline === null || n < this.newOrdersBaseline) {
                this.newOrdersBaseline = n; // first count, or orders were handled elsewhere
                if (this.newOrdersCount && n <= this.newOrdersBaseline) this.newOrdersCount = 0;
                return;
            }
            const extra = n - this.newOrdersBaseline;
            if (extra > this.newOrdersCount) playChime(); // the chat chime; muted with the chat sound switch
            this.newOrdersCount = extra;
        },
        refreshForNewOrders() {
            const known = window.__panelPendingCounts;
            if (known && known.new_orders !== undefined) this.newOrdersBaseline = Number(known.new_orders) || 0;
            this.newOrdersCount = 0;
            this.getDashboardStats();
            if (this.currentPage !== 1) this.currentPage = 1; else this.getOrders();
        },
        // Bulk actions ------------------------------------------------------------------------------------
        bulkAssignRider() {
            const ids = [...this.selectedOrders];
            const rider = (this.sortedRiders.find(b => Number(b.id) === Number(this.bulkRiderId)) || {});
            this.$swal.fire({
                title: this.__('are_you_sure', 'Are you sure?'),
                text: this.__('bulk_assign_rider_confirm', 'Assign the selected orders to') + ' "' + this.getDisplayName(rider.name) + '" (' + ids.length + ')',
                icon: 'question', showCancelButton: true,
                confirmButtonText: this.__('yes_sure', 'Yes, sure'), cancelButtonText: this.__('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
            }).then(async result => {
                if (!result.value) return;
                this.assignBusy = true;
                this.assignDone = 0;
                this.assignTotal = ids.length;
                const failed = [];
                let done = 0;
                for (const id of ids) {
                    try {
                        const { data } = await axios.post(this.$apiUrl + '/orders/assign_delivery_boy', { order_id: id, delivery_boy_id: this.bulkRiderId });
                        if (data && data.status === 1) done++;
                        else failed.push({ id, message: (data && data.message) || this.__('something_went_wrong', 'Something went wrong!') });
                    } catch (e) {
                        failed.push({ id, message: (e && e.response && e.response.data && e.response.data.message) || e.message || this.__('something_went_wrong', 'Something went wrong!') });
                    }
                    this.assignDone++;
                }
                this.assignBusy = false;
                this.bulkRiderId = '';
                this.reportLoop(this.__('bulk_assign_summary', ':done assigned, :failed failed'), done, failed);
                this.selectedOrders = failed.map(f => f.id); // failed ones stay selected to retry or check
                this.getOrders();
            });
        },
        async downloadRowInvoice(id) {
            this.invoiceRowId = id;
            const { failed } = await downloadOrderDocs(this.$apiUrl, [id], 'invoice', null, this.__('something_went_wrong', 'Something went wrong!'));
            this.invoiceRowId = null;
            if (failed.length) this.showError(failed[0].message);
        },
        // waiting: saved, but not counted as done (listed with their reason).
        reportLoop(template, done, failed, waiting = []) {
            const esc = t => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;');
            const notes = [...failed, ...waiting];
            const lines = notes.slice(0, 8).map(f => '#' + f.id + ': ' + esc(f.message));
            this.$swal.fire({
                icon: failed.length ? (done || waiting.length ? 'warning' : 'error') : (waiting.length ? 'info' : 'success'),
                title: template.split(':done').join(done).split(':failed').join(failed.length),
                html: lines.length ? '<div style="text-align:start;font-size:13px">' + lines.join('<br>') + (notes.length > 8 ? '<br>…' : '') + '</div>' : '',
            });
        },
        // Filters start again from page 1 (the page watcher reloads when not on page 1).
        handleFilterChange() {
            this.saveFilters();
            if (this.currentPage !== 1) this.currentPage = 1; else this.getOrders();
        },
        loadFilter() {
            const validDate = v => (v && moment(v).isValid() ? v : null);
            this.dateRange.startDate = validDate(readOrderFilter('dateRangeStartDateFilter'));
            this.dateRange.endDate = validDate(readOrderFilter('dateRangeEndDateFilter'));
            this.status = readOrderFilter('statusFilter') || '';
            this.search = readOrderFilter('searchFilter') || '';
            if (!this.isAdminPanel) {
                this.deliveryDateRange.startDate = validDate(readOrderFilter('dateRangeStartDeliveryDateFilter'));
                this.deliveryDateRange.endDate = validDate(readOrderFilter('dateRangeEndDeliveryDateFilter'));
            }
            if (this.isDeliveryBoyPanel) {
                this.type = readOrderFilter('typeFilter') === ACTIVE_TYPE ? ACTIVE_TYPE : '';
            }
            if (!this.isAdminPanel) return;
            this.loadStage('orderStageFilter');
            this.deliveryDateRange.startDate = validDate(readOrderFilter('dateRangeStartDeliveryDateFilter'));
            this.deliveryDateRange.endDate = validDate(readOrderFilter('dateRangeEndDeliveryDateFilter'));
            this.seller = readOrderFilter('sellerFilter') || '';
            this.deliveryBoyId = readOrderFilter('deliveryBoyFilter') || '';
            this.paymentMethod = readOrderFilter('paymentMethodFilter') || '';
            this.zoneId = readOrderFilter('zoneFilter') || '';
            const savedSort = readOrderFilter('sortFilter') || '';
            this.sortKey = savedSort && Object.prototype.hasOwnProperty.call(SORTS, savedSort) ? savedSort : 'newest';
        },
        toggleAllOrders(on) {
            const ids = (this.orders || []).map(o => o.id);
            this.selectedOrders = on ? [...new Set([...this.selectedOrders, ...ids])] : this.selectedOrders.filter(id => !ids.includes(id));
        },
        // Change the status of every selected order. Admin: one bulk request (same rules as one order; refused ones are
        // skipped). Seller: the order page's call (POST /orders/update_status) per order, one after the other; the
        // server checks each one (forward one step only, own items only) and failures are listed with its reason.
        bulkUpdateStatus() {
            const ids = [...this.selectedOrders];
            const label = (this.bulkStatusOptions.find(o => String(o.id) === String(this.bulkStatusId)) || {}).name || '';
            this.$swal.fire({
                title: this.__('are_you_sure', 'Are you sure?'),
                text: this.__('bulk_change_order_status', 'Change the status of the selected orders to') + ' "' + label + '" (' + ids.length + ')',
                icon: 'warning', showCancelButton: true,
                confirmButtonText: this.__('yes_sure', 'Yes, sure'), cancelButtonText: this.__('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
            }).then(async result => {
                if (!result.value) return;
                this.bulkBusy = true;
                if (this.isAdminPanel) {
                    axios.post(this.$apiUrl + '/bulk/orders/status', { ids, status_id: this.bulkStatusId })
                        .then(({ data }) => this.reportBulk(data))
                        .catch(() => this.showError(this.__('something_went_wrong')))
                        .finally(() => { this.bulkBusy = false; });
                    return;
                }
                this.bulkDone = 0;
                this.bulkTotal = ids.length;
                const progress = this.$toast ? this.$toast.open({ type: 'info', duration: 0, dismissible: false,
                    message: this.__('updating_order_statuses', 'Updating order statuses…') + ' (' + ids.length + ')' }) : null;
                const failed = [];
                const waiting = []; // own items moved, the order waits for other sellers
                let done = 0;
                for (const id of ids) {
                    try {
                        const { data } = await axios.post(this.$apiUrl + '/orders/update_status', { order_id: id, status_id: this.bulkStatusId });
                        if (data && data.status === 1 && data.data && data.data.order_waiting) waiting.push({ id, message: data.message });
                        else if (data && data.status === 1) done++;
                        else failed.push({ id, message: (data && data.message) || this.__('something_went_wrong', 'Something went wrong!') });
                    } catch (e) {
                        failed.push({ id, message: (e && e.response && e.response.data && e.response.data.message) || e.message || this.__('something_went_wrong', 'Something went wrong!') });
                    }
                    this.bulkDone++;
                }
                if (progress && progress.dismiss) progress.dismiss();
                this.bulkBusy = false;
                this.reportLoop(this.__('bulk_status_summary', ':done updated, :failed failed'), done, failed, waiting);
                this.selectedOrders = failed.map(f => f.id); // keep the failed ones selected to retry or check them
                this.bulkStatusId = '';
                this.getOrders();
            });
        },
        reportBulk(data) {
            const d = (data && data.data) || {};
            const errors = d.errors || [];
            const lines = errors.slice(0, 8).map(e => '#' + e.id + ': ' + e.message);
            this.$swal.fire({
                icon: d.done ? (d.skipped ? 'warning' : 'success') : 'error',
                title: (data && data.message) || '',
                html: lines.length ? '<div style="text-align:start;font-size:13px">' + lines.map(l => l.replace(/</g, '&lt;')).join('<br>') + (errors.length > 8 ? '<br>…' : '') + '</div>' : '',
            });
            this.selectedOrders = [];
            this.bulkStatusId = '';
            this.getOrders();
        },
        // Admin: current filters / search (no paging) for the CSV export.
        orderExportParams() {
            const day = d => (d != null && moment(d).isValid()) ? moment(d).format('YYYY-MM-DD') : '';
            return {
                startDate: day(this.dateRange.startDate),
                endDate: day(this.dateRange.endDate),
                startDeliveryDate: this.deliveryDateRange.endDate ? day(this.deliveryDateRange.startDate) : '',
                endDeliveryDate: day(this.deliveryDateRange.endDate),
                seller: this.seller,
                status: this.status,
                stage: this.status ? "" : this.stage, // a chosen status shows under every stage
                search: this.search,
                delivery_boy_id: this.deliveryBoyId,
                payment_method: this.paymentMethod,
                zone_id: this.zoneId,
                ...this.sortParams(),
            };
        },
        // Seller export: the seller filters as they are.
        exportParams() {
            return { ...this.currentFilters };
        },
        // A saved view was picked: set its filters and reload from page 1.
        applySavedView(f) {
            if (this.isSellerPanel) this.applyFilters(f); else this.applyView(f);
        },
        applyFilters(f) {
            const date = (v) => (v ? moment(v, 'YYYY-MM-DD').toDate() : null);
            this.dateRange = { startDate: date(f.startDate), endDate: date(f.endDate) };
            this.deliveryDateRange = { startDate: date(f.startDeliveryDate), endDate: date(f.endDeliveryDate) };
            this.status = f.status || '';
            this.search = f.search || '';
            this.itemCurrentPage = 1;
            this.handleFilterChange();
        },
        setDeliveryPreset(offsetDays) {
            const day = moment().add(offsetDays, 'day').startOf('day').toDate();
            this.deliveryDateRange = { startDate: day, endDate: day };
            this.handleFilterChange();
        },
        dayParam(d) {
            return (d != null && moment(d).isValid()) ? moment(d).format('YYYY-MM-DD') : '';
        },
        getOrders() {
            if (this.isSellerPanel) return this.getSellerOrders();
            if (this.isDeliveryBoyPanel) return this.getRiderOrders();
            return this.getAdminOrders();
        },
        loadFailed(error) {
            this.isLoading = false;
            this.statusCountsLoading = this.isAdminPanel ? this.statusCountsLoading : false;
            this.loadError = (error && error.message) || this.__('something_went_wrong', 'Something went wrong!');
            this.showError(this.loadError);
        },
        // Admin: GET /api/orders (page / per_page, stage, seller, rider, payment method, zone, sort).
        getAdminOrders() {
            this.isLoading = true;
            this.loadError = '';
            const param = {
                startDate: this.dayParam(this.dateRange.startDate),
                endDate: this.dayParam(this.dateRange.endDate),
                startDeliveryDate: this.deliveryDateRange.endDate ? this.dayParam(this.deliveryDateRange.startDate) : '',
                endDeliveryDate: this.dayParam(this.deliveryDateRange.endDate),
                seller: this.seller,
                status: this.status,
                stage: this.status ? "" : this.stage, // a chosen status shows under every stage
                page: this.currentPage,
                per_page: this.perPage,
                item_page: this.itemCurrentPage,
                item_per_page: this.itemPerPage,
                search: this.search,
                delivery_boy_id: this.deliveryBoyId,
                payment_method: this.paymentMethod,
                zone_id: this.zoneId,
                ...this.sortParams(),
            };
            axios.get(this.$apiUrl + '/orders', { params: param }).then((response) => {
                const data = response.data.data;
                this.sellers = data.sellers;
                if (Array.isArray(data.payment_methods)) this.paymentMethods = data.payment_methods;
                this.orders = data.orders.map(o => {
                    o.order_items = [];     // products come later
                    o.itemsLoading = false;
                    return o;
                });
                this.totalOrderRows = data.orders_total;
                // Payable totals (after promo, wallet, cancels), the amount shown on each row.
                this.total_amount = this.orders.map(item => Number(item.payable_total ?? item.total)).reduce((prev, curr) => prev + curr, 0).toFixed(2);
                this.delivery_charge = this.orders.map(item => Number(item.delivery_charge)).reduce((prev, curr) => prev + curr, 0).toFixed(2);
                this.additional_charges_total = this.orders
                    .map(item => this.getAdditionalChargesTotal(item.additional_charges || []))
                    .reduce((prev, curr) => prev + curr, 0)
                    .toFixed(2);
                this.remaining_final = sumPayable(this.orders);
                this.isLoading = false;
            }).catch(error => this.loadFailed(error));
        },
        // Seller: GET /api/seller/orders (offset / limit, item_offset / item_limit): orders, order items and status counts.
        getSellerOrders() {
            this.isLoading = true;
            this.loadError = '';
            const param = {
                startDate: this.dayParam(this.dateRange.startDate),
                endDate: this.dayParam(this.dateRange.endDate),
                startDeliveryDate: this.dayParam(this.deliveryDateRange.startDate),
                endDeliveryDate: this.dayParam(this.deliveryDateRange.endDate),
                status: this.status,
                offset: (this.currentPage - 1) * this.perPage,
                limit: this.perPage,
                item_offset: (this.itemCurrentPage - 1) * this.itemPerPage,
                item_limit: this.itemPerPage,
                search: this.search,
            };
            axios.get(this.$sellerApiUrl + '/orders', { params: param }).then((response) => {
                const data = response.data.data;
                this.isLoading = false;
                this.statusCountsLoading = false;
                this.statusOrderCount = data.status_order_count || [];
                this.orders = (data.orders || []).map(o => {
                    o.order_items = [];
                    o.itemsLoading = false;
                    return o;
                });
                this.totalOrderRows = response.data.total;
                this.total_amount = this.orders.map(item => parseFloat(item.total) || 0).reduce((prev, curr) => prev + curr, 0).toFixed(2);
                this.delivery_charge = this.orders.map(item => parseFloat(item.delivery_charge) || 0).reduce((prev, curr) => prev + curr, 0).toFixed(2);
                this.remaining_final = sumPayable(this.orders);
                this.order_items = data.order_items || [];
                this.totalOrderItemRows = data.total_order_item;
                this.order_items_total_sum = this.order_items.map(item => item.total).reduce((prev, curr) => prev + curr, 0).toFixed(2);
            }).catch(error => this.loadFailed(error));
        },
        // Rider: GET /api/delivery_boy/orders (offset / limit, type); footer totals cover every matching order.
        getRiderOrders() {
            this.isLoading = true;
            this.loadError = '';
            const param = {
                startDate: this.dayParam(this.dateRange.startDate),
                endDate: this.dayParam(this.dateRange.endDate),
                status: this.status,
                type: this.type || undefined,
                startDeliveryDate: this.dayParam(this.deliveryDateRange.startDate),
                endDeliveryDate: this.dayParam(this.deliveryDateRange.endDate),
                search: this.search,
                limit: this.perPage,
                offset: (this.currentPage - 1) * this.perPage,
            };
            axios.get(this.$deliveryBoyApiUrl + '/orders', { params: param }).then((response) => {
                const data = response.data.data;
                this.isLoading = false;
                this.orders = (data.orders || []).map(o => {
                    o.order_items = [];
                    o.itemsLoading = false;
                    return o;
                });
                this.totalOrderRows = response.data.total;
                this.total_amount = Number(data.total_amount || 0).toFixed(2);
                this.delivery_charge = Number(data.delivery_charge || 0).toFixed(2);
                this.remaining_final = Number(data.remaining_final || 0).toFixed(2);
            }).catch(error => this.loadFailed(error));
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
                if (!result.value) return;
                this.isLoading = true;
                axios.post(this.$apiUrl + '/orders/delete', { id })
                    .then((response) => {
                        this.isLoading = false;
                        const data = response.data;
                        // The server refuses a live or paid order (cancel it first): keep the row and say why.
                        if (data.status === 1) {
                            this.orders.splice(index, 1);
                            this.showSuccess(data.message);
                        } else {
                            this.showError(data.message);
                        }
                    })
                    .catch(() => {
                        this.isLoading = false;
                        this.showError(__('something_went_wrong'));
                    });
            });
        },
        getAdditionalChargesTotal(charges) {
            if (!charges || !Array.isArray(charges)) return 0;
            return charges.reduce((total, charge) => total + (parseFloat(charge.amount) || 0), 0);
        },
        formatDateBold(date) {
            if (!date) return this.isAdminPanel ? 'N/A' : '';
            return this.$date ? this.$date(date) : fmtDate(date);
        },
        formatTimeLight(date) {
            if (!date) return '';
            return moment(date).format('hh:mm A');
        },
        // delivery_time is "DD-MM-YYYY <slot text>": the date in the panel format, the slot text below it.
        slotParts(value) {
            const text = String(value || '').trim();
            const m = text.match(/^(\d{2}-\d{2}-\d{4})\s*(.*)$/);
            if (!m) return { date: text || '—', slot: '' };
            const d = moment(m[1], 'DD-MM-YYYY', true);
            return { date: d.isValid() ? (this.$date ? this.$date(d.toDate()) : fmtDate(d)) : m[1], slot: m[2] };
        },
        getStatusBadgeClass(statusId) {
            const classMap = {
                1: 'status-pending',         // Payment Pending
                2: 'status-received',        // Received
                3: 'status-processed',       // Processed
                4: 'status-shipped',         // Shipped
                5: 'status-outfordelivery',  // Out For Delivery
                6: 'status-delivered',       // Delivered
                7: 'status-cancelled',       // Cancelled
                8: this.isAdminPanel ? 'status-cancelled' : 'status-returned', // Returned
                9: 'status-pending',         // Pending (Self Pickup)
                10: 'status-processed',      // Ready for Pickup (Self Pickup)
                11: 'status-delivered',      // Picked Up (Self Pickup)
            };
            return classMap[Number(statusId)] || 'status-default';
        },
        getStatusTranslationKey(id) {
            const map = { 1: 'payment_pending', 2: 'received', 3: 'processed', 4: 'shipped', 5: 'outForDelivery', 6: 'delivered', 7: 'cancelled', 8: 'returned', 9: 'pending', 10: 'ready_for_pickup', 11: 'picked_up' };
            return map[Number(id)] || '';
        },
        getStatusLabelById(val) {
            if (val == null || val === '') return '';
            const id = typeof val === 'number' ? val : parseInt(val, 10);
            if (!isNaN(id)) {
                const key = this.getStatusTranslationKey(id);
                return key ? this.__(key) : String(val);
            }
            const nameToKey = { 'Payment Pending': 'payment_pending', 'Received': 'received', 'Processed': 'processed', 'Shipped': 'shipped', 'Out For Delivery': 'outForDelivery', 'Delivered': 'delivered', 'Cancelled': 'cancelled', 'Returned': 'returned', 'Pending': 'pending', 'Ready for Pickup': 'ready_for_pickup', 'Picked Up': 'picked_up' };
            const key = nameToKey[String(val).trim()];
            return key ? this.__(key) : String(val);
        },
        // Admin tiles: counts from the dashboard API.
        getDashboardStats() {
            axios.get(this.$apiUrl + '/dashboard').then(res => {
                this.statusCountsLoading = false;
                if (res.data.status === 1) {
                    this.statusOrderCount = res.data.data.status_order_count || [];
                }
            }).catch(() => {
                // The tiles only lose their counts (they show 0); the list itself still loads.
                this.statusCountsLoading = false;
            });
        },
        getStatusCount(statusIds) {
            if (!this.statusOrderCount || !this.statusOrderCount.length) return 0;
            const nameToId = {
                'Payment Pending': 1, 'Received': 2, 'Processed': 3, 'Shipped': 4,
                'Out For Delivery': 5, 'Delivered': 6, 'Cancelled': 7, 'Returned': 8,
                'Pending': 9, 'Ready for Pickup': 10, 'Picked Up': 11
            };
            let total = 0;
            this.statusOrderCount.forEach(s => {
                const id = nameToId[s.status];
                if (id && statusIds.includes(id)) {
                    total += (s.order_count || 0);
                }
            });
            return total;
        },
    }
};
</script>

<style scoped lang="scss">
.order-sellers { display: flex; flex-direction: column; gap: 2px; max-width: 200px; min-width: 0; }
.order-sellers__line { display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.order-sellers__more {
    border: 1px solid var(--ui-border-strong); background: var(--ui-surface-muted); color: var(--ui-text);
    border-radius: 999px; padding: 0 8px; font-size: 11.5px; font-weight: 600; line-height: 18px; cursor: default;
}
.order-sellers__more:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 1px; }
:global(body.theme-dark) .order-sellers__more { color: var(--ui-text) !important; }

/* Orders page styles migrated to global custom-egrocer.scss */

/* Admin page total row */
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
    .figma-total-empty-cell { display: none !important; }
    .figma-total-label-cell,
    .figma-total-amount-cell { height: auto !important; }
}
.table-responsive {
    margin-bottom: 0 !important;
    border-bottom: none !important;
}

.bulk-status-select { min-width: 200px; }
/* Bulk bar: every control one height (34px = AppSelect size="sm"), same padding, font and radius; one row on desktop */
.orders-bulk :deep(.bulk-bar__actions) { align-items: center; }
.orders-bulk :deep(.bulk-bar__actions > .btn) {
    height: 34px; padding: 0 12px; font-size: 13px; line-height: 1;
    border-radius: var(--ui-radius); white-space: nowrap;
}
.orders-sort-select { min-width: 170px; }
.bulk-divider { width: 1px; align-self: stretch; min-height: 28px; background: var(--ui-border-strong); }
.bulk-status-hint { font-size: 12px; color: var(--ui-text-muted); }
:global(body.theme-dark) .bulk-status-hint { color: var(--ui-text-muted) !important; }
.order-id-link { font-weight: 600; text-decoration: none; }
.order-id-link:hover { text-decoration: underline; }
.rider-unassigned {
    display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 12px;
    color: var(--ui-text-muted); background: var(--ui-surface-muted); border: 1px dashed var(--ui-border-strong);
}
:global(body.theme-dark) .rider-unassigned { color: var(--ui-text-muted) !important; }

/* "N new orders - Refresh": its own row between the tiles and the list (never over them), stays in view while the list scrolls */
.new-orders-notice {
    position: sticky; top: calc(var(--banner-h, 0px) + 76px); z-index: 30;
    display: flex; justify-content: center; margin: 0 0 12px;
}
.new-orders-pill {
    display: inline-flex; align-items: center; gap: 8px; padding: 8px 18px; line-height: 1.2;
    border-radius: 999px; border: 1px solid var(--theme-primary-600); background: var(--theme-primary-500);
    color: #fff; font-size: 13px; font-weight: 600; box-shadow: var(--ui-shadow); cursor: pointer;
}
.new-orders-pill:hover { background: var(--theme-primary-600); }
.new-orders-pill:focus-visible { outline: 2px solid var(--theme-primary-300); outline-offset: 2px; }
.new-orders-pill__action { display: inline-flex; align-items: center; gap: 5px; }
.new-orders-pill__text { text-decoration: underline; }
.new-orders-pill i { font-size: 14px; line-height: 1; }
:global(body.theme-dark) .new-orders-pill span,
:global(body.theme-dark) .new-orders-pill i { color: #fff !important; }

/* Expanded order (seller / rider): its items */
.so-items {
    padding: 16px;
    background: var(--ui-surface-muted);
    border-top: 1px solid var(--ui-border);
}
.so-muted { color: var(--ui-text-muted); font-size: 12.5px; }
.so-items-table { --bs-table-bg: var(--ui-surface); color: var(--ui-text); border: 1px solid var(--ui-border); }
.so-items-table th { background: var(--ui-surface-muted); color: var(--ui-text-muted); border-color: var(--ui-border); }
.so-items-table td { border-color: var(--ui-border); color: var(--ui-text); }
.so-item-list { display: flex; flex-direction: column; gap: 8px; }
.so-item {
    display: flex; gap: 10px; align-items: flex-start; padding: 10px;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 10px;
}
.so-item-img {
    width: 44px; height: 44px; flex: none; object-fit: contain; border-radius: 8px;
    border: 1px solid var(--ui-border); background: var(--ui-surface);
}
.so-item-info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.so-item-name { font-size: 14px; font-weight: 600; color: var(--ui-heading); overflow-wrap: anywhere; }
.so-item-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-top: 2px; }
.so-item-foot strong { color: var(--ui-heading); font-size: 14px; }
.so-item-status {
    padding: 1px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 600;
    color: var(--theme-primary-600); background: var(--ui-primary-soft);
    border: 1px solid color-mix(in srgb, var(--theme-primary-500) 35%, transparent);
}
@media (max-width: 767.98px) {
    .so-items { padding: 10px; }
}

/* Expand / collapse an order's items: a real button (32px; 40px tap target on the rider list) */
.so-expand-btn {
    display: inline-flex; align-items: center; justify-content: center; flex: none;
    width: 32px; height: 32px; padding: 0;
    border: 1px solid transparent; border-radius: 8px; background: transparent;
    color: var(--ui-text-muted); font-size: 12px;
}
.so-expand-btn--lg { width: 40px; height: 40px; font-size: 13px; }
.so-expand-btn:hover { background: var(--ui-surface-muted); border-color: var(--ui-border); color: var(--ui-heading); }
.so-expand-btn:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 1px; }

.so-slot .figma-time-light { max-width: 180px; white-space: normal; text-align: center; }
.so-product-name { max-width: 250px; white-space: normal; text-align: center; }

/* Rider phone cards */
.dbo-cards { display: flex; flex-direction: column; gap: 10px; padding: 12px; }

/* Delivery date presets under the picker */
.so-date-presets { display: flex; gap: 6px; margin-top: 8px; }
.so-date-preset {
    padding: 3px 12px; border-radius: 999px; font-size: 12.5px; font-weight: 600;
    border: 1px solid var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text);
}
.so-date-preset:hover { background: var(--ui-surface-muted); }
.so-date-preset.is-active {
    background: var(--ui-primary-soft); color: var(--theme-primary-600);
    border-color: color-mix(in srgb, var(--theme-primary-500) 45%, transparent);
}
.so-date-preset:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 1px; }
:global(body.theme-dark) .so-date-preset.is-active { color: var(--theme-primary-300) !important; }

/* Seller earning per item: neutral while pending, success once in the wallet */
.so-earning {
    display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap;
    color: var(--ui-text-muted); background: var(--ui-surface-muted); border: 1px solid var(--ui-border-strong);
}
.so-earning--paid {
    color: var(--theme-success-600); background: color-mix(in srgb, var(--theme-success-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-success-500) 35%, transparent);
}
:global(body.theme-dark) .so-earning { color: var(--ui-text-muted) !important; }
:global(body.theme-dark) .so-earning--paid { color: var(--theme-success-300) !important; }

/* Seller tabs: underline style (active = primary text + 2px underline) */
.figma-tabs-container { border-bottom: none; }
.figma-modern-tabs {
    .nav-pills {
        display: flex; flex-wrap: nowrap; gap: 4px; margin: 0; padding: 0 20px;
        background: transparent !important; border-bottom: 1px solid var(--ui-border); border-radius: 0; overflow-x: auto;
    }
    .nav-item { margin: 0; }
    .nav-link {
        position: relative; padding: 12px 14px; margin-bottom: -1px;
        border: none !important; border-bottom: 2px solid transparent !important; border-radius: 0;
        background: transparent !important; color: var(--ui-text-muted) !important;
        font-family: var(--ui-font); font-size: 13px; font-weight: 600 !important; text-transform: none !important;
        white-space: nowrap; box-shadow: none !important; transition: color 0.2s ease, border-color 0.2s ease;
    }
    .nav-link.active { color: var(--theme-primary-600) !important; border-bottom-color: var(--theme-primary-500) !important; }
    .nav-link:hover:not(.active) { color: var(--ui-heading) !important; }
    .nav-link:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
}
:global(body.theme-dark) .figma-modern-tabs .nav-link.active { color: var(--theme-primary-300) !important; }

/* Seller / rider footer totals */
.figma-footer-totals {
    font-size: 13px; color: var(--ui-text-muted);
    padding-left: 12px; border-left: 1px solid var(--ui-border);
}
.figma-footer-totals strong { font-weight: 700; color: var(--ui-heading); }
.figma-footer-totals__title { font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; font-size: 12px; }

@media (max-width: 575.98px) {
    .orders-sort-select { min-width: 0; flex: 1 1 140px; }
    .bulk-status-select { min-width: 0; flex: 1 1 160px; }
    .bulk-divider { display: none; }
}
@media (max-width: 767.98px) {
    .figma-footer-totals { padding-left: 0; border-left: none; }
}
</style>
