<template>
    <b-modal ref="modal" :title="__('send_test_to_me', 'Send test to me')" @hidden="$emit('close')" no-fade static>
        <p class="ttd-intro">
            {{ kind === 'sms'
                ? __('send_test_sms_intro', 'Sends this SMS template with sample values, marked [TEST].')
                : __('send_test_push_intro', 'Sends this notification with sample values, marked [TEST].') }}
        </p>
        <div class="ttd-preview" v-if="previewText">{{ previewText }}</div>

        <template v-if="kind === 'sms'">
            <label for="ttd-phone" class="form-label">{{ __('phone_number_with_country_code', 'Phone number with country code') }}</label>
            <input id="ttd-phone" v-model.trim="phone" type="tel" class="form-control" placeholder="+919876543210"
                autocomplete="tel" @keyup.enter="send">
        </template>
        <template v-else>
            <div class="form-check mb-2">
                <input id="ttd-mine" v-model="useMyDevices" class="form-check-input" type="radio" :value="true">
                <label for="ttd-mine" class="form-check-label">
                    {{ __('my_registered_devices', 'My registered devices') }}
                    <span class="text-muted">({{ myDevices === null ? '…' : myDevices }})</span>
                </label>
            </div>
            <div class="form-check mb-2">
                <input id="ttd-token" v-model="useMyDevices" class="form-check-input" type="radio" :value="false">
                <label for="ttd-token" class="form-check-label">{{ __('a_specific_fcm_token', 'A specific FCM token') }}</label>
            </div>
            <template v-if="!useMyDevices">
                <textarea id="ttd-fcm" v-model.trim="fcmToken" rows="3" class="form-control mb-2"
                    :placeholder="__('paste_fcm_token', 'Paste the device FCM token')"></textarea>
                <AppSelect id="ttd-platform" v-model="platform" :allow-empty="false"
                    :options="[{ id: 'android', name: 'Android' }, { id: 'ios', name: 'iOS' }, { id: 'web', name: __('web', 'Web') }]" />
            </template>
            <p v-else-if="myDevices === 0" class="ttd-hint">
                {{ __('no_registered_devices_hint', 'No device registered for your account. Allow notifications for this panel in the browser, or use a specific FCM token.') }}
            </p>
        </template>

        <template #footer>
            <button type="button" class="btn btn-outline-secondary" @click="$refs.modal.hide()">{{ __('cancel') }}</button>
            <button type="button" class="btn btn-primary" :disabled="sending || !canSend" @click="send">
                <b-spinner v-if="sending" small class="me-1"></b-spinner>
                {{ __('send_test', 'Send test') }}
            </button>
        </template>
    </b-modal>
</template>

<script>
import axios from 'axios';

const PHONE_KEY = 'emarket.template_test.phone';

/**
 * "Send test to me" dialog for SMS and push-notification templates.
 *   <template-test-dialog kind="sms" :template="row" @close="testing = null" />
 * kind 'sms'  -> POST sms_templates/send_test {id, phone}
 * kind 'push' -> POST notification_templates/send_test {type, fcm_token?, platform?}
 */
export default {
    name: 'TemplateTestDialog',
    props: {
        kind: { type: String, required: true }, // 'sms' | 'push'
        template: { type: Object, required: true },
    },
    emits: ['close'],
    data() {
        let phone = '';
        try { phone = localStorage.getItem(PHONE_KEY) || ''; } catch (e) { /* ignore */ }
        return { phone, fcmToken: '', platform: 'android', useMyDevices: true, myDevices: null, sending: false };
    },
    computed: {
        previewText() {
            const t = this.template || {};
            return this.kind === 'sms' ? (t.message || '') : [t.title, t.message].filter(Boolean).join(' — ');
        },
        canSend() {
            if (this.kind === 'sms') return this.phone.replace(/[^\d]/g, '').length >= 7;
            return this.useMyDevices ? this.myDevices !== 0 : this.fcmToken.length > 20;
        },
    },
    mounted() {
        this.$refs.modal.show();
        if (this.kind === 'push') {
            axios.get(this.$apiUrl + '/notification_templates/test_targets')
                .then(({ data }) => {
                    this.myDevices = data && data.status === 1 ? Number(data.data.my_devices || 0) : 0;
                    if (this.myDevices === 0) this.useMyDevices = false;
                })
                .catch(() => { this.myDevices = 0; this.useMyDevices = false; });
        }
    },
    methods: {
        send() {
            if (!this.canSend || this.sending) return;
            this.sending = true;
            let url, payload;
            if (this.kind === 'sms') {
                url = '/sms_templates/send_test';
                payload = { id: this.template.id, phone: this.phone };
                try { localStorage.setItem(PHONE_KEY, this.phone); } catch (e) { /* ignore */ }
            } else {
                url = '/notification_templates/send_test';
                payload = { type: this.template.type, id: this.template.id };
                if (!this.useMyDevices) Object.assign(payload, { fcm_token: this.fcmToken, platform: this.platform });
            }
            axios.post(this.$apiUrl + url, payload)
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        const msg = this.kind === 'sms'
                            ? this.__('test_sms_sent', 'Test SMS sent to') + ' ' + data.data.phone
                            : this.__('test_push_sent', 'Test notification sent to') + ' ' + data.data.sent + ' ' + this.__('devices', 'device(s)');
                        this.showMessage('success', msg);
                        this.$refs.modal.hide();
                    } else {
                        this.showError((data && data.message) || this.__('something_went_wrong'));
                    }
                })
                .catch(err => this.showError((err.response && err.response.data && err.response.data.message) || err.message))
                .finally(() => { this.sending = false; });
        },
    },
};
</script>

<style scoped>
.ttd-intro {
    font-size: 13px;
    color: var(--ui-text-muted);
    margin-bottom: 10px;
}

.ttd-preview {
    font-size: 13px;
    padding: 10px 12px;
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    color: var(--ui-text);
    margin-bottom: 14px;
    white-space: pre-wrap;
    word-break: break-word;
}

.ttd-hint {
    font-size: 12.5px;
    color: var(--theme-warn-600);
    margin: 4px 0 0;
}
</style>
