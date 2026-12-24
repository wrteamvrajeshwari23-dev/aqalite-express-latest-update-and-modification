<template>
    <b-modal :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)" no-footer
        :title="__('send_cart_reminder', 'Send reminder')" @show="loadChannels">
        <p class="reminder-target">
            <i class="bi bi-people"></i>
            <span v-if="all">{{ allText || __('cart_reminder_to_all', 'Every customer in the list (current filters)') }}</span>
            <span v-else>{{ count }} {{ __('cart_reminder_selected', 'selected cart(s)') }}</span>
        </p>

        <div class="reminder-channels">
            <label v-for="c in channelList" :key="c.key" class="reminder-channel" :class="{ 'is-off': !available[c.key] }">
                <input type="checkbox" class="form-check-input m-0" :value="c.key" v-model="picked" :disabled="!available[c.key] || loading">
                <i :class="c.icon"></i>
                <span class="reminder-channel__text">
                    <span class="reminder-channel__name">{{ c.label }}</span>
                    <small v-if="!available[c.key] && !loading" class="reminder-channel__hint">{{ c.off }}</small>
                </span>
            </label>
        </div>

        <p class="reminder-note">
            <i class="bi bi-info-circle"></i>
            <span>
                {{ __('cart_reminder_template_note', 'Uses the Cart Reminder template, the same one the automatic cart reminders use. Sent in the background; one message per customer.') }}
                <template v-if="isAdmin">
                    <router-link v-if="$can('manage_Notification_settings')" to="/notification-templates">{{ __('notification_templates', 'Notification Templates') }}</router-link>
                    <template v-if="$can('manage_Notification_settings') && $can('sms_templates_list')"> · </template>
                    <router-link v-if="$can('sms_templates_list')" to="/sms-templates">{{ __('sms_templates', 'SMS Templates') }}</router-link>
                </template>
            </span>
        </p>

        <div class="d-flex justify-content-end gap-2 mt-3">
            <button type="button" class="btn btn-outline-secondary" @click="$emit('update:modelValue', false)">{{ __('cancel', 'Cancel') }}</button>
            <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" :disabled="!picked.length || sending" @click="send">
                <i class="fa" :class="sending ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i>
                {{ __('send', 'Send') }}
            </button>
        </div>
    </b-modal>
</template>

<script>
import axios from 'axios';

/**
 * "Send reminder" on the admin and seller Abandoned Carts pages: pick push / SMS / e-mail (SMS and e-mail only when they
 * are set up) and queue the reminders.
 *   <cart-reminder-modal v-model="open" :ids="selected" :all="false" :params="filters"
 *       channels-url="/abandoned_carts/reminder_channels" send-url="/abandoned_carts/remind" @sent="selected = []" />
 */
export default {
    name: 'CartReminderModal',
    props: {
        modelValue: { type: Boolean, default: false },
        ids: { type: Array, default: () => [] },
        all: { type: Boolean, default: false },
        params: { type: Object, default: () => ({}) }, // list filters, sent with all=1
        channelsUrl: { type: String, required: true },
        sendUrl: { type: String, required: true },
        isAdmin: { type: Boolean, default: false },
        allText: { type: String, default: '' }, // what "Send to all" reaches, when not the list filters
    },
    emits: ['update:modelValue', 'sent'],
    data() {
        return { available: { push: true, sms: false, email: false }, picked: ['push'], loading: false, sending: false };
    },
    computed: {
        count() {
            return this.ids.length;
        },
        channelList() {
            return [
                { key: 'push', icon: 'bi bi-bell', label: this.__('push_notification', 'Push notification'), off: '' },
                { key: 'sms', icon: 'bi bi-chat-dots', label: this.__('sms', 'SMS'),
                    off: this.__('cart_reminder_sms_off', 'SMS is off (Settings > SMS Settings)') },
                { key: 'email', icon: 'bi bi-envelope', label: this.__('email', 'Email'),
                    off: this.__('cart_reminder_email_off', 'Mail is not set up (Store Settings > Mail)') },
            ];
        },
    },
    methods: {
        loadChannels() {
            this.loading = true;
            axios.get(this.$apiUrl + this.channelsUrl)
                .then(({ data }) => {
                    if (data && data.status === 1 && data.data) this.available = { ...this.available, ...data.data };
                })
                .catch(() => {})
                .finally(() => {
                    this.loading = false;
                    this.picked = this.picked.filter(c => this.available[c]);
                    if (!this.picked.length && this.available.push) this.picked = ['push'];
                });
        },
        send() {
            if (!this.picked.length) return;
            this.sending = true;
            const body = { channels: this.picked };
            if (this.all) Object.assign(body, this.params, { all: 1 });
            else body.ids = this.ids;
            axios.post(this.$apiUrl + this.sendUrl, body)
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.showMessage('success', data.message);
                        this.$emit('update:modelValue', false);
                        this.$emit('sent', data.data || {});
                    } else {
                        this.showError((data && data.message) || this.__('something_went_wrong', 'Something went wrong'));
                    }
                })
                .catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.sending = false; });
        },
    },
};
</script>

<style scoped>
.reminder-target {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 12px;
    font-weight: 600;
    color: var(--ui-text);
}

.reminder-channels {
    display: grid;
    gap: 8px;
}

.reminder-channel {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
    padding: 10px 12px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface);
    color: var(--ui-text);
    cursor: pointer;
}

.reminder-channel:has(input:checked) {
    border-color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 8%, transparent);
}

.reminder-channel.is-off {
    cursor: not-allowed;
    opacity: 0.65;
}

.reminder-channel > i {
    font-size: 16px;
    color: var(--theme-primary-500);
}

.reminder-channel__text {
    display: flex;
    flex-direction: column;
    line-height: 1.3;
}

.reminder-channel__name {
    font-weight: 500;
}

.reminder-channel__hint,
.reminder-note {
    color: var(--ui-text-muted);
    font-size: 12px;
}

.reminder-note {
    display: flex;
    gap: 6px;
    margin: 12px 0 0;
}

.reminder-note a {
    color: var(--theme-primary-500);
}
</style>
