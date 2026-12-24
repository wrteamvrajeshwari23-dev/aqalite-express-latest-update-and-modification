<template>
    <div>
        <page-header :title="__('notification_settings', 'Notification Settings')" :crumbs="[{ label: __('settings', 'Settings'), to: '/system_settings' }]" spacing="mb-4" />

        <div class="figma-main-section-card">
            <div class="card-body p-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                    <div class="flex-grow-1">
                        <search-box v-model="search" :debounce="300" :placeholder="__('search_notifications', 'Search notifications')" />
                    </div>
                    <AppSelect v-model="audience" :options="audienceOptions" :allow-empty="false" size="sm" class="ns-audience" />
                </div>

                <div class="ns-intro">
                    <i class="bi bi-info-circle me-1"></i>{{ __('notification_settings_hint', 'Choose which channels are sent for each notification. Anything turned off here is never sent.') }}
                    <span v-if="saving" class="ns-saving"><b-spinner small class="me-1" />{{ __('saving', 'Saving…') }}</span>
                </div>
                <div v-if="!tableReady && !loading" class="ns-warn">
                    <i class="bi bi-exclamation-triangle me-1"></i>{{ __('notification_settings_table_missing', 'Run the database update (php artisan migrate) to save these settings. Until then every notification is sent.') }}
                </div>

                <div class="table-responsive ns-wrap">
                    <table class="ns-table">
                        <thead>
                            <tr>
                                <th>{{ __('notification', 'Notification') }}</th>
                                <th>{{ __('audience', 'Audience') }}</th>
                                <th class="text-center">{{ __('mail', 'Mail') }}</th>
                                <th class="text-center">{{ __('sms', 'SMS') }}</th>
                                <th class="text-center">{{ __('push', 'Push') }}</th>
                                <th class="text-center">{{ __('edit', 'Edit') }}</th>
                            </tr>
                        </thead>
                        <tbody v-if="loading">
                            <tr><td colspan="6" class="text-center py-4"><b-spinner small /></td></tr>
                        </tbody>
                        <tbody v-else-if="!groups.length">
                            <tr><td colspan="6"><empty-state icon="inbox" compact :title="__('no_matching_notifications', 'No notifications match')" /></td></tr>
                        </tbody>
                        <template v-else>
                        <tbody v-for="g in groups" :key="g.key">
                            <tr class="ns-group" @click="toggleGroup(g.key)">
                                <td colspan="6">
                                    <button type="button" class="ns-group-btn" :aria-expanded="!collapsed[g.key]">
                                        <i :class="collapsed[g.key] ? 'bi bi-chevron-right' : 'bi bi-chevron-down'"></i>
                                        <span>{{ __(g.labelKey, g.label) }}</span>
                                        <span class="ns-count">{{ g.rows.length }}</span>
                                    </button>
                                </td>
                            </tr>
                            <template v-if="!collapsed[g.key]">
                                <tr v-for="row in g.rows" :key="row.event + '|' + row.audience">
                                    <td class="ns-name">{{ __(row.label_key, row.label) }}</td>
                                    <td><span class="ns-aud" :class="'ns-aud--' + row.audience">{{ audienceLabel(row.audience) }}</span></td>
                                    <td v-for="ch in channels" :key="ch" class="text-center">
                                        <span v-if="!row.channels[ch].available" class="ns-dash" :aria-label="__('not_available', 'Not available')">–</span>
                                        <span v-else-if="row.channels[ch].required" class="ns-required" v-b-tooltip.hover
                                            :title="__('notification_required_hint', 'Always sent: turning it off would lock users out.')">
                                            <i class="bi bi-lock-fill"></i>{{ __('required', 'Required') }}
                                        </span>
                                        <b-form-checkbox v-else switch class="ns-switch" :model-value="row.channels[ch].on"
                                            :aria-label="__(row.label_key, row.label) + ' – ' + audienceLabel(row.audience) + ' – ' + channelLabel(ch)"
                                            @update:model-value="v => toggle(row, ch, v)" />
                                    </td>
                                    <td class="text-center">
                                        <router-link v-if="row.edit" :to="row.edit" class="figma-action-btn" v-b-tooltip.hover
                                            :title="__('edit_template', 'Edit template')" :aria-label="__('edit_template', 'Edit template')">
                                            <i class="bi bi-pencil-square"></i>
                                        </router-link>
                                        <span v-else class="ns-dash">–</span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                        </template>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';

const SAVE_DELAY = 400; // ms: toggles made within this time are saved together

export default {
    name: 'NotificationSettings',
    data() {
        return {
            rows: [],
            loading: true,
            tableReady: true,
            search: '',
            audience: 'all',
            collapsed: {},
            channels: ['mail', 'sms', 'push'],
            pending: {},   // "event|audience|channel" => { row, channel, value, previous }
            timer: null,
            saving: false,
        };
    },
    computed: {
        audienceOptions() {
            return [
                { id: 'all', name: this.__('all_audiences', 'All audiences') },
                { id: 'customer', name: this.audienceLabel('customer') },
                { id: 'delivery_boy', name: this.audienceLabel('delivery_boy') },
                { id: 'seller', name: this.audienceLabel('seller') },
                { id: 'admin', name: this.audienceLabel('admin') },
            ];
        },
        groups() {
            const q = this.search.trim().toLowerCase();
            const out = [];
            const byKey = {};
            this.rows.forEach(row => {
                if (this.audience !== 'all' && row.audience !== this.audience) return;
                if (q) {
                    const text = [this.__(row.label_key, row.label), row.label, this.audienceLabel(row.audience), this.__(row.group_key, row.group_label)].join(' ').toLowerCase();
                    if (!text.includes(q)) return;
                }
                if (!byKey[row.group]) {
                    byKey[row.group] = { key: row.group, labelKey: row.group_key, label: row.group_label, rows: [] };
                    out.push(byKey[row.group]);
                }
                byKey[row.group].rows.push(row);
            });
            return out;
        },
    },
    created() { this.load(); },
    beforeUnmount() {
        // Leaving the page with toggles still waiting: save them now.
        if (this.timer) { clearTimeout(this.timer); this.flush(); }
    },
    methods: {
        audienceLabel(a) {
            return { customer: this.__('customer', 'Customer'), delivery_boy: this.__('delivery_boy', 'Delivery Boy'),
                seller: this.__('seller', 'Seller'), admin: this.__('admin', 'Admin') }[a] || a;
        },
        channelLabel(ch) {
            return { mail: this.__('mail', 'Mail'), sms: this.__('sms', 'SMS'), push: this.__('push', 'Push') }[ch] || ch;
        },
        toggleGroup(key) {
            this.collapsed = { ...this.collapsed, [key]: !this.collapsed[key] };
        },
        load() {
            this.loading = true;
            axios.get(this.$apiUrl + '/notification_settings').then(r => {
                if (r.data && r.data.status === 1) {
                    this.rows = r.data.data.rows || [];
                    this.tableReady = !!r.data.data.table_ready;
                } else {
                    this.showError(r.data.message);
                }
            }).catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong'))).finally(() => { this.loading = false; });
        },
        /** Optimistic: the switch moves at once; the change is saved with others made within SAVE_DELAY. */
        toggle(row, channel, value) {
            const key = row.event + '|' + row.audience + '|' + channel;
            const previous = this.pending[key] ? this.pending[key].previous : row.channels[channel].on;
            row.channels[channel].on = !!value;
            if (previous === !!value) {
                delete this.pending[key]; // switched back before it was saved
            } else {
                this.pending[key] = { row, channel, value: !!value, previous };
            }
            clearTimeout(this.timer);
            this.timer = Object.keys(this.pending).length ? setTimeout(() => this.flush(), SAVE_DELAY) : null;
        },
        flush() {
            this.timer = null;
            const batch = Object.values(this.pending);
            this.pending = {};
            if (!batch.length) return;
            const changes = batch.map(p => ({ event: p.row.event, audience: p.row.audience, channel: p.channel, on: p.value }));
            const revert = message => {
                batch.forEach(p => { p.row.channels[p.channel].on = p.previous; });
                this.showError(message || this.__('something_went_wrong', 'Something went wrong'));
            };
            this.saving = true;
            axios.post(this.$apiUrl + '/notification_settings/save', { changes }).then(r => {
                if (r.data && r.data.status === 1) {
                    this.showMessage('success', r.data.message);
                } else {
                    revert(r.data && r.data.message);
                }
            }).catch(() => revert()).finally(() => { this.saving = false; });
        },
    },
};
</script>

<style scoped>
.ns-audience { min-width: 190px; }
.ns-intro { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; padding: 10px 16px; color: var(--ui-text-muted); font-size: 0.875rem; border-top: 1px solid var(--ui-border); }
.ns-saving { margin-inline-start: auto; color: var(--ui-text-muted); }
.ns-warn { margin: 0 16px 12px; padding: 10px 12px; border: 1px solid color-mix(in srgb, var(--theme-warn-500) 45%, transparent); border-radius: var(--ui-radius-sm);
    background: color-mix(in srgb, var(--theme-warn-500) 10%, transparent); color: var(--ui-text); font-size: 0.875rem; }
.ns-wrap { border-top: 1px solid var(--ui-border); }
.ns-table { width: 100%; min-width: 680px; border-collapse: collapse; background: var(--ui-surface); color: var(--ui-text); }
.ns-table th { background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.78rem; font-weight: 600; text-transform: uppercase;
    letter-spacing: 0.02em; padding: 10px 14px; border-bottom: 1px solid var(--ui-border); white-space: nowrap; }
.ns-table td { padding: 9px 14px; border-bottom: 1px solid var(--ui-border); vertical-align: middle; }
.ns-name { color: var(--ui-heading); font-weight: 500; }
.ns-group td { padding: 0; background: var(--ui-surface-muted); cursor: pointer; }
.ns-group-btn { display: flex; align-items: center; gap: 8px; width: 100%; padding: 9px 14px; border: 0; background: transparent; color: var(--ui-heading);
    font-weight: 600; text-align: start; }
.ns-group-btn:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
.ns-count { min-width: 22px; padding: 0 7px; border: 1px solid var(--ui-border-strong); border-radius: 999px; background: var(--ui-surface);
    color: var(--ui-text-muted); font-size: 0.75rem; font-weight: 600; line-height: 18px; text-align: center; }
.ns-aud { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; white-space: nowrap;
    border: 1px solid color-mix(in srgb, var(--ns-c) 35%, transparent); background: color-mix(in srgb, var(--ns-c) 12%, transparent); color: var(--ui-heading); }
.ns-aud--customer { --ns-c: var(--theme-info-500); }
.ns-aud--delivery_boy { --ns-c: var(--theme-warn-500); }
.ns-aud--seller { --ns-c: var(--theme-success-500); }
.ns-aud--admin { --ns-c: var(--theme-primary-500); }
.ns-dash { color: var(--ui-text-subtle, var(--ui-text-muted)); }
.ns-required { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border: 1px solid var(--ui-border-strong); border-radius: 999px;
    background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.72rem; font-weight: 600; white-space: nowrap; }
.ns-switch { display: inline-flex; justify-content: center; margin: 0; padding-left: 0; min-height: 0; }
.ns-switch :deep(.form-check-input) { cursor: pointer; margin: 0; float: none; }
.ns-table .figma-action-btn { display: inline-flex; }
</style>
