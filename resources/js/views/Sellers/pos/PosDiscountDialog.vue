<template>
    <!-- Bill discount (F4): a percentage or an amount. A percentage is saved as its amount. -->
    <pos-dialog :title="__('add_discount')" icon="bi bi-percent" width="440px" @close="$emit('close')">
        <form id="posDiscountForm" novalidate @submit.prevent="apply">
            <div class="pd-field">
                <label for="discountPercentage" class="pd-label">{{ __('discount_percentage') }}</label>
                <div class="input-group">
                    <input type="number" class="form-control" id="discountPercentage" v-model.number="form.percentage" min="0" max="100" step="1"
                        :class="{ 'is-invalid': errors.percentage }" :aria-invalid="!!errors.percentage" @input="clamp('percentage', $event)">
                    <span class="input-group-text">%</span>
                </div>
                <div v-if="errors.percentage" class="pd-error">{{ errors.percentage }}</div>
                <div class="pd-hint mt-1">{{ __('subtotal') }}: {{ $currency }} {{ Number(subtotal).toFixed(2) }}</div>
            </div>
            <div class="pd-field">
                <label for="discountAmount" class="pd-label">{{ __('discount_amount') }}</label>
                <div class="input-group">
                    <span class="input-group-text">{{ $currency }}</span>
                    <input type="number" class="form-control" id="discountAmount" v-model.number="form.amount" min="0" :max="subtotal" step="0.01"
                        :class="{ 'is-invalid': errors.amount }" :aria-invalid="!!errors.amount" @input="clamp('amount', $event)">
                </div>
                <div v-if="errors.amount" class="pd-error">{{ errors.amount }}</div>
                <div class="pd-hint mt-1">{{ __('discount_amount_not_exceed_total') }}</div>
            </div>
            <p class="pdd-info mb-0"><i class="bi bi-info-circle" aria-hidden="true"></i>{{ __('discount_info_message') }}</p>
        </form>
        <template #footer>
            <button type="button" class="pd-btn" @click="$emit('close')">{{ __('cancel') }}</button>
            <button type="button" class="pd-btn pd-danger" @click="$emit('clear')">{{ __('clear_discount') }}</button>
            <button type="submit" form="posDiscountForm" class="pd-btn pd-primary">{{ __('apply_discount') }}</button>
        </template>
    </pos-dialog>
</template>

<script>
import PosDialog from './PosDialog.vue';

export default {
    name: 'PosDiscountDialog',
    components: { PosDialog },
    props: {
        discount: { type: Object, default: () => ({ percentage: 0, amount: 0 }) },
        subtotal: { type: Number, default: 0 },
    },
    emits: ['apply', 'clear', 'close'],
    data() {
        return {
            form: { percentage: Number(this.discount.percentage) || 0, amount: Number(this.discount.amount) || 0 },
            errors: { percentage: '', amount: '' },
        };
    },
    methods: {
        /** No minus sign; a percentage up to 100, an amount up to the subtotal. */
        clamp(type, event) {
            this.errors[type] = '';
            let value = Math.max(0, Number(String(event.target.value).replace('-', '')) || 0);
            value = type === 'percentage' ? Math.min(100, value) : Math.min(this.subtotal, value);
            if (String(event.target.value) !== '' && Number(event.target.value) !== value) event.target.value = value;
            this.form[type] = value;
        },
        apply() {
            const pct = Number(this.form.percentage) || 0;
            const amt = Number(this.form.amount) || 0;
            this.errors = { percentage: '', amount: '' };
            if (pct < 0 || pct > 100) this.errors.percentage = this.__('percentage_cannot_exceed_100', 'Enter a percentage from 0 to 100');
            if (amt < 0) this.errors.amount = this.__('pos_amount_not_negative', 'The amount cannot be negative');
            else if (amt > this.subtotal) this.errors.amount = this.__('discount_cannot_exceed_subtotal', 'The discount cannot be more than the subtotal');
            if (this.errors.percentage || this.errors.amount) return;
            // A percentage becomes its amount (so the discount does not change when lines are added later).
            const result = pct > 0
                ? { percentage: 0, amount: Number((this.subtotal * pct / 100).toFixed(2)) }
                : { percentage: 0, amount: amt };
            this.$emit('apply', result);
        },
    },
};
</script>

<style scoped>
.pdd-info { display: flex; gap: 8px; font-size: 13px; color: var(--theme-info-500); }
.pdd-info i { flex: none; line-height: 1.4; }
.pd-btn.pd-danger { color: var(--theme-error-500); border-color: color-mix(in srgb, var(--theme-error-500) 45%, var(--ui-border-strong)); }
.pd-btn.pd-danger:hover { color: var(--theme-error-500); border-color: var(--theme-error-500); }
</style>
