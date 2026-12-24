<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('sms_gateways_methods_settings')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" spacing="mb-4" />
            <section class="section">
                <p class="text-muted small mb-3">{{ tr('sms_gateway_intro', 'Turn on one gateway. Order, return and verification-code SMS go through it; switching another one on turns this one off.') }}</p>
                <form id="sms_method_settings_form" method="post" @submit.prevent="saveRecord">
                    <div class="row sms-methods-grid">
                        <div v-for="gw in gateways" :key="gw.key" class="col-12 col-lg-6 mb-3">
                            <div class="card h-100 sms-gw" :class="{ 'is-active': active === gw.key }">
                                <div class="card-header d-flex align-items-center gap-2">
                                    <h4 class="card-title float-none mb-0">{{ gw.label }}</h4>
                                    <span v-if="active === gw.key" class="badge sms-gw-badge">{{ tr('active', 'Active') }}</span>
                                    <div class="form-check form-switch ms-auto mb-0">
                                        <input class="form-check-input" type="checkbox" :id="'gw_' + gw.key" :checked="active === gw.key"
                                            :aria-label="gw.label" @change="toggle(gw.key, $event.target.checked)">
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div v-for="f in gw.fields" :key="f.name" class="form-group mb-3">
                                        <label :for="f.name">{{ fieldLabel(f) }}<span v-if="f.required && !(f.secret && isSet(f.name))" class="text-danger text-xs">*</span></label>
                                        <input :type="f.secret ? 'password' : 'text'" :autocomplete="f.secret ? 'new-password' : 'off'" class="form-control"
                                            :id="f.name" v-model="values[f.name]"
                                            :placeholder="f.secret && isSet(f.name) ? tr('saved_leave_blank_to_keep', 'Saved (hidden). Leave blank to keep it') : fieldLabel(f)">
                                    </div>
                                    <div v-if="gw.needs_template_ids" class="sms-gw-note">
                                        <i class="fa fa-info-circle"></i>
                                        {{ tr('sms_gateway_needs_template_ids', 'This gateway sends DLT-registered templates only. Add its template id to every SMS template (SMS Templates) and the OTP template before switching it on.') }}
                                    </div>
                                    <div v-else-if="gw.key === 'fast2sms'" class="sms-gw-note">
                                        <i class="fa fa-info-circle"></i>
                                        {{ tr('sms_gateway_fast2sms_note', 'With a DLT message id on an SMS template it uses the DLT route, otherwise it sends the text on the Quick route.') }}
                                    </div>
                                    <a :href="gw.console_url" target="_blank" rel="noopener" class="small d-inline-flex align-items-center gap-1 mt-2">
                                        <i class="fa fa-external-link-alt"></i>{{ tr('open_gateway_console', 'Open the gateway console') }}
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end">
                        <b-button v-if="$can('sms_settings')" type="submit" id="btn_update" variant="primary" :disabled="isLoading"> {{ __('update') }}
                            <b-spinner v-if="isLoading" small :label="__('loading', 'Loading...')"></b-spinner>
                        </b-button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</template>

<script>
import axios from "axios";

export default {
    data() {
        return {
            isLoading: false,
            gateways: [],
            active: '',
            values: {},
            setFlags: {},
        };
    },
    created() {
        this.getSettings();
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        fieldLabel(f) { return this.tr('sms_field_' + f.name, f.label); },
        isSet(name) { return this.setFlags[name] === true; },
        toggle(key, on) {
            this.active = on ? key : (this.active === key ? '' : this.active);
        },
        getSettings() {
            axios.get(this.$apiUrl + '/sms_settings').then((response) => {
                const d = response.data && response.data.status === 1 ? response.data.data : null;
                if (!d) return;
                this.gateways = d.gateways || [];
                this.active = d.sms_gateway || '';
                const values = {}, flags = {};
                this.gateways.forEach(g => g.fields.forEach(f => {
                    values[f.name] = f.secret ? '' : (d[f.name] || '');
                    if (f.secret) flags[f.name] = d[f.name + '_is_set'] === true;
                }));
                this.values = values;
                this.setFlags = flags;
            }).catch(() => this.showError(__('something_went_wrong')));
        },
        saveRecord() {
            const formData = new FormData();
            formData.append('sms_gateway', this.active);
            Object.keys(this.values).forEach(k => formData.append(k, this.values[k] == null ? '' : this.values[k]));
            this.isLoading = true;
            axios.post(this.$apiUrl + '/sms_settings/save', formData).then(res => {
                if (res.data.status === 1) {
                    this.showMessage('success', res.data.message);
                    this.getSettings();
                } else {
                    this.showError(res.data.message);
                }
            }).catch(error => {
                this.showError((error.response && error.response.data && error.response.data.message) || __('something_went_wrong'));
            }).finally(() => { this.isLoading = false; });
        },
    },
};
</script>

<style scoped>
.sms-gw { border: 1px solid var(--ui-border); transition: border-color .2s; }
.sms-gw.is-active { border-color: var(--theme-primary-500, var(--ui-border-strong)); }
.sms-gw-badge { background: var(--ui-primary-soft); color: var(--theme-primary-700, var(--ui-heading)); font-weight: 600; }
.sms-gw-note { font-size: 0.85rem; color: var(--ui-text-muted); background: var(--ui-surface-muted); border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm); padding: 8px 10px; }
.form-check-input { cursor: pointer; }
</style>
