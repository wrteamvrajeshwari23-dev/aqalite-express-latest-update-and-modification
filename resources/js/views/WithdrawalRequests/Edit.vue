<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" :no-close-on-backdrop="!readOnly" no-fade static>
        <template #footer><div class="d-flex flex-wrap justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ readOnly ? __('close', 'Close') : __('cancel') }}</b-button>
            <b-button v-if="!readOnly" variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">
                {{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('loading', 'Loading...')"></b-spinner>
            </b-button>
        </div></template>

        <!-- Who asks for what: read from the list row, so the admin decides without leaving the modal -->
        <dl v-if="record" class="wr-summary">
            <div class="wr-summary__row">
                <dt>{{ __('requester', 'Requester') }}</dt>
                <dd>{{ record.name || '-' }} <span class="wr-summary__type">{{ typeLabel }}</span></dd>
            </div>
            <div class="wr-summary__row">
                <dt>{{ __('amount') }}</dt>
                <dd class="wr-summary__amount">{{ $currency }}{{ $money(record.amount) }}</dd>
            </div>
            <div v-if="record.balance !== undefined && record.balance !== null" class="wr-summary__row">
                <dt>{{ __('current_balance', 'Current balance') }}</dt>
                <dd>{{ $currency }}{{ $money(record.balance) }}</dd>
            </div>
            <div class="wr-summary__row">
                <dt>{{ __('request_date', 'Request date') }}</dt>
                <dd>{{ $dateTime(record.created_at) }}</dd>
            </div>
            <div class="wr-summary__row">
                <dt>{{ __('status') }}</dt>
                <dd><span class="figma-status-pill" :class="statusClass(record.status)">{{ statusText(record.status) }}</span></dd>
            </div>
            <div class="wr-summary__row wr-summary__row--full">
                <dt>{{ __('message') }}</dt>
                <dd class="wr-summary__message">{{ record.message || '-' }}</dd>
            </div>
            <template v-if="readOnly">
                <div class="wr-summary__row wr-summary__row--full">
                    <dt>{{ __('remark') }}</dt>
                    <dd class="wr-summary__message">{{ record.remark || '-' }}</dd>
                </div>
                <div class="wr-summary__row">
                    <dt>{{ __('receipt_image') }}</dt>
                    <dd><receipt-thumb :url="record.receipt_image_url" :size="72" :name="__('receipt_image') + ' #' + record.id" /></dd>
                </div>
            </template>
        </dl>

        <form v-if="!readOnly" ref="my-form" @submit.prevent="saveRecord" novalidate>
            <div class="row">
                <div class="col-md-12">
                    <div class="form-group">
                        <label id="wr-status-label">{{ __('status') }}</label>
                        <div class="form-group wr-status-group" role="radiogroup" aria-labelledby="wr-status-label">
                            <label class="wr-status-option wr-status-option--warn" :class="{ 'is-active': status == 0 && status !== '' }">
                                <input type="radio" v-model="status" value="0" class="form-check-input"> {{ __('pending') }}
                            </label>
                            <label class="wr-status-option wr-status-option--success" :class="{ 'is-active': status == 1 }">
                                <input type="radio" v-model="status" value="1" class="form-check-input"> {{ __('approved') }}
                            </label>
                            <label class="wr-status-option wr-status-option--error" :class="{ 'is-active': status == 2 }">
                                <input type="radio" v-model="status" value="2" class="form-check-input"> {{ __('rejected') }}
                            </label>
                        </div>

                        <div class="form-group" v-if="status == 1">
                            <label>{{ __('upload_receipt_image') }}</label><span class="text-danger"> *</span>
                            <file-drop-zone name="receipt_image" accept="image/jpeg,image/png,image/jpg,image/webp"
                                :max-size="2" @change="handleFileUpload" />
                            <span v-if="receiptMissing" class="text-danger small d-block mt-1">
                                {{ __('the_receipt_image_is_required_when_the_status_is_approved', 'Upload the payment receipt to approve this request.') }}
                            </span>
                            <div class="row" v-if="image_url">
                                <div class="col-md-4">
                                    <img class="custom-image wr-receipt-preview" :src="image_url" :title="__('receipt_image')" :alt="__('receipt_image')"/>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="wr-remark">{{ __('remark') }}</label><span class="text-danger" v-if="status == 2"> *</span>
                            <textarea id="wr-remark" v-model="remark" class="form-control" :placeholder="__('remark')" :required="status == 2"></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';
import ReceiptThumb from '../../components/ReceiptThumb.vue';

/**
 * Admin: approve / reject a withdrawal request. Props: record (the list row), readOnly (approved / rejected rows are
 * only shown, not edited).
 */
export default {
    components: { ReceiptThumb },
    props: {
        record: { type: [Object, Boolean], default: null },
        readOnly: { type: Boolean, default: false },
    },
    data : function(){
        return {
            isLoading: false,
            id: this.record ? this.record.id : null,
            status: this.record ? String(this.record.status) : "",
            receipt_image: this.record ? this.record.receipt_image : null,
            remark: this.record ? (this.record.remark || '') : "",
            amount: this.record ? this.record.amount : "",
            image: '',
            // object URL of the picked receipt (was not declared, so the preview never showed)
            image_url: this.record && this.record.receipt_image_url ? this.record.receipt_image_url : '',
            triedSave: false,
        };
    },
    computed: {
        modal_title: function(){
            if (this.readOnly) return __('withdrawal_request_details', 'Withdrawal request details');
            return (this.id ? __('edit') : __('add')) + ' ' + __('withdrawal_requests');
        },
        typeLabel() {
            const t = String((this.record && this.record.type) || '').toLowerCase().replace(/\s+/g, '_');
            if (t === 'seller') return __('seller');
            if (t === 'delivery_boy') return __('delivery_boy');
            if (t === 'user' || t === 'customer') return __('customer', 'Customer');
            return (this.record && this.record.type) || '';
        },
        // Approving needs a receipt picture (the API refuses it without one): a new upload, or one already stored
        hasReceipt() {
            return !!(this.image || this.receipt_image);
        },
        receiptMissing() {
            return this.triedSave && this.status == 1 && !this.hasReceipt;
        },
    },
    methods: {
        statusText(status) {
            return { 0: __('pending'), 1: __('approved'), 2: __('rejected') }[Number(status)] || __('undefine', 'Undefined');
        },
        statusClass(status) {
            return { 0: 'bg-warning', 1: 'bg-success', 2: 'bg-danger' }[Number(status)] || 'bg-secondary';
        },
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
        // Type (JPEG/PNG/WEBP, what the API accepts) and size (2 MB) are checked by <file-drop-zone>; it shows its own error.
        handleFileUpload(file) {
            if (this.image_url && this.image_url.startsWith('blob:')) URL.revokeObjectURL(this.image_url);
            if (!file) {
                this.image = '';
                this.image_url = this.record && this.record.receipt_image_url ? this.record.receipt_image_url : '';
                return;
            }
            this.image = file;
            this.image_url = URL.createObjectURL(file);
        },
        saveRecord: function(){
            this.triedSave = true;
            if (this.status == 1 && !this.hasReceipt) {
                this.showError(__('the_receipt_image_is_required_when_the_status_is_approved', 'Upload the payment receipt to approve this request.'));
                return;
            }
            if (this.status == 2 && (!this.remark || this.remark.trim() === '')) {
                this.showError(__('remark_is_required_when_status_is_rejected'));
                return;
            }

            this.isLoading = true;
            let formData = new FormData();
            if (this.id) {
                formData.append('id', this.id);
            }
            formData.append('status', this.status);
            // only a new picture is sent: the stored one is a path, which the API's image rule refuses
            if (this.image) formData.append('receipt_image', this.image);
            formData.append('remark', this.remark || '');
            formData.append('amount', this.amount);
            let url = this.$apiUrl + '/withdrawal_requests/save';
            if(this.id){
                url = this.$apiUrl + '/withdrawal_requests/update';
            }
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.$eventBus.$emit('withdrawalRequestSaved', data.message);
                    this.hideModal();
                } else {
                    this.showError(data.message);
                    this.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                const msg = error && error.response && error.response.data && error.response.data.message;
                this.showError(msg || (error && error.message) || __('something_went_wrong', 'Something went wrong!'));
            });
        }
    },
    mounted(){
        this.showModal();
    },
    beforeUnmount() {
        if (this.image_url && this.image_url.startsWith('blob:')) URL.revokeObjectURL(this.image_url);
    },
}
</script>

<style scoped>
.wr-status-group {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.wr-status-option {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 38px;
    margin: 0;
    padding: 0 14px;
    border: 1px solid var(--ui-border-strong);
    border-radius: var(--ui-radius);
    background: var(--ui-surface);
    color: var(--ui-text);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}

.wr-status-option .form-check-input {
    position: static;
    margin: 0;
}

.wr-status-option--warn.is-active {
    background: var(--theme-warn-50);
    border-color: var(--theme-warn-500);
    color: var(--theme-warn-700);
}

.wr-status-option--success.is-active {
    background: var(--theme-success-50);
    border-color: var(--theme-success-500);
    color: var(--theme-success-700);
}

.wr-status-option--error.is-active {
    background: var(--theme-error-50);
    border-color: var(--theme-error-500);
    color: var(--theme-error-700);
}

.wr-summary {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px 16px;
    margin: 0 0 16px;
    padding: 14px 16px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
}

.wr-summary__row {
    min-width: 0;
}

.wr-summary__row--full {
    grid-column: 1 / -1;
}

.wr-summary dt {
    margin: 0 0 2px;
    color: var(--ui-text-muted);
    font-size: 12px;
    font-weight: 600;
}

.wr-summary dd {
    margin: 0;
    color: var(--ui-text);
    font-size: 14px;
    word-break: break-word;
}

.wr-summary__amount {
    color: var(--ui-heading) !important;
    font-size: 18px !important;
    font-weight: 700;
}

.wr-summary__type {
    display: inline-block;
    margin-inline-start: 6px;
    padding: 1px 8px;
    border: 1px solid var(--ui-border-strong);
    border-radius: 999px;
    color: var(--ui-text-muted);
    font-size: 11px;
    font-weight: 600;
}

.wr-summary__message {
    white-space: pre-wrap;
}

:global(body.theme-dark) .wr-summary__type {
    color: var(--ui-text-muted) !important;
}

@media (max-width: 480px) {
    .wr-summary {
        grid-template-columns: minmax(0, 1fr);
    }
}

.wr-receipt-preview {
    width: 100%;
    max-width: 160px;
    margin-top: 10px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
}
</style>
