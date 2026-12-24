<template>
    <div>
        <page-header title="Uber Direct" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
        <form class="card" @submit.prevent="save">
            <div class="card-body">
                <p class="text-muted">Book Uber couriers for orders from the order page. Orders paid by cash on delivery are not sent to Uber.</p>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="ud_mode">Uber Direct</label>
                        <select id="ud_mode" class="form-select" v-model="form.mode">
                            <option value="disabled">Disabled</option>
                            <option value="admin">On: admin's Uber account</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3" v-for="f in fields" :key="f.key">
                        <label class="form-label" :for="'ud_' + f.key">{{ f.label }}</label>
                        <input :id="'ud_' + f.key" class="form-control" :type="f.secret ? 'password' : 'text'" v-model="form[f.key]" autocomplete="off"
                            :placeholder="f.secret && form[f.key + '_saved'] ? 'Saved. Leave blank to keep it.' : ''">
                    </div>
                    <div class="col-12 mb-2">
                        <div class="form-check">
                            <input id="ud_charge" class="form-check-input" type="checkbox" v-model="form.checkout_charge">
                            <label class="form-check-label" for="ud_charge">Use Uber's quote as the delivery charge at checkout</label>
                        </div>
                        <small class="text-muted">If Uber cannot quote an address, the city's normal delivery charge applies.</small>
                    </div>
                    <div class="col-12 mb-3">
                        <div class="form-check">
                            <input id="ud_robo" class="form-check-input" type="checkbox" v-model="form.robo_courier">
                            <label class="form-check-label" for="ud_robo">Test mode: Uber's Robo Courier (sandbox only, no real courier)</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="ud_hook">Webhook URL (add it in the Uber Direct dashboard)</label>
                        <input id="ud_hook" class="form-control" type="text" readonly :value="form.webhook_url">
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end">
                <button type="submit" class="btn btn-primary" :disabled="saving || !loaded">{{ __('save') }}</button>
            </div>
        </form>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    name: 'UberDirectSettings',
    data() {
        return {
            loaded: false, saving: false,
            form: { mode: 'disabled', client_id: '', client_secret: '', customer_id: '', webhook_secret: '', country: 'GB', dial_code: '44', robo_courier: false, checkout_charge: true, webhook_url: '' },
            fields: [
                { key: 'client_id', label: 'Client ID' },
                { key: 'client_secret', label: 'Client secret', secret: true },
                { key: 'customer_id', label: 'Customer ID' },
                { key: 'webhook_secret', label: 'Webhook signing key', secret: true },
                { key: 'country', label: 'Country code (2 letters)' },
                { key: 'dial_code', label: 'Phone dial code' },
            ],
        };
    },
    created() { this.load(); },
    methods: {
        load() {
            axios.get(this.$apiUrl + '/uber_settings').then(r => {
                if (r.data.status !== 1) { this.showError(r.data.message); return; }
                this.form = { ...this.form, ...r.data.data, client_secret: '', webhook_secret: '' };
                this.loaded = true;
            }).catch(() => this.showError(this.__('something_went_wrong')));
        },
        save() {
            this.saving = true;
            axios.post(this.$apiUrl + '/uber_settings', this.form).then(r => {
                if (r.data.status === 1) { this.showMessage('success', r.data.message); this.load(); }
                else this.showError(r.data.message);
            }).catch(() => this.showError(this.__('something_went_wrong'))).finally(() => { this.saving = false; });
        },
    },
};
</script>
