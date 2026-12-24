<template>
    <!-- Order page: the customer's legal company name / tax ID printed on this order's invoice (the order's own copy). -->
    <div class="card od-card" v-if="details || editable">
        <div class="od-card-header">
            <h5 class="od-card-title">
                <i class="bi bi-building me-2" aria-hidden="true"></i>
                {{ __('business_details', 'Business details') }}
            </h5>
            <button v-if="editable && !editing" type="button" class="btn btn-sm btn-light obd-edit" @click="startEdit">
                <i class="bi bi-pencil" aria-hidden="true"></i>
                {{ details ? __('edit', 'Edit') : __('add', 'Add') }}
            </button>
        </div>
        <div class="card-body od-card-body text-start">
            <template v-if="!editing">
                <template v-if="details">
                    <div class="od-info-row">
                        <div class="od-info-label">{{ __('legal_company_name', 'Legal company name') }}</div>
                        <div class="od-info-value obd-value">{{ details.legal_name }}</div>
                    </div>
                    <div class="od-info-row mb-0">
                        <div class="od-info-label">{{ label }}</div>
                        <div class="od-info-value obd-value obd-mono">{{ details.tax_id }}</div>
                    </div>
                </template>
                <p v-else class="obd-empty mb-0">{{ __('no_business_details_on_order', 'No business details on this order\'s invoice.') }}</p>
                <p v-if="locked" class="obd-note mb-0">
                    <i class="bi bi-lock me-1" aria-hidden="true"></i>{{ __('business_details_locked_note', 'Locked: the invoice is issued or the order is closed, so its details can no longer change.') }}
                </p>
            </template>
            <form v-else novalidate @submit.prevent="save">
                <div class="mb-2">
                    <label class="form-label" for="obd_name">{{ __('legal_company_name', 'Legal company name') }}</label>
                    <input id="obd_name" v-model="form.legal_name" type="text" maxlength="191" class="form-control" autocomplete="organization">
                </div>
                <div class="mb-2">
                    <label class="form-label" for="obd_tax">{{ label }}</label>
                    <input id="obd_tax" v-model="form.tax_id" type="text" maxlength="30" class="form-control obd-mono">
                </div>
                <small class="obd-note d-block mb-2">{{ __('business_details_admin_help', 'Changes only this order\'s invoice; the customer\'s saved details stay as they are. Leave both empty to remove them.') }}</small>
                <div class="d-flex gap-2 justify-content-end">
                    <button type="button" class="btn btn-sm btn-light" :disabled="saving" @click="editing = false">{{ __('cancel', 'Cancel') }}</button>
                    <button type="submit" class="btn btn-sm btn-primary" :disabled="saving">
                        <b-spinner v-if="saving" small></b-spinner>
                        {{ __('save', 'Save') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    name: 'OrderBusinessDetailsCard',
    props: {
        orderId: { type: [Number, String], required: true },
        details: { type: Object, default: null },
        locked: { type: Boolean, default: false },
        editable: { type: Boolean, default: false },
        label: { type: String, default: 'GSTIN' },
    },
    emits: ['updated'],
    data() {
        return { editing: false, saving: false, form: { legal_name: '', tax_id: '' } };
    },
    methods: {
        startEdit() {
            this.form = { legal_name: (this.details && this.details.legal_name) || '', tax_id: (this.details && this.details.tax_id) || '' };
            this.editing = true;
        },
        save() {
            this.saving = true;
            axios.post(this.$apiUrl + '/orders/business_details', { order_id: this.orderId, ...this.form })
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.editing = false;
                        this.$emit('updated', data.data || {});
                        this.showMessage('success', data.message);
                    } else {
                        this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong'));
                    }
                })
                .catch(e => this.showError((e.response && e.response.data && e.response.data.message) || __('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.saving = false; });
        },
    },
};
</script>

<style scoped>
.od-card-header { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.obd-edit { display: inline-flex; align-items: center; gap: 4px; border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); }
.obd-edit:hover { background: var(--ui-surface-muted); color: var(--ui-heading); }
.obd-value { word-break: break-word; }
.obd-mono { font-family: var(--bs-font-monospace, monospace); letter-spacing: 0.02em; }
.obd-empty { color: var(--ui-text-muted); }
.obd-note { margin-top: 10px; color: var(--ui-text-muted); font-size: 12px; }
</style>
