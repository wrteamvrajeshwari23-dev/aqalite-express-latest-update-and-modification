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
                        :model-value="transactions.deliveryBoy ? transactions.deliveryBoy.id : ''"
                        @update:model-value="pickRider"
                        :disabled="!!rider"
                        :placeholder="__('delivery_boy')" />
                    <div class="db-selected-card mt-2" v-if="transactions.deliveryBoy">
                        <div class="db-selected-item"><span class="db-selected-label">{{ __('name') }}</span><span class="db-selected-value">{{ transactions.deliveryBoy.name }}</span></div>
                        <div class="db-selected-item"><span class="db-selected-label">{{ __('mobile') }}</span><span class="db-selected-value">{{ transactions.deliveryBoy.mobile }}</span></div>
                        <div class="db-selected-item"><span class="db-selected-label">{{ __('id') }}</span><span class="db-selected-value">#{{ transactions.deliveryBoy.id }}</span></div>
                        <div class="db-selected-item"><span class="db-selected-label">{{ __('cash_in_hand', 'Cash in hand') }}</span><span class="db-selected-value">{{ $currency }}{{ $money(cashHeld) }}</span></div>
                    </div>
                </div>
                <div class="form-group col-12">
                    <label for="amount">{{ __('amount_received', 'Amount received') }} ({{ $currency }})</label>
                    <div class="input-group">
                        <input type="number" name="amount" id="amount" v-model="transactions.amount" @keyup="checkAmount" required class="form-control"
                            :placeholder="__('amount_received', 'Amount received')" @input="validateFundTransfer(); checkAmount()" step="0.01" min="0.01">
                        <button type="button" class="btn btn-outline-secondary" :disabled="!transactions.deliveryBoy || !(cashHeld > 0)" @click="fillFullAmount">
                            {{ __('full_amount', 'Full amount') }}
                        </button>
                    </div>
                    <span class="text-danger small d-block mt-1" v-if="graterAmount === true">{{ __('you_can_not_enter_amount_greater_than_balance') }}</span>
                    <span v-if="validationErrorFundTransfer" class="text-danger small d-block mt-1">{{ validationErrorFundTransfer }}</span>
                </div>
                <div class="form-group col-12">
                    <label for="transaction_date"> {{ __('date_time') }}</label>
                    <AppDatePicker time id="transaction_date" name="transaction_date" v-model="transactions.transaction_date" required :placeholder="__('select_date_and_time', 'Select date and time')" />
                </div>
                <div class="form-group col-12">
                    <label for="message">{{ __('message') }}</label>
                    <textarea name="message" id="message" v-model="transactions.message" class="form-control" rows="3" :placeholder="__('message')" ></textarea>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';
import moment from "moment";

/**
 * Record cash a delivery boy hands in. Opened from Cash Collection, the rider list and the rider profile.
 * Props: deliveryBoys (riders to pick from), rider (a rider object to pre-select and lock: id, name, mobile,
 * cash_received), saveUrl (defaults to the admin endpoint; the seller page passes its own).
 */
export default {
    props: {
        record: { type: Object, default: null },
        deliveryBoys: { type: Array, default: null },
        rider: { type: Object, default: null },
        saveUrl: { type: String, default: '' },
    },
    emits: ['modalClose'],
    data : function(){
        return {
            isLoading: false,
            graterAmount:false,
            transactions:{
                id: this.record ? this.record.id : null ,
                deliveryBoy: this.rider ? { ...this.rider } : null,
                amount: this.record ? this.record.amount : "" ,
                transaction_date: this.record ? this.record.transaction_date : moment(new Date()).format('YYYY-MM-DDTHH:mm'),
                message: this.record ? this.record.message : "" ,
            },
            validationErrorFundTransfer : null,

        };
    },
    computed: {
        modal_title() {
            if (this.transactions.id) return __('edit') + ' ' + __('cash_collection');
            if (this.rider && this.rider.name) return __('collect_cash_from', 'Collect cash from') + ' ' + this.rider.name;
            return __('add') + ' ' + __('cash_collection');
        },
        // The pre-selected rider is always in the list, even when the page did not load the riders.
        riderOptions() {
            const list = Array.isArray(this.deliveryBoys) ? this.deliveryBoys.slice() : [];
            if (this.rider && !list.some(d => String(d.id) === String(this.rider.id))) list.unshift(this.rider);
            return list;
        },
        cashHeld() {
            return Number((this.transactions.deliveryBoy || {}).cash_received) || 0;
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
            this.transactions.deliveryBoy = this.riderOptions.find(d => String(d.id) === String(id)) || '';
            this.checkAmount();
        },
        fillFullAmount() {
            this.transactions.amount = Number(this.cashHeld.toFixed(2));
            this.validationErrorFundTransfer = null;
            this.checkAmount();
        },
        validateFundTransfer() {
            if (this.transactions.amount < 0) {
                this.validationErrorFundTransfer = __('amount_must_be_greater_than_0', 'Amount must be greater than 0');
                this.transactions.amount = null;
            } else {
                this.validationErrorFundTransfer = null;
            }
        },
        customLabelOption({ name, cash_received }){
            return `${name} · ${__('cash_in_hand', 'Cash in hand')}: ${this.$currency}${this.$money(cash_received || 0)}`;
        },
        checkAmount(){
            if (!this.transactions.deliveryBoy) { this.graterAmount = false; return; }
            this.graterAmount = Math.round((parseFloat(this.transactions.amount) || 0) * 100) > Math.round(this.cashHeld * 100);
        },

        saveRecord: function () {
            if (!this.transactions.deliveryBoy) {
                this.showError(__('select_delivery_boy', 'Select a delivery boy'));
                return;
            }
            if (!(parseFloat(this.transactions.amount) > 0)) {
                this.showError(__('amount_must_be_greater_than_0', 'Amount must be greater than 0'));
                return;
            }
            const amount = this.$currency + this.$money(this.transactions.amount);
            this.$swal.fire({
                title: __('record_cash_received_confirm', 'Record :amount received from :name?')
                    .replace(':amount', amount).replace(':name', this.transactions.deliveryBoy.name || ('#' + this.transactions.deliveryBoy.id)),
                text: __('record_cash_received_text', 'The amount is taken off the cash this delivery boy holds.'),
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
            let formObject = this.transactions;
            let formData = new FormData();
            for(let key in formObject){
                if (key === 'deliveryBoy'){
                    formData.append(key, JSON.stringify({ id: formObject[key].id }));
                }
                else{
                    formData.append(key, formObject[key] ?? '');
                }
            }
            let url = this.saveUrl || (this.$apiUrl + '/cash_collection/save');
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.$eventBus.$emit('transactionsSaved', data.message);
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
