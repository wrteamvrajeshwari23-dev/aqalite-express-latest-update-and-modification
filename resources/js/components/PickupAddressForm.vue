<template>
    <form class="pickup-form" @submit.prevent="$emit('register', { ...form })">
        <div class="row g-2">
            <div class="col-md-6">
                <label class="form-label" :for="uid + 'name'">{{ tr('contact_name', 'Contact name') }} *</label>
                <input :id="uid + 'name'" v-model.trim="form.name" class="form-control" maxlength="36" :disabled="disabled">
            </div>
            <div class="col-md-6">
                <label class="form-label" :for="uid + 'phone'">{{ tr('mobile', 'Mobile') }} *</label>
                <input :id="uid + 'phone'" v-model.trim="form.phone" class="form-control" maxlength="20" inputmode="tel" :disabled="disabled">
            </div>
            <div class="col-md-6">
                <label class="form-label" :for="uid + 'email'">{{ tr('email', 'Email') }}</label>
                <input :id="uid + 'email'" v-model.trim="form.email" type="email" class="form-control" maxlength="191" :disabled="disabled">
            </div>
            <div class="col-md-6">
                <label class="form-label" :for="uid + 'pincode'">{{ tr('pincode', 'Pincode') }} *</label>
                <input :id="uid + 'pincode'" v-model.trim="form.pincode" class="form-control" maxlength="6" inputmode="numeric" :disabled="disabled">
            </div>
            <div class="col-12">
                <label class="form-label" :for="uid + 'address'">{{ tr('address', 'Address') }} *</label>
                <input :id="uid + 'address'" v-model.trim="form.address" class="form-control" maxlength="255" :disabled="disabled"
                    :placeholder="tr('pickup_address_placeholder', 'Shop number, building, street (at least 10 characters)')">
            </div>
            <div class="col-12">
                <label class="form-label" :for="uid + 'address_2'">{{ tr('landmark', 'Landmark') }}</label>
                <input :id="uid + 'address_2'" v-model.trim="form.address_2" class="form-control" maxlength="255" :disabled="disabled">
            </div>
            <div class="col-md-4">
                <label class="form-label" :for="uid + 'city'">{{ tr('city', 'City') }} *</label>
                <input :id="uid + 'city'" v-model.trim="form.city" class="form-control" maxlength="100" :disabled="disabled">
            </div>
            <div class="col-md-4">
                <label class="form-label" :for="uid + 'state'">{{ tr('state', 'State') }} *</label>
                <input :id="uid + 'state'" v-model.trim="form.state" class="form-control" maxlength="100" :disabled="disabled">
            </div>
            <div class="col-md-4">
                <label class="form-label" :for="uid + 'country'">{{ tr('country', 'Country') }}</label>
                <input :id="uid + 'country'" v-model.trim="form.country" class="form-control" maxlength="64" :disabled="disabled">
            </div>
        </div>
        <div class="pickup-form-foot">
            <button v-if="canSave" type="button" class="btn btn-light" :disabled="busy || disabled" @click="$emit('save', { ...form })">{{ tr('save_address', 'Save address') }}</button>
            <button type="submit" class="btn btn-primary" :disabled="busy || disabled">
                <b-spinner v-if="busy" small /> {{ registered ? tr('register_again_with_shiprocket', 'Register again with Shiprocket') : tr('register_with_shiprocket', 'Register with Shiprocket') }}
            </button>
        </div>
    </form>
</template>

<script>
/**
 * Pickup address of a seller for Shiprocket (EM-SELLER-<id> on the account). Emits register(address) and, with
 * can-save, save(address).
 */
let n = 0;
export default {
    name: 'PickupAddressForm',
    props: {
        address: { type: Object, default: () => ({}) },
        busy: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        registered: { type: Boolean, default: false },
        canSave: { type: Boolean, default: false },
    },
    emits: ['register', 'save'],
    data() {
        return { uid: 'pa' + (++n) + '_', form: {} };
    },
    watch: {
        address: {
            immediate: true,
            handler(a) {
                const keys = ['name', 'phone', 'email', 'address', 'address_2', 'city', 'state', 'pincode', 'country'];
                const out = {};
                keys.forEach(k => { out[k] = (a && a[k]) || ''; });
                if (!out.country) out.country = 'India';
                this.form = out;
            },
        },
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
    },
};
</script>

<style scoped>
.pickup-form .form-label { font-size: 0.82rem; margin-bottom: 2px; color: var(--ui-text-muted); }
.pickup-form-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px; }
</style>
