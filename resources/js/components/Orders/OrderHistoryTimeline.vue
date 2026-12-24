<template>
    <div class="oht">
        <div v-if="loading && !events.length" class="oht-loading" role="status">
            <b-spinner small></b-spinner> {{ __('loading', 'Loading...') }}
        </div>
        <p v-else-if="error" class="oht-error mb-0" role="alert">
            {{ error }}
            <button type="button" class="btn btn-link btn-sm p-0 ms-1" @click="load">{{ __('retry', 'Retry') }}</button>
        </p>
        <empty-state v-else-if="!events.length" compact icon="clock-history"
            :title="__('no_order_history', 'No history yet')" />
        <ol v-else class="oht-list">
            <li v-for="e in events" :key="e.key" class="oht-item" :class="'tone-' + tone(e)">
                <span class="oht-dot" aria-hidden="true"><i :class="icon(e)"></i></span>
                <div class="oht-body">
                    <div class="oht-title">
                        <template v-if="e.type === 'status'">
                            <span class="oht-badge">{{ statusLabel(e.status) }}</span>
                            <span class="oht-level">{{ e.level === 'item'
                                ? __('history_item_level', 'Item') + (e.item_name ? ': ' : '')
                                : __('history_order_level', 'Whole order') }}<bdi v-if="e.level === 'item' && e.item_name">{{ e.item_name }}</bdi></span>
                        </template>
                        <template v-else>
                            <span class="oht-activity">{{ e.title }}</span>
                        </template>
                    </div>
                    <div v-if="e.detail" class="oht-detail">{{ __('history_changed', 'Changed') }}: {{ e.detail }}</div>
                    <div class="oht-meta">
                        <span v-if="e.by_name" class="oht-by"><bdi>{{ e.by_name }}</bdi><template v-if="e.by_role"> · {{ e.by_role }}</template></span>
                        <time :datetime="e.at" :title="e.at_text">{{ e.at_text }}</time>
                    </div>
                </div>
            </li>
        </ol>
    </div>
</template>

<script>
import axios from 'axios';
import { statusIcon, statusTone } from '../../utils/orderStatus';

const STATUS_KEYS = {
    1: ['payment_pending', 'Payment Pending'], 2: ['received', 'Received'], 3: ['processed', 'Processed'],
    4: ['shipped', 'Shipped'], 5: ['outForDelivery', 'Out For Delivery'], 6: ['delivered', 'Delivered'],
    7: ['cancelled', 'Cancelled'], 8: ['returned', 'Returned'], 9: ['pending', 'Pending'],
    10: ['ready_for_pickup', 'Ready for Pickup'], 11: ['picked_up', 'Picked Up'],
};

/** Status / change history of one order, newest first. Loads when mounted and when `version` changes. */
export default {
    name: 'OrderHistoryTimeline',
    props: {
        orderId: { type: [Number, String], required: true },
        seller: { type: Boolean, default: false },
        // Changes whenever the order's statuses change on the page, so the timeline reloads.
        version: { type: String, default: '' },
    },
    data() {
        return { events: [], loading: false, error: '' };
    },
    watch: {
        orderId() { this.load(); },
        version() { this.load(); },
    },
    mounted() {
        this.load();
    },
    methods: {
        load() {
            if (!this.orderId) return;
            this.loading = true;
            this.error = '';
            axios.get(this.$apiUrl + (this.seller ? '/seller/order_history' : '/order_history'), { params: { order_id: this.orderId } })
                .then(res => {
                    if (res.data.status === 1) this.events = res.data.data || [];
                    else this.error = res.data.message || this.__('something_went_wrong', 'Something went wrong!');
                })
                .catch(() => { this.error = this.__('something_went_wrong', 'Something went wrong!'); })
                .finally(() => { this.loading = false; });
        },
        statusLabel(id) {
            const k = STATUS_KEYS[Number(id)];
            return k ? this.__(k[0], k[1]) : String(id);
        },
        tone(e) {
            return e.type === 'status' ? statusTone(e.status) : 'neutral';
        },
        icon(e) {
            return e.type === 'status' ? statusIcon(e.status) : 'bi bi-pencil-square';
        },
    },
};
</script>

<style scoped>
.oht-loading,
.oht-error {
    font-size: 13px;
    color: var(--ui-text-muted);
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 0;
}

.oht-error {
    color: var(--theme-error-500);
}

.oht-list {
    list-style: none;
    margin: 0;
    padding: 0;
    max-height: 480px;
    overflow-y: auto;
}

.oht-item {
    --tone: var(--ui-text-muted);
    position: relative;
    display: flex;
    gap: 12px;
    padding-bottom: 16px;
    text-align: start;
}

/* Vertical line between the dots. */
.oht-item:not(:last-child)::before {
    content: '';
    position: absolute;
    inset-inline-start: 13px;
    top: 28px;
    bottom: 0;
    width: 2px;
    background: var(--ui-border-strong);
}

.tone-info { --tone: var(--theme-info-500); }
.tone-success { --tone: var(--theme-success-500); }
.tone-warn { --tone: var(--theme-warn-500); }
.tone-error { --tone: var(--theme-error-500); }
.tone-primary { --tone: var(--theme-primary-500); }

.oht-dot {
    flex: 0 0 28px;
    width: 28px;
    height: 28px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    font-size: 13px;
    color: var(--tone);
    background: color-mix(in srgb, var(--tone) 14%, var(--ui-surface));
    border: 1px solid color-mix(in srgb, var(--tone) 40%, transparent);
}

.oht-body {
    min-width: 0;
    flex: 1;
    padding-top: 3px;
}

.oht-title {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 4px 8px;
    font-size: 13px;
}

.oht-badge {
    display: inline-flex;
    align-items: center;
    padding: 1px 8px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    color: var(--tone);
    background: color-mix(in srgb, var(--tone) 12%, transparent);
    border: 1px solid color-mix(in srgb, var(--tone) 35%, transparent);
}

.oht-level {
    color: var(--ui-text-muted);
    font-size: 12px;
    word-break: break-word;
}

.oht-activity {
    font-weight: 600;
    color: var(--ui-heading);
}

.oht-detail {
    margin-top: 2px;
    font-size: 12px;
    color: var(--ui-text);
    word-break: break-word;
}

.oht-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 10px;
    margin-top: 3px;
    font-size: 12px;
    color: var(--ui-text-muted);
}

.oht-by {
    color: var(--ui-text);
}
</style>
