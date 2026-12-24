<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" no-close-on-backdrop no-fade static>
        <template #footer><div class="d-flex flex-wrap justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading || (graterAmount === true) ">{{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('loading', 'Loading...')"></b-spinner>
            </b-button>
        </div></template>
        <form ref="my-form" @submit.prevent="saveRecord">
            <div class="row">
                <div class="form-group col-12">
                    <label>{{ __('customer') }}</label>
                    <!-- Searched on the server by name, mobile or email (debounced); one customer = one id -->
                    <multiselect v-model="walletTransaction.customer" :options="customerOptions" :searchable="true"
                                 :internal-search="false" :loading="searching" :disabled="!!customer"
                                 :options-limit="50" :clear-on-select="false" :preserve-search="true"
                                 @search-change="onCustomerSearch" @open="onCustomerOpen" @update:model-value="checkAmount"
                                 :placeholder="__('search_customer_name_mobile_email', 'Search customer by name, mobile or email')"
                                 label="name" track-by="id" required>
                        <template #singleLabel="props">
                            <span class="option__desc">
                                <span class="option__title">{{ props.option.name }}</span>
                            </span>
                        </template>
                        <template #option="props">
                            <div class="option__desc">
                                <span class="option__title">{{ props.option.name }}</span>
                                <span class="option__small text-muted"> · #{{ props.option.id }}<template v-if="props.option.mobile"> · {{ $filters.mobileMask(props.option.mobile) }}</template><template v-if="props.option.email"> · {{ $filters.emailMask(props.option.email) }}</template></span>
                                <span class="option__small d-block">{{ __('balance') }}: {{ $currency }}{{ $money(props.option.balance) }}</span>
                            </div>
                        </template>
                        <template #noOptions>{{ __('type_to_search_customers', 'Type a name, mobile or email to search') }}</template>
                        <template #noResult>{{ __('no_customers_found', 'No customers found') }}</template>
                    </multiselect>
                    <div class="customer-summary row g-2 mx-0 mt-2" v-if="walletTransaction.customer">
                        <div class="col-6">
                            <span class="d-block small text-muted">{{ __('name') }}</span><span class="font-weight-bold"> {{ walletTransaction.customer.name }}</span>
                        </div>
                        <div class="col-6">
                            <span class="d-block small text-muted">{{ __('mobile') }}</span><span class="font-weight-bold"> {{ $filters.mobileMask(walletTransaction.customer.mobile || '') || '—' }}</span>
                        </div>
                        <div class="col-6">
                            <span class="d-block small text-muted">{{ __('id') }}</span><span class="font-weight-bold"> {{ walletTransaction.customer.id }}</span>
                        </div>
                        <div class="col-6">
                            <span class="d-block small text-muted">{{ __('balance') }}</span><span class="font-weight-bold"> {{ $currency }}{{ $money(walletTransaction.customer.balance) }}</span>
                        </div>
                    </div>
                </div>
                <div class="form-group col-12 col-sm-6 wallet-field">
                    <label for="type">{{ __('type') }}</label>
                    <select name="type" id="type" class="form-select" v-model="walletTransaction.type" @change="checkAmount">
                        <option value="credit">{{ __('credit') }}</option>
                        <option value="debit">{{ __('debit') }}</option>
                    </select>
                </div>
                <div class="form-group col-12 col-sm-6 wallet-field">
                    <label for="amount">{{ __('amount') }}</label>
                    <input type="number" name="amount" id="amount" v-model="walletTransaction.amount" v-on:keyup="checkAmount" required class="form-control" :placeholder="__('transfer_amount')" min="1" step="0.01"  @input="validateAmount">
                    <span class="text-danger" v-if="graterAmount === true">{{ __('you_can_not_enter_amount_greater_than_balance') }}</span>
                    <span v-if="validationError" class="error">{{ validationError }}</span>
                </div>
                <div class="form-group col-12 mb-0">
                    <label for="message">{{ __('message') }}</label>
                    <textarea name="message" id="message" v-model="walletTransaction.message" class="form-control" rows="3" :placeholder="__('message')" required ></textarea>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';
import Multiselect from 'vue-multiselect'
export default {
    // customer: open with this customer picked (the "Adjust wallet" action on the customer page)
    props: ['record', 'customer'],
    components: {
        Multiselect
    },
    data : function(){
        return {
            isLoading: false,
            graterAmount:false,
            customerOptions: this.customer ? [{ ...this.customer }] : [],
            searching: false,
            searchTimer: null,
            searchSeq: 0,
            walletTransaction:{
                id: this.record ? this.record.id : null ,
                customer: this.customer ? { ...this.customer } : null,
                type: "credit" ,
                amount: this.record ? this.record.amount : "" ,
                message: this.record ? this.record.message : "" ,
                validationError: null,
            },

        };
    },
    computed: {
        modal_title: function(){
            let title = this.id ? __('edit') : __('add') ;
            title += ' ' + __('wallet_transaction');
            return title;
        },
    },
    methods: {
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
         validateAmount() {
            if (this.walletTransaction.amount < 1 ) {
                this.validationError = __('amount_must_be_greater_than_0', 'Amount must be greater than 0');
            } else {
                this.validationError = null;
            }
        },
        
        // Customers come from the admin customers API (name / mobile / email search), 20 at a time.
        onCustomerOpen() {
            if (!this.customerOptions.length) this.searchCustomers('');
        },
        onCustomerSearch(query) {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => this.searchCustomers(query), 300);
        },
        searchCustomers(query) {
            const seq = ++this.searchSeq;
            this.searching = true;
            const search = (query || '').trim();
            axios.get(this.$apiUrl + '/customers', { params: { limit: 20, offset: 0, sort_by: 'id', sort_dir: 'desc', ...(search ? { search } : {}) } })
                .then((res) => {
                    if (seq !== this.searchSeq) return;
                    const rows = (res.data && Array.isArray(res.data.data)) ? res.data.data : [];
                    this.customerOptions = rows.map(u => ({ id: u.id, name: u.name, mobile: u.mobile, email: u.email, balance: u.balance }));
                })
                .catch(() => { if (seq === this.searchSeq) this.customerOptions = []; })
                .finally(() => { if (seq === this.searchSeq) this.searching = false; });
        },
        checkAmount(){
            if((this.walletTransaction.type === 'debit') && this.walletTransaction.customer && (parseFloat(this.walletTransaction.amount) > parseFloat(this.walletTransaction.customer.balance))){
                this.graterAmount = true;
            }else{
                this.graterAmount = false;
            }
        },
        saveRecord: function(){
            let vm = this;
            this.isLoading = true;
            let formObject = this.walletTransaction;
            let formData = new FormData();
            for(let key in formObject){
                if (key === 'customer'){
                    formData.append(key, JSON.stringify(formObject[key]));
                }
                else{
                    formData.append(key, formObject[key]);
                }
            }
            let url = this.$apiUrl + '/wallet_transactions/save';
            if(this.walletTransaction.id){
                url = this.$apiUrl + '/wallet_transactions/update';
            }
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.$eventBus.$emit('walletTransactionsSaved', data.message);
                    this.hideModal();
                }else{
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isLoading = false;
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                }else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
            });
        }
    },
    mounted(){
        this.showModal();
    },
    beforeUnmount() {
        clearTimeout(this.searchTimer);
    }
}
</script>

<style scoped>
@import "../../../../../node_modules/vue-multiselect/dist/vue-multiselect.min.css";

/* Type / Amount: labels on their own line so both inputs sit level */
.wallet-field {
    display: flex;
    flex-direction: column;
    align-items: stretch;
}

.wallet-field > label {
    display: block;
    width: 100%;
    margin-bottom: 6px;
}

.form-group > input.form-control {
    width: 100%;
    height: 42px;
}

.form-group > textarea.form-control {
    width: 100%;
}

/* Selected customer details: compact 2x2 summary tile */
.customer-summary {
    padding: 10px 12px;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    font-size: 13px;
}
</style>
