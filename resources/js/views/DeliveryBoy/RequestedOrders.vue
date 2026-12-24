<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('requested_orders', 'Requested Orders')" home-to="/delivery_boy/dashboard" spacing="mb-4" />
            <section class="section mt-3">
                <div class="figma-main-section-card">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <p class="text-muted mb-0">
                                {{ __('requested_orders_desc', 'Orders offered to you. Accept the ones you want to deliver, or reject the rest.') }}
                            </p>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2" :disabled="isLoading"
                                @click="fetchQueue">
                                <i class="fa fa-refresh" aria-hidden="true"></i>{{ __('refresh') }}
                            </button>
                        </div>

                        <skeleton-list v-if="isLoading && !loadedOnce" :rows="4" class="p-3"></skeleton-list>

                        <empty-state v-else-if="!queue.length" icon="inbox" :title="__('no_requested_orders', 'No requested orders right now.')"
                            :text="__('no_requested_orders_text', 'New order offers appear here by themselves.')"
                            :action-label="__('refresh')" action-icon="arrow-clockwise" @action="fetchQueue" />

                        <div v-else class="row g-3">
                            <div class="col-12 col-md-6 col-xl-4" v-for="item in queue" :key="item.attempt_id">
                                <div class="border rounded p-3 h-100 d-flex flex-column">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h5 class="mb-0">{{ __('order', 'Order') }} #{{ item.order_id }}</h5>
                                        <span class="badge bg-warning text-dark">{{ __('seconds_left_short', { count: secondsLeft(item) }) }}</span>
                                    </div>
                                    <p class="text-muted mb-2" v-if="item.area || item.city">
                                        {{ item.area }}<span v-if="item.area && item.city">, </span>{{ item.city }}
                                    </p>
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-muted">{{ __('items', 'Items') }}</span>
                                        <strong>{{ item.item_count }}</strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-muted">{{ __('order_value', 'Order Value') }}</span>
                                        <strong>{{ $currency }}{{ $money(item.final_total) }}</strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-3" v-if="item.distance_km">
                                        <span class="text-muted">{{ __('distance', 'Distance') }}</span>
                                        <strong>{{ Number(item.distance_km).toFixed(1) }} km</strong>
                                    </div>
                                    <!-- Reject asks once more inline (a mis-tap on a phone would lose the offer) -->
                                    <div v-if="confirmRejectId === item.order_id" class="offer-reject-confirm mt-auto" role="group"
                                        :aria-label="__('reject_offer_confirm', 'Reject this order offer?')">
                                        <span class="offer-reject-confirm__text">{{ __('reject_offer_confirm', 'Reject this order offer?') }}</span>
                                        <div class="d-flex gap-2">
                                            <b-button variant="outline-secondary" class="flex-fill" @click="confirmRejectId = null">
                                                {{ __('keep_offer', 'Keep') }}
                                            </b-button>
                                            <b-button variant="danger" class="flex-fill" :disabled="respondingId !== null"
                                                @click="respond(item, 'reject')">
                                                {{ __('yes_reject', 'Yes, reject') }}
                                            </b-button>
                                        </div>
                                    </div>
                                    <div v-else class="d-flex gap-2 mt-auto">
                                        <b-button variant="outline-danger" class="flex-fill"
                                            :disabled="respondingId !== null" @click="confirmRejectId = item.order_id">
                                            {{ __('reject', 'Reject') }}
                                        </b-button>
                                        <b-button variant="success" class="flex-fill"
                                            :disabled="respondingId !== null || secondsLeft(item) <= 0"
                                            @click="respond(item, 'accept')">
                                            {{ __('accept', 'Accept') }}
                                            <b-spinner v-if="respondingId === item.order_id" small></b-spinner>
                                        </b-button>
                                    </div>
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
import axios from "axios";
import { subscribeRequestedOrders, refreshRequestedOrders, offerSecondsLeft } from "../../utils/requestedOrdersFeed";

export default {
    data() {
        return {
            queue: [],
            isLoading: false,
            loadedOnce: false,
            respondingId: null,
            confirmRejectId: null,
            now: Date.now(),
            tickTimer: null,
            unsubscribe: null,
        };
    },
    mounted() {
        // Shared 6 s poll with the header's offer popup (utils/requestedOrdersFeed.js): one request feeds both,
        // and it sleeps while the tab is hidden.
        this.isLoading = true;
        this.unsubscribe = subscribeRequestedOrders(this.onQueue);
        this.tickTimer = setInterval(() => { this.now = Date.now(); }, 1000);
    },
    beforeUnmount() {
        if (this.unsubscribe) this.unsubscribe();
        clearInterval(this.tickTimer);
    },
    methods: {
        onQueue(queue, error) {
            this.isLoading = false;
            this.loadedOnce = true;
            if (error) {
                // the poll repeats every few seconds: show the error only when there is nothing to show
                if (!this.queue.length) this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
                return;
            }
            if (this.respondingId !== null) return; // an answer is on its way; the reload after it is accurate
            this.queue = queue;
            if (this.confirmRejectId !== null && !queue.some((o) => o.order_id === this.confirmRejectId)) {
                this.confirmRejectId = null;
            }
        },
        fetchQueue() {
            if (this.respondingId !== null) return;
            this.isLoading = true;
            refreshRequestedOrders();
        },
        // Counted from seconds_left + the time the list arrived (not the phone's clock), see requestedOrdersFeed.js
        secondsLeft(item) {
            return offerSecondsLeft(item, this.now);
        },
        respond(item, action) {
            if (this.respondingId !== null) return;
            this.respondingId = item.order_id;
            this.confirmRejectId = null;

            const formData = new FormData();
            formData.append('order_id', item.order_id);
            formData.append('action', action);

            axios.post(this.$deliveryBoyApiUrl + '/requested_orders/respond', formData)
                .then((response) => {
                    const ok = response.data && response.data.status === 1;
                    if (ok) {
                        this.showSuccess(response.data.message);
                    } else {
                        this.showError(response.data.message);
                    }
                    if (ok && action === 'accept') {
                        // Straight to the accepted order (address, Call, Navigate)
                        this.$router.push({ name: 'DeliveryBoyOrder', params: { id: item.order_id } }).catch(() => { });
                    }
                })
                .catch((error) => {
                    this.showError(error.response?.data?.message || error.message);
                })
                .finally(() => {
                    this.respondingId = null;
                    this.queue = this.queue.filter((o) => o.order_id !== item.order_id);
                    this.fetchQueue();
                });
        },
    },
};
</script>

<style scoped>
/* inline "Reject this order offer?" step (theme variables: readable in light and dark) */
.offer-reject-confirm {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 10px;
    border: 1px solid color-mix(in srgb, var(--theme-error-500) 35%, transparent);
    border-radius: var(--ui-radius);
    background: color-mix(in srgb, var(--theme-error-500) 8%, transparent);
}
.offer-reject-confirm__text {
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-heading);
}
body.theme-dark .offer-reject-confirm__text {
    color: var(--ui-heading) !important;
}
</style>
