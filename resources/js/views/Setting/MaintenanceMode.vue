<template>
    <div class="maintenance-page">
        <page-header :title="tr('maintenance_mode', 'Maintenance Mode')"
            :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
        <section class="section">
            <div v-if="liveDown.length" class="mm-strip" role="status">
                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                <span>{{ tr('maintenance_live_warning', 'Under maintenance now:') }} <strong>{{ liveDown.join(', ') }}</strong></span>
            </div>

            <form @submit.prevent="save">
                <div class="card settings-section-card">
                    <div class="card-header">
                        <h4 class="card-title float-none">{{ tr('maintenance_mode', 'Maintenance Mode') }}</h4>
                        <p class="settings-card-desc">{{ tr('maintenance_mode_desc', 'Take the website or an app offline for customers, sellers or delivery boys while you work on it. The admin panel always stays open.') }}</p>
                    </div>
                    <div class="card-body">
                        <div v-if="isLoading" class="text-center py-5"><b-spinner :label="__('loading', 'Loading')"></b-spinner></div>
                        <template v-else>
                            <underline-tabs v-if="languages.length > 1" v-model="langCode" id-prefix="mm-lang" :tabs="languageTabs"
                                :label="tr('language', 'Language')" class="mb-3" />

                            <div class="mm-grid">
                                <div v-for="ch in channelList" :key="ch.key" class="mm-card" :class="{ 'is-down': channels[ch.key].status === 'maintenance' }">
                                    <div class="mm-card__head">
                                        <span class="mm-card__icon"><i :class="ch.icon" aria-hidden="true"></i></span>
                                        <div class="mm-card__title">
                                            <h6>{{ ch.label }}</h6>
                                            <span class="mm-badge" :class="'is-' + channels[ch.key].status">{{ statusLabel(channels[ch.key].status) }}</span>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch" :id="'mm_' + ch.key"
                                                v-model="channels[ch.key].enabled" :aria-label="ch.label">
                                        </div>
                                    </div>
                                    <p class="mm-card__note">{{ ch.note }}</p>

                                    <div class="form-group">
                                        <label :for="'mm_msg_' + ch.key">
                                            {{ tr('maintenance_message', 'Message') }} ({{ currentLanguage.name || langCode }})
                                            <i class="text-danger" v-if="isDefaultLang && channels[ch.key].enabled">*</i>
                                        </label>
                                        <textarea :id="'mm_msg_' + ch.key" class="form-control" rows="3" :maxlength="messageMax"
                                            v-model="channels[ch.key].messages[langCode]"
                                            :placeholder="isDefaultLang
                                                ? tr('maintenance_message_placeholder', 'e.g. We are upgrading our store and will be back soon.')
                                                : tr('maintenance_translation_placeholder', 'Leave empty to show the default-language message')"></textarea>
                                        <small class="settings-help d-flex justify-content-between">
                                            <span>{{ isDefaultLang ? tr('maintenance_message_help', 'Required while maintenance is on.') : tr('maintenance_translation_help', 'Optional.') }}</span>
                                            <span>{{ (channels[ch.key].messages[langCode] || '').length }}/{{ messageMax }}</span>
                                        </small>
                                    </div>

                                    <div class="form-group">
                                        <label :for="'mm_start_' + ch.key">{{ tr('schedule_start', 'Schedule start') }}</label>
                                        <AppDatePicker time :id="'mm_start_' + ch.key" v-model="channels[ch.key].start" :min="today"
                                            :disabled="!channels[ch.key].enabled" :placeholder="tr('maintenance_start_now', 'Now')" />
                                    </div>
                                    <div class="form-group mb-0">
                                        <label :for="'mm_end_' + ch.key">{{ tr('schedule_end', 'Schedule end') }}</label>
                                        <AppDatePicker time :id="'mm_end_' + ch.key" v-model="channels[ch.key].end" :min="channels[ch.key].start || today"
                                            :disabled="!channels[ch.key].enabled" :placeholder="tr('maintenance_end_manual', 'Until turned off')" />
                                    </div>
                                </div>
                            </div>

                            <p class="settings-help mt-3 mb-0">
                                <i class="fas fa-info-circle" aria-hidden="true"></i>
                                {{ tr('maintenance_schedule_help', 'Schedule times use the store time zone. Maintenance turns on at the start and off at the end by itself (needs the cron scheduler).') }}
                            </p>

                            <div class="settings-actions">
                                <b-button type="submit" variant="primary" :disabled="isSaving">
                                    {{ __('save', 'Save') }}
                                    <b-spinner v-if="isSaving" small :label="__('spinning', 'Spinning')"></b-spinner>
                                </b-button>
                            </div>
                        </template>
                    </div>
                </div>
            </form>
        </section>
    </div>
</template>

<script>
import axios from "axios";
import moment from "moment";
import UnderlineTabs from "../../components/UnderlineTabs.vue";

const KEYS = ['web', 'customer_app', 'seller_app', 'delivery_boy_app'];
const blank = () => ({ enabled: false, status: 'live', start: '', end: '', messages: {} });

export default {
    components: { UnderlineTabs },
    data() {
        return {
            isLoading: true,
            isSaving: false,
            languages: [],
            langCode: '',
            messageMax: 500,
            channels: Object.fromEntries(KEYS.map(k => [k, blank()])),
        };
    },
    computed: {
        channelList() {
            return [
                { key: 'web', icon: 'fas fa-globe', label: this.tr('website', 'Website'),
                    note: this.tr('maintenance_note_web', 'The website shows the message instead of the store.') },
                { key: 'customer_app', icon: 'fas fa-mobile-alt', label: this.__('customer_app', 'Customer App'),
                    note: this.tr('maintenance_note_customer', 'The customer app shows the message.') },
                { key: 'seller_app', icon: 'fas fa-store', label: this.__('seller_app', 'Seller App'),
                    note: this.tr('maintenance_note_seller', 'The seller app shows the message. The seller panel stays open.') },
                { key: 'delivery_boy_app', icon: 'fas fa-motorcycle', label: this.__('delivery_boy_app', 'Delivery Boy App'),
                    note: this.tr('maintenance_note_delivery', 'The delivery boy app shows the message.') },
            ];
        },
        languageTabs() {
            return this.languages.map(l => ({ key: l.code, label: l.name + (l.is_default ? ' *' : '') }));
        },
        currentLanguage() {
            return this.languages.find(l => l.code === this.langCode) || {};
        },
        defaultCode() {
            return (this.languages.find(l => l.is_default) || this.languages[0] || {}).code || 'en';
        },
        isDefaultLang() {
            return this.langCode === this.defaultCode;
        },
        liveDown() {
            return this.channelList.filter(c => this.channels[c.key].status === 'maintenance').map(c => c.label);
        },
        today() {
            return moment().format('YYYY-MM-DD');
        },
    },
    created() {
        Promise.all([this.loadLanguages(), this.load()]).finally(() => { this.isLoading = false; });
    },
    methods: {
        tr(key, fallback) { const v = this.__(key, fallback); return v && v !== key ? v : fallback; },
        statusLabel(status) {
            if (status === 'maintenance') return this.tr('under_maintenance', 'Under maintenance');
            if (status === 'scheduled') return this.tr('scheduled', 'Scheduled');
            return this.tr('live', 'Live');
        },
        loadLanguages() {
            return axios.get(this.$apiUrl + '/active_languages').then(res => {
                this.languages = (res.data && res.data.data) || [];
                this.langCode = this.defaultCode;
            }).catch(() => { this.langCode = 'en'; });
        },
        // 'Y-m-d H:i' (server) <-> 'YYYY-MM-DDTHH:mm' (AppDatePicker)
        toPicker(v) { return v ? String(v).replace(' ', 'T').slice(0, 16) : ''; },
        apply(data) {
            if (!data || !data.channels) return;
            if (data.message_max) this.messageMax = data.message_max;
            KEYS.forEach(k => {
                const c = data.channels[k] || {};
                this.channels[k] = {
                    enabled: !!c.enabled,
                    status: c.status || 'live',
                    start: this.toPicker(c.start),
                    end: this.toPicker(c.end),
                    messages: Object.assign({}, c.messages || {}),
                };
            });
        },
        load() {
            return axios.get(this.$apiUrl + '/store_settings/maintenance_mode').then(res => {
                if (res.data.status === 1) this.apply(res.data.data);
                else this.showError(res.data.message);
            }).catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong')));
        },
        save() {
            // the default-language message is required for every channel that is switched on
            const missing = this.channelList.find(c => this.channels[c.key].enabled && !(this.channels[c.key].messages[this.defaultCode] || '').trim());
            if (missing) {
                this.langCode = this.defaultCode;
                this.showError(missing.label + ': ' + this.tr('maintenance_message_required', 'enter the maintenance message in the default language.'));
                return;
            }
            const bad = this.channelList.find(c => {
                const ch = this.channels[c.key];
                return ch.enabled && ch.start && ch.end && ch.end <= ch.start;
            });
            if (bad) {
                this.showError(bad.label + ': ' + this.tr('maintenance_end_after_start', 'the schedule end must be after the start.'));
                return;
            }
            const payload = {};
            KEYS.forEach(k => {
                const ch = this.channels[k];
                payload[k] = { enabled: ch.enabled, start: ch.enabled ? ch.start : '', end: ch.enabled ? ch.end : '', messages: ch.messages };
            });
            this.isSaving = true;
            axios.post(this.$apiUrl + '/store_settings/maintenance_mode/save', { channels: payload }).then(res => {
                if (res.data.status === 1) {
                    this.apply(res.data.data);
                    this.showMessage('success', this.tr('maintenance_saved', 'Maintenance settings saved.'));
                } else {
                    this.showError(res.data.message);
                }
            }).catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.isSaving = false; });
        },
    },
};
</script>

<style scoped>
.mm-strip {
    display: flex;
    align-items: center;
    gap: .6rem;
    margin-bottom: 1rem;
    padding: .75rem 1rem;
    border: 1px solid color-mix(in srgb, var(--theme-warn-500) 45%, transparent);
    border-radius: var(--ui-radius);
    background: color-mix(in srgb, var(--theme-warn-500) 12%, transparent);
    color: var(--ui-text);
}
.mm-strip i { color: var(--theme-warn-500); }
.mm-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 1rem;
}
.mm-card {
    display: flex;
    flex-direction: column;
    padding: 1rem;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    background: var(--ui-surface);
    min-width: 0;
}
.mm-card.is-down { border-color: color-mix(in srgb, var(--theme-warn-500) 55%, transparent); }
.mm-card__head { display: flex; align-items: center; gap: .75rem; }
.mm-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    width: 38px;
    height: 38px;
    border-radius: var(--ui-radius);
    background: var(--ui-primary-soft);
    color: var(--theme-primary-500);
}
.mm-card__title { flex: 1 1 auto; min-width: 0; }
.mm-card__title h6 { margin: 0 0 .2rem; color: var(--ui-heading); font-weight: 600; }
.mm-card__note { margin: .6rem 0 .8rem; font-size: .8rem; color: var(--ui-text-muted); }
.mm-badge {
    display: inline-block;
    padding: .1rem .5rem;
    border-radius: 999px;
    font-size: .72rem;
    font-weight: 600;
    border: 1px solid transparent;
}
.mm-badge.is-live {
    color: var(--theme-success-500);
    background: color-mix(in srgb, var(--theme-success-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-success-500) 35%, transparent);
}
.mm-badge.is-maintenance {
    color: var(--theme-warn-500);
    background: color-mix(in srgb, var(--theme-warn-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-warn-500) 35%, transparent);
}
.mm-badge.is-scheduled {
    color: var(--theme-info-500);
    background: color-mix(in srgb, var(--theme-info-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-info-500) 35%, transparent);
}
.mm-card label { color: var(--ui-text); font-size: .85rem; }
</style>
