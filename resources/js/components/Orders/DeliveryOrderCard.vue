<template>
    <!-- One delivery order as a phone card (delivery boy Orders list and Dashboard): what a rider needs at the door. -->
    <article class="doc">
        <div class="doc-top">
            <router-link :to="viewTo" class="doc-id">#{{ order.id }}</router-link>
            <span class="figma-status-pill" :class="statusClass">{{ statusLabel }}</span>
        </div>

        <div class="doc-customer">{{ order.user_name || '—' }}</div>
        <div v-if="order.address" class="doc-area">
            <i class="bi bi-geo-alt" aria-hidden="true"></i>
            <span>{{ order.address }}</span>
        </div>

        <div v-if="deliverySlot" class="doc-area doc-slot">
            <i class="bi bi-clock" aria-hidden="true"></i>
            <span>{{ deliverySlot }}</span>
        </div>

        <!-- Same wording as the banner on the order page (ViewOrder) -->
        <div class="doc-money" :class="{ 'doc-money--cod': isCod }">
            <i :class="isCod ? 'bi bi-cash-stack' : 'bi bi-check2-circle'" aria-hidden="true"></i>
            <strong class="doc-money__value">{{ collectText }}</strong>
        </div>

        <div class="doc-actions">
            <a v-if="tel" :href="tel" class="btn btn-outline-primary doc-btn">
                <i class="bi bi-telephone" aria-hidden="true"></i>
                <span>{{ __('call', 'Call') }}</span>
                <bdi dir="ltr" class="doc-phone">{{ $filters.mobileMask(phone) }}</bdi>
            </a>
            <a v-if="mapsUrl" :href="mapsUrl" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary doc-btn doc-btn--icon"
                :aria-label="tr('navigate', 'Navigate')" :title="tr('navigate', 'Navigate')">
                <i class="bi bi-signpost-2" aria-hidden="true"></i>
            </a>
            <router-link :to="viewTo" class="btn btn-outline-primary doc-btn doc-btn--view">
                <i class="bi bi-eye" aria-hidden="true"></i>
                <span>{{ __('view', 'View') }}</span>
            </router-link>
        </div>
    </article>
</template>

<script>
/**
 * Delivery order card for phones (< 768px), used by views/Orders/Orders.vue (delivery boy panel) and views/DeliveryBoy/Dashboard.vue.
 *
 *   <delivery-order-card :order="o" :status-label="getStatusLabelById(o.active_status)"
 *       :status-class="getStatusBadgeClass(o.active_status)" />
 *
 * order: a row of GET /api/delivery_boy/orders (id, user_name, mobile / user_mobile, user_country_code, address,
 *        latitude / longitude, delivery_time, payment_method, remaining_final / final_total).
 *        Shows "Collect {amount} cash" for cash on delivery and "Prepaid – collect nothing" otherwise.
 * Call and Navigate use utils/orderContact.js, the same as the order page.
 */
import { payableTotal } from '../../utils/orderTotals.js';
import { orderPhone, orderTel, orderMapsUrl, isCodOrder } from '../../utils/orderContact.js';

export default {
    name: 'DeliveryOrderCard',
    props: {
        order: { type: Object, required: true },
        statusLabel: { type: String, default: '' },
        statusClass: { type: String, default: 'status-default' },
    },
    computed: {
        viewTo() {
            return { name: 'DeliveryBoyOrder', params: { id: this.order.id } };
        },
        isCod() {
            return isCodOrder(this.order);
        },
        payable() {
            return payableTotal(this.order);
        },
        collectText() {
            if (!this.isCod) return this.tr('prepaid_collect_nothing', 'Prepaid – collect nothing');
            return this.tr('collect_amount_cash', 'Collect :amount cash').split(':amount').join(this.$currency + this.$money(this.payable || 0));
        },
        // Delivery slot chosen at checkout (e.g. "12-12-2026 10:00 AM - 12:00 PM").
        deliverySlot() {
            return String(this.order.delivery_time || '').trim();
        },
        phone() {
            return orderPhone(this.order);
        },
        tel() {
            return orderTel(this.order);
        },
        mapsUrl() {
            return orderMapsUrl(this.order);
        },
    },
    methods: {
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
    },
};
</script>

<style scoped>
.doc {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 14px;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
}

.doc-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.doc-id {
    font-size: 15px;
    font-weight: 700;
    color: var(--theme-primary-600);
    text-decoration: none;
}

.doc-customer {
    font-size: 14px;
    font-weight: 600;
    color: var(--ui-heading);
    overflow-wrap: anywhere;
}

.doc-area {
    display: flex;
    gap: 6px;
    align-items: flex-start;
    font-size: 13px;
    color: var(--ui-text-muted);
}

.doc-area span {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    overflow-wrap: anywhere;
}

.doc-money {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 10px;
    margin-top: 2px;
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
}

.doc-money i { font-size: 18px; line-height: 1; color: var(--theme-success-600); }
.doc-money i::before { display: block; vertical-align: 0; }
.doc-money--cod {
    background: color-mix(in srgb, var(--theme-warn-500) 14%, transparent);
    border-color: color-mix(in srgb, var(--theme-warn-500) 45%, transparent);
}
.doc-money--cod i { color: var(--theme-warn-600); }

.doc-money__value {
    font-size: 15px;
    color: var(--ui-heading);
}

.doc-actions {
    display: flex;
    gap: 8px;
    margin-top: 4px;
}

.doc-btn {
    flex: 1 1 0;
    min-width: 0;
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-size: 13px;
    font-weight: 600;
}

.doc-btn--icon {
    flex: 0 0 44px;
    padding-inline: 0;
    font-size: 16px;
}

.doc-btn--view {
    flex: 0 0 auto;
    padding-inline: 16px;
}

.doc-phone {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: 500;
}

/* The global dark reset forces light text on spans: keep muted / brand colours readable */
:global(body.theme-dark) .doc .doc-area span,
:global(body.theme-dark) .doc .doc-money__value { color: var(--ui-heading) !important; }
:global(body.theme-dark) .doc .doc-money i { color: var(--theme-success-500); }
:global(body.theme-dark) .doc .doc-money--cod i { color: var(--theme-warn-500); }
:global(body.theme-dark) .doc .doc-id { color: var(--theme-primary-400); }
</style>
