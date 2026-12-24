<template>
    <!-- New customer: name and (optional) mobile; errors show under each field. -->
    <pos-dialog :title="__('register_new_customer')" icon="bi bi-person-plus" width="440px" @close="$emit('close')">
        <form id="posRegisterUserForm" novalidate @submit.prevent="save">
            <div class="pd-field">
                <label for="posCustName" class="pd-label">{{ __('name') }} <span class="req">*</span></label>
                <input type="text" class="form-control" id="posCustName" v-model="form.name" maxlength="191" autocomplete="off"
                    :class="{ 'is-invalid': errors.name }" :aria-invalid="!!errors.name" aria-describedby="posCustNameErr" @input="errors.name = ''">
                <div v-if="errors.name" id="posCustNameErr" class="pd-error">{{ errors.name }}</div>
            </div>
            <div class="pd-field mb-0">
                <label for="posCustMobile" class="pd-label">{{ __('mobile') }}</label>
                <input type="tel" inputmode="tel" class="form-control" id="posCustMobile" v-model.trim="form.mobile" maxlength="16" autocomplete="off"
                    :class="{ 'is-invalid': errors.mobile }" :aria-invalid="!!errors.mobile" aria-describedby="posCustMobileErr" @input="errors.mobile = ''">
                <div v-if="errors.mobile" id="posCustMobileErr" class="pd-error">{{ errors.mobile }}</div>
            </div>
        </form>
        <template #footer>
            <button type="button" class="pd-btn" @click="$emit('close')">{{ __('cancel') }}</button>
            <button type="submit" form="posRegisterUserForm" class="pd-btn pd-primary" :disabled="saving">
                {{ __('register') }}<span v-if="saving" class="spinner-border spinner-border-sm ms-2" aria-hidden="true"></span>
            </button>
        </template>
    </pos-dialog>
</template>

<script>
import PosDialog from './PosDialog.vue';

export default {
    name: 'PosCustomerDialog',
    components: { PosDialog },
    // prefill: text typed in the customer search; a phone-like value fills Mobile, anything else fills Name
    props: { prefill: { type: String, default: '' } },
    emits: ['created', 'close'],
    data() {
        const text = String(this.prefill || '').trim();
        const isPhone = /^\+?[0-9\s-]{5,}$/.test(text);
        return {
            form: { name: isPhone ? '' : text, mobile: isPhone ? text.replace(/[\s-]/g, '') : '' },
            errors: { name: '', mobile: '' },
            saving: false,
        };
    },
    methods: {
        validate() {
            const errors = { name: '', mobile: '' };
            const name = String(this.form.name || '').trim();
            const mobile = String(this.form.mobile || '').replace(/[\s-]/g, '');
            if (!name) errors.name = this.__('name_is_required', 'Name is required');
            else if (name.length < 2) errors.name = this.__('pos_name_too_short', 'Enter at least 2 characters');
            if (mobile && !/^\+?[0-9]{7,15}$/.test(mobile)) errors.mobile = this.__('pos_mobile_invalid', 'Enter a valid mobile number (7-15 digits)');
            this.errors = errors;
            return !errors.name && !errors.mobile;
        },
        /** Server checks (validation, mobile already registered) go under the field they belong to. */
        serverErrors(data) {
            const fieldErrors = (data && data.errors) || {};
            const msg = (data && data.message) || this.__('something_went_wrong');
            const first = v => (Array.isArray(v) ? v[0] : v) || '';
            const mobileError = fieldErrors.mobile || fieldErrors.phone;
            if (fieldErrors.name || mobileError) {
                this.errors = { name: first(fieldErrors.name), mobile: first(mobileError) };
            } else if (msg === this.__('user_with_this_phone_number_already_exists')) {
                // Mobile already registered (matched on the translated message, in any language, not on English words).
                this.errors = { name: '', mobile: msg };
            } else {
                this.errors = { name: msg, mobile: '' };
            }
        },
        save() {
            if (this.saving || !this.validate()) return;
            this.saving = true;
            axios.post('/api/seller/pos/register_user', {
                name: String(this.form.name).trim(),
                mobile: String(this.form.mobile || '').replace(/[\s-]/g, '') || null,
            })
                .then(({ data }) => {
                    if (data && data.status) this.$emit('created', data.data);
                    else this.serverErrors(data);
                })
                .catch(error => this.serverErrors((error.response && error.response.data) || {}))
                .finally(() => { this.saving = false; });
        },
    },
};
</script>
