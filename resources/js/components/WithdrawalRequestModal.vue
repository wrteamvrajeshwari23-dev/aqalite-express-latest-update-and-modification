<template>
    <b-modal ref="my-modal" :title="modalTitle" @hidden="$emit('modalClose')" no-fade static>
        <template #footer><div class="d-flex flex-wrap justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading || !!amountError">
                {{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('loading', 'Loading...')"></b-spinner>
            </b-button>
        </div></template>
        <form ref="my-form" @submit.prevent="saveRecord" novalidate>
            <div class="wrm-balance">
                <span class="wrm-balance__label">{{ __('available_balance', 'Available balance') }}</span>
                <strong class="wrm-balance__value">{{ $currency }}{{ $money(availableBalance) }}</strong>
            </div>
            <div class="form-group mb-3">
                <label for="wrm-amount">{{ __('amount') }} ({{ $currency }})</label> <span class="text-danger">*</span>
                <div class="d-flex gap-2 align-items-stretch wrm-amount-row">
                    <input type="number" name="amount" id="wrm-amount" v-model="form.amount" required class="form-control"
                        :class="{ 'is-invalid': touched && amountError }" :placeholder="__('transfer_amount')" min="0.01"
                        step="any" inputmode="decimal" @input="touched = true" :aria-describedby="amountError ? 'wrm-amount-error' : null">
                    <button type="button" class="btn btn-outline-primary text-nowrap" :disabled="availableBalance <= 0"
                        @click="fillFullBalance">
                        {{ __('withdraw_full_balance', 'Withdraw full balance') }}
                    </button>
                </div>
                <span v-if="touched && amountError" id="wrm-amount-error" class="text-danger small d-block mt-1">{{ amountError }}</span>
            </div>
            <div class="form-group">
                <label for="wrm-message">{{ __('message') }}</label> <span class="text-danger">*</span>
                <textarea name="message" id="wrm-message" v-model="form.message" class="form-control" rows="3"
                    :placeholder="__('message')" required></textarea>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';
import Auth from '../Auth.js';

/**
 * Withdrawal request form for a seller or a delivery boy (their own wallet). Used by the shared
 * views/WithdrawalRequests/WithdrawalRequests.vue in the seller and delivery boy panels.
 *
 * Props: type ('seller' | 'delivery_boy'), balance (available balance from the list API), record (an existing request,
 * optional), prefillAmount (fills the amount, e.g. "Withdraw all"), titleKey (lang key of the title noun).
 * Emits saved(message) after a successful save, modalClose when the modal is hidden. It also emits the old
 * `withdrawalRequestsSaved` event bus message for any other listener.
 */
export default {
    name: 'WithdrawalRequestModal',
    props: {
        type: { type: String, required: true },
        balance: { type: [Number, String], default: 0 },
        record: { type: [Object, Boolean], default: null },
        prefillAmount: { type: [Number, String], default: null },
        titleKey: { type: String, default: 'withdrawal_request' },
    },
    emits: ['saved', 'modalClose'],
    data() {
        const rec = this.record || {};
        const prefill = this.prefillAmount !== null && this.prefillAmount !== undefined && this.prefillAmount !== '';
        return {
            isLoading: false,
            touched: prefill,
            form: {
                id: rec.id || null,
                type: this.type,
                type_id: Auth.user ? Auth.user.id : null,
                amount: prefill ? Number(this.prefillAmount) : (rec.amount || ''),
                message: rec.message || '',
            },
        };
    },
    computed: {
        modalTitle() {
            return (this.form.id ? this.__('edit') : this.__('add')) + ' ' + this.__(this.titleKey);
        },
        availableBalance() {
            const n = Number(this.balance);
            return Number.isFinite(n) ? n : 0;
        },
        amountError() {
            const raw = this.form.amount;
            if (raw === '' || raw === null) return this.__('amount_is_required', 'Enter an amount');
            const n = Number(raw);
            if (!Number.isFinite(n) || n < 0.01) return this.__('amount_must_be_greater_than_0', 'Amount must be greater than 0');
            // cents compare: 100.10 typed against a 100.1 balance must not count as more
            if (Math.round(n * 100) > Math.round(this.availableBalance * 100)) {
                return this.__('requested_amount_should_not_greater_then_available_balance');
            }
            return '';
        },
    },
    methods: {
        showModal() {
            this.$refs['my-modal'].show();
        },
        hideModal() {
            this.$refs['my-modal'].hide();
        },
        fillFullBalance() {
            this.form.amount = Math.floor(this.availableBalance * 100) / 100;
            this.touched = true;
        },
        saveRecord() {
            this.touched = true;
            if (this.amountError) return;
            if (!this.form.message || !String(this.form.message).trim()) {
                this.showError(this.__('message_is_required', 'Enter a message'));
                return;
            }
            this.isLoading = true;
            const formData = new FormData();
            Object.keys(this.form).forEach(key => formData.append(key, this.form[key] ?? ''));
            const url = this.$apiUrl + (this.form.id ? '/withdrawal_requests/update' : '/withdrawal_requests/add');
            axios.post(url, formData).then(res => {
                const data = res.data;
                if (data.status === 1) {
                    this.$emit('saved', data.message);
                    this.$eventBus.$emit('withdrawalRequestsSaved', data.message);
                    this.hideModal();
                } else {
                    this.showError(data.message);
                    this.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                const msg = error && error.response && error.response.data && error.response.data.message;
                this.showError(msg || (error && error.message) || this.__('something_went_wrong', 'Something went wrong!'));
            });
        },
    },
    mounted() {
        this.showModal();
    },
};
</script>

<style scoped>
.wrm-balance {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 16px;
    padding: 12px 14px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
}

.wrm-balance__label {
    color: var(--ui-text-muted);
    font-size: 13px;
}

.wrm-balance__value {
    color: var(--ui-heading);
    font-size: 18px;
}

:global(body.theme-dark) .wrm-balance__label {
    color: var(--ui-text-muted) !important;
}

@media (max-width: 480px) {
    .wrm-amount-row {
        flex-wrap: wrap;
    }

    .wrm-amount-row .btn {
        width: 100%;
    }
}
</style>
