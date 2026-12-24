<template>
    <!-- Items of one order, opened from the "Items" link on order lists (Orders, Dashboard). -->
    <b-modal ref="modal" centered no-footer scrollable modal-class="oim"
        header-class="oim-header" body-class="oim-body">
        <template #header="{ close }">
            <div class="oim-head-text">
                <h5 class="oim-title">
                    {{ __('order_details') }}
                    <span v-if="order && order.id" class="oim-order-id">#{{ order.id }}</span>
                </h5>
                <p v-if="metaLine" class="oim-meta">{{ metaLine }}</p>
            </div>
            <button type="button" class="oim-close" :aria-label="__('close')" @click="close()">
                <i class="fa fa-times"></i>
            </button>
        </template>

        <div v-if="loading" class="oim-list">
            <div v-for="n in skeletonRows" :key="'s' + n" class="oim-row">
                <skeleton-block width="48px" height="48px" class="oim-thumb-skel"></skeleton-block>
                <div class="oim-info">
                    <skeleton-block width="60%" height="14px"></skeleton-block>
                    <skeleton-block width="35%" height="12px" class="mt-2"></skeleton-block>
                </div>
                <div class="oim-side">
                    <skeleton-block width="64px" height="14px"></skeleton-block>
                    <skeleton-block width="72px" height="20px" class="mt-2"></skeleton-block>
                </div>
            </div>
        </div>

        <div v-else-if="items.length" class="oim-list">
            <div v-for="(item, index) in items" :key="item.id || index" class="oim-row">
                <div class="oim-thumb">
                    <img v-if="item.image && !brokenImages[index]" :src="item.image" :alt="item.product_name"
                        loading="lazy" @error="brokenImages[index] = true" />
                    <i v-else class="fa fa-box-open"></i>
                </div>
                <div class="oim-info">
                    <div class="oim-name" :title="item.product_name">{{ item.product_name }}</div>
                    <div class="oim-sub">
                        <span v-if="item.variant_name"><bdi>{{ item.variant_name }}</bdi></span>
                        <span v-if="item.variant_name" class="oim-dot">•</span>
                        <span>{{ __('qty', 'Qty') }} {{ item.quantity }}</span>
                    </div>
                </div>
                <div class="oim-side">
                    <div class="oim-price">{{ $currency }}{{ $money(item.sub_total) }}</div>
                    <span v-if="item.status_name" class="figma-status-pill oim-pill"
                        :class="statusClass(item.active_status)">
                        {{ __(item.status_name.toLowerCase()) }}
                    </span>
                </div>
            </div>
        </div>

        <div v-else class="oim-empty">
            <i class="fa fa-box-open"></i>
            <span>{{ __('no_items_found', 'No items found') }}</span>
        </div>

        <div class="oim-summary">
            <span class="oim-count">{{ itemCount }} {{ itemCountLabel }}</span>
            <span class="oim-total">
                <span class="oim-total-label">{{ __('total_amount', 'Total Amount') }}</span>
                <span class="oim-total-value">{{ $currency }}{{ order ? order.total : 0 }}</span>
            </span>
        </div>
    </b-modal>
</template>

<script>
import moment from 'moment';

export default {
    name: 'OrderItemsModal',
    props: {
        order: { type: Object, default: null },
        loading: { type: Boolean, default: false },
    },
    data() {
        return {
            brokenImages: {},
        };
    },
    computed: {
        items() {
            return (this.order && this.order.order_items) || [];
        },
        itemCount() {
            if (!this.order) return 0;
            return Number(this.order.total_items) || this.items.length;
        },
        itemCountLabel() {
            // __() returns the key itself when a translation is missing.
            const singular = this.__('item');
            const plural = this.__('items');
            if (this.itemCount !== 1) return plural;
            if (singular !== 'item') return singular;
            return plural === 'Items' ? 'Item' : plural;
        },
        skeletonRows() {
            return Math.min(Math.max(Number(this.order && this.order.total_items) || 2, 1), 4);
        },
        metaLine() {
            if (!this.order) return '';
            const date = this.order.created_at ? moment(this.order.created_at) : null;
            return [this.order.user_name, date && date.isValid() ? date.format('DD MMM YYYY, hh:mm A') : '']
                .filter(Boolean)
                .join(' • ');
        },
    },
    watch: {
        order() {
            this.brokenImages = {};
        },
    },
    methods: {
        show() {
            this.$refs.modal.show();
        },
        hide() {
            this.$refs.modal.hide();
        },
        statusClass(statusId) {
            const map = { 1: 'status-pending', 2: 'status-received', 3: 'status-processed', 4: 'status-shipped', 5: 'status-outfordelivery', 6: 'status-delivered', 7: 'status-cancelled', 8: 'status-cancelled', 9: 'status-pending', 10: 'status-shipped', 11: 'status-delivered' };
            return map[Number(statusId)] || 'status-default';
        },
    },
};
</script>

<style>
/* Not scoped: BModal renders its wrappers (dialog, header, body) outside this component's scope. */
@media (min-width: 576px) {
    .modal.oim .modal-dialog {
        max-width: 560px !important;
    }
}

.oim .modal-content {
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    background: var(--ui-surface);
    box-shadow: var(--ui-shadow-lg);
    overflow: hidden;
}

.oim .oim-header {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 18px 20px 14px;
    border-bottom: 1px solid var(--ui-border);
    background: var(--ui-surface);
}

.oim .oim-head-text {
    flex: 1;
    min-width: 0;
}

.oim .oim-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    line-height: 22px;
    color: var(--ui-heading);
}

.oim .oim-order-id {
    margin-inline-start: 4px;
    color: var(--theme-primary-500) !important;
}

.oim .oim-meta {
    margin: 2px 0 0;
    font-size: 12.5px;
    line-height: 18px;
    color: var(--ui-text-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.oim .oim-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 32px;
    height: 32px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: transparent;
    color: var(--ui-text-muted);
    font-size: 13px;
    transition: background-color 0.15s ease, color 0.15s ease;
}

.oim .oim-close:hover {
    background: var(--ui-surface-muted);
    color: var(--ui-heading);
}

.oim .oim-body {
    padding: 0 !important;
}

.oim .oim-list {
    padding: 6px 20px;
}

.oim .oim-row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 72px;
    padding: 12px 0;
}

.oim .oim-row + .oim-row {
    border-top: 1px solid var(--ui-border);
}

.oim .oim-thumb,
.oim .oim-thumb-skel {
    flex-shrink: 0;
    width: 48px;
    height: 48px;
    border-radius: var(--ui-radius-sm);
}

.oim .oim-thumb {
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface);
    color: var(--ui-text-subtle);
    overflow: hidden;
}

.oim .oim-thumb img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    padding: 3px;
}

.oim .oim-info {
    flex: 1;
    min-width: 0;
}

.oim .oim-name {
    font-size: 14px;
    font-weight: 600;
    line-height: 20px;
    color: var(--ui-heading);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.oim .oim-sub {
    margin-top: 2px;
    font-size: 12.5px;
    line-height: 18px;
    color: var(--ui-text-muted);
}

.oim .oim-dot {
    margin: 0 6px;
    color: var(--ui-text-subtle);
}

.oim .oim-side {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 6px;
    flex-shrink: 0;
}

.oim .oim-price {
    font-size: 14px;
    font-weight: 700;
    line-height: 20px;
    color: var(--ui-heading);
}

.oim .oim-pill {
    font-size: 11px;
    line-height: 16px;
    padding: 2px 8px;
}

.oim .oim-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 36px 20px;
    font-size: 13px;
    color: var(--ui-text-muted);
}

.oim .oim-empty i {
    font-size: 22px;
    color: var(--ui-text-subtle);
}

.oim .oim-summary {
    position: sticky;
    bottom: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 20px;
    border-top: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
}

.oim .oim-count {
    font-size: 13px;
    font-weight: 500;
    color: var(--ui-text-muted);
}

.oim .oim-total {
    display: flex;
    align-items: baseline;
    gap: 10px;
}

.oim .oim-total-label {
    font-size: 13px;
    color: var(--ui-text-muted);
}

.oim .oim-total-value {
    font-size: 17px;
    font-weight: 700;
    color: var(--ui-heading);
}

@media (max-width: 575.98px) {
    .oim .oim-header,
    .oim .oim-list,
    .oim .oim-summary {
        padding-left: 16px;
        padding-right: 16px;
    }
}
</style>
