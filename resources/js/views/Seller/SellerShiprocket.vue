<template>
    <div>
        <page-header :title="tr('shiprocket', 'Shiprocket')" :crumbs="[{ label: __('settings'), to: '/seller/invoice_settings' }]"
            home-to="/seller/dashboard" spacing="mb-4" />

        <div v-if="!loaded" class="text-muted"><b-spinner small /> {{ __('loading') }}</div>

        <div v-else-if="state.status.mode === 'disabled' || !state.status.addon_ready" class="card">
            <div class="card-body sr-off">
                <i class="fas fa-shipping-fast" aria-hidden="true"></i>
                <p class="mb-0">{{ tr('shiprocket_off_for_sellers', 'Shiprocket shipping is not switched on for this store. Ask the store admin if you want to ship with Shiprocket.') }}</p>
            </div>
        </div>

        <template v-else>
            <!-- The seller's own switch: only when it is on is anything to set up (and Shiprocket offered on its orders) -->
            <div class="card mb-4">
                <div class="card-body sr-switch">
                    <div class="sr-switch__text">
                        <label class="sr-switch__label" for="sr_enabled">{{ tr('use_shiprocket', 'Use Shiprocket') }}</label>
                        <p class="sr-switch__hint mb-0">{{ state.status.mode === 'seller'
                            ? tr('use_shiprocket_hint_seller', 'Ship your orders with your own Shiprocket account. Turn it on, then connect your account and register your pickup address below.')
                            : tr('use_shiprocket_hint_admin', "Ship your orders with the store's Shiprocket account. Turn it on, then register your pickup address below.") }}</p>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input id="sr_enabled" class="form-check-input" type="checkbox" role="switch" :checked="state.enabled"
                            :disabled="!canEdit || busy === 'toggle'" @change="toggle($event.target.checked)">
                    </div>
                </div>
            </div>

            <template v-if="state.enabled">
            <!-- Still to do before Shiprocket can ship this seller's orders -->
            <div v-if="state.account && !state.account.configured" class="sr-alert mb-3" role="alert">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                <span>{{ tr('shiprocket_connect_account_warning', 'Connect your Shiprocket account below. Orders can not be shipped with Shiprocket until it is connected.') }}</span>
            </div>
            <div v-else-if="!pickup.registered" class="sr-alert mb-3" role="alert">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                <span>{{ pickup.switched_off
                    ? tr('shiprocket_pickup_switched_off', 'This pickup address is switched off in Shiprocket. Switch it on in the Shiprocket panel.')
                    : tr('shiprocket_register_pickup_warning', 'Register your pickup location below. Couriers can not collect your parcels, and orders can not be shipped with Shiprocket, until it is registered.') }}</span>
            </div>

            <!-- Own account (Seller own Shiprocket mode) -->
            <div class="card mb-4" v-if="state.account">
                <div class="card-header"><h5 class="card-title mb-0">{{ tr('your_shiprocket_account', 'Your Shiprocket account') }}</h5></div>
                <div class="card-body">
                    <p class="text-muted small">{{ tr('shiprocket_seller_account_intro', 'Your orders ship with your own Shiprocket account and its wallet. Create an API user in Shiprocket (Settings → API → Configure) and enter its email and password here.') }}</p>
                    <shipping-account-form :schema="state.account" :busy="busy === 'account'" :disabled="!canEdit" @save="saveAccount" />
                </div>
            </div>
            <div class="card mb-4" v-else>
                <div class="card-body text-muted">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ tr('shiprocket_admin_ships_for_you', 'The store ships your orders with its own Shiprocket account. Register your pickup address below so couriers can collect from you.') }}
                </div>
            </div>

            <!-- Pickup address -->
            <div class="card">
                <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="card-title mb-0">{{ tr('shiprocket_pickup_address', 'Pickup address') }}</h5>
                    <span class="sr-badge" :class="pickup.registered ? 'is-ok' : ''">
                        <i class="bi" :class="pickup.registered ? 'bi-check-circle' : 'bi-exclamation-circle'" aria-hidden="true"></i>
                        {{ pickup.registered ? tr('registered_with_shiprocket', 'Registered with Shiprocket') : (pickup.configured ? tr('not_registered_yet', 'Not registered yet') : tr('shiprocket_account_not_connected', 'Shiprocket account not connected')) }}
                        <span v-if="pickup.registered" class="sr-nick">({{ pickup.nickname }})</span>
                    </span>
                </div>
                <div class="card-body">
                    <p class="text-muted small">{{ tr('shiprocket_pickup_intro', 'Couriers collect your parcels from this address. It is added to Shiprocket as a pickup location; Shiprocket may verify the phone number before the first pickup.') }}</p>
                    <p v-if="pickup.switched_off" class="sr-warn"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ tr('shiprocket_pickup_switched_off', 'This pickup address is switched off in Shiprocket. Switch it on in the Shiprocket panel.') }}</p>
                    <pickup-address-form :address="pickup.address || {}" :busy="busy === 'pickup'" :registered="pickup.registered" :disabled="!canEdit || !pickup.configured"
                        can-save @register="registerPickup" @save="savePickup" />
                </div>
            </div>
            </template>
        </template>
    </div>
</template>

<script>
import axios from 'axios';
import ShippingAccountForm from '../../components/ShippingAccountForm.vue';
import PickupAddressForm from '../../components/PickupAddressForm.vue';

/**
 * Seller panel > Shiprocket: the seller's own Shiprocket login ("Seller own Shiprocket" mode, needs One Seller Cart)
 * and the pickup address registered on the account used for the seller (own or the store's).
 */
export default {
    components: { ShippingAccountForm, PickupAddressForm },
    data() {
        return { loaded: false, busy: '', state: { status: { mode: 'disabled' }, enabled: false, account: null, pickup: null } };
    },
    computed: {
        pickup() { return this.state.pickup || { address: {}, registered: false, configured: false }; },
        canEdit() { return typeof this.$sellerCan !== 'function' || this.$sellerCan('seller_settings_update'); },
    },
    created() { this.load(); },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        take(r) {
            if (r.data && r.data.data && r.data.data.status) this.state = r.data.data;
            if (r.data.status === 1) this.showMessage('success', r.data.message); else this.showError(r.data.message);
        },
        load() {
            axios.get(this.$apiUrl + '/seller/shiprocket').then(r => {
                if (r.data.status === 1) this.state = r.data.data; else this.showError(r.data.message);
            }).catch(() => this.showError(__('something_went_wrong'))).finally(() => { this.loaded = true; });
        },
        call(url, body, key) {
            this.busy = key;
            axios.post(this.$apiUrl + url, body).then(this.take).catch(() => this.showError(__('something_went_wrong'))).finally(() => { this.busy = ''; });
        },
        saveAccount(values) { this.call('/seller/shiprocket/save', { settings: values }, 'account'); },
        savePickup(address) { this.call('/seller/shiprocket/save_pickup', { address }, 'pickup'); },
        toggle(on) {
            this.busy = 'toggle';
            axios.post(this.$apiUrl + '/seller/shiprocket/toggle', { enabled: on ? 1 : 0 })
                .then(this.take)
                .catch(() => this.showError(__('something_went_wrong')))
                .finally(() => { this.busy = ''; });
        },
        registerPickup(address) { this.call('/seller/shiprocket/register_pickup', { address }, 'pickup'); },
    },
};
</script>

<style scoped>
.sr-switch { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
.sr-switch__label { display: block; font-weight: 600; color: var(--ui-heading); margin: 0; cursor: pointer; }
.sr-switch__hint { color: var(--ui-text-muted); font-size: 0.85rem; margin-top: 2px; }
.sr-switch .form-switch .form-check-input { width: 2.6em; height: 1.4em; cursor: pointer; }
.sr-alert { display: flex; align-items: flex-start; gap: 8px; padding: 10px 12px; border: 1px solid var(--theme-warn-500); border-radius: var(--ui-radius-sm); background: color-mix(in srgb, var(--theme-warn-500) 10%, transparent); color: var(--ui-heading); font-size: 0.875rem; }
.sr-alert i { color: var(--theme-warn-500); margin-top: 2px; }
.sr-off { display: flex; align-items: center; gap: 14px; color: var(--ui-text-muted); }
.sr-off i { font-size: 1.6rem; color: var(--theme-primary-500); }
.sr-badge { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px; font-size: 0.8rem; font-weight: 600; border: 1px solid var(--ui-border-strong); color: var(--ui-text-muted); }
.sr-badge.is-ok { color: var(--theme-primary-500); border-color: var(--theme-primary-500); background: var(--ui-primary-soft); }
.sr-nick { font-weight: 400; }
.sr-warn { padding: 8px 10px; border: 1px solid var(--theme-error-500); border-radius: var(--ui-radius-sm); color: var(--theme-error-500); font-size: 0.85rem; }
</style>
