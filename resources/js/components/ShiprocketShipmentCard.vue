<template>
    <div v-if="visible" :class="embedded ? 'sr-embedded' : 'card od-card sr-card'">
        <div v-if="!embedded" class="od-card-header">
            <h5 class="od-card-title"><i class="fas fa-shipping-fast me-2" aria-hidden="true"></i>{{ tr('shiprocket', 'Shiprocket') }}</h5>
            <button type="button" class="btn btn-sm btn-light sr-reload" :disabled="loading" :aria-label="tr('refresh', 'Refresh')" @click="load"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
        </div>
        <!-- embedded (order page Actions card, "Delivery method: Shiprocket"): no card chrome, a small refresh at the top -->
        <div v-else class="sr-embedded-head">
            <button type="button" class="btn btn-sm btn-light sr-reload" :disabled="loading" :aria-label="tr('refresh', 'Refresh')" @click="load"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
        </div>
        <div :class="embedded ? 'text-start' : 'card-body od-card-body text-start'">
            <div v-for="s in shipments" :key="s.seller_id" class="sr-ship">
                <div class="sr-ship-head" v-if="shipments.length > 1 || panel === 'admin'">
                    <b>{{ s.store_name }}</b>
                    <small class="text-muted">{{ s.mode === 'seller' ? tr('shiprocket_seller_account', 'Seller own Shiprocket') : tr('shiprocket_admin_account', 'Admin own Shiprocket') }}</small>
                </div>

                <!-- Booked -->
                <template v-if="s.booking">
                    <dl class="sr-facts">
                        <div><dt>{{ tr('status', 'Status') }}</dt><dd><span class="sr-status" :class="'is-' + (s.booking.status || 'created')">{{ statusLabel(s.booking) }}</span></dd></div>
                        <div><dt>{{ tr('tracking_number', 'Tracking number') }}</dt><dd>{{ s.booking.awb || tr('shiprocket_awb_pending', 'Waybill pending') }}</dd></div>
                        <div v-if="s.booking.courier_name"><dt>{{ tr('courier_name', 'Courier') }}</dt><dd>{{ s.booking.courier_name }}</dd></div>
                        <div><dt>{{ tr('shiprocket_shipment_id', 'Shipment ID') }}</dt><dd>{{ s.booking.shipment_id }}</dd></div>
                        <div v-if="s.booking.synced_at"><dt>{{ tr('last_updated', 'Last updated') }}</dt><dd>{{ fmtDate(s.booking.synced_at) }}</dd></div>
                    </dl>
                    <p class="sr-note" v-if="['undelivered', 'rto', 'rto_completed'].includes(s.booking.status)">
                        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ tr('shiprocket_delivery_problem', 'The courier reported a delivery problem. Check the shipment in your Shiprocket panel.') }}
                    </p>
                    <div class="sr-actions">
                        <button v-if="!s.booking.awb" type="button" class="btn btn-sm btn-primary" :disabled="!!busy" @click="act(s, 'waybill')">
                            <b-spinner v-if="busy === s.seller_id + 'waybill'" small /> {{ tr('get_waybill', 'Get waybill') }}</button>
                        <button v-if="s.booking.awb && (!s.booking.status || s.booking.status === 'created')" type="button" class="btn btn-sm btn-primary" :disabled="!!busy" @click="act(s, 'pickup')">
                            <b-spinner v-if="busy === s.seller_id + 'pickup'" small /> {{ tr('request_pickup', 'Request pickup') }}</button>
                        <button v-if="s.booking.awb && s.can_print" type="button" class="btn btn-sm btn-light" :disabled="!!busy" @click="label(s)">
                            <b-spinner v-if="busy === s.seller_id + 'label'" small /><i v-else class="bi bi-printer me-1" aria-hidden="true"></i>{{ tr('print_label', 'Print label') }}</button>
                        <a v-if="safeUrl(s.booking.tracking_url)" :href="s.booking.tracking_url" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light">
                            <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>{{ tr('track_parcel', 'Track parcel') }}</a>
                        <button v-if="s.booking.awb" type="button" class="btn btn-sm btn-light" :disabled="!!busy" @click="act(s, 'refresh')">
                            <b-spinner v-if="busy === s.seller_id + 'refresh'" small /> {{ tr('refresh_tracking', 'Refresh tracking') }}</button>
                        <button v-if="cancellable(s.booking)" type="button" class="btn btn-sm btn-outline-danger" :disabled="!!busy" @click="cancel(s)">
                            {{ tr('cancel_shipment', 'Cancel shipment') }}</button>
                    </div>
                    <ol class="sr-scans" v-if="scans[s.seller_id] && scans[s.seller_id].length">
                        <li v-for="(sc, i) in scans[s.seller_id].slice(0, 6)" :key="i"><b>{{ sc.activity || sc.status }}</b><small>{{ sc.at }} {{ sc.location ? '· ' + sc.location : '' }}</small></li>
                    </ol>
                </template>

                <!-- Not booked -->
                <template v-else>
                    <ul class="sr-blocking" v-if="s.blocking.length">
                        <li v-for="b in s.blocking" :key="b"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ __(b) }}
                            <router-link v-if="b === 'shiprocket_is_not_configured' && panel === 'admin' && $can('manage_plugins')" to="/store_settings?section=seller_setting">{{ tr('shiprocket_settings', 'Shiprocket Settings') }}</router-link>
                            <router-link v-if="b === 'shiprocket_seller_account_is_not_set_up' && panel === 'seller'" to="/seller/shiprocket">{{ tr('set_up_shiprocket', 'Set up Shiprocket') }}</router-link>
                            <button v-if="b === 'shiprocket_store_has_no_pickup_location'" type="button" class="btn btn-link btn-sm p-0 align-baseline" @click="openPickup(s)">{{ tr('register_pickup_address', 'Register pickup address') }}</button>
                        </li>
                    </ul>
                    <template v-if="s.can_book">
                        <div class="sr-parcel">
                            <label v-for="f in parcelFields" :key="f.key" class="sr-field">
                                <span>{{ f.label }}</span>
                                <input type="number" min="0.01" max="300" step="0.01" class="form-control form-control-sm" v-model.number="parcel(s)[f.key]">
                            </label>
                        </div>
                        <p class="sr-meta">
                            {{ s.cod ? tr('cash_on_delivery_collect', 'Cash on delivery: collect') : tr('prepaid_value', 'Prepaid, value') }} <b>{{ money(s.value) }}</b>
                            · {{ tr('ship_to_pincode', 'to pincode') }} <b>{{ s.consignee.pincode }}</b>
                            <span v-if="s.balance"> · {{ tr('shiprocket_wallet', 'Wallet') }} <b>{{ s.balance.currency }} {{ s.balance.amount }}</b></span>
                        </p>
                        <p class="sr-note" v-if="s.balance && s.balance.amount <= 0"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ tr('shiprocket_wallet_is_empty', 'Your Shiprocket wallet balance is zero, which is why no waybill could be assigned. Top it up and try again.') }}</p>
                        <div class="sr-actions">
                            <button type="button" class="btn btn-sm btn-light" :disabled="!!busy" @click="quote(s)">
                                <b-spinner v-if="busy === s.seller_id + 'quote'" small /> {{ tr('get_courier_rates', 'Get courier rates') }}</button>
                        </div>
                        <p class="sr-note" v-if="quoteMessage[s.seller_id]">{{ quoteMessage[s.seller_id] }}</p>
                        <div class="sr-quotes" v-if="quotes[s.seller_id] && quotes[s.seller_id].length" role="radiogroup" :aria-label="tr('courier', 'Courier')">
                            <label class="sr-quote" :class="{ on: chosen[s.seller_id] === '' }">
                                <input type="radio" :name="'sr_c_' + s.seller_id" value="" v-model="chosen[s.seller_id]">
                                <span class="sr-q-name">{{ tr('shiprocket_auto_courier', 'Let Shiprocket choose') }}</span>
                            </label>
                            <label v-for="q in quotes[s.seller_id]" :key="q.courier_id" class="sr-quote" :class="{ on: chosen[s.seller_id] === q.courier_id }">
                                <input type="radio" :name="'sr_c_' + s.seller_id" :value="q.courier_id" v-model="chosen[s.seller_id]">
                                <span class="sr-q-name">{{ q.courier_name }} <span v-if="q.recommended" class="sr-rec">{{ tr('recommended', 'Recommended') }}</span></span>
                                <span class="sr-q-eta">{{ q.estimated_text || (q.estimated_days ? q.estimated_days + ' ' + tr('days', 'days') : '') }}</span>
                                <b class="sr-q-rate">₹{{ q.rate }}</b>
                            </label>
                        </div>
                        <div class="sr-actions">
                            <button type="button" class="btn btn-sm btn-primary" :disabled="!!busy" @click="book(s)">
                                <b-spinner v-if="busy === s.seller_id + 'book'" small /> {{ tr('create_shipment', 'Create shipment') }}</button>
                        </div>
                    </template>
                </template>
            </div>
        </div>

        <b-modal v-model="pickupOpen" :title="tr('register_pickup_address', 'Register pickup address')" no-footer centered size="lg">
            <p class="text-muted small">{{ tr('shiprocket_pickup_intro', 'Couriers collect your parcels from this address. It is added to Shiprocket as a pickup location; Shiprocket may verify the phone number before the first pickup.') }}</p>
            <pickup-address-form v-if="pickupFor" :address="pickupFor.pickup.address || {}" :busy="busy === 'register'" @register="registerPickup" />
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import PickupAddressForm from './PickupAddressForm.vue';

/**
 * Order page (admin and seller panels): Shiprocket shipment of each seller's items of the order. Book (parcel size,
 * courier rates, create), then waybill, pickup, label, tracking and cancel. Hidden when Shiprocket is disabled.
 * Emits changed after anything that can move the order (status, parcel tracking).
 */
export default {
    name: 'ShiprocketShipmentCard',
    components: { PickupAddressForm },
    props: {
        orderId: { type: [Number, String], required: true },
        panel: { type: String, default: 'admin' },
        currency: { type: String, default: '' },
        embedded: { type: Boolean, default: false },
    },
    // state: { available: Shiprocket can be used for this order, booked: a live (not cancelled) shipment exists }
    emits: ['changed', 'state'],
    data() {
        return { loading: false, status: null, shipments: [], busy: '', parcels: {}, quotes: {}, quoteMessage: {}, chosen: {}, scans: {}, pickupOpen: false, pickupFor: null };
    },
    computed: {
        visible() { return !!(this.status && this.status.mode !== 'disabled' && this.shipments.length); },
        parcelFields() {
            return [
                { key: 'weight', label: this.tr('weight_kg', 'Weight (kg)') },
                { key: 'length', label: this.tr('length_cm', 'Length (cm)') },
                { key: 'breadth', label: this.tr('breadth_cm', 'Breadth (cm)') },
                { key: 'height', label: this.tr('height_cm', 'Height (cm)') },
            ];
        },
    },
    watch: {
        orderId() { this.load(); },
        visible() { this.emitState(); },
        shipments: { deep: true, handler() { this.emitState(); } },
    },
    created() { this.load(); },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        money(v) { return (this.currency || '') + Number(v || 0).toFixed(2); },
        fmtDate(iso) { try { return new Date(iso).toLocaleString(); } catch (e) { return iso; } },
        safeUrl(u) { return typeof u === 'string' && /^https?:\/\//i.test(u); },
        cancellable(b) { return !['in_transit', 'out_for_delivery', 'delivered', 'rto', 'rto_completed'].includes(b.status); },
        statusLabel(b) {
            const map = {
                created: this.tr('shiprocket_st_created', 'Booked'), pickup_scheduled: this.tr('shiprocket_st_pickup_scheduled', 'Pickup scheduled'),
                in_transit: this.tr('shiprocket_st_in_transit', 'In transit'), out_for_delivery: this.tr('shiprocket_st_out_for_delivery', 'Out for delivery'),
                delivered: this.tr('shiprocket_st_delivered', 'Delivered'), undelivered: this.tr('shiprocket_st_undelivered', 'Delivery failed'),
                rto: this.tr('shiprocket_st_rto', 'Returning to seller'), rto_completed: this.tr('shiprocket_st_rto_completed', 'Returned to seller'),
                cancelled: this.tr('shiprocket_st_cancelled', 'Cancelled'), unknown: b.status_text || this.tr('shiprocket_st_unknown', 'Unknown'),
            };
            return map[b.status || 'created'] || b.status_text || b.status;
        },
        parcel(s) {
            if (!this.parcels[s.seller_id]) this.parcels[s.seller_id] = { ...s.parcel };
            return this.parcels[s.seller_id];
        },
        body(s, extra = {}) { return { order_id: this.orderId, seller_id: s.seller_id, ...extra }; },
        emitState() {
            this.$emit('state', {
                available: this.visible,
                booked: this.shipments.some(s => s.booking && s.booking.status !== 'cancelled'),
            });
        },
        load() {
            this.loading = true;
            axios.get(this.$apiUrl + '/orders/shiprocket/context', { params: { order_id: this.orderId } }).then(r => {
                if (r.data.status !== 1) { this.status = null; return; }
                this.status = r.data.data.status;
                // a seller that switched Shiprocket off (and has nothing booked) is not offered Shiprocket
                this.shipments = (r.data.data.shipments || []).filter(x => x.booking || !(x.blocking || []).includes('shiprocket_off_for_this_seller'));
            }).catch(() => { this.status = null; }).finally(() => { this.loading = false; this.emitState(); });
        },
        replace(context) {
            if (!context) return;
            const i = this.shipments.findIndex(x => x.seller_id === context.seller_id);
            if (i !== -1) this.shipments.splice(i, 1, { store_name: this.shipments[i].store_name, ...context });
        },
        call(s, action, extra = {}) {
            this.busy = s.seller_id + action;
            return axios.post(this.$apiUrl + '/orders/shiprocket/' + action, this.body(s, extra)).then(r => {
                const d = r.data || {};
                const ctx = d.data && (d.data.context || (d.data.seller_id ? d.data : null));
                if (ctx) this.replace(ctx);
                if (d.status === 1) {
                    if (action !== 'quote') this.showMessage('success', d.message);
                    (d.data && d.data.notes || []).forEach(n => this.showError(n));
                } else this.showError(d.message);
                return d;
            }).catch(() => { this.showError(__('something_went_wrong')); return {}; }).finally(() => { this.busy = ''; });
        },
        quote(s) {
            this.call(s, 'quote', { parcel: this.parcel(s) }).then(d => {
                if (d.status !== 1) return;
                this.quotes[s.seller_id] = d.data.quotes || [];
                this.quoteMessage[s.seller_id] = d.data.message || (this.quotes[s.seller_id].length ? '' : this.tr('shiprocket_no_courier_for_this_parcel', 'No Shiprocket courier will carry this parcel between these pincodes'));
                const rec = this.quotes[s.seller_id].find(q => q.recommended);
                this.chosen[s.seller_id] = rec ? rec.courier_id : (this.quotes[s.seller_id][0] || {}).courier_id || '';
            });
        },
        book(s) {
            this.call(s, 'book', { parcel: this.parcel(s), courier_id: this.chosen[s.seller_id] || '' }).then(d => {
                if (d.status === 1) { this.quotes[s.seller_id] = []; this.$emit('changed'); }
            });
        },
        act(s, action) {
            this.call(s, action).then(d => {
                if (d.status === 1) {
                    if (action === 'refresh') this.scans[s.seller_id] = d.data.scans || [];
                    this.$emit('changed');
                }
            });
        },
        label(s) {
            // Open the tab first (popup blockers), then point it at the label.
            const win = window.open('', '_blank');
            this.call(s, 'label').then(d => {
                if (d.status === 1 && d.data && this.safeUrl(d.data.url) && win) { win.opener = null; win.location = d.data.url; } else if (win) win.close();
            });
        },
        cancel(s) {
            this.$confirmAction(this.tr('cancel_shipment_confirm', 'The shipment is cancelled in Shiprocket and removed from this order. You can book again afterwards.'),
                { title: this.tr('cancel_shipment_q', 'Cancel this shipment?'), confirmText: this.tr('cancel_shipment', 'Cancel shipment') })
                .then(yes => { if (yes) this.call(s, 'cancel').then(d => { if (d.status === 1) this.$emit('changed'); }); });
        },
        openPickup(s) { this.pickupFor = s; this.pickupOpen = true; },
        registerPickup(address) {
            const s = this.pickupFor;
            this.busy = 'register';
            axios.post(this.$apiUrl + '/orders/shiprocket/register_pickup', this.body(s, { address })).then(r => {
                const d = r.data || {};
                if (d.data && d.data.context) this.replace(d.data.context);
                if (d.status === 1) { this.showMessage('success', d.message); this.pickupOpen = false; } else this.showError(d.message);
            }).catch(() => this.showError(__('something_went_wrong'))).finally(() => { this.busy = ''; });
        },
    },
};
</script>

<style scoped>
.sr-card .od-card-header { display: flex; align-items: center; justify-content: space-between; }
.sr-reload { border: 1px solid var(--ui-border); }
.sr-embedded-head { display: flex; justify-content: flex-end; margin: -4px 0 6px; }
.sr-ship + .sr-ship { margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--ui-border); }
.sr-ship-head { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin-bottom: 8px; color: var(--ui-heading); }
.sr-facts { display: grid; grid-template-columns: 1fr; gap: 4px; margin: 0 0 10px; font-size: 0.875rem; }
.sr-facts div { display: flex; justify-content: space-between; gap: 10px; }
.sr-facts dt { font-weight: 500; color: var(--ui-text-muted); }
.sr-facts dd { margin: 0; text-align: end; color: var(--ui-text); word-break: break-all; }
.sr-status { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; border: 1px solid var(--ui-border-strong); color: var(--ui-text); background: var(--ui-surface-muted); }
.sr-status.is-delivered, .sr-status.is-in_transit, .sr-status.is-out_for_delivery { border-color: var(--theme-primary-500); color: var(--theme-primary-500); background: var(--ui-primary-soft); }
.sr-status.is-undelivered, .sr-status.is-rto, .sr-status.is-rto_completed, .sr-status.is-cancelled { border-color: var(--theme-error-500); color: var(--theme-error-500); background: transparent; }
.sr-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.sr-actions .btn-light { border: 1px solid var(--ui-border); }
.sr-blocking { list-style: none; padding: 0; margin: 0 0 8px; display: grid; gap: 6px; font-size: 0.85rem; color: var(--ui-text-muted); }
.sr-blocking a, .sr-blocking .btn-link { margin-inline-start: 4px; }
.sr-parcel { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.sr-field { display: grid; gap: 2px; font-size: 0.78rem; color: var(--ui-text-muted); margin: 0; }
.sr-meta { margin: 8px 0 0; font-size: 0.82rem; color: var(--ui-text-muted); }
.sr-meta b { color: var(--ui-text); }
.sr-note { margin: 8px 0 0; padding: 7px 10px; border: 1px solid var(--ui-border-strong); border-radius: var(--ui-radius-sm); background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.82rem; }
.sr-quotes { display: grid; gap: 6px; margin-top: 10px; max-height: 260px; overflow: auto; }
.sr-quote { display: grid; grid-template-columns: auto 1fr auto; grid-template-areas: "r n p" "r e p"; align-items: center; column-gap: 8px; padding: 7px 10px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm); cursor: pointer; margin: 0; font-size: 0.85rem; }
.sr-quote input { grid-area: r; }
.sr-q-name { grid-area: n; color: var(--ui-text); }
.sr-q-eta { grid-area: e; color: var(--ui-text-muted); font-size: 0.78rem; }
.sr-q-rate { grid-area: p; color: var(--ui-heading); }
.sr-quote.on { border-color: var(--theme-primary-500); background: var(--ui-primary-soft); }
.sr-rec { margin-inline-start: 4px; padding: 0 6px; border-radius: 999px; font-size: 0.7rem; border: 1px solid var(--theme-primary-500); color: var(--theme-primary-500); }
.sr-scans { list-style: none; padding: 0; margin: 10px 0 0; display: grid; gap: 6px; font-size: 0.8rem; border-inline-start: 2px solid var(--ui-border-strong); padding-inline-start: 10px; }
.sr-scans li { display: grid; }
.sr-scans b { color: var(--ui-text); font-weight: 500; }
.sr-scans small { color: var(--ui-text-muted); }
</style>
