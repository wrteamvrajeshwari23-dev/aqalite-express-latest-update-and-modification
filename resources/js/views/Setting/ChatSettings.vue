<template>
    <div>
        <page-header :title="tr('chat_settings', 'Chat Settings')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" spacing="mb-4" />
        <form class="card" @submit.prevent="save">
            <div class="card-body">
                <div class="chat-set-row" v-for="s in switches" :key="s.key">
                    <div><b>{{ tr(s.key, s.label) }}</b><p class="text-muted small mb-0">{{ tr(s.key + '_desc', s.desc) }}</p></div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" :id="s.key" v-model="form[s.key]" :disabled="s.key !== 'chat_enabled' && !form.chat_enabled" :aria-label="tr(s.key, s.label)">
                    </div>
                </div>
                <div class="chat-set-row">
                    <div><b>{{ tr('chat_order_days_after_delivery', 'Order chats stay open after delivery (days)') }}</b>
                        <p class="text-muted small mb-0">{{ tr('chat_order_days_after_delivery_desc', 'Customer and seller can still write this many days after the items are delivered; then the chat becomes read-only.') }}</p></div>
                    <input type="number" min="0" max="90" class="form-control chat-days" v-model.number="form.chat_order_days_after_delivery" :disabled="!form.chat_enabled">
                </div>
                <div v-if="form.chat_ai_enabled && !aiKey" class="chat-set-note"><i class="fa fa-info-circle me-1"></i>{{ tr('chat_ai_needs_provider', 'AI suggestions need an AI provider: add a key and model in Settings > AI Settings.') }} <router-link to="/ai-settings">{{ tr('ai_settings', 'AI Settings') }}</router-link></div>
                <div v-if="!realtime" class="chat-set-note"><i class="fa fa-info-circle me-1"></i>{{ tr('chat_realtime_hint', 'Messages refresh every few seconds. Set Pusher or Reverb in Realtime Settings to deliver them to the apps instantly.') }}</div>

                <!-- Contact details in chat: what each side sees of the other -->
                <div class="chat-vis">
                    <b>{{ tr('chat_contact_visibility', 'Contact details in chat') }}</b>
                    <p class="text-muted small mb-2">{{ tr('chat_contact_visibility_desc', 'Whether the other person\'s email and mobile number show in the chat header, for each kind of user. Masked shows part of it, e.g. +91 98*****210, so****@gmail.com.') }}</p>
                    <div class="chat-vis-table" role="table" :aria-label="tr('chat_contact_visibility', 'Contact details in chat')">
                        <div class="chat-vis-row chat-vis-head" role="row">
                            <span role="columnheader">{{ tr('who_sees', 'Who sees') }}</span>
                            <span role="columnheader"><i class="bi bi-envelope me-1"></i>{{ tr('email', 'Email') }}</span>
                            <span role="columnheader"><i class="bi bi-telephone me-1"></i>{{ tr('mobile', 'Mobile') }}</span>
                        </div>
                        <div v-for="v in viewers" :key="v.key" class="chat-vis-row" role="row">
                            <span role="rowheader"><b>{{ v.label }}</b><small class="text-muted">{{ v.hint }}</small></span>
                            <span v-for="field in ['email', 'mobile']" :key="field" role="cell" class="chat-vis-cell">
                                <small class="chat-vis-label">{{ field === 'email' ? tr('email', 'Email') : tr('mobile', 'Mobile') }}</small>
                                <span class="chat-vis-seg" role="group" :aria-label="v.label + ' – ' + (field === 'email' ? tr('email', 'Email') : tr('mobile', 'Mobile'))">
                                <button v-for="m in modes" :key="m.key" type="button" :class="{ on: form.chat_contact_visibility[v.key][field] === m.key }"
                                    :disabled="!form.chat_enabled" :aria-pressed="form.chat_contact_visibility[v.key][field] === m.key"
                                    @click="form.chat_contact_visibility[v.key][field] = m.key">{{ m.label }}</button>
                                </span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end">
                <b-button type="submit" variant="primary" :disabled="busy">{{ __('update') }} <b-spinner v-if="busy" small /></b-button>
            </div>
        </form>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    data() {
        return {
            busy: false, aiKey: true, realtime: '',
            form: { chat_enabled: true, chat_customer_seller: true, chat_customer_delivery_boy: true, chat_seller_delivery_boy: true, chat_attachments: true, chat_ai_enabled: true, chat_order_days_after_delivery: 7,
                chat_contact_visibility: {
                    admin: { email: 'full', mobile: 'full' }, seller: { email: 'masked', mobile: 'masked' },
                    delivery_boy: { email: 'hidden', mobile: 'full' }, customer: { email: 'hidden', mobile: 'masked' },
                } },
            switches: [
                { key: 'chat_enabled', label: 'Chat', desc: 'Support chats between the store and customers, sellers and delivery boys.' },
                { key: 'chat_customer_seller', label: 'Customer and seller', desc: 'About an order, from the order page.' },
                { key: 'chat_customer_delivery_boy', label: 'Customer and delivery boy', desc: 'While the delivery boy is bringing the order.' },
                { key: 'chat_seller_delivery_boy', label: 'Seller and delivery boy', desc: 'Pickup of an order; sellers and their own delivery boys anytime.' },
                { key: 'chat_attachments', label: 'Images in messages', desc: 'JPG, PNG or WebP up to 5 MB.' },
                { key: 'chat_ai_enabled', label: 'AI reply suggestions', desc: 'Suggest, improve and summarise replies for admins, sellers and delivery boys. Never sent automatically.' },
            ],
        };
    },
    computed: {
        viewers() {
            return [
                { key: 'admin', label: this.tr('admin', 'Admin'), hint: this.tr('chat_vis_admin_hint', 'Customers, sellers and delivery boys') },
                { key: 'seller', label: this.tr('seller', 'Seller'), hint: this.tr('chat_vis_seller_hint', 'Customers, delivery boys, store support') },
                { key: 'delivery_boy', label: this.tr('delivery_boy', 'Delivery boy'), hint: this.tr('chat_vis_delivery_boy_hint', 'Customers, sellers, store support') },
                { key: 'customer', label: this.tr('customer', 'Customer'), hint: this.tr('chat_vis_customer_hint', 'Sellers, delivery boys, store support (apps and website)') },
            ];
        },
        modes() {
            return [{ key: 'full', label: this.tr('show', 'Show') }, { key: 'masked', label: this.tr('masked', 'Masked') }, { key: 'hidden', label: this.tr('hide', 'Hide') }];
        },
    },
    created() { this.load(); },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        load() {
            axios.get(this.$apiUrl + '/chat_settings').then(r => {
                const d = r.data && r.data.status === 1 ? r.data.data : null; if (!d) return;
                Object.keys(this.form).forEach(k => { if (k in d && k !== 'chat_contact_visibility') this.form[k] = d[k]; });
                const vis = d.chat_contact_visibility || {};
                Object.keys(this.form.chat_contact_visibility).forEach(v => Object.assign(this.form.chat_contact_visibility[v], vis[v] || {}));
                this.aiKey = !!d.ai_key_configured; this.realtime = d.realtime_driver || '';
            }).catch(() => {});
        },
        save() {
            this.busy = true;
            axios.post(this.$apiUrl + '/chat_settings/save', this.form).then(r => {
                if (r.data.status === 1) this.showMessage('success', r.data.message); else this.showError(r.data.message);
            }).catch(() => this.showError(__('something_went_wrong'))).finally(() => { this.busy = false; });
        },
    },
};
</script>

<style scoped>
.chat-set-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 12px 0; border-bottom: 1px solid var(--ui-border); }
.chat-set-row:last-of-type { border-bottom: 0; }
.chat-days { width: 110px; }
.chat-set-note { margin-top: 10px; padding: 10px 12px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm); background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.875rem; }
.form-check-input { cursor: pointer; }
.chat-vis { padding-top: 14px; margin-top: 4px; border-top: 1px solid var(--ui-border); }
.chat-vis-table { border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 8px); overflow: hidden; }
.chat-vis-row { display: grid; grid-template-columns: minmax(180px, 1.3fr) 1fr 1fr; gap: 12px; align-items: center; padding: 10px 14px; border-top: 1px solid var(--ui-border); }
.chat-vis-row:first-child { border-top: 0; }
.chat-vis-head { background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.8rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.02em; }
.chat-vis-row > span:first-child { display: grid; min-width: 0; }
.chat-vis-cell { display: flex; align-items: center; gap: 8px; min-width: 0; }
.chat-vis-label { display: none; width: 52px; color: var(--ui-text-muted); }
.chat-vis-row b { color: var(--ui-heading); }
.chat-vis-seg { display: inline-flex; width: max-content; max-width: 100%; border: 1px solid var(--ui-border-strong); border-radius: 8px; overflow: hidden; }
.chat-vis-seg button { border: 0; border-inline-start: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); padding: 5px 12px; font-size: 0.82rem; }
.chat-vis-seg button:first-child { border-inline-start: 0; }
.chat-vis-seg button:hover:not(:disabled):not(.on) { background: var(--ui-surface-muted); }
.chat-vis-seg button.on { background: var(--ui-primary-soft); color: var(--ui-heading); font-weight: 600; box-shadow: inset 0 0 0 1px var(--theme-primary-500); }
.chat-vis-seg button:disabled { opacity: 0.6; cursor: default; }
.chat-vis-seg button:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
@media (max-width: 767px) {
    .chat-vis-head { display: none; }
    .chat-vis-row { grid-template-columns: 1fr; gap: 6px; }
    .chat-vis-label { display: inline; }
}
</style>
