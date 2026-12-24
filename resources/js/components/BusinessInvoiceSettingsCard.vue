<template>
    <!-- Invoice Settings (admin) > Customer business details: global, so every seller's invoices and the apps use the same labels. -->
    <form class="card settings-section-card" novalidate @submit.prevent="save">
        <div class="card-header">
            <h4 class="card-title float-none">{{ __('customer_business_details', 'Customer business details') }}</h4>
            <p class="settings-card-desc">{{ __('customer_business_details_desc', 'Customers (website and apps, switched per module) can add their legal company name and tax ID to their invoices. They save it once in their profile or at checkout; each order keeps its own copy, so later changes never alter an issued invoice.') }}</p>
        </div>
        <div class="card-body" v-if="!loaded">
            <div class="text-center py-4"><b-spinner small></b-spinner></div>
        </div>
        <div class="card-body biz-body" v-else>
            <div class="setting-rows">
                <div v-for="m in f.modules" :key="m.id" class="setting-row">
                    <div class="setting-row__text">
                        <label class="setting-row__label" :for="'biz_enabled_' + m.id">{{ __('business_invoices', 'Business invoices') }} - {{ m.name }}</label>
                        <p class="setting-row__desc">{{ __('business_invoices_help', 'Shows "Business details" in the customer profile and an "Add business details to invoice" switch at checkout.') }}</p>
                    </div>
                    <div class="setting-row__control form-check form-switch">
                        <input :id="'biz_enabled_' + m.id" class="form-check-input" type="checkbox" role="switch" v-model="m.enabled" :true-value="1" :false-value="0" :disabled="!canEdit">
                    </div>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-12 col-md-6">
                    <label for="biz_label">{{ __('customer_tax_id_label', 'Customer tax ID label') }}</label>
                    <input id="biz_label" type="text" maxlength="30" class="form-control" v-model="f.business_tax_id_label" placeholder="GSTIN" :disabled="!canEdit">
                </div>
                <div class="col-12 col-md-6">
                    <label for="biz_column">{{ __('tax_column_heading', 'Tax column heading') }}</label>
                    <input id="biz_column" type="text" maxlength="30" class="form-control" v-model="f.invoice_tax_column_label" placeholder="Tax" :disabled="!canEdit">
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end" v-if="loaded && canEdit">
            <b-button type="submit" variant="primary" :disabled="saving">
                <b-spinner v-if="saving" small></b-spinner><i v-else class="bi bi-check2"></i>
                {{ __('save', 'Save') }}
            </b-button>
        </div>
    </form>
</template>

<script>
import axios from 'axios';

export default {
    name: 'BusinessInvoiceSettingsCard',
    props: {
        canEdit: { type: Boolean, default: true },
    },
    // preview: { business_tax_id_label, invoice_tax_column_label } as typed, so the live invoice preview follows it.
    emits: ['preview'],
    data() {
        return {
            loaded: false,
            saving: false,
            f: { modules: [], business_tax_id_label: '', invoice_tax_column_label: '' },
        };
    },
    computed: {
        url() {
            return this.$apiUrl + '/store_settings/invoice_settings/business';
        },
    },
    watch: {
        'f.business_tax_id_label'() { this.emitPreview(); },
        'f.invoice_tax_column_label'() { this.emitPreview(); },
    },
    created() {
        this.load();
    },
    methods: {
        emitPreview() {
            if (!this.loaded) return;
            this.$emit('preview', { business_tax_id_label: this.f.business_tax_id_label, invoice_tax_column_label: this.f.invoice_tax_column_label });
        },
        apply(data) {
            const s = (data && data.settings) || {};
            this.f = {
                modules: (Array.isArray(s.modules) ? s.modules : []).map(m => ({ id: m.id, name: m.name, enabled: Number(m.enabled) === 1 ? 1 : 0 })),
                business_tax_id_label: s.business_tax_id_label || '',
                invoice_tax_column_label: s.invoice_tax_column_label || '',
            };
        },
        load() {
            axios.get(this.url)
                .then(({ data }) => { if (data && data.status === 1) this.apply(data.data); })
                .catch(() => {})
                .finally(() => { this.loaded = true; this.emitPreview(); });
        },
        save() {
            this.saving = true;
            axios.post(this.url, this.f)
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.apply(data.data);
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
/* Space between the last fields and the Save footer (the global settings card rules leave none). */
.settings-section-card > .card-body.biz-body {
    padding-bottom: 20px !important;
}
</style>
