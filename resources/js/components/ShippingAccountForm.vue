<template>
    <!-- embedded: a plain block (it sits inside another form, e.g. Store Settings > Seller Setting); Enter does not
         submit the outer form and the Update button saves only these fields -->
    <component :is="embedded ? 'div' : 'form'" class="ship-acc" @submit.prevent="save" @keydown.enter="onEnter">
        <p v-if="schema.demo" class="ship-acc-demo"><i class="bi bi-shield-lock" aria-hidden="true"></i>
            {{ tr('shiprocket_login_hidden_in_demo', 'Demo mode: the Shiprocket login details are hidden and can not be changed.') }}</p>
        <div class="ship-acc-row" v-for="f in schema.fields || []" :key="f.key">
            <div class="ship-acc-text">
                <label class="ship-acc-label" :for="'sa_' + f.key">{{ tx(f.label) }}<span v-if="f.required && !(f.secret && secretSet(f.key))" class="text-danger"> *</span></label>
                <p v-if="tx(f.hint)" class="ship-acc-hint">{{ tx(f.hint) }}</p>
            </div>
            <div class="ship-acc-control">
                <select v-if="f.type === 'select'" :id="'sa_' + f.key" v-model="values[f.key]" class="form-select" :disabled="disabled">
                    <option v-for="o in f.options" :key="o.value" :value="o.value">{{ tx(o.label) }}</option>
                </select>
                <!-- Password / secret fields: an eye button shows the saved value (not in demo mode, where it is never sent) -->
                <div v-else-if="isHidden(f) && !schema.demo" class="input-group">
                    <input :id="'sa_' + f.key" v-model.trim="values[f.key]" class="form-control" :disabled="disabled"
                        :type="shown[f.key] ? 'text' : 'password'" maxlength="191" autocomplete="new-password"
                        :placeholder="f.secret && secretSet(f.key) ? tr('leave_blank_to_keep_the_saved_value', 'Saved. Leave blank to keep it.') : ''">
                    <button type="button" class="btn btn-light ship-acc-eye" @click="shown[f.key] = !shown[f.key]"
                        :aria-label="shown[f.key] ? tr('hide', 'Hide') : tr('show', 'Show')" :aria-pressed="shown[f.key] ? 'true' : 'false'">
                        <i class="bi" :class="shown[f.key] ? 'bi-eye-slash' : 'bi-eye'" aria-hidden="true"></i>
                    </button>
                </div>
                <input v-else :id="'sa_' + f.key" v-model.trim="values[f.key]" class="form-control" :disabled="disabled || schema.demo"
                    :type="isHidden(f) ? 'password' : (f.type === 'email' && !schema.demo ? 'email' : 'text')" maxlength="191"
                    :autocomplete="isHidden(f) ? 'new-password' : 'off'"
                    :placeholder="schema.demo && (secretSet(f.key) || values[f.key]) ? '************' : (f.secret && secretSet(f.key) ? tr('leave_blank_to_keep_the_saved_value', 'Saved. Leave blank to keep it.') : '')">
            </div>
        </div>

        <div class="ship-acc-row">
            <div class="ship-acc-text">
                <label class="ship-acc-label" for="sa_auto_awb">{{ tr('shiprocket_assign_awb_automatically', 'Assign Waybill Automatically') }}</label>
                <p class="ship-acc-hint">{{ tr('shiprocket_assign_awb_automatically_hint', 'Gets the tracking number as soon as the parcel is created. Switch off only if you assign couriers inside Shiprocket.') }}</p>
            </div>
            <div class="ship-acc-control form-check form-switch m-0">
                <input id="sa_auto_awb" class="form-check-input" type="checkbox" role="switch" v-model="values.auto_awb" :true-value="1" :false-value="0" :disabled="disabled">
            </div>
        </div>
        <div class="ship-acc-row">
            <div class="ship-acc-text">
                <label class="ship-acc-label" for="sa_auto_pickup">{{ tr('shiprocket_request_pickup_automatically', 'Request Pickup Automatically') }}</label>
                <p class="ship-acc-hint">{{ tr('shiprocket_request_pickup_automatically_hint', 'Books the courier pickup as soon as the waybill is assigned.') }}</p>
            </div>
            <div class="ship-acc-control form-check form-switch m-0">
                <input id="sa_auto_pickup" class="form-check-input" type="checkbox" role="switch" v-model="values.auto_pickup" :true-value="1" :false-value="0" :disabled="disabled">
            </div>
        </div>

        <div class="ship-acc-webhook" v-if="schema.webhook_url">
            <label class="ship-acc-label" for="sa_webhook">{{ tr('shiprocket_tracking_webhook', 'Tracking Updates (Webhook)') }}</label>
            <p class="ship-acc-hint">{{ tr('shiprocket_tracking_webhook_hint', 'Paste this into Shiprocket → Settings → API → Webhooks.') }}</p>
            <div class="input-group">
                <input id="sa_webhook" class="form-control" :value="schema.webhook_url" readonly>
                <button type="button" class="btn btn-light ship-acc-copy" @click="copy"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>{{ tr('copy', 'Copy') }}</button>
            </div>
            <!-- Last tracking call from Shiprocket for this account: shows whether the URL and token are set up right. -->
            <p class="ship-acc-hook" :class="'is-' + hook.state" role="status">
                <i class="bi" :class="hook.icon" aria-hidden="true"></i>
                <span>{{ hook.text }}</span>
            </p>
        </div>

        <div class="ship-acc-foot">
            <span class="ship-acc-state" :class="schema.configured ? 'is-ok' : ''">
                <i class="bi" :class="schema.configured ? 'bi-check-circle' : 'bi-circle'" aria-hidden="true"></i>
                {{ schema.configured ? tr('shiprocket_connected', 'Login details saved') : tr('shiprocket_is_not_configured', 'Shiprocket is not configured yet') }}
            </span>
            <button :type="embedded ? 'button' : 'submit'" class="btn btn-primary" :disabled="busy || disabled || schema.demo" @click="embedded && save()">{{ __('update') }} <b-spinner v-if="busy" small /></button>
        </div>
    </component>
</template>

<script>
/**
 * Settings form of a shipping add-on account (fields from the add-on's module.json): the admin's own account
 * (Store Settings > Seller Setting, "Admin own Shiprocket") and a seller's own account (seller panel > Settings > Shiprocket). Secrets are never sent
 * back; blank keeps the saved one. Emits save({ ...values }).
 */
export default {
    name: 'ShippingAccountForm',
    props: {
        schema: { type: Object, required: true },
        busy: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        embedded: { type: Boolean, default: false },
    },
    emits: ['save'],
    data() {
        return { values: {}, shown: {} };
    },
    watch: {
        schema: { immediate: true, handler(s) { this.values = { ...(s && s.values ? s.values : {}) }; this.shown = {}; } },
    },
    computed: {
        /** Newest of the last accepted / refused tracking call: ok, error or none (nothing received yet). */
        hook() {
            const w = (this.schema && this.schema.webhook_status) || {};
            const ok = w.last_ok_at ? Date.parse(w.last_ok_at) : 0;
            const bad = w.last_error_at ? Date.parse(w.last_error_at) : 0;
            if (bad && bad >= ok) {
                const why = this.tx(w.last_error) || this.tr('shiprocket_webhook_token_did_not_match', 'The webhook token does not match');
                return { state: 'error', icon: 'bi-exclamation-triangle', text: this.tr('shiprocket_webhook_last_refused', 'Last update refused :time: :reason').replace(':time', this.when(w.last_error_at)).replace(':reason', why) };
            }
            if (ok) {
                return { state: 'ok', icon: 'bi-check-circle', text: this.tr('shiprocket_webhook_last_received', 'Last update received :time').replace(':time', this.when(w.last_ok_at)) };
            }
            return { state: 'none', icon: 'bi-clock', text: this.tr('shiprocket_webhook_none_yet', 'No tracking update received yet. Updates arrive once a shipment moves; until then the half-hourly sync keeps tracking up to date.') };
        },
    },
    methods: {
        isHidden(f) { return f.type === 'password' || !!f.secret; },
        save() {
            if (this.schema && this.schema.demo) return;
            if (!this.busy && !this.disabled) this.$emit('save', this.payload());
        },
        // Enter in a field: own form submits itself; embedded, it saves these fields instead of the outer form.
        onEnter(e) {
            if (!this.embedded || (e.target && e.target.tagName === 'TEXTAREA')) return;
            e.preventDefault();
            this.save();
        },
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        // Server sends texts; a bare key (add-on texts not loaded on the server yet) is translated here, else hidden.
        tx(text) {
            if (!text) return '';
            if (!/^[a-z0-9_]+$/.test(text)) return text;
            const v = this.__(text);
            return v && v !== text ? v : '';
        },
        when(iso) {
            const d = iso ? new Date(iso) : null;
            return d && !isNaN(d) ? d.toLocaleString(undefined, { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';
        },
        secretSet(key) { return !!((this.schema.secret_set || {})[key]); },
        payload() { return { ...this.values }; },
        copy() {
            const done = () => this.showMessage('success', this.tr('copied', 'Copied'));
            if (navigator.clipboard) navigator.clipboard.writeText(this.schema.webhook_url).then(done).catch(() => {});
        },
    },
};
</script>

<style scoped>
.ship-acc-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 12px 0; border-bottom: 1px solid var(--ui-border); }
.ship-acc-text { min-width: 0; flex: 1 1 auto; }
.ship-acc-control { flex: 0 0 340px; max-width: 100%; }
.ship-acc-control.form-switch { flex: 0 0 auto; }
.ship-acc-label { display: block; font-weight: 600; color: var(--ui-heading); margin: 0; }
.ship-acc-hint { margin: 2px 0 0; color: var(--ui-text-muted); font-size: 0.82rem; }
.ship-acc-webhook { padding: 12px 0; border-bottom: 1px solid var(--ui-border); }
.ship-acc-webhook .input-group { margin-top: 8px; }
.ship-acc-hook { display: flex; align-items: flex-start; gap: 6px; margin: 8px 0 0; font-size: 0.82rem; color: var(--ui-text-muted); }
.ship-acc-hook i { margin-top: 1px; }
.ship-acc-hook.is-ok { color: var(--theme-success-600, var(--ui-text-muted)); }
.ship-acc-hook.is-error { color: var(--theme-error-600); }
:global(body.theme-dark) .ship-acc-hook.is-ok { color: var(--theme-success-400); }
:global(body.theme-dark) .ship-acc-hook.is-error { color: var(--theme-error-400); }
.ship-acc-copy, .ship-acc-eye { border: 1px solid var(--ui-border-strong); }
.ship-acc-demo { display: flex; align-items: center; gap: 6px; margin: 0 0 8px; padding: 8px 10px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm); color: var(--ui-text-muted); font-size: 0.85rem; }
.ship-acc-foot { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding-top: 14px; }
.ship-acc-state { display: inline-flex; align-items: center; gap: 6px; color: var(--ui-text-muted); font-size: 0.875rem; }
.ship-acc-state.is-ok { color: var(--theme-primary-500); }
@media (max-width: 767px) {
    .ship-acc-row { flex-direction: column; align-items: stretch; }
    .ship-acc-control { flex-basis: auto; }
}
</style>
