<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" scrollable no-close-on-backdrop no-fade static>
        <template #footer><div class="d-flex flex-wrap justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading || graterAmount === true">{{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
            </b-button>
        </div></template>
        <form ref="my-form" @submit.prevent="saveRecord">
            <div class="row">
                <div class="form-group col-12">
                    <label>{{ __('delivery_boy') }}</label>
                    <!-- AppSelect works with ids; the page keeps the chosen delivery boy object. -->
                    <AppSelect :options="riderOptions.map(d => ({ id: d.id, name: customLabelOption(d) }))"
                        :model-value="fundTransfers.deliveryBoy ? fundTransfers.deliveryBoy.id : ''"
                        @update:model-value="pickRider"
                        :disabled="!!rider"
                        :placeholder="__('delivery_boy')" />
                    <div class="db-selected-card mt-2" v-if="fundTransfers.deliveryBoy">
                        <div class="db-selected-item"><span class="db-selected-label">{{ __('name') }}</span><span class="db-selected-value">{{ fundTransfers.deliveryBoy.name }}</span></div>
                        <div class="db-selected-item"><span class="db-selected-label">{{ __('mobile') }}</span><span class="db-selected-value">{{ fundTransfers.deliveryBoy.mobile }}</span></div>
                        <div class="db-selected-item"><span class="db-selected-label">{{ __('id') }}</span><span class="db-selected-value">#{{ fundTransfers.deliveryBoy.id }}</span></div>
                        <div class="db-selected-item"><span class="db-selected-label">{{ __('balance') }}</span><span class="db-selected-value">{{ $currency }}{{ $money(balance) }}</span></div>
                    </div>
                </div>
                <div class="form-group col-12">
                    <label for="amount">{{ __('transfer_amount') }} ({{ $currency }})</label>
                    <div class="input-group">
                        <input type="number" name="amount" id="amount" v-model="fundTransfers.amount" @keyup="checkAmount" required class="form-control"
                            :placeholder="__('transfer_amount')" @input="validateFundTransfer(); checkAmount()" step="0.01" min="0.01">
                        <button type="button" class="btn btn-outline-secondary" :disabled="!fundTransfers.deliveryBoy || !(balance > 0)" @click="fillFullAmount">
                            {{ __('full_amount', 'Full amount') }}
                        </button>
                    </div>
                    <span class="text-danger small d-block mt-1" v-if="graterAmount === true">{{ __('you_can_not_enter_amount_greater_than_balance') }}</span>
                    <span v-if="validationErrorFundTransfer" class="text-danger small d-block mt-1">{{ validationErrorFundTransfer }}</span>
                </div>
                <div class="form-group col-12">
                    <label for="message">{{ __('message') }}</label>
                    <textarea name="message" id="message" v-model="fundTransfers.message" class="form-control" rows="3" maxlength="500" :placeholder="__('message')" ></textarea>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';

/**
 * Pay out a delivery boy's balance (fund transfer, debit). Opened from Fund Transfers, the rider list and the rider
 * profile. Props: deliveryBoys (riders to pick from), rider (a rider object to pre-select and lock: id, name, mobile, balance).
 */
export default {
    props: {
        record: { type: Object, default: null },
        deliveryBoys: { type: Array, default: null },
        rider: { type: Object, default: null },
    },
    emits: ['modalClose'],
    data : function(){
        return {
            isLoading: false,
            graterAmount:false,
            fundTransfers:{
                id: this.record ? this.record.id : null ,
                deliveryBoy: this.rider ? { ...this.rider } : null,
                amount: this.record ? this.record.amount : "" ,
                message: this.record ? this.record.message : "" ,
            },
            validationErrorFundTransfer: null,

        };
    },
    computed: {
        modal_title() {
            if (this.fundTransfers.id) return __('edit') + ' ' + __('fund_transfer');
            if (this.rider && this.rider.name) return __('pay_balance_to', 'Pay balance to') + ' ' + this.rider.name;
            return __('add') + ' ' + __('fund_transfer');
        },
        riderOptions() {
            const list = Array.isArray(this.deliveryBoys) ? this.deliveryBoys.slice() : [];
            if (this.rider && !list.some(d => String(d.id) === String(this.rider.id))) list.unshift(this.rider);
            return list;
        },
        balance() {
            return Number((this.fundTransfers.deliveryBoy || {}).balance) || 0;
        },
    },
    methods: {
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
        pickRider(id) {
            this.fundTransfers.deliveryBoy = this.riderOptions.find(d => String(d.id) === String(id)) || '';
            this.checkAmount();
        },
        fillFullAmount() {
            this.fundTransfers.amount = Number(this.balance.toFixed(2));
            this.validationErrorFundTransfer = null;
            this.checkAmount();
        },
        validateFundTransfer() {
            if (this.fundTransfers.amount < 0) {
                this.validationErrorFundTransfer = __('amount_must_be_greater_than_0', 'Amount must be greater than 0');
                this.fundTransfers.amount = null;
            } else {
                this.validationErrorFundTransfer = null;
            }
        },
        customLabelOption({ name, balance }){
            return `${name} · ${__('balance')}: ${this.$currency}${this.$money(balance || 0)}`;
        },
        checkAmount(){
            if (!this.fundTransfers.deliveryBoy) { this.graterAmount = false; return; }
            this.graterAmount = Math.round((parseFloat(this.fundTransfers.amount) || 0) * 100) > Math.round(this.balance * 100);
        },

        saveRecord: function () {
            if (!this.fundTransfers.deliveryBoy) {
                this.showError(__('select_delivery_boy', 'Select a delivery boy'));
                return;
            }
            if (!(parseFloat(this.fundTransfers.amount) > 0)) {
                this.showError(__('amount_must_be_greater_than_0', 'Amount must be greater than 0'));
                return;
            }
            const amount = this.$currency + this.$money(this.fundTransfers.amount);
            this.$swal.fire({
                title: __('pay_balance_confirm', 'Record a payment of :amount to :name?')
                    .replace(':amount', amount).replace(':name', this.fundTransfers.deliveryBoy.name || ('#' + this.fundTransfers.deliveryBoy.id)),
                text: __('pay_balance_confirm_text', 'The amount is taken off this delivery boy\'s balance.'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: __('record', 'Record'),
                cancelButtonText: __('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
            }).then(result => {
                if (result.isConfirmed) this.submit();
            });
        },
        submit() {
            let vm = this;
            this.isLoading = true;
            let formObject = this.fundTransfers;
            let formData = new FormData();
            for(let key in formObject){
                if (key === 'deliveryBoy'){
                    formData.append(key, JSON.stringify({ id: formObject[key].id }));
                }
                else{
                    formData.append(key, formObject[key] ?? '');
                }
            }
            axios.post(this.$apiUrl + '/fund_transfers/save', formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.$eventBus.$emit('fundTransfersSaved', data.message);
                    this.hideModal();
                }else{
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isLoading = false;
                if (error.fvShown) return;
                this.showError((error.response && error.response.data && error.response.data.message) || error.message || __('something_went_wrong', 'Something went wrong!'));
            });
        }
    },
    mounted(){
        this.showModal();
    }
}
</script>

<style scoped>
/* Selected delivery boy summary */
.db-selected-card {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px 16px;
    padding: 12px 14px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
}

.db-selected-item {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.db-selected-label {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.02em;
    color: var(--ui-text-muted);
}

.db-selected-value {
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-heading);
    overflow-wrap: anywhere;
}
</style>
