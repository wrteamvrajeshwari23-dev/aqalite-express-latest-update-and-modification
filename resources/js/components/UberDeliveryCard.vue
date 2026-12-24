<template>
    <div v-if="visible" class="od-action-block text-start">
        <label class="od-action-label"><i class="fas fa-motorcycle me-2" aria-hidden="true"></i>Uber Direct</label>

        <template v-if="delivery">
            <div class="mb-1">Status: <b>{{ labels[delivery.status] || delivery.status }}</b></div>
            <div class="mb-1" v-if="delivery.fee != null">Uber fee: {{ money(delivery.fee) }}</div>
            <div class="mb-1" v-if="delivery.courier && delivery.courier.name">Courier: {{ delivery.courier.name }} {{ delivery.courier.phone_number }}</div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <a v-if="/^https:\/\//i.test(delivery.tracking_url || '')" :href="delivery.tracking_url" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light">Track</a>
                <button type="button" class="btn btn-sm btn-light" :disabled="busy" @click="act('refresh')">{{ __('refresh') }}</button>
                <button v-if="['pending', 'pickup'].includes(delivery.status)" type="button" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="cancel">Cancel delivery</button>
            </div>
        </template>

        <template v-if="enabled && (!delivery || ['canceled', 'returned'].includes(delivery.status))">
            <div class="mb-1 mt-2" v-if="quote">Quote: <b>{{ money(quote.fee) }}</b><span v-if="quote.duration"> · about {{ quote.duration }} min</span></div>
            <div class="d-flex flex-wrap gap-2 mt-1">
                <button type="button" class="btn btn-sm btn-light" :disabled="busy" @click="act('quote')">Get quote</button>
                <button v-if="quote" type="button" class="btn btn-sm btn-primary" :disabled="busy" @click="book">Book courier</button>
            </div>
        </template>
    </div>
</template>

<script>
import axios from 'axios';

/** Order page (admin and seller panels): Uber Direct courier for this order. Hidden while Uber Direct is off. */
export default {
    name: 'UberDeliveryCard',
    props: { orderId: { type: [Number, String], required: true } },
    emits: ['changed'],
    data() {
        return {
            enabled: false, delivery: null, quote: null, busy: false,
            labels: { pending: 'Looking for a courier', pickup: 'Courier going to store', pickup_complete: 'Picked up', dropoff: 'On the way to customer', delivered: 'Delivered', canceled: 'Cancelled', returned: 'Returned to store' },
        };
    },
    computed: {
        visible() { return this.enabled || !!this.delivery; },
    },
    watch: { orderId() { this.load(); } },
    created() { this.load(); },
    methods: {
        money(minor) { return '£' + (Number(minor || 0) / 100).toFixed(2); },
        load() {
            this.quote = null;
            // Multi-seller orders answer "not found" until a seller is named; the card then stays hidden for admins.
            axios.get(this.$apiUrl + '/orders/uber/delivery', { params: { order_id: this.orderId } }).then(r => {
                const d = r.data.status === 1 ? r.data.data : null;
                this.enabled = !!(d && d.enabled);
                this.delivery = d ? d.delivery : null;
            }).catch(() => { this.enabled = false; this.delivery = null; });
        },
        act(action, extra = {}) {
            this.busy = true;
            axios.post(this.$apiUrl + '/orders/uber/' + action, { order_id: this.orderId, ...extra }).then(r => {
                if (r.data.status !== 1) { this.showError(r.data.message); return; }
                if (action === 'quote') { this.quote = r.data.data; return; }
                this.load();
                this.$emit('changed');
            }).catch(() => this.showError(this.__('something_went_wrong'))).finally(() => { this.busy = false; });
        },
        book() {
            if (window.confirm('Book an Uber courier for ' + this.money(this.quote.fee) + '?')) this.act('dispatch', { quote_id: this.quote.id });
        },
        cancel() {
            if (window.confirm('Cancel the Uber delivery?')) this.act('cancel');
        },
    },
};
</script>
