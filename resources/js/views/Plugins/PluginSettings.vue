<template>
    <div>
        <page-header :title="(schema && schema.name ? schema.name + ' – ' : '') + __('settings')"
            :crumbs="[{ label: __('settings'), to: '/system_settings' }, { label: tr('plugin_addons', 'Add-ons'), to: '/plugins' }]" spacing="mb-4" />
        <div class="card">
            <div class="card-body">
                <div v-if="!schema" class="text-muted"><b-spinner small /> {{ __('loading') }}</div>
                <template v-else>
                    <p class="text-muted small mb-1">{{ tr('shiprocket_admin_setup_note', "Enter the login of a Shiprocket API user (Shiprocket: Settings → API → Configure). Sellers' pickup addresses are registered on this account from the seller panel or the order page.") }}</p>
                    <p class="text-muted small" v-if="mode === 'seller'">{{ tr('shiprocket_admin_account_unused_in_seller_mode', 'Shiprocket is set to Seller own account: sellers ship with their own accounts, this account is not used.') }}</p>
                    <shipping-account-form :schema="schema" :busy="busy" @save="save" />
                </template>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import ShippingAccountForm from '../../components/ShippingAccountForm.vue';

/** Settings > Add-ons > <add-on> settings: the admin's own courier account (Shiprocket login, mode, webhook token). */
export default {
    components: { ShippingAccountForm },
    data() {
        return { schema: null, busy: false, mode: '' };
    },
    created() {
        this.load();
        axios.get(this.$apiUrl + '/shiprocket/status').then(r => { if (r.data.status === 1) this.mode = r.data.data.mode; }).catch(() => {});
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        load() {
            axios.get(this.$apiUrl + '/plugins/settings', { params: { slug: this.$route.params.slug } }).then(r => {
                if (r.data.status === 1) this.schema = r.data.data; else { this.showError(r.data.message); this.$router.push('/plugins'); }
            }).catch(() => this.showError(__('something_went_wrong')));
        },
        save(values) {
            this.busy = true;
            axios.post(this.$apiUrl + '/plugins/settings/save', { slug: this.$route.params.slug, settings: values }).then(r => {
                if (r.data.status === 1) { this.schema = r.data.data; this.showMessage('success', r.data.message); } else this.showError(r.data.message);
            }).catch(() => this.showError(__('something_went_wrong'))).finally(() => { this.busy = false; });
        },
    },
};
</script>
