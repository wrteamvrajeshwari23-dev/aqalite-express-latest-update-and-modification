<template>
    <div>
        <page-header :title="__('order_details')" spacing="mb-4 view_order"
            :home-to="isSellerRoute ? '/seller/dashboard' : (isDeliveryBoyRoute ? '/delivery_boy/dashboard' : '/dashboard')"
            :crumbs="[{ label: __('orders'), to: ordersListPath }]" />

        <skeleton-ghost v-if="isLoadingOrder && !(order && order.id)" name="order-details">
            <skeleton-page variant="detail" :heading="false"></skeleton-page>
        </skeleton-ghost>
        <div v-else-if="order" class="order-details-wrapper od-page" :class="{ 'od-page--rider-bar': showRiderBar }" v-skeleton-source="'order-details'">
            <!-- Delivery boy: what to collect at the door, before anything else -->
            <div v-if="isRiderView" class="od-collect-banner mb-3" :class="isCodOrder(order) ? 'od-collect-banner--cod' : 'od-collect-banner--prepaid'" role="status">
                <i :class="isCodOrder(order) ? 'bi bi-cash-stack' : 'bi bi-check2-circle'" aria-hidden="true"></i>
                <span class="od-collect-banner__text">{{ riderCollectText }}</span>
            </div>
            <!-- 1. Order header strip: ID + status pills + meta + actions -->
            <div class="mb-4 order-header-card">
                <div class="od-header-top">
                    <div class="d-flex flex-wrap align-items-center gap-2 od-head-title">
                        <h2 class="figma-text-xl-semibold od-order-id mb-0">
                            {{ __('Order', 'Order') }} #{{ order.id }}</h2>
                        <span class="figma-status-pill" :class="getStatusBadgeClass(order.active_status)">
                            {{ getStatusLabelById(order.active_status) }}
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
                    <div class="od-head-actions">
                        <!-- Chat about this order (CHAT_RELATIONS.md): each panel sees the chats it may open. -->
                        <b-dropdown v-if="chatLinks.length" variant="outline-primary" class="od-chat-menu" :text="__('chat', 'Chat')">
                            <b-dropdown-item v-for="l in chatLinks" :key="l.key" :to="l.to"><i :class="l.icon" class="me-2"></i>{{ l.label }}</b-dropdown-item>
                        </b-dropdown>
                        <!-- Invoice / delivery receipt: the current PDF, downloaded or sent straight to the print dialog -->
                        <order-doc-button v-if="id" :label="__('invoice', 'Invoice')" icon="bi bi-receipt" path="/orders/invoice_download"
                            :order-id="id" file-prefix="invoice-" />
                        <order-doc-button v-if="id" :label="__('delivery_receipt', 'Delivery Receipt')" icon="bi bi-truck" :path="receiptPath"
                            :order-id="id" file-prefix="Delivery-Receipt-" />
                    </div>
                </div>

                <!-- Meta (Date, Seller, Payment method, Order type) -->
                <div class="order-meta-bar">
                    <div class="order-meta-date">
                        <i class="far fa-calendar-alt"></i>
                        <span class="od-meta-label">{{ __('date') }} :</span>
                        <span class="od-meta-value">{{ fmtDateTime(order.orders_created_at) }}</span>
                    </div>
                    <div class="order-meta-seller" v-if="order_items && order_items.length > 0">
                        <i class="fas fa-store"></i>
                        <span class="od-meta-label">{{ __('seller') }} :</span>
                        <template v-for="(s, i) in orderSellers" :key="s.id">
                            <router-link v-if="isAdminPanel"
                                class="od-seller-link" :to="{ name: 'EditSeller', params: { id: s.id } }">
                                {{ s.name }}
                                <i class="fa fa-external-link-alt"></i>
                            </router-link>
                            <span v-else class="od-meta-value"
                                :class="isDeliveryBoyPanel ? 'db-panel-seller-name' : 'normal-seller-name'">
                                {{ s.name }}
                            </span>
                            <span v-if="i < orderSellers.length - 1" class="od-meta-label">,</span>
                        </template>
                    </div>
                    <div class="order-meta-date" v-if="paymentMethodLabel">
                        <i class="far fa-credit-card"></i>
                        <span class="od-meta-label">{{ __('payment_method') }} :</span>
                        <span class="od-meta-value">{{ paymentMethodLabel }}</span>
                    </div>
                    <div class="order-meta-date" v-if="orderTypeLabel">
                        <i class="fas fa-truck"></i>
                        <span class="od-meta-label">{{ tr('delivery_type', 'Delivery Type') }} :</span>
                        <span class="od-meta-value">{{ orderTypeLabel }}</span>
                    </div>
                </div>
            </div>

            <!-- 2. Order progress tracker -->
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
                        <div class="figma-kpi-icon-v2 bg-stat-orange od-tile-icon"><i :class="order.order_type === 'selfpickup' ? 'fas fa-store' : 'fas fa-truck'"></i></div>
                        <div class="od-tile-body">
                            <span class="od-tile-label">{{ hasDeliveryTime ? (__('Delivery Time & Date') || 'Delivery Time & Date') : tr('delivery_type', 'Delivery Type') }}</span>
                            <span class="od-tile-value od-tile-value--text">{{ hasDeliveryTime ? order.delivery_time : (orderTypeLabel || __('n_a', 'N/A')) }}</span>
                            <span v-if="hasDeliveryTime && orderTypeLabel" class="od-tile-sub">{{ orderTypeLabel }}</span>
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
                    <!-- Items Ordered Section -->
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
                                            <th v-if="isAdminPanel"
                                                class="text-center">
                                                {{ __('Action', 'Action') }}</th>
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
                                                        <div v-if="orderSellers.length > 1 && item.seller_name" class="od-product-sub">
                                                            {{ __('seller') }}: <bdi>{{ item.seller_name }}</bdi></div>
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
                                            <td v-if="isAdminPanel"
                                                class="text-center od-td-action">
                                                <span v-if="Number(item.active_status) === 7" class="od-item-cancelled">
                                                    {{ __('cancelled', 'Cancelled') }}
                                                </span>
                                                <button v-else-if="canCancelItem(item) && $sellerCan('order_update')" @click="cancelOrderItem(item)" class="btn p-0 d-inline-flex align-items-center justify-content-center cancel-item-btn" :aria-label="__('cancel_item', 'Cancel Item')">
                                                    <base-icon name="order cancel" width="12.5" height="12.5" useCurrentColor class="od-cancel-icon" />
                                                </button>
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
                                <div class="od-sum-row">
                                    <span>{{ __('Delivery Charges') || 'Delivery Charges' }}</span>
                                    <span class="od-sum-val" v-if="order.delivery_charge == 0">{{ __('Free', 'Free') }}</span>
                                    <span class="od-sum-val" v-else>{{ $currency }}{{ $money(order.delivery_charge) }}</span>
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

                    <!-- Delivery details sit under the billing summary so both columns end at a similar height -->
                    <div class="row g-3 od-left-extra">
                        <div class="d-flex" :class="(order.delivery_boy_name || getDisplayName(order.delivery_boy_name_translation)) ? 'col-md-6' : 'col-12'">
                            <div class="card od-card">
                                <div class="od-card-header">
                                    <h5 class="od-card-title">
                                        <base-icon name="MapPinLine" width="18" height="18" class="me-2" />
                                        {{ __('shipping_address', 'Shipping Address') }}
                                    </h5>
                                </div>
                                <div class="card-body od-card-body">
                                    <div class="d-flex align-items-center flex-wrap mb-2 gap-2">
                                        <span class="od-address-type">{{ addressTypeLabel }}</span>
                                    </div>
                                    <p class="od-address-text mb-0">
                                        {{ order.order_address }}
                                    </p>
                                    <a v-if="mapsUrl" :href="mapsUrl" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary od-map-btn mt-3">
                                        <i class="fas fa-map-marked-alt"></i> {{ tr('open_in_maps', 'Open in Maps') }}
                                    </a>
                                    <div class="delivery-time-box mt-3" v-if="hasDeliveryTime">
                                        <div class="od-delivery-time-label">
                                            {{ __('Delivery Time & Date') || 'Delivery Time & Date' }}</div>
                                        <div class="od-delivery-time-value">{{
                                            order.delivery_time }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 d-flex" v-if="order.delivery_boy_name || getDisplayName(order.delivery_boy_name_translation)">
                            <div class="card od-card"
                                v-if="order.delivery_boy_name || getDisplayName(order.delivery_boy_name_translation)">
                                <div class="od-card-header">
                                    <h5 class="od-card-title">
                                        <base-icon name="Vector (1)" width="18" height="18"
                                            :class="isDeliveryBoyPanel ? 'db-panel-truck-icon' : 'normal-truck-icon'"
                                            class="me-2" :use-current-color="true" />
                                        <span :class="isDeliveryBoyPanel ? 'db-panel-delivery-title' : 'normal-delivery-title'">{{
                                            __('delivery_partner_details', 'Delivery Partner Details') }}</span>
                                    </h5>
                                </div>
                                <div class="card-body od-card-body">
                                    <div class="od-person">
                                        <div class="avatar-box od-avatar od-avatar--soft rounded-circle">
                                            {{ order.delivery_boy_name ? order.delivery_boy_name.charAt(0).toUpperCase() : 'D' }}
                                        </div>
                                        <div class="text-start od-person-text">
                                            <div class="od-person-name">{{
                                                getDisplayName(order.delivery_boy_name_translation) || order.delivery_boy_name }}
                                            </div>
                                            <div class="od-person-sub">
                                                <a v-if="order.delivery_boy_mobile" class="od-contact-link od-contact-link--sub" :href="'tel:+' + order.delivery_boy_mobile">+{{ order.delivery_boy_mobile }}</a>
                                                <template v-else>+{{ order.delivery_boy_mobile }}</template>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="card od-card order-notes-card" v-if="order.order_note">
                                <div class="od-card-header">
                                    <h5 class="od-card-title">
                                        <i class="far fa-calendar-check me-2"></i>
                                        <span class="order-notes-title">{{ __('Customer Order Notes') || 'Customer Order Notes' }}</span>
                                    </h5>
                                </div>
                                <div class="card-body od-card-body">
                                    <div class="order-notes-box">
                                        <p class="mb-0 order-notes-text">
                                            {{ order.order_note }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Live map for the delivery boy while this order is Out For Delivery -->
                    <rider-live-map v-if="isDeliveryBoyRole && Number(order.active_status) === 5 && order.id"
                        :order-id="order.id"></rider-live-map>
                </div>

                <!-- Right Column (4) -->
                <div class="col-lg-4">
                    <!-- Actions: Order Status + Assign Delivery Partner (a seller user needs Orders "Edit") -->
                    <div class="card od-card od-actions-card" v-if="$sellerCan('order_update')">
                        <div class="od-card-header">
                            <h5 class="od-card-title">
                                <i class="fas fa-sliders-h me-2 text-primary od-title-fa"></i>
                                {{ __('actions') }}
                            </h5>
                        </div>
                        <div class="card-body od-card-body">
                            <div class="od-action-block" id="assign_partner_section">
                                <label class="od-action-label">
                                    <base-icon name="CheckCircle" width="16" height="16" class="me-2" />
                                    {{ __('order_status', 'Order Status') }}
                                </label>
                                <!-- Only the allowed next status can be set: a "next step" card for each (normally one). -->
                                <OrderStatusAction :current-label="getStatusLabelById(order.active_status)"
                                    :options="nextStatusOptions" :locked="statusLocked" :locked-note="statusLockedNote"
                                    :busy="isLoadingUstatus" :busy-id="order_status_id"
                                    @select="id => { order_status_id = id; updateStatus(); }" />
                            </div>
                            <div class="od-action-block" v-if="!isDeliveryBoyPanel">
                                <label class="od-action-label">
                                    <i class="fas fa-route me-2"></i>
                                    {{ __('delivery_method') }}
                                </label>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" id="dm_partner" value="delivery_boy"
                                        v-model="deliveryMode" :disabled="partnerOptionLocked" />
                                    <label class="form-check-label" for="dm_partner">{{ __('assign_delivery_partner') }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" id="dm_parcel" value="parcel"
                                        v-model="deliveryMode" :disabled="parcelOptionLocked" />
                                    <label class="form-check-label" for="dm_parcel">{{ __('external_parcel_courier') }}</label>
                                </div>
                                <!-- Shiprocket add-on: shown when Shiprocket is on for this order (the card below reports it) -->
                                <div class="form-check" v-if="srState.available">
                                    <input class="form-check-input" type="radio" id="dm_shiprocket" value="shiprocket"
                                        v-model="deliveryMode" :disabled="shiprocketOptionLocked" />
                                    <label class="form-check-label" for="dm_shiprocket">{{ __('shiprocket', 'Shiprocket') }}</label>
                                </div>
                                <small class="text-muted d-block mt-1" v-if="srState.booked">{{ __('delivery_locked_shiprocket_booked', 'A Shiprocket shipment is booked. Cancel it to use another delivery method.') }}</small>
                                <small class="text-muted d-block mt-1" v-else-if="parcelOptionLocked">{{ __('parcel_locked_partner_assigned') }}</small>
                                <small class="text-muted d-block mt-1" v-else-if="partnerOptionLocked">{{ __('partner_locked_parcel_in_use') }}</small>
                            </div>
                            <div class="od-action-block" v-if="!isDeliveryBoyPanel && deliveryMode === 'delivery_boy'">
                                <label class="od-action-label">
                                    <base-icon name="Vector (1)" width="16" height="16" class="me-2" />
                                    {{ __('assign_delivery_partner', 'Assign Delivery Partner') }}
                                </label>
                                <form @submit.prevent="assignDeliveryBoy" class="od-inline-form od-stack-form">
                                    <!-- On-duty riders first, then fewest open orders; off-duty riders greyed (still assignable) -->
                                    <AppSelect class="od-dboy-select" v-model="delivery_boy_id" :options="riderOptions"
                                        :placeholder="__('select_delivery_boy')" :disabled="partnerLocked">
                                        <template #option="{ option }">
                                            <span class="od-rider-opt" :class="{ 'is-off': option.off }">
                                                <span class="od-rider-opt__name">{{ option.name }}</span>
                                                <span class="od-rider-opt__meta">{{ option.meta }}</span>
                                            </span>
                                        </template>
                                    </AppSelect>
                                    <button type="submit" class="btn btn-primary od-form-btn"
                                        :disabled="partnerLocked || delivery_boy_id === '' || isLoadingDboy || Number(delivery_boy_id) === Number(order.delivery_boy_id)">
                                        {{ Number(order.delivery_boy_id) > 0 ? (__('change', 'Change')) : (__('assign', 'Assign')) }}
                                    </button>
                                </form>
                                <small class="text-muted d-block mt-1" v-if="partnerLocked">{{ __('delivery_partner_locked_for_status', 'The delivery partner can not be changed for an order with this status.') }}</small>
                                <small class="od-rider-hint d-block mt-1" v-else-if="selectedRider && selectedRider.meta">
                                    <i v-if="selectedRider.off" class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ selectedRider.off ? __('rider_off_duty_hint', 'Off duty: this rider may not see the order until they go on duty.') : selectedRider.meta }}
                                </small>
                            </div>
                            <div class="od-action-block" v-if="!isDeliveryBoyPanel && deliveryMode === 'parcel'">
                                <label class="od-action-label">
                                    <i class="fas fa-truck me-2"></i>
                                    {{ __('parcel_tracking') || 'Parcel Tracking' }}
                                </label>
                                <form @submit.prevent="saveParcelLink" class="od-stack-form">
                                    <input type="text" class="form-control mb-2" maxlength="191" v-model="parcel.courier_name"
                                        :placeholder="__('courier_name') || 'Courier name'" />
                                    <input type="text" class="form-control mb-2" maxlength="191" v-model="parcel.tracking_number"
                                        :placeholder="__('tracking_number') || 'Tracking number'" />
                                    <input type="url" class="form-control mb-2" maxlength="2048" v-model="parcel.tracking_url"
                                        :placeholder="__('tracking_link') || 'Tracking link (https://...)'" />
                                    <div class="d-flex flex-column gap-2">
                                        <button type="submit" class="btn btn-primary od-form-btn" :disabled="isLoadingParcel">
                                            {{ __('save') || 'Save' }}
                                        </button>
                                        <a v-if="isSafeTrackingUrl(order.tracking_url)" :href="order.tracking_url" target="_blank"
                                            rel="noopener noreferrer">{{ __('track_parcel') || 'Track parcel' }}</a>
                                    </div>
                                </form>
                            </div>
                            <uber-delivery-card v-if="id && !isDeliveryBoyRoute && !isDeliveryBoyRole" :order-id="id" @changed="getOrder" />
                            <!-- Delivery method "Shiprocket": book / track the courier shipment. Always mounted (hidden
                                 otherwise) so it can report whether Shiprocket is available and whether a shipment is booked. -->
                            <div class="od-action-block" v-if="id && !isDeliveryBoyRoute && !isDeliveryBoyRole"
                                v-show="deliveryMode === 'shiprocket' && srState.available">
                                <label class="od-action-label">
                                    <i class="fas fa-shipping-fast me-2" aria-hidden="true"></i>
                                    {{ __('shiprocket', 'Shiprocket') }}
                                </label>
                                <shiprocket-shipment-card embedded :order-id="id" :panel="isSellerRoute ? 'seller' : 'admin'"
                                    :currency="$currency" @changed="getOrder" @state="onShiprocketState" />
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
                                    <div class="od-person-sub">{{ __('Customer Joined') || 'Customer Joined' }}:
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
                                    <a v-if="customerTel" class="od-contact-link" :href="customerTel">{{ customerPhone }}</a>
                                    <span v-else>{{ order.user_mobile }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Business details on the invoice (order copy; admin may correct until the invoice is issued) -->
                    <!-- Promo cashback: status, release date; "redeemed early" = returns closed on this order -->
                    <order-cashback-card :cashback="cashback" />
                    <order-business-details-card :order-id="id" :details="business.details" :locked="business.locked"
                        :editable="business.editable" :label="business.label" @updated="onBusinessUpdated" />

                    <!-- Internal staff notes + status / change history (admin and seller panel; never customers) -->
                    <order-staff-activity-card v-if="showStaffActivity" :order-id="order.id" :seller="isSellerRoute"
                        :can-write="isSellerRoute ? $sellerCan('order_update') : $can('order_update')"
                        :version="statusVersion" />



                </div>
            </div>
        </div>
        <!-- Delivery boy / seller on a phone / tablet: Call (and Navigate for the rider) and the next status always within
             thumb reach. The next-status button runs the same updateStatus() as the Actions card (incl. the OTP prompt). -->
        <div v-if="showRiderBar" class="od-rider-bar" role="toolbar" :aria-label="__('delivery_actions', 'Delivery actions')">
            <a v-if="customerTel" :href="customerTel" class="btn btn-outline-primary od-rider-bar__btn" :aria-label="__('call', 'Call')">
                <i class="bi bi-telephone" aria-hidden="true"></i><span>{{ __('call', 'Call') }}</span>
            </a>
            <a v-if="mapsUrl && isRiderView" :href="mapsUrl" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary od-rider-bar__btn" :aria-label="__('navigate', 'Navigate')">
                <i class="bi bi-signpost-2" aria-hidden="true"></i><span>{{ __('navigate', 'Navigate') }}</span>
            </a>
            <button v-if="riderNextStatus" type="button" class="btn btn-primary od-rider-bar__btn od-rider-bar__next"
                :disabled="isLoadingUstatus" @click="order_status_id = riderNextStatus.id; updateStatus();">
                <b-spinner v-if="isLoadingUstatus" small></b-spinner>
                <i v-else :class="statusActionIcon(riderNextStatus.id)" aria-hidden="true"></i>
                <span>{{ statusActionLabel(riderNextStatus.id, riderNextStatus.name) }}</span>
            </button>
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
                            <b>{{ __('seller_name') }} :- </b>{{
                                getDisplayName(item.seller_name_translation) || item.seller_name }}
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
        <!-- Figma Cancel Order Item Modal -->
        <b-modal id="cancel-item-modal" ref="cancel-item-modal" size="md" centered no-header no-footer no-close-on-backdrop class="figma-cancel-modal-wrapper">
            <div class="figma-cancel-modal-content">
                <!-- Header -->
                <div class="figma-cancel-modal-header d-flex justify-content-between align-items-center">
                    <div class="d-flex flex-column text-start">
                        <span class="figma-cancel-title">{{ __('cancel') === 'cancel' ? 'Cancel' : __('cancel') }}</span>
                    </div>
                    <button type="button" class="figma-close-modal-btn" @click="closeCancelModal">
                        <base-icon name="order cancel" width="14" height="14" useCurrentColor />
                    </button>
                </div>
                
                <!-- Body -->
                <div class="figma-cancel-modal-body text-center">
                    <div class="figma-warning-icon-wrapper d-flex align-items-center justify-content-center mx-auto">
                        <base-icon name="warning" width="24" height="24" useCurrentColor />
                    </div>
                    
                    <div class="figma-cancel-info-block">
                        <h3 class="figma-cancel-heading">{{ __('cancel_this_item') === 'cancel_this_item' ? 'Cancel this item?' : __('cancel_this_item') }}</h3>
                        <p class="figma-cancel-description">{{ __('this_action_cannot_be_undone_please_provide_a_reason_for_cancelling_this_item_from_order') === 'this_action_cannot_be_undone_please_provide_a_reason_for_cancelling_this_item_from_order' ? 'This action cannot be undone. Please provide a reason for cancelling this item from order' : __('this_action_cannot_be_undone_please_provide_a_reason_for_cancelling_this_item_from_order') }}</p>
                    </div>
                    
                    <div class="figma-cancel-input-group w-100 text-start">
                        <label class="figma-cancel-input-label">{{ __('cancellation_reason') === 'cancellation_reason' ? 'Cancellation Reason' : __('cancellation_reason') }} <span class="text-danger">*</span></label>
                        <textarea v-model="cancellationReason" maxlength="500" class="form-control figma-cancel-textarea" :placeholder="__('eg_out_of_stock_and_etc') === 'eg_out_of_stock_and_etc' ? 'e.g. Out of stock' : __('eg_out_of_stock_and_etc')" rows="4"></textarea>
                        <span v-if="cancelModalError" class="text-danger small mt-1 d-block">{{ cancelModalError }}</span>
                    </div>
                </div>
                
                <!-- Footer -->
                <div class="figma-cancel-modal-footer">
                    <button type="button" class="btn btn-figma-keep" @click="closeCancelModal" :disabled="isLoadingCancel">
                        {{ __('keep_item') === 'keep_item' ? 'Keep Item' : __('keep_item') }}
                    </button>
                    <button type="button" class="btn btn-figma-confirm" @click="confirmCancelOrderItem" :disabled="isLoadingCancel">
                        <span v-if="!isLoadingCancel">{{ __('confirm_cancel') === 'confirm_cancel' ? 'Confirm Cancel' : __('confirm_cancel') }}</span>
                        <b-spinner v-else small variant="light"></b-spinner>
                    </button>
                </div>
            </div>
        </b-modal>

    </div>
</template>
<script>
import { broadcast } from '../../utils/tabSync';
import OrderBusinessDetailsCard from '../../components/OrderBusinessDetailsCard.vue';
import OrderCashbackCard from '../../components/OrderCashbackCard.vue';
import axios from "axios";
import { orderItemPriceMethods } from "../../utils/orderItemPrice";
import OrderStatusAction from "../../components/Orders/OrderStatusAction.vue";
import { orderStatusActionMethods } from "../../utils/orderStatusAction";
import Auth from '../../Auth.js';
import PanelContext from '../../mixins/PanelContext';
import RiderLiveMap from '../../components/RiderLiveMap.vue';
import ShiprocketShipmentCard from '../../components/ShiprocketShipmentCard.vue';
import UberDeliveryCard from '../../components/UberDeliveryCard.vue';
import { defineAsyncComponent } from 'vue';
import { orderPhone, orderTel, orderMapsUrl, isCodOrder } from '../../utils/orderContact.js';
import { readOrderNav, orderNavPosition, formatOrderDateTime, formatOrderDate, isTypingTarget } from './orderNav.js';
import OrderDocButton from '../../components/Orders/OrderDocButton.vue';

// Loaded in its own chunk: the order page does not grow and the card fetches nothing until it is in view.
const OrderStaffActivityCard = defineAsyncComponent(() => import('../../components/Orders/OrderStaffActivityCard.vue'));

export default {
    // Panel (admin / seller / delivery boy) from the URL, not the role name: staff have their own role names.
    mixins: [PanelContext],
    components: { OrderStatusAction, RiderLiveMap, ShiprocketShipmentCard, UberDeliveryCard, OrderBusinessDetailsCard, OrderCashbackCard, OrderStaffActivityCard, OrderDocButton },
    data: function () {
        return {
            login_user: Auth.user,
            business: { details: null, locked: false, editable: false, label: 'GSTIN' },
            cashback: null,

            isLoading: false,
            isLoadingDboy: false,
            isLoadingOrder: true, // first fetch of the order: show the page skeleton
            isLoadingUstatus: false,
            isLoadingParcel: false,
            deliveryMode: 'delivery_boy',
            // Shiprocket add-on state for this order (from the embedded Shiprocket block)
            srState: { available: false, booked: false },
            parcel: { courier_name: '', tracking_number: '', tracking_url: '' },
            isLoadingCancel: false,

            id: null,
            order: [],
            order_items: [],

            discount_in_rupees: 0,
            whatsapp_message: "",

            order_status_id: "",
            // Next statuses the server allows for this order (OrderStatusList::allowedNextStatuses); empty = locked.
            allowedStatuses: [],

            liveTrackingWatchId: null,
            liveTrackingLastSentAt: 0,

            selectedItems: [],
            select: '',
            all_select: false,

            statuses: '',
            status_id: '',

            deliveryBoys: '',
            delivery_boy_id: '',
            itemModalShow: false,
            item: '',
            userRole: '', // Change this based on the user's role
            order: {
                order_id: '', // Replace with the actual order ID
            },
            cancellationReason: '',
            cancelItem: null,
            cancelModalError: '',
            // Prev / Next: { ids, list } saved by the orders list (sessionStorage 'orderNav')
            navList: null,
        }

    },
    computed: {
        /** Chat links for this order, per panel: admin reads the order's chats; seller and rider open their own. */
        chatLinks() {
            const o = this.order || {};
            if (!o.id) return [];
            const tr = (k, f) => { const v = this.__(k); return v && v !== k ? v : f; };
            const hasRider = Number(o.delivery_boy_id) > 0;
            if (this.isSellerRoute) {
                if (!this.$sellerCan('seller_chat')) return [];
                return [
                    { key: 'c', to: '/seller/chat?with=customer&order_id=' + o.id, icon: 'fa fa-user', label: tr('chat_with_customer', 'Chat with customer') },
                    hasRider ? { key: 'd', to: '/seller/chat?with=delivery_boy&order_id=' + o.id, icon: 'fa fa-motorcycle', label: tr('chat_with_delivery_boy', 'Chat with delivery boy') } : null,
                ].filter(Boolean);
            }
            if (this.isDeliveryBoyRoute) {
                return [
                    { key: 'c', to: '/delivery_boy/chat?with=customer&order_id=' + o.id, icon: 'fa fa-user', label: tr('chat_with_customer', 'Chat with customer') },
                    { key: 's', to: '/delivery_boy/chat?with=seller&order_id=' + o.id, icon: 'fa fa-store', label: tr('chat_with_seller', 'Chat with seller') },
                ];
            }
            if (!this.$can('chat_list')) return [];
            return [
                { key: 'v', to: '/chat?order_id=' + o.id, icon: 'fa fa-comments', label: tr('view_order_chats', 'View chats of this order') },
                o.user_id ? { key: 'c', to: '/chat?with=customer&id=' + o.user_id, icon: 'fa fa-user', label: tr('chat_with_customer', 'Chat with customer') } : null,
            ].filter(Boolean);
        },
        // Every seller with an item in this order (more than one when One Seller Cart is off).
        orderSellers() {
            const list = new Map();
            (this.order_items || []).forEach(item => {
                const id = item.seller_id || this.order.seller_id;
                if (id && !list.has(id)) list.set(id, { id, name: item.seller_name });
            });
            return [...list.values()];
        },
        // Only the statuses the server allows next (forward only); none for final / payment-pending orders.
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
        // The server refuses a partner change for Payment Pending, Delivered, Cancelled and Returned orders.
        partnerLocked() {
            return [1, 6, 7, 8].includes(Number((this.order || {}).active_status));
        },
        hasParcelData() {
            const o = this.order || {};
            return !!(o.courier_name || o.tracking_number || o.tracking_url);
        },
        // Delivery partner and external parcel are alternatives: the option not in use is locked.
        // A booked Shiprocket shipment locks both (it also fills the order's tracking fields).
        partnerOptionLocked() {
            return this.hasParcelData || this.srState.booked;
        },
        parcelOptionLocked() {
            return Number((this.order || {}).delivery_boy_id) > 0 || this.srState.booked;
        },
        // Shiprocket: not with an assigned delivery partner or a hand-entered parcel.
        shiprocketOptionLocked() {
            return !this.srState.booked && (Number((this.order || {}).delivery_boy_id) > 0 || this.hasParcelData);
        },
        /** Staff notes / history card: admin staff with Orders "View", or the seller panel (seller user: Orders "View"). */
        showStaffActivity() {
            if (!this.order || !this.order.id || this.isDeliveryBoyRoute || this.isDeliveryBoyRole) return false;
            return this.isSellerRoute ? this.$sellerCan('order_list') : this.$can('order_list');
        },
        /** Changes when the order or one of its items changes status, so the history card reloads. */
        statusVersion() {
            const o = this.order || {};
            return String(o.active_status || '') + '|' + (this.order_items || []).map(i => i.id + ':' + i.active_status).join(',');
        },
        isSellerRoute() {
            return this.isSellerPanel;
        },
        isDeliveryBoyRole() {
            return this.isDeliveryBoyPanel;
        },
        isDeliveryBoyRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/delivery_boy/');
        },
        activeOrderItems() {
            return this.order_items.filter(item => Number(item.active_status) !== 7);
        },
        activeSubtotal() {
            return this.activeOrderItems.reduce((sum, item) => sum + parseFloat(item.sub_total || 0), 0);
        },
        activeAddonTotal() {
            return this.activeOrderItems.reduce((sum, item) => sum + (parseFloat(item.addon_price || 0) * (item.quantity || 1)), 0);
        },
        // Delivery receipt PDF: admin delivery boys print with the admin receipt settings, a seller's own fleet with
        // that seller's; the delivery boy panel has its own route.
        receiptPath() {
            return this.isDeliveryBoyRoute ? '/delivery_boy/delivery_receipt_download' : '/orders/delivery_receipt_download';
        },
        ordersListPath() {
            if (this.navList && this.navList.list) return this.navList.list;
            return this.isSellerRoute ? '/seller/orders' : (this.isDeliveryBoyRoute ? '/delivery_boy/orders' : '/orders');
        },
        // { index, total, prev, next } when this order is in the saved list; null hides the Prev / Next bar.
        orderNav() {
            return orderNavPosition(this.navList, (this.order && this.order.id) || this.id);
        },
        // Rider picker: on duty first, then fewest open orders; each option carries a short status line.
        riderOptions() {
            const rows = Array.isArray(this.deliveryBoys) ? this.deliveryBoys.slice() : [];
            const hasDuty = b => b.is_online !== undefined && b.is_online !== null;
            rows.sort((a, b) => {
                const ao = hasDuty(a) && !a.is_online ? 1 : 0;
                const bo = hasDuty(b) && !b.is_online ? 1 : 0;
                if (ao !== bo) return ao - bo;
                return (Number(a.pending_order_count) || 0) - (Number(b.pending_order_count) || 0);
            });
            return rows.map(b => {
                const off = hasDuty(b) && !b.is_online;
                const parts = [];
                if (hasDuty(b)) parts.push(off ? this.tr('off_duty', 'Off duty') : this.tr('on_duty', 'On duty'));
                const open = Number(b.pending_order_count) || 0;
                parts.push(open === 1 ? this.tr('one_open_order', '1 open order')
                    : this.tr('n_open_orders', ':count open orders').split(':count').join(open));
                if (b.cash_in_hand !== undefined && b.cash_in_hand !== null && Number(b.cash_in_hand) > 0) {
                    parts.push(this.tr('amount_cash', ':amount cash').split(':amount').join(this.$currency + this.$money(b.cash_in_hand)));
                }
                if (b.distance_km !== undefined && b.distance_km !== null) {
                    parts.push(this.tr('km_from_store', ':km km from store').split(':km').join(b.distance_km));
                }
                return { id: b.id, name: this.getDisplayName(b.name), meta: parts.join(' · '), off };
            });
        },
        selectedRider() {
            if (this.delivery_boy_id === '' || this.delivery_boy_id === null) return null;
            return this.riderOptions.find(o => Number(o.id) === Number(this.delivery_boy_id)) || null;
        },
        viewProductRoute() {
            const name = this.pick({ admin: 'ViewProduct', seller: 'SellerViewProduct', delivery_boy: 'DeliveryBoyViewProduct' });
            return { name, params: { id: this.item.product_id } };
        },
        // ----- Presentation helpers for the redesigned layout (no data/API changes) -----
        hasDeliveryTime() {
            const t = this.order && this.order.delivery_time;
            return !!(t && typeof t === 'string' && !t.includes('1970') && t.trim() !== '' && t !== 'N/A');
        },
        totalQuantity() {
            return (this.order_items || []).reduce((sum, item) => sum + (parseInt(item.quantity, 10) || 0), 0);
        },
        paymentMethodLabel() {
            const pm = this.order && this.order.payment_method;
            if (!pm || typeof pm !== 'string') return '';
            const key = 'txn_type_' + pm.toLowerCase();
            const translated = this.__(key);
            if (translated && translated !== key) return translated;
            return pm.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
        },
        orderTypeLabel() {
            const o = this.order || {};
            if (o.order_type === 'selfpickup') return this.__('self_pickup');
            if (o.slot_type === 'express') return this.__('express');
            if (o.order_type === 'doorstep') return this.tr('doorstep_delivery', 'Doorstep Delivery');
            return '';
        },
        // Shipping address heading: the saved address' type (Home / Work / Other) when the order has one, else neutral.
        // (`type` comes from the joined user_addresses row; only known address types are shown.)
        addressTypeLabel() {
            const t = String((this.order || {}).type || '').trim().toLowerCase();
            const known = { home: ['home_address', 'Home address'], work: ['work_address', 'Work address'], office: ['office_address', 'Office address'], other: ['other_address', 'Other address'] };
            const k = known[t];
            return k ? this.__(k[0], k[1]) : this.__('shipping_address', 'Shipping address');
        },
        // Sticky action bar below 992px (CSS hides it on desktop): the delivery boy panel, and the seller panel for a
        // user who may change the order (Call customer + next status).
        showRiderBar() {
            const o = this.order || {};
            if (!o.id) return false;
            if (this.isDeliveryBoyRoute || this.isDeliveryBoyRole) return !!(this.customerTel || this.mapsUrl || this.riderNextStatus);
            if (this.isSellerRoute && this.$sellerCan('order_update')) return !!(this.customerTel || this.riderNextStatus);
            return false;
        },
        riderNextStatus() {
            if (this.statusLocked) return null;
            return (this.nextStatusOptions || [])[0] || null;
        },
        // Call / Navigate: same number and maps link as the delivery order card (utils/orderContact.js).
        customerPhone() {
            return orderPhone(this.order);
        },
        customerTel() {
            return orderTel(this.order);
        },
        mapsUrl() {
            return orderMapsUrl(this.order);
        },
        isRiderView() {
            return !!(this.order && this.order.id) && (this.isDeliveryBoyRoute || this.isDeliveryBoyRole);
        },
        // What the rider collects at the door: the payable total in cash for COD, nothing for prepaid orders.
        riderCollectText() {
            const o = this.order || {};
            if (!isCodOrder(o)) return this.tr('prepaid_collect_nothing', 'Prepaid – collect nothing');
            return this.tr('collect_amount_cash', 'Collect :amount cash')
                .split(':amount').join(this.$currency + this.$money(this.payableTotal(o) || 0));
        },
        // Order lifecycle stepper. Built only from the current active_status (the order view API
        // returns no per-status history), plus the order date under the first step.
        trackerSteps() {
            const o = this.order || {};
            const current = Number(o.active_status) || 0;
            if (!current) return [];
            const isPickup = o.order_type === 'selfpickup' || [9, 10, 11].includes(current);
            let flow = isPickup ? [9, 10, 11] : [2, 3, 4, 5, 6];
            if (!isPickup && current === 1) flow = [1].concat(flow);
            const icons = {
                1: 'fas fa-wallet', 2: 'fas fa-clipboard-check', 3: 'fas fa-box', 4: 'fas fa-box-open',
                5: 'fas fa-shipping-fast', 6: 'fas fa-home', 9: 'fas fa-clock', 10: 'fas fa-store', 11: 'fas fa-hand-holding',
            };
            const finalIds = [6, 11];
            let currentIdx = flow.indexOf(current);
            if (current === 8) currentIdx = flow.length; // returned => the delivery flow was completed
            const steps = flow.map((id, i) => {
                let state = 'upcoming';
                if (current !== 7 && currentIdx > -1) {
                    if (i < currentIdx) state = 'done';
                    else if (i === currentIdx) state = finalIds.includes(id) ? 'done' : 'current';
                }
                return {
                    key: 's' + id,
                    id,
                    label: this.getStatusLabelById(id),
                    icon: icons[id] || 'fas fa-circle',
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
    },
    watch: {
        // Prev / Next reuse this page: load the other order (the page shows its skeleton meanwhile).
        '$route.params.id'(val) {
            if (!val || String(val) === String(this.id)) return;
            this.stopLiveTracking();
            this.id = val;
            this.order = {};
            this.order_items = [];
            this.deliveryBoys = '';
            this.delivery_boy_id = '';
            this.order_status_id = '';
            this.allowedStatuses = [];
            this.srState = { available: false, booked: false };
            this.deliveryMode = 'delivery_boy';
            this.isLoadingOrder = true;
            this.navList = readOrderNav('orderNav');
            this.getOrder();
        },
    },
    mounted() {
        window.addEventListener('keydown', this.onNavKey);
    },
    created: function () {
        this.id = this.$route.params.id;
        this.navList = readOrderNav('orderNav');
        //this.record = this.$route.params.record;
        if (this.id) {
            this.getOrderStatus();
            this.getOrder();
        }
        if (this.order.discount > 0) {
            let discounted_amount = this.order.total * this.order.discount / 100;
            let remaining_final = this.order.total - discounted_amount;
            this.discount_in_rupees = this.order.total - remaining_final;
        }

    },
    beforeUnmount() {
        this.stopLiveTracking();
        window.removeEventListener('keydown', this.onNavKey);
    },
    methods: {
        ...orderStatusActionMethods,
        onBusinessUpdated(data) {
            this.business.details = data.business_details || null;
            this.cashback = data.cashback || null;
            this.business.locked = Number(data.business_details_locked) === 1;
            this.business.editable = !this.business.locked;
        },
        onShiprocketState(st) {
            const wasBooked = this.srState.booked;
            this.srState = { available: !!st.available, booked: !!st.booked };
            if (this.srState.booked) this.deliveryMode = 'shiprocket';
            else if (wasBooked && this.deliveryMode === 'shiprocket') this.deliveryMode = 'delivery_boy'; // shipment cancelled
            else if (!this.srState.available && this.deliveryMode === 'shiprocket') this.deliveryMode = 'delivery_boy';
        },
        ...orderItemPriceMethods,
        // Payable total: remaining_final is set when the order is placed and updated after cancels/returns;
        // older or imported orders have it empty, so fall back to final_total (what it starts as).
        isCodOrder,
        payableTotal(order) {
            if (!order) return '';
            const r = order.remaining_final;
            return (r === null || r === undefined || r === '') ? (order.final_total ?? '') : r;
        },
        // Translate with an English fallback when the key is missing (window.__ returns the key itself).
        tr(key, fallback) {
            const v = this.__(key);
            return (v && v !== key) ? v : fallback;
        },

        getDisplayName(name) {
            if (name == null) return '';
            if (typeof name === 'string') {
                const trimmed = name.trim();
                if (trimmed.startsWith('{') && trimmed.endsWith('}')) {
                    try {
                        name = JSON.parse(trimmed);
                    } catch (e) {
                        return name;
                    }
                } else {
                    return name;
                }
            }
            if (typeof name === 'object' && !Array.isArray(name)) {
                if ('name' in name && 'lang' in name) return String(name.name || '').trim();
                const appLocale = window.appLocale || window.localStorage.getItem('lang') || 'en';
                const forLocale = name[appLocale];
                if (forLocale != null && String(forLocale).trim() !== '') return String(forLocale).trim();
                const firstNonEmpty = Object.values(name).find(val => val != null && String(val).trim() !== '');
                return firstNonEmpty != null ? String(firstNonEmpty).trim() : '';
            }
            return String(name);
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
        getOrderStatus: function () {
            let vm = this;
            axios.get(this.$apiUrl + '/order_statuses').then((response) => {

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
                        this.deliveryBoys = response.data.data.deliveryBoys;

                        this.delivery_boy_id = (this.order.delivery_boy_id != 0 && this.order.delivery_boy_id != "") ? this.order.delivery_boy_id : "";
                        this.parcel = {
                            courier_name: this.order.courier_name || '',
                            tracking_number: this.order.tracking_number || '',
                            tracking_url: this.order.tracking_url || '',
                        };
                        // Keep the admin's choice unless the order itself already uses one of the two.
                        if (this.srState.booked) this.deliveryMode = 'shiprocket';
                        else if (this.hasParcelData) this.deliveryMode = 'parcel';
                        else if (Number(this.order.delivery_boy_id) > 0) this.deliveryMode = 'delivery_boy';
                        this.allowedStatuses = response.data.data.allowed_statuses || [];
                        this.business = {
                            details: response.data.data.business_details || null,
                            locked: Number(response.data.data.business_details_locked) === 1,
                            editable: Number(response.data.data.business_details_editable) === 1,
                            label: response.data.data.business_tax_id_label || 'GSTIN',
                        };
                        // Preselect the next status when there is only one choice.
                        this.order_status_id = this.allowedStatuses.length === 1 ? this.allowedStatuses[0] : "";

                        this.syncLiveTracking();
                    } else if (this.isAdminPanel && data.data && data.data.module_id) {
                        // The order belongs to another module: switch to it and load this same page again.
                        localStorage.setItem('active_module_id', data.data.module_id);
                        broadcast('module', { moduleId: data.data.module_id });
                        window.location.reload();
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

        // Live tracking: the delivery boy's mobile app pushes GPS via update_location while
        // an order is Out For Delivery - the web panel never did, so customers never got live
        // tracking data for orders worked from here. Mirrors that same behavior in the browser
        // via watchPosition, only while this delivery boy has this order open and it's Out For
        // Delivery (active_status 5 - the only status this feature makes sense for).
        syncLiveTracking() {
            if (!this.isDeliveryBoyPanel || !navigator.geolocation) {
                return;
            }
            if (Number(this.order.active_status) === 5) {
                this.startLiveTracking();
            } else {
                this.stopLiveTracking();
            }
        },
        startLiveTracking() {
            if (this.liveTrackingWatchId !== null) return;
            this.liveTrackingWatchId = navigator.geolocation.watchPosition(
                (position) => this.sendLiveTrackingUpdate(position),
                (error) => console.error('Live tracking location error:', error.message),
                { enableHighAccuracy: true, maximumAge: 10000 }
            );
        },
        stopLiveTracking() {
            if (this.liveTrackingWatchId === null) return;
            navigator.geolocation.clearWatch(this.liveTrackingWatchId);
            this.liveTrackingWatchId = null;
        },
        sendLiveTrackingUpdate(position) {
            // watchPosition can fire far more often than needed - send at most every 15s.
            const now = Date.now();
            if (now - this.liveTrackingLastSentAt < 15000) return;
            this.liveTrackingLastSentAt = now;

            // update_location needs only the position: the server saves it for every order this
            // rider has Out For Delivery.
            const formData = new FormData();
            formData.append('latitude', position.coords.latitude);
            formData.append('longitude', position.coords.longitude);

            axios.post(this.$deliveryBoyApiUrl + '/update_location', formData)
                .catch(error => {
                    console.error('Failed to send live tracking update:', error);
                });
        },

        sendInfo(item) {
            this.item = item;
            this.itemModalShow = true;
        },


        whatsappMessageLink(country_code, mobile, user_name, order_id, item_id) {
            return "https://api.whatsapp.com/send?phone=+" + country_code + " " + mobile + "&text=" + __('whatsapp_order_item_message', { user_name: user_name, order_id: order_id, item_id: item_id });
        },
        isSafeTrackingUrl(url) {
            return typeof url === 'string' && /^https?:\/\//i.test(url);
        },
        saveParcelLink() {
            this.isLoadingParcel = true;
            axios.post(this.$apiUrl + '/orders/update_parcel_link', {
                order_id: this.id,
                courier_name: this.parcel.courier_name,
                tracking_number: this.parcel.tracking_number,
                tracking_url: this.parcel.tracking_url,
            }).then((response) => {
                this.isLoadingParcel = false;
                let data = response.data;
                if (data.status === 1) {
                    this.getOrder();
                    this.showMessage("success", data.message);
                } else {
                    this.showError(data.message);
                }
            }).catch(() => {
                this.isLoadingParcel = false;
                this.showError(__('something_went_wrong', 'Something went wrong!'));
            });
        },
        updateStatus() {
            let vm = this;
            if (this.statusLocked || !(this.allowedStatuses || []).map(Number).includes(Number(this.order_status_id))) {
                this.showWarning(__('please_select_a_status', 'Please select a status!'));
                return;
            }
            const toDelivered = Number(this.order_status_id) === 6;
            // Delivered by a rider / seller needs the customer's delivery OTP when the order has one (the server checks it
            // and allows 5 tries per 15 minutes). The order view sends otp_required instead of the code itself.
            const needsOtp = toDelivered && Number(this.order.otp_required) === 1;
            let text = __('change_order_status_confirm', 'Change order #:id status to :status?')
                .split(':id').join(this.order.id || this.id)
                .split(':status').join(this.getStatusLabelById(this.order_status_id));
            if (toDelivered && this.isRiderView) text += ' ' + this.riderCollectText + '.';
            const post = (extra) => axios.post(this.$apiUrl + '/orders/update_status',
                Object.assign({ order_id: this.id, status_id: this.order_status_id }, extra || {}));
            const onDone = (data) => {
                this.isLoadingUstatus = false;
                if (data && data.status === 1) {
                    this.order_status_id = '';
                    this.getOrder();
                    this.showMessage("success", data.message);
                    setTimeout(function () { vm.$swal.close(); }, 2000);
                } else if (data) {
                    this.showError(data.message);
                }
            };
            const base = {
                title: __('update_order_status', 'Update order status'),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-primary-500)',
                            };
            if (needsOtp) {
                this.$swal.fire(Object.assign(base, {
                    icon: 'question',
                    text: text + ' ' + this.tr('delivery_otp_ask', 'Ask the customer for the delivery OTP and enter it below. Only a few wrong tries are allowed.'),
                    input: 'text',
                    inputLabel: this.tr('delivery_otp', 'Delivery OTP'),
                    inputPlaceholder: this.tr('enter_delivery_otp', 'Enter the customer\'s OTP'),
                    inputAttributes: { inputmode: 'numeric', pattern: '[0-9]*', autocomplete: 'one-time-code', maxlength: '10', 'aria-label': this.tr('delivery_otp', 'Delivery OTP') },
                    confirmButtonText: this.tr('mark_delivered', 'Mark delivered'),
                    inputValidator: (value) => {
                        if (!/^[0-9]+$/.test(String(value || '').trim())) {
                            return this.tr('delivery_otp_digits_only', 'Enter the OTP using digits only.');
                        }
                    },
                    showLoaderOnConfirm: true,
                    allowOutsideClick: () => !this.$swal.isLoading(),
                    // Posted here so a wrong code keeps the dialog open with the error under the field.
                    preConfirm: (otp) => post({ otp: String(otp).trim() }).then(response => {
                        const data = response.data || {};
                        if (data.status === 1) return data;
                        const key = data.message;
                        let msg = key;
                        if (key === 'invalid_delivery_otp' || data.error_code === 'invalid_delivery_otp') {
                            msg = this.tr('invalid_delivery_otp', 'Wrong delivery OTP. Check the code with the customer and try again.');
                        } else if (key === 'too_many_attempts_try_again_later') {
                            msg = this.tr('too_many_attempts_try_again_later', 'Too many wrong tries. Please try again later.');
                        }
                        this.$swal.showValidationMessage(msg || __('something_went_wrong', 'Something went wrong!'));
                        return false;
                    }).catch(() => {
                        this.$swal.showValidationMessage(__('something_went_wrong', 'Something went wrong!'));
                        return false;
                    }),
                })).then(result => {
                    if (result.isConfirmed && result.value) onDone(result.value);
                });
                return;
            }
            this.$swal.fire(Object.assign(base, { text })).then(result => {
                if (result.value) {
                    this.isLoadingUstatus = true;
                    post().then(response => onDone(response.data)).catch(() => {
                        vm.isLoadingUstatus = false;
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    });
                }
            });
        },

        assignDeliveryBoy() {
            let vm = this;
            if (this.partnerLocked || this.delivery_boy_id === '') return;
            const boy = (this.deliveryBoys || []).find(b => Number(b.id) === Number(this.delivery_boy_id));
            const newName = boy ? this.getDisplayName(boy.name) : '';
            const oldName = this.getDisplayName(this.order.delivery_boy_name_translation) || this.order.delivery_boy_name || '';
            const changing = Number(this.order.delivery_boy_id) > 0;
            const text = (changing
                ? __('change_delivery_partner_confirm', 'Change the delivery partner of order #:id from :old to :new?')
                : __('assign_delivery_partner_confirm', 'Assign :new as the delivery partner for order #:id?'))
                .split(':id').join(this.order.id || this.id)
                .split(':old').join(oldName)
                .split(':new').join(newName);
            this.$swal.fire({
                title: changing ? __('change_delivery_partner', 'Change delivery partner') : __('assign_delivery_partner', 'Assign Delivery Partner'),
                text: text,
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-primary-500)',
                            }).then(result => {
                if (result.value) this.postAssignDeliveryBoy();
            });
        },
        postAssignDeliveryBoy() {
            let vm = this;
            this.isLoadingDboy = true
            let postData = {
                order_id: this.id,
                delivery_boy_id: this.delivery_boy_id
            }
            axios.post(this.$apiUrl + '/orders/assign_delivery_boy', postData).then((response) => {
                this.isLoadingDboy = false
                let data = response.data;
                if (data.status === 1) {

                    this.delivery_boy_id = '';
                    this.getOrder();
                    this.showMessage("success", data.message);
                    setTimeout(
                        function () {
                            vm.$swal.close();
                        }, 2000);
                } else {
                    this.showMessage("error", data.message);
                    this.isLoadingDboy = false;
                }
            }).catch(error => {
                this.isLoadingDboy = false;
                this.showError(__('something_went_wrong', 'Something went wrong!'));
            });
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
                    title: __('are_you_sure'),
                    text: __('you_want_be_able_to_revert_this'),
                    confirmButtonText: __('yes_sure'),
                    cancelButtonText: __('cancel'),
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
        canCancelItem(item) {
            // 6=delivered, 7=cancelled, 8=returned
            return item.active_status != 6 && item.active_status != 7 && item.active_status != 8
                && item.active_status != 11; // 11=selfPickupPicked
        },
        cancelOrderItem(item) {
            this.cancelItem = item;
            this.cancellationReason = '';
            this.cancelModalError = '';
            this.$refs['cancel-item-modal'].show();
        },
        closeCancelModal() {
            this.$refs['cancel-item-modal'].hide();
            this.cancelItem = null;
            this.cancellationReason = '';
            this.cancelModalError = '';
        },
        confirmCancelOrderItem() {
            if (!this.cancellationReason || !this.cancellationReason.trim()) {
                this.cancelModalError = (this.__('cancellation_reason', 'Cancellation reason')) + ' ' + (this.__('is_required', 'is required'));
                return;
            }
            this.cancelModalError = '';
            this.isLoadingCancel = true;

            let postData = {
                order_item_id: this.cancelItem.id,
                cancellation_reason: this.cancellationReason,
            };

            axios.post(this.$apiUrl + '/orders/cancel_order_item', postData)
                .then((response) => {
                    this.isLoadingCancel = false;
                    let data = response.data;
                    if (data.status === 1) {
                        this.getOrder();
                        this.showMessage("success", data.message);
                        this.closeCancelModal();
                    } else {
                        this.showError(data.message);
                    }
                }).catch(error => {
                    this.isLoadingCancel = false;
                    this.showError(error.message || __('something_went_wrong', 'Something went wrong!'));
                });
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
    }
};
</script>

<style scoped src="./order-details.css"></style>

<style src="./order-details-modals.css"></style>

<style scoped>
/* Delivery boy: "Collect X cash" / "Prepaid – collect nothing" banner at the top of the order */
.od-collect-banner {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 16px;
    border-radius: var(--ui-radius);
    font-size: 16px;
    font-weight: 700;
    color: var(--ui-heading);
}
.od-collect-banner i { font-size: 22px; line-height: 1; }
/* Bootstrap icons sit below the baseline by default, which drops the icon under the text's centre */
.od-collect-banner i::before { display: block; vertical-align: 0; }
.od-collect-banner--cod {
    background: color-mix(in srgb, var(--theme-warn-500) 14%, transparent);
    border: 1px solid color-mix(in srgb, var(--theme-warn-500) 45%, transparent);
}
.od-collect-banner--cod i { color: var(--theme-warn-600); }
.od-collect-banner--prepaid {
    background: color-mix(in srgb, var(--theme-success-500) 12%, transparent);
    border: 1px solid color-mix(in srgb, var(--theme-success-500) 45%, transparent);
}
.od-collect-banner--prepaid i { color: var(--theme-success-600); }
:global(body.theme-dark) .od-collect-banner .od-collect-banner__text { color: var(--ui-heading) !important; }
:global(body.theme-dark) .od-collect-banner--cod i { color: var(--theme-warn-500); }
:global(body.theme-dark) .od-collect-banner--prepaid i { color: var(--theme-success-500); }

/* Delivery boy sticky action bar (phones and tablets only) */
.od-rider-bar {
    display: none;
}

@media (max-width: 991.98px) {
    .od-rider-bar {
        position: fixed;
        inset-inline: 0;
        bottom: 0;
        z-index: 1020;
        display: flex;
        gap: 8px;
        padding: 10px 12px calc(10px + env(safe-area-inset-bottom, 0px));
        background: var(--ui-surface);
        border-top: 1px solid var(--ui-border);
        box-shadow: 0 -4px 16px color-mix(in srgb, var(--ui-heading) 10%, transparent);
    }

    .od-rider-bar__btn {
        flex: 0 0 auto;
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        font-size: 13px;
        font-weight: 600;
    }

    .od-rider-bar__next {
        flex: 1 1 auto;
        min-width: 0;
    }

    .od-rider-bar__next span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* Room under the last card so the bar never covers it */
    .od-page--rider-bar {
        padding-bottom: 84px;
    }
}

@media (max-width: 380px) {
    .od-rider-bar__btn:not(.od-rider-bar__next) span { display: none; }
}

:global(body.theme-dark) .od-rider-bar__next span { color: #fff !important; }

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

/* Rider picker options: name + status line; off-duty riders greyed */
.od-rider-opt { display: flex; flex-direction: column; min-width: 0; line-height: 1.3; }
.od-rider-opt__name { font-weight: 600; color: var(--ui-heading); }
.od-rider-opt__meta { font-size: 12px; color: var(--ui-text-muted); }
.od-rider-opt.is-off { opacity: .55; }
:global(body.theme-dark) .od-rider-opt .od-rider-opt__name { color: var(--ui-heading) !important; }
:global(body.theme-dark) .od-rider-opt .od-rider-opt__meta { color: var(--ui-text-muted) !important; }
.od-rider-hint { color: var(--ui-text-muted); }
.od-rider-hint .bi { color: var(--theme-warn-500); }

/* Theme-aware avatar circle and delivery time value */
.od-avatar--soft { background-color: var(--ui-surface-muted); border: 1px solid var(--ui-border); }
.delivery-time-box .od-delivery-time-value { color: var(--ui-heading); }
:global(body.theme-dark) .delivery-time-box .od-delivery-time-value { color: var(--ui-heading) !important; }
</style>
