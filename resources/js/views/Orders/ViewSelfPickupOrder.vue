<template>
    <div>
        <div class="view_order">
            <page-header :title="__('view_self_pickup_order')" :current="__('order_details')"
                :crumbs="[{ label: __('self_pickup_orders'), to: ordersListPath }]" spacing="mb-4" />

            <skeleton-ghost v-if="isLoadingOrder && !(order && order.order_id)" name="order-details">
                <skeleton-page variant="detail" :heading="false"></skeleton-page>
            </skeleton-ghost>
            <div v-else-if="order && order.order_id" class="order-details-wrapper od-page" v-skeleton-source="'order-details'">
                <!-- 1. Order header strip: ID + status + meta + invoice actions -->
                <div class="mb-4 order-header-card">
                    <div class="od-header-top">
                        <div class="d-flex flex-wrap align-items-center gap-2 od-head-title">
                            <h2 class="figma-text-xl-semibold od-order-id mb-0">
                                {{ __('Order', 'Order') }} #{{ order.order_id }}</h2>
                            <span class="figma-status-pill" :class="getStatusBadgeClass(order.active_status)">
                                {{ getDisplayName(order.status_name_translation) || order.status_name }}
                            </span>
                            <span v-if="order.wallet_balance > 0" class="figma-status-pill status-wallet od-wallet-pill">
                                {{ __('paid_via_wallet', 'Paid via Wallet') }}
                            </span>
                            <!-- Prev / Next through the list the user came from (ids saved by the list page; Alt+Left / Alt+Right) -->
                            <nav v-if="orderNav" class="od-order-nav" :aria-label="__('order_navigation', 'Order navigation')">
                                <button type="button" class="btn btn-sm btn-outline-primary od-order-nav__btn" :disabled="!orderNav.prev"
                                    :title="__('previous_order', 'Previous order') + ' (Alt+←)'" @click="goToOrder(orderNav.prev)">
                                    <i class="bi bi-chevron-left" aria-hidden="true"></i><span>{{ __('prev', 'Prev') }}</span>
                                </button>
                                <span class="od-order-nav__pos">{{ __('n_of_total', ':n of :total').split(':n').join(orderNav.index + 1).split(':total').join(orderNav.total) }}</span>
                                <button type="button" class="btn btn-sm btn-outline-primary od-order-nav__btn" :disabled="!orderNav.next"
                                    :title="__('next_order', 'Next order') + ' (Alt+→)'" @click="goToOrder(orderNav.next)">
                                    <span>{{ __('next', 'Next') }}</span><i class="bi bi-chevron-right" aria-hidden="true"></i>
                                </button>
                            </nav>
                        </div>
                        <div class="od-head-actions d-flex flex-wrap gap-2">
                            <!-- Invoice: the current PDF, downloaded or sent straight to the print dialog -->
                            <order-doc-button v-if="id" :label="__('invoice', 'Invoice')" icon="bi bi-receipt" path="/orders/invoice_download"
                                :order-id="id" file-prefix="invoice-" />
                        </div>
                    </div>

                    <!-- Meta (Date, Seller, Payment method, Order type) -->
                    <div class="order-meta-bar">
                        <div class="order-meta-date">
                            <i class="far fa-calendar-alt"></i>
                            <span class="od-meta-label">{{ __('order_date') }} :</span>
                            <span class="od-meta-value">{{ fmtDateTime(order.orders_created_at) }}</span>
                        </div>
                        <div class="order-meta-seller" v-if="order_items && order_items.length > 0 && sellerName">
                            <i class="fas fa-store"></i>
                            <span class="od-meta-label">{{ __('seller') }} :</span>
                            <router-link v-if="isAdmin" class="od-seller-link"
                                :to="{ name: 'EditSeller', params: { id: order_items[0].seller_id || order.seller_id } }">
                                {{ sellerName }}
                                <i class="fa fa-external-link-alt"></i>
                            </router-link>
                            <span v-else class="od-meta-value">{{ sellerName }}</span>
                        </div>
                        <div class="order-meta-date" v-if="paymentMethodLabel">
                            <i class="far fa-credit-card"></i>
                            <span class="od-meta-label">{{ __('payment_method') }} :</span>
                            <span class="od-meta-value">{{ paymentMethodLabel }}</span>
                        </div>
                        <div class="order-meta-date">
                            <i class="fas fa-store-alt"></i>
                            <span class="od-meta-label">{{ tr('delivery_type', 'Delivery Type') }} :</span>
                            <span class="od-meta-value">{{ tr('self_pickup', 'Self Pickup') }}</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Pickup progress tracker -->
                <div class="card od-card od-track-card" v-if="trackerSteps.length">
                    <div class="od-card-header justify-content-between">
                        <h5 class="od-card-title">
                            <i class="fas fa-route me-2 text-primary od-title-fa"></i>
                            {{ tr('order_progress', 'Order Progress') }}
                        </h5>
                    </div>
                    <div class="card-body od-card-body">
                        <ol class="od-track">
                            <li v-for="step in trackerSteps" :key="step.key" class="od-track-step" :class="'is-' + step.state">
                                <span class="od-track-dot" aria-hidden="true"><i :class="step.state === 'done' ? 'fas fa-check' : step.icon"></i></span>
                                <span class="od-track-text">
                                    <span class="od-track-label">{{ step.label }}</span>
                                    <span v-if="step.time" class="od-track-time">{{ step.time }}</span>
                                </span>
                            </li>
                        </ol>
                    </div>
                </div>

                <!-- 3. Summary strip -->
                <div class="row g-3 od-tiles">
                    <div class="col-6 col-md-3">
                        <div class="figma-kpi-card-v2 od-tile">
                            <div class="figma-kpi-icon-v2 bg-stat-blue od-tile-icon"><i class="fas fa-shopping-basket"></i></div>
                            <div class="od-tile-body">
                                <span class="od-tile-label">{{ __('Items', 'Items') }}</span>
                                <span class="od-tile-value">{{ order_items.length }}</span>
                                <span class="od-tile-sub">{{ __('quantity') }}: {{ totalQuantity }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="figma-kpi-card-v2 od-tile">
                            <div class="figma-kpi-icon-v2 bg-stat-green od-tile-icon"><i class="fas fa-credit-card"></i></div>
                            <div class="od-tile-body">
                                <span class="od-tile-label">{{ __('payment_method') }}</span>
                                <span class="od-tile-value od-tile-value--text">{{ paymentMethodLabel || __('n_a', 'N/A') }}</span>
                                <span v-if="order.wallet_balance > 0" class="od-tile-sub">{{ __('Wallet Used') || 'Wallet Used' }}: {{ $currency }}{{ $money(order.wallet_balance) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="figma-kpi-card-v2 od-tile">
                            <div class="figma-kpi-icon-v2 bg-stat-orange od-tile-icon"><i class="fas fa-store"></i></div>
                            <div class="od-tile-body">
                                <span class="od-tile-label">{{ __('pickup_store') }}</span>
                                <span class="od-tile-value od-tile-value--text">{{ getDisplayName(order.store_name_translation) || order.store_name || __('n_a', 'N/A') }}</span>
                                <span v-if="getPickupTimings(order.pickup_address)" class="od-tile-sub">{{ getPickupTimings(order.pickup_address) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="figma-kpi-card-v2 od-tile">
                            <div class="figma-kpi-icon-v2 bg-stat-purple od-tile-icon"><i class="fas fa-receipt"></i></div>
                            <div class="od-tile-body">
                                <span class="od-tile-label">{{ __('Payable Total') || 'Payable Total' }}</span>
                                <span class="od-tile-value">{{ $currency }}{{ payableTotal(order) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Two columns -->
                <div class="row g-4">
                    <!-- Left Column (8) -->
                    <div class="col-lg-8">
                        <!-- Items Ordered -->
                        <div class="card od-card">
                            <div class="od-card-header justify-content-between">
                                <h5 class="od-card-title">
                                    <base-icon name="Package" width="18" height="18" class="me-2 text-primary" />
                                    {{ __('Items Ordered') }}
                                </h5>
                                <span class="item-count-badge">{{ order_items.length }} {{ __('Items', 'Items') }}</span>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive od-table-wrap">
                                    <table class="table align-middle mb-0 od-items-table">
                                        <thead>
                                            <tr>
                                                <th class="text-start">{{ __('product_name') }}</th>
                                                <th class="text-center">{{ __('price') }}</th>
                                                <th class="text-center">{{ __('quantity') }}</th>
                                                <th class="text-end">{{ __('total') }}</th>
                                                <th class="text-center">{{ __('status') }}</th>
                                                <th class="text-center">{{ __('Action', 'Action') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="item in order_items" :key="item.id" :class="{ 'od-row-cancelled': Number(item.active_status) === 7 }">
                                                <td class="text-start od-td-product">
                                                    <div class="od-product">
                                                        <img :src="item.image" class="od-product-img">
                                                        <div class="od-product-info">
                                                            <div class="od-product-name">{{ item.product_name }}</div>
                                                            <div class="od-product-sub">
                                                                {{ __('Variant', 'Variant') }}: <bdi>{{ item.variant_name }}</bdi></div>
                                                            <div v-if="item.selected_addons && item.selected_addons.length > 0" class="od-product-sub">
                                                                {{ __('addons', 'Addons') }}:
                                                                {{ item.selected_addons.map(a => a.name).join(', ') }}
                                                                ({{ $currency }}{{ $money(item.addon_price) }})</div>
                                                            <div v-if="item.prescriptions && item.prescriptions.length > 0" class="d-flex flex-wrap gap-1 mt-2">
                                                                <div v-for="(pUrl, pIdx) in item.prescriptions" :key="pIdx" class="od-prescription-thumb position-relative border rounded p-1" @click="$preview(item.prescriptions, pIdx)">
                                                                    <img :src="pUrl" class="w-100 h-100 object-fit-cover rounded" />
                                                                </div>
                                                            </div>
                                                            <div v-if="item.cancellation_reason" class="od-product-cancel">
                                                                {{ item.cancellation_reason.toLowerCase().includes('cancelled by') ? item.cancellation_reason : (__('cancelled_by_user', 'Cancelled by user')) + ': ' + item.cancellation_reason }}</div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="text-center od-td-num" :data-label="__('price')">
                                                <span v-if="itemHasDiscount(item)" class="d-block small text-muted text-decoration-line-through">{{ $currency }}{{ money(item.price) }}</span>
                                                {{ $currency }}{{ money(chargedUnitPrice(item)) }}
                                            </td>
                                                <td class="text-center od-td-num" :data-label="__('quantity')">{{ item.quantity }}</td>
                                                <td class="text-end od-cell-strong od-td-num" :data-label="__('total')">{{ $currency }}{{ money(item.sub_total) }}</td>
                                                <td class="text-center" :data-label="__('status')">
                                                    <span class="figma-status-pill" :class="getStatusBadgeClass(item.active_status)">
                                                        {{ getDisplayName(item.status_name_translation) || item.status_name }}
                                                    </span>
                                                </td>
                                                <td class="text-center od-td-action">
                                                    <div class="od-row-actions">
                                                        <button type="button" v-b-tooltip.hover :title="__('view_item_details')"
                                                            class="figma-action-btn" @click="sendInfo(item)" :aria-label="__('view_item_details')">
                                                            <i class="bi bi-eye"></i>
                                                        </button>
                                                        <template v-if="canReturnProduct(item) && $can('self_pickup_order_update')">
                                                            <button type="button" v-b-tooltip.hover :title="__('return')"
                                                                class="figma-action-btn" @click="updateStatus(item, 8)"
                                                                :disabled="busyKey === 'item-' + item.id" :aria-label="__('return')">
                                                                <b-spinner v-if="busyKey === 'item-' + item.id" small></b-spinner>
                                                                <i v-else class="fas fa-undo"></i>
                                                            </button>
                                                        </template>
                                                        <button v-if="canCancelItem(item)" v-b-tooltip.hover :title="__('cancel_item')"
                                                            class="btn p-0 d-inline-flex align-items-center justify-content-center cancel-item-btn"
                                                            @click="cancelOrderItem(item)" :disabled="isLoadingCancel"
                                                            :aria-label="__('cancel_item', 'Cancel Item')">
                                                            <base-icon name="order cancel" width="12.5" height="12.5" useCurrentColor class="od-cancel-icon" />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Billing Summary -->
                        <div class="card od-card">
                            <div class="od-card-header">
                                <h5 class="od-card-title">
                                    <base-icon name="Receipt" width="18" height="18" class="me-2" />
                                    {{ __('Billing Summary') }}
                                </h5>
                            </div>
                            <div class="card-body od-card-body">
                                <div class="billing-list">
                                    <div class="od-sum-row od-sum-row--sub">
                                        <span>{{ __('Subtotal', 'Subtotal') }}
                                            ({{ activeOrderItems.length }} {{ __('items', 'items') }})</span>
                                        <span>{{ $currency }}{{ activeSubtotal.toFixed(2) }}</span>
                                    </div>
                                    <div class="od-sum-row" v-if="activeAddonTotal > 0">
                                        <span>{{ __('addons', 'Addons') }}</span>
                                        <span class="od-sum-val">{{ $currency }}{{ activeAddonTotal.toFixed(2) }}</span>
                                    </div>
                                    <div class="od-sum-row od-sum-row--error" v-if="order.discount > 0">
                                        <span>{{ __('Discount', 'Discount') }} ({{ order.discount }}%)</span>
                                        <span class="od-sum-val">-{{ $currency }}{{ $money(discount_in_rupees) }}</span>
                                    </div>
                                    <div class="od-sum-row" v-if="Number(order.delivery_charge) > 0">
                                        <span>{{ __('Delivery Charges') || 'Delivery Charges' }}</span>
                                        <span class="od-sum-val">{{ $currency }}{{ $money(order.delivery_charge) }}</span>
                                    </div>
                                    <div class="od-sum-row" v-if="getAdditionalChargesTotal(order.additional_charges) > 0">
                                        <span>{{ __('Additional Charges') || 'Additional Charges' }}</span>
                                        <span class="od-sum-val">{{ $currency }}{{ getAdditionalChargesTotal(order.additional_charges) }}</span>
                                    </div>
                                    <div class="od-sum-row" v-if="order.promo_discount > 0">
                                        <span>{{ __('Promo Code') || 'Promo Code' }}</span>
                                        <span class="od-sum-val">{{ order.promo_code }}</span>
                                    </div>
                                    <div class="od-sum-row" v-if="order.promo_discount > 0">
                                        <span>{{ __('Promo Discount') || 'Promo Discount' }}</span>
                                        <span class="od-sum-val">-{{ $currency }}{{ $money(order.promo_discount) }}</span>
                                    </div>
                                    <div class="od-sum-row od-sum-row--success" v-if="order.wallet_balance > 0">
                                        <span>{{ __('Wallet Used') || 'Wallet Used' }}</span>
                                        <span class="od-sum-val">-{{ $currency }}{{ $money(order.wallet_balance) }}</span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center payable-total-box">
                                        <span>{{ __('Payable Total') || 'Payable Total' }}</span>
                                        <span>{{ $currency }}{{ payableTotal(order) }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Pickup store and notes sit under the billing summary so both columns end at a similar height -->
                        <div class="row g-3 od-left-extra">
                            <div class="d-flex" :class="(order.order_note) ? 'col-md-6' : 'col-12'">
                                <div class="card od-card">
                                    <div class="od-card-header">
                                        <h5 class="od-card-title">
                                            <i class="fas fa-store me-2 text-primary od-title-fa"></i>
                                            {{ __('pickup_store') }}
                                        </h5>
                                    </div>
                                    <div class="card-body od-card-body">
                                        <div class="d-flex align-items-center flex-wrap mb-2 gap-2">
                                            <span class="od-address-type">{{ getDisplayName(order.store_name_translation) || order.store_name }}</span>
                                        </div>
                                        <p class="od-address-text mb-0">{{ getPickupAddress(order.pickup_address) }}</p>
                                        <div class="delivery-time-box mt-3" v-if="getPickupTimings(order.pickup_address)">
                                            <div class="od-delivery-time-label">{{ __('store_timings') }}</div>
                                            <div class="od-delivery-time-value">{{ getPickupTimings(order.pickup_address) }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 d-flex" v-if="order.order_note">
                                <div class="card od-card order-notes-card" v-if="order.order_note">
                                    <div class="od-card-header">
                                        <h5 class="od-card-title">
                                            <i class="far fa-calendar-check me-2"></i>
                                            <span class="order-notes-title">{{ __('Customer Order Notes') || 'Customer Order Notes' }}</span>
                                        </h5>
                                    </div>
                                    <div class="card-body od-card-body">
                                        <div class="order-notes-box">
                                            <p class="mb-0 order-notes-text">{{ order.order_note }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column (4) -->
                    <div class="col-lg-4">
                        <!-- Actions: Order Status -->
                        <div class="card od-card od-actions-card">
                            <div class="od-card-header">
                                <h5 class="od-card-title">
                                    <i class="fas fa-sliders-h me-2 text-primary od-title-fa"></i>
                                    {{ __('actions') }}
                                </h5>
                            </div>
                            <div class="card-body od-card-body">
                                <div class="od-action-block">
                                    <label class="od-action-label" for="status">
                                        <base-icon name="CheckCircle" width="16" height="16" class="me-2" />
                                        {{ __('order_status', 'Order Status') }}
                                    </label>
                                    <!-- Only the allowed next status can be set: a "next step" card for each (normally one). -->
                                    <OrderStatusAction :current-label="getStatusLabelById(order.active_status)"
                                        :options="$can('self_pickup_order_update') ? nextStatusOptions : []"
                                        :locked="statusLocked" :locked-note="statusLockedNote"
                                        :busy="busyKey === 'order'" :busy-id="order_status_id"
                                        @select="id => { order_status_id = id; updateStatus(); }" />
                                </div>
                            </div>
                        </div>

                        <!-- Customer Details -->
                        <div class="card od-card">
                            <div class="od-card-header">
                                <h5 class="od-card-title">
                                    <base-icon name="User" width="18" height="18" class="me-2" />
                                    {{ __('customer_details', 'Customer Details') }}
                                </h5>
                            </div>
                            <div class="card-body od-card-body text-start">
                                <div class="od-person">
                                    <div class="avatar-box od-avatar od-avatar--soft">
                                        {{ order.user_name ? order.user_name.charAt(0).toUpperCase() : 'U' }}
                                    </div>
                                    <div class="text-start od-person-text">
                                        <div class="od-person-name">{{ order.user_name }}</div>
                                        <div class="od-person-sub" v-if="order.user_created_at">{{ __('Customer Joined') || 'Customer Joined' }}:
                                            <span class="od-person-strong">{{ formatDate(order.user_created_at) }}</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="od-divider"></div>
                                <div class="od-info-row">
                                    <div class="od-info-label">
                                        <base-icon name="Envelope" width="16" height="16" class="me-2" />
                                        {{ __('Email Address') || 'Email Address' }}</div>
                                    <div class="od-info-value">
                                        <a v-if="order.user_email" class="od-contact-link" :href="'mailto:' + order.user_email">{{ order.user_email }}</a>
                                    </div>
                                </div>
                                <div class="od-info-row mb-0">
                                    <div class="od-info-label">
                                        <base-icon name="Phone" width="16" height="16" class="me-2" />
                                        {{ __('Phone Number') || 'Phone Number' }}</div>
                                    <div class="od-info-value">
                                        <a v-if="order.user_mobile" class="od-contact-link" :href="customerTel">{{ $filters.mobileMask(order.user_mobile) }}</a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Business details on the invoice (order copy; admin may correct until the invoice is issued) -->
                        <!-- Promo cashback: status, release date; "redeemed early" = returns closed on this order -->
                        <order-cashback-card :cashback="cashback" />
                        <order-business-details-card :order-id="id" :details="business.details" :locked="business.locked"
                            :editable="business.editable" :label="business.label" @updated="onBusinessUpdated" />

                        <!-- Internal staff notes + status / change history (same card as the doorstep order view) -->
                        <order-staff-activity-card v-if="showStaffActivity" :order-id="order.id" :seller="isSellerPanel"
                            :can-write="isSellerPanel ? $sellerCan('order_update') : $can('order_update')"
                            :version="staffActivityVersion" />


                    </div>
                </div>
            </div>
            <b-modal v-model="itemModalShow" v-bind:no-footer="true" :title="__('order_item_details')">
                <b-container fluid>
                    <div class="row">
                        <ul class="list-group">
                            <li class="list-group-item"><b>{{ __('name') }} :- </b>{{ item.product_name + " (" +
                                item.variant_name +
                                ")" }}</li>
                            <li class="list-group-item capitalize" v-if="item.active_status">
                                <b>{{ __('status') }} :- </b>{{ getDisplayName(item.status_name_translation) ||
                                    item.status_name }}
                            </li>
                            <li class="list-group-item">
                                <span><b>{{ __('product_id') }} :- </b>{{ item.product_id }}</span>
                                <router-link v-if="item.product_id" :to="viewProductRoute" v-b-tooltip.hover :title="__('view', 'View')"
                                    class="figma-action-btn float-end">
                                    <i class="bi bi-eye"></i>
                                </router-link>
                            </li>
                            <li class="list-group-item"
                                v-if="item.seller_name || getDisplayName(item.seller_name_translation)">
                                <b>{{ __('seller_name') }} :- </b>{{ getDisplayName(item.seller_name_translation) ||
                                    item.seller_name }}
                            </li>
                            <li class="list-group-item"><b>{{ __('user_name') }} :- </b>{{ item.user_name }}</li>
                            <li class="list-group-item"><b>{{ __('variant_id') }} :- </b>{{ item.product_variant_id }}
                            </li>
                            <li class="list-group-item"><b>{{ __('quantity') }} :- </b>{{ item.quantity }}</li>
                            <li class="list-group-item" v-if="itemHasDiscount(item)"><b>{{ __('original_price', 'Original price') }} ( {{ $currency }} ) :- </b>{{ money(item.price) }}</li>
                            <li class="list-group-item"><b>{{ __('selling_price', 'Selling price') }} ( {{ $currency }} ) :- </b>{{ money(sellingUnitPrice(item)) }} <span class="text-muted small">({{ __('incl_tax', 'incl. tax') }} {{ money(item.tax_amount) }}, {{ Number(item.tax_percentage) || 0 }}%)</span></li>
                            <li class="list-group-item"><b>{{ __('subtotal') }} ( {{ $currency }} ) :- </b>{{ money(chargedUnitPrice(item)) }} &times; {{ item.quantity }} = {{ money(item.sub_total) }}</li>
                            <li class="list-group-item">
                                <a class=" col-sm-12 btn btn-success"
                                    :href="whatsappMessageLink(order.country_code, order.mobile, order.user_name, order.id, item.id)"
                                    target="_blank" :title="__('send_whatsapp_notification', 'Send Whatsapp Notification')">
                                    <i class="fab fa-whatsapp"></i>
                                </a>
                            </li>
                        </ul>
                    </div>
                </b-container>
            </b-modal>

        </div>
    </div>
</template>
<script>
import OrderBusinessDetailsCard from '../../components/OrderBusinessDetailsCard.vue';
import OrderCashbackCard from '../../components/OrderCashbackCard.vue';
import { defineAsyncComponent } from 'vue';
const OrderStaffActivityCard = defineAsyncComponent(() => import('../../components/Orders/OrderStaffActivityCard.vue'));
import axios from "axios";
import { orderItemPriceMethods } from "../../utils/orderItemPrice";
import OrderStatusAction from "../../components/Orders/OrderStatusAction.vue";
import Auth from '../../Auth.js';
import PanelContext from '../../mixins/PanelContext';
import { readOrderNav, orderNavPosition, formatOrderDateTime, formatOrderDate, isTypingTarget } from './orderNav.js';
import OrderDocButton from '../../components/Orders/OrderDocButton.vue';

export default {
    // Panel (admin / seller / delivery boy) from the URL, not the role name: staff have their own role names.
    mixins: [PanelContext],
    components: { OrderStatusAction, OrderBusinessDetailsCard, OrderCashbackCard, OrderStaffActivityCard, OrderDocButton },
    data: function () {
        return {
            login_user: Auth.user,
            business: { details: null, locked: false, editable: false, label: 'GSTIN' },
            cashback: null,

            isLoading: false,
            isLoadingOrder: true, // first fetch of the order: show the page skeleton
            isLoadingUstatus: false,
            busyKey: null, // 'order' or 'item-<id>': only that button shows the spinner
            isLoadingCancel: false,

            id: null,
            order: [],
            order_items: [],
            pickup_date: null,

            discount_in_rupees: 0,
            whatsapp_message: "",

            order_status_id: "",
            // Next statuses the server allows (OrderStatusList::allowedNextStatuses); empty = locked.
            allowedStatuses: [],

            selectedItems: [],
            select: '',
            all_select: false,

            statuses: '',
            status_id: '',

            itemModalShow: false,
            item: '',
            userRole: '',
            order: {
                order_id: '',
            },
            // Prev / Next: { ids, list } saved by the self-pickup list (sessionStorage 'selfPickupNav')
            navList: null,
        }

    },
    computed: {
        isSellerPanel() {
            return this.$route.path.startsWith('/seller/');
        },
        showStaffActivity() {
            if (!this.order || !this.order.id) return false;
            return this.isSellerPanel ? this.$sellerCan('order_list') : this.$can('order_list');
        },
        /** Changes when the order or one of its items changes status, so the history tab reloads. */
        staffActivityVersion() {
            const o = this.order || {};
            return String(o.active_status || '') + '|' + (this.order_items || []).map(i => i.id + ':' + i.active_status).join(',');
        },
        // Only the next status of Pending > Ready for Pickup > Picked Up; none once picked up / cancelled / returned.
        nextStatusOptions() {
            const allowed = (this.allowedStatuses || []).map(Number);
            return (this.statuses || [])
                .filter(s => allowed.includes(Number(s.id)))
                .map(s => ({ id: s.id, name: this.getStatusDisplayName(s) }));
        },
        statusLocked() {
            return !this.isLoadingOrder && (this.allowedStatuses || []).length === 0;
        },
        statusLockedNote() {
            const st = Number((this.order || {}).active_status);
            if (st === 1) return __('order_status_locked_payment_pending', 'The status can change once the payment is received.');
            return __('order_status_locked_final', 'This order is completed; its status can no longer be changed.');
        },
        isSellerRole() {
            return this.isSellerPanel;
        },
        isAdmin() {
            return this.isAdminPanel;
        },
        sellerName() {
            const first = (this.order_items || [])[0];
            return first ? (this.getDisplayName(first.seller_name_translation) || first.seller_name) : '';
        },
        paymentMethodLabel() {
            const pm = this.order && this.order.payment_method;
            if (!pm || typeof pm !== 'string') return '';
            const key = 'txn_type_' + pm.toLowerCase();
            const translated = this.__(key);
            if (translated && translated !== key) return translated;
            return pm.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
        },
        totalQuantity() {
            return (this.order_items || []).reduce((sum, item) => sum + (parseInt(item.quantity, 10) || 0), 0);
        },
        activeOrderItems() {
            return (this.order_items || []).filter(item => Number(item.active_status) !== 7);
        },
        activeSubtotal() {
            return this.activeOrderItems.reduce((sum, item) => sum + parseFloat(item.sub_total || 0), 0);
        },
        activeAddonTotal() {
            return this.activeOrderItems.reduce((sum, item) => sum + (parseFloat(item.addon_price || 0) * (item.quantity || 1)), 0);
        },
        customerTel() {
            const o = this.order || {};
            if (!o.user_mobile) return '';
            const cc = o.user_country_code ? String(o.user_country_code).replace(/[^0-9]/g, '') : '';
            return 'tel:' + (cc ? '+' + cc : '') + String(o.user_mobile).replace(/\s+/g, '');
        },
        // Pickup flow Pending -> Ready for Pickup -> Picked Up, plus Cancelled / Returned (same as ViewOrder).
        trackerSteps() {
            const o = this.order || {};
            const current = Number(o.active_status) || 0;
            if (!current) return [];
            const flow = [9, 10, 11];
            const icons = { 9: 'fas fa-clock', 10: 'fas fa-store', 11: 'fas fa-hand-holding' };
            let currentIdx = flow.indexOf(current);
            if (current === 8) currentIdx = flow.length; // returned => the pickup flow was completed
            const steps = flow.map((id, i) => {
                let state = 'upcoming';
                if (current !== 7 && currentIdx > -1) {
                    if (i < currentIdx) state = 'done';
                    else if (i === currentIdx) state = id === 11 ? 'done' : 'current';
                }
                return {
                    key: 's' + id,
                    id,
                    label: this.getStatusLabelById(id),
                    icon: icons[id],
                    state,
                    time: (i === 0 && state !== 'upcoming') ? formatOrderDateTime(o.orders_created_at) : '',
                };
            });
            if (current === 7 || current === 8) {
                steps.push({
                    key: 's' + current,
                    id: current,
                    label: this.getStatusLabelById(current),
                    icon: current === 7 ? 'fas fa-times' : 'fas fa-undo',
                    state: current === 7 ? 'error' : 'warn',
                    time: '',
                });
            }
            return steps;
        },
        ordersListPath() {
            if (this.navList && this.navList.list) return this.navList.list;
            return this.isSellerPanel ? '/seller/self_pickup_orders' : '/self_pickup_orders';
        },
        orderNav() {
            return orderNavPosition(this.navList, (this.order && (this.order.order_id || this.order.id)) || this.id);
        },
        viewProductRoute() {
            const name = this.pick({ admin: 'ViewProduct', seller: 'SellerViewProduct', delivery_boy: 'DeliveryBoyViewProduct' });
            return { name, params: { id: this.item.product_id } };
        },
    },
    watch: {
        // Prev / Next reuse this page: load the other order (the page shows its skeleton meanwhile).
        '$route.params.id'(val) {
            if (!val || String(val) === String(this.id)) return;
            this.id = val;
            this.order = {};
            this.order_items = [];
            this.pickup_date = null;
            this.order_status_id = '';
            this.allowedStatuses = [];
            this.isLoadingOrder = true;
            this.navList = readOrderNav('selfPickupNav');
            this.getOrder();
        },
    },
    mounted() {
        window.addEventListener('keydown', this.onNavKey);
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.onNavKey);
    },
    created: function () {
        this.id = this.$route.params.id;
        this.navList = readOrderNav('selfPickupNav');
        if (this.id) {
            this.getSelfPickupOrderStatus();
            this.getOrder();
        }
        if (this.order.discount > 0) {
            let discounted_amount = this.order.total * this.order.discount / 100;
            let remaining_final = this.order.total - discounted_amount;
            this.discount_in_rupees = this.order.total - remaining_final;
        }

    },
    methods: {
        onBusinessUpdated(data) {
            this.business.details = data.business_details || null;
            this.cashback = data.cashback || null;
            this.business.locked = Number(data.business_details_locked) === 1;
            this.business.editable = !this.business.locked;
        },
        ...orderItemPriceMethods,
        // Payable total: remaining_final is set when the order is placed and updated after cancels/returns;
        // older or imported orders have it empty, so fall back to final_total (what it starts as).
        payableTotal(order) {
            if (!order) return '';
            const r = order.remaining_final;
            return (r === null || r === undefined || r === '') ? (order.final_total ?? '') : r;
        },
        tr(key, fallback) {
            const v = this.__(key);
            return (v && v !== key) ? v : fallback;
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
        getStatusBadgeClass(statusId) {
            const classMap = {
                1: 'status-pending', 2: 'status-received', 3: 'status-processed', 4: 'status-shipped',
                5: 'status-outfordelivery', 6: 'status-delivered', 7: 'status-cancelled', 8: 'status-returned',
                9: 'status-pending', 10: 'status-processed', 11: 'status-delivered',
            };
            return classMap[Number(statusId)] || 'status-default';
        },
        getDisplayName(name) {
            if (name == null) return '';
            if (typeof name === 'string') return name;
            if (typeof name === 'object' && !Array.isArray(name)) {
                if ('name' in name && 'lang' in name) return String(name.name || '').trim();
                const appLocale = window.appLocale || window.localStorage.getItem('lang') || 'en';
                const forLocale = name[appLocale];
                if (forLocale != null && String(forLocale).trim() !== '') return String(forLocale).trim();
                const firstNonEmpty = Object.values(name).find(val => val != null && String(val).trim() !== '');
                return firstNonEmpty != null ? String(firstNonEmpty).trim() : '';
            }
            return '';
        },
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
        getSelfPickupOrderStatus: function () {
            let vm = this;
            axios.get(this.$apiUrl + '/order_statuses/self_pickup').then((response) => {

                this.isLoading = false
                let data = response.data;
                const statusesToRemoveIds = [7, 8];
                this.statuses = data.data.filter(status => !statusesToRemoveIds.includes(status.id));
            }).catch(error => {
                vm.isLoading = false;
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        },
        // Shared formats: date 'DD MMM YYYY', date-time 'DD MMM YYYY, hh:mm A'.
        formatDate(dateTime) {
            return formatOrderDate(dateTime) || __('n_a', 'N/A');
        },
        fmtDateTime(v) {
            return formatOrderDateTime(v);
        },
        goToOrder(id) {
            if (!id || String(id) === String(this.id)) return;
            this.$router.push({ name: this.$route.name, params: { id } });
        },
        // Alt+Left / Alt+Right: previous / next order of the saved list (not while typing).
        onNavKey(e) {
            if (!e.altKey || e.ctrlKey || e.metaKey || !this.orderNav) return;
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            if (isTypingTarget(e.target)) return;
            const target = e.key === 'ArrowLeft' ? this.orderNav.prev : this.orderNav.next;
            if (!target) return;
            e.preventDefault();
            this.goToOrder(target);
        },
        getOrder() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/orders/view/' + this.id)
                .then((response) => {
                    this.isLoading = false
                    this.isLoadingOrder = false;
                    let data = response.data;
                    if (data.status === 1) {
                        this.order = response.data.data.order;
                        this.order_items = response.data.data.order_items;

                        this.pickup_date = response.data.data.pickup_date;

                        this.allowedStatuses = response.data.data.allowed_statuses || [];
                        this.business = {
                            details: response.data.data.business_details || null,
                            locked: Number(response.data.data.business_details_locked) === 1,
                            editable: Number(response.data.data.business_details_editable) === 1,
                            label: response.data.data.business_tax_id_label || 'GSTIN',
                        };
                        // Preselect the next status when there is only one choice.
                        this.order_status_id = this.allowedStatuses.length === 1 ? this.allowedStatuses[0] : "";

                    } else {
                        this.showError(data.message);
                        setTimeout(() => {
                            this.$router.back();
                        }, 1000);
                    }
                }).catch(error => {
                    this.isLoading = false;
                    this.isLoadingOrder = false;
                    if (error.request.statusText) {
                        this.showError(error.request.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    }
                });
        },

        sendInfo(item) {
            this.item = item;
            this.itemModalShow = true;
        },


        whatsappMessageLink(country_code, mobile, user_name, order_id, item_id) {
            return "https://api.whatsapp.com/send?phone=+" + country_code + " " + mobile + "&text=" + __('whatsapp_order_item_message', { user_name: user_name, order_id: order_id, item_id: item_id });
        },
        updateStatus(item = null, statusId = null) {
            let vm = this;

            const isItemReturn = item !== null && statusId !== null;
            const isOrderStatusUpdate = !isItemReturn && this.order_status_id !== ''
                && (this.allowedStatuses || []).map(Number).includes(Number(this.order_status_id));

            if (!isItemReturn && !isOrderStatusUpdate) {
                this.showWarning(__('please_select_a_status', 'Please select a status!'));
                return;
            }

            let confirmTitle, confirmText, confirmButtonText;
            if (isItemReturn) {
                confirmTitle = this.__('return_product') !== 'return_product' ? this.__('return_product') : "Return Product";
                confirmText = (this.__('are_you_sure_you_want_to_return') !== 'are_you_sure_you_want_to_return' ? this.__('are_you_sure_you_want_to_return') : 'Are you sure you want to return') + ` "${item.product_name}"?`;
                confirmButtonText = this.__('yes_return') !== 'yes_return' ? this.__('yes_return') : "Yes, Return";
            } else {
                confirmTitle = __('update_order_status', 'Update order status');
                confirmText = __('change_order_status_confirm', 'Change order #:id status to :status?')
                    .split(':id').join(this.order.id || this.id)
                    .split(':status').join(this.getStatusLabelById(this.order_status_id));
                confirmButtonText = this.__('yes_sure');
            }

            this.$swal.fire({
                title: confirmTitle,
                text: confirmText,
                confirmButtonText: confirmButtonText,
                cancelButtonText: this.__('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-primary-500)',
                            }).then(result => {
                if (result.value) {
                    this.isLoadingUstatus = true
                    this.busyKey = isItemReturn ? 'item-' + item.id : 'order';

                    let postData, apiUrl;

                    if (isItemReturn) {
                        postData = {
                            order_id: this.id,
                            order_item_id: item.id,
                            status_id: statusId,
                        };
                    } else {
                        postData = {
                            order_id: this.id,
                            status_id: this.order_status_id
                        };
                    }
                    apiUrl = this.$apiUrl + '/orders/update_self_pickup_status';

                    axios.post(apiUrl, postData).then((response) => {
                        this.isLoadingUstatus = false
                        this.busyKey = null;
                        let data = response.data;
                        if (data.status === 1) {
                            if (isOrderStatusUpdate) {
                                this.order_status_id = '';
                            }
                            this.getOrder();
                            this.showMessage("success", data.message);
                            setTimeout(
                                function () {
                                    vm.$swal.close();
                                }, 2000);
                        } else {
                            vm.showError(data.message);
                            vm.isLoadingUstatus = false;
                            vm.busyKey = null;
                        }
                    }).catch(error => {
                        vm.isLoadingUstatus = false;
                        vm.busyKey = null;
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    });
                }
            });
        },

        getPickupAddress(pickupAddress) {
            if (!pickupAddress) return __('not_specified', 'Not specified');

            try {
                let addressData;
                if (typeof pickupAddress === 'string') {
                    addressData = JSON.parse(pickupAddress);
                } else if (typeof pickupAddress === 'object') {
                    addressData = pickupAddress;
                } else {
                    return __('not_specified', 'Not specified');
                }

                if (addressData && addressData.pickup_store_address) {
                    return addressData.pickup_store_address;
                }

                return __('not_specified', 'Not specified');
            } catch (e) {
                return __('not_specified', 'Not specified');
            }
        },
        getPickupTimings(pickupAddress) {
            if (!pickupAddress) return __('not_specified', 'Not specified');

            try {
                let addressData;
                if (typeof pickupAddress === 'string') {
                    addressData = JSON.parse(pickupAddress);
                } else if (typeof pickupAddress === 'object') {
                    addressData = pickupAddress;
                } else {
                    return __('not_specified', 'Not specified');
                }

                if (addressData && addressData.opening_time && addressData.closing_time) {
                    return `${addressData.opening_time} - ${addressData.closing_time}`;
                }

                return __('not_specified', 'Not specified');
            } catch (e) {
                return __('not_specified', 'Not specified');
            }
        },

        allSelectCheckBox() {
            if (this.all_select == false) {
                this.all_select = true
                this.order_items.forEach(item => {
                    this.selectedItems.push(item.id)
                });
            } else {
                this.all_select = false
                this.selectedItems = []
            }
        },
        selectCheckBox() {
            let uniqueSelectedItems = [...new Set(this.selectedItems)];
            if (this.order_items.length === uniqueSelectedItems.length) {
                this.all_select = true
            } else {
                this.all_select = false
            }
        },
        updateItemsStatus() {
            let vm = this;
            let uniqueSelectedItems = [...new Set(this.selectedItems)];
            if (uniqueSelectedItems.length !== 0) {
                this.$swal.fire({
                    title: this.__('are_you_sure'),
                    text: this.__('you_want_be_able_to_revert_this'),
                    confirmButtonText: this.__('yes_sure'),
                    cancelButtonText: this.__('cancel'),
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: 'var(--theme-error-500)',
                                    }).then(result => {
                    if (result.value) {
                        let ids = uniqueSelectedItems.toString();
                        this.isLoading = true
                        let postData = {
                            ids: ids,
                            status_id: this.status_id
                        }
                        axios.post(this.$apiUrl + '/orders/update_items_status', postData).then((response) => {
                            this.isLoading = false
                            let data = response.data;
                            if (data.status === 1) {

                                this.getOrder();
                                this.status_id = '';
                                this.selectedItems = [];
                                this.all_select = false;
                                this.showMessage("success", data.message);
                                setTimeout(
                                    function () {
                                        vm.$swal.close();
                                    }, 2000);
                            } else {
                                vm.showError(data.message);
                                vm.isLoading = false;
                            }
                        }).catch(error => {
                            vm.isLoading = false;
                            this.showError(__('something_went_wrong', 'Something went wrong!'));
                        });
                    }
                });
            } else {
                this.showWarning(__('select_at_least_one_record', 'Select at least one record!'));
            }
        },
        getAdditionalChargesTotal(charges) {
            if (!charges || !Array.isArray(charges)) return 0;
            return charges.reduce((total, charge) => total + (parseFloat(charge.amount) || 0), 0).toFixed(2);
        },
        canReturnProduct(item) {

            if (!item.return_status || item.return_status != 1) {
                return false;
            }

            if (item.active_status == 8 || item.active_status == 7) {
                return false;
            }

            if (this.order.active_status != 11) {
                return false;
            }

            if (item.return_days && item.return_days > 0) {

                const pickupDate = this.getPickupDate();
                if (pickupDate) {
                    const today = new Date();
                    const daysSincePickup = Math.floor((today - pickupDate) / (1000 * 60 * 60 * 24));
                    if (daysSincePickup > item.return_days) {
                        return false;
                    }
                }
            }

            return true;
        },
        getPickupDate() {

            if (this.pickup_date) {
                return new Date(this.pickup_date);
            }
            return new Date(this.order.updated_at);
        },
        canCancelItem(item) {
            // 6=delivered, 7=cancelled, 8=returned, 11=selfPickupPicked
            return item.active_status != 6 && item.active_status != 7 && item.active_status != 8
                && item.active_status != 11;
        },
        cancelOrderItem(item) {
            this.$swal.fire({
                title: this.__('are_you_sure'),
                input: 'textarea',
                inputLabel: this.__('cancellation_reason'),
                inputPlaceholder: this.__('enter_cancellation_reason'),
                showCancelButton: true,
                confirmButtonText: this.__('yes_sure'),
                cancelButtonText: this.__('no'),
                confirmButtonColor: 'var(--theme-error-500)',
                                icon: 'warning',
                inputValidator: (value) => {
                    if (!value || !value.trim()) {
                        return this.__('cancellation_reason') + ' ' + this.__('is_required');
                    }
                },
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !this.$swal.isLoading(),
                preConfirm: (reason) => {
                    let postData = {
                        order_item_id: item.id,
                        cancellation_reason: reason,
                    };
                    return axios.post(this.$apiUrl + '/orders/cancel_order_item', postData)
                        .then((response) => {
                            return response.data;
                        }).catch(error => {
                            this.$swal.showValidationMessage(__('something_went_wrong', 'Something went wrong!'));
                        });
                },
            }).then(result => {
                if (result.isConfirmed) {
                    let data = result.value;
                    if (data.status === 1) {
                        this.getOrder();
                        this.showMessage("success", data.message);
                    } else {
                        this.showError(data.message);
                    }
                }
            });
        }
    }
};
</script>
<style scoped src="./order-details.css"></style>

<style scoped>
/* Prev / Next through the saved list */
.od-order-nav {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-inline-start: 4px;
}
.od-order-nav__btn {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    min-height: 32px;
}
.od-order-nav__pos {
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-text-muted);
    white-space: nowrap;
}
:global(body.theme-dark) .od-order-nav .od-order-nav__pos { color: var(--ui-text-muted) !important; }
@media (max-width: 575.98px) {
    .od-order-nav { width: 100%; margin-inline-start: 0; }
    .od-order-nav__btn span { display: none; }
}

/* Theme-aware avatar circle and store-timings value */
.od-avatar--soft { background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border); }
.delivery-time-box .od-delivery-time-value { color: var(--ui-heading); }
:global(body.theme-dark) .delivery-time-box .od-delivery-time-value { color: var(--ui-heading) !important; }

/* Per-item actions (view details / return / cancel) - the only element ViewOrder does not have. */
.od-row-actions {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    flex-wrap: nowrap;
}
</style>
