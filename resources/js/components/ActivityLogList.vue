<template>
    <div class="row g-4 activity-log">
        <!-- Retention (admin only): how many days activity is kept; older rows are deleted daily and on save. -->
        <div class="col-12 col-lg-4 col-xxl-3" v-if="showRetention">
            <div class="card settings-section-card">
                <div class="card-header">
                    <h4 class="card-title float-none">{{ tr('activity_log_retention', 'Keep activity for') }}</h4>
                    <p class="settings-card-desc">{{ tr('activity_log_retention_desc', 'Older activity is deleted automatically, every day and whenever you save.') }}</p>
                </div>
                <div class="card-body">
                    <form @submit.prevent="saveRetention">
                        <label for="activity_retention_days" class="form-label">{{ tr('log_retention_days', 'Number of days') }} <i class="text-danger">*</i></label>
                        <div class="input-group">
                            <input type="number" id="activity_retention_days" class="form-control" :class="{ 'is-invalid': retentionError }"
                                v-model="retentionDays" required min="1" :max="maxRetentionDays" step="1" inputmode="numeric"
                                @keydown="blockNonDigitKeys" @input="retentionError = validateRetention(retentionDays)" />
                            <span class="input-group-text">{{ tr('days', 'days') }}</span>
                        </div>
                        <div class="invalid-feedback d-block" v-if="retentionError">{{ retentionError }}</div>
                        <small class="settings-help d-block" v-else>
                            {{ tr('activity_log_retention_help', 'Whole number from 1 to {max}.').replace('{max}', maxRetentionDays) }}
                        </small>
                        <div class="mt-3 d-flex justify-content-end">
                            <b-button type="submit" variant="primary" :disabled="savingRetention">
                                {{ __('update') }} <b-spinner v-if="savingRetention" small></b-spinner>
                            </b-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div :class="showRetention ? 'col-12 col-lg-8 col-xxl-9' : 'col-12'">
            <div class="card settings-section-card">
                <div class="card-header">
                    <h4 class="card-title float-none">{{ title || tr('admin_activity', 'Admin activity') }}</h4>
                    <p class="settings-card-desc">
                        {{ description || tr('admin_activity_desc', 'Who added, changed or deleted what, and when.') }}
                        <span v-if="!loading"> · {{ total }} {{ total === 1 ? tr('log_entry', 'entry') : tr('log_entries', 'entries') }}</span>
                    </p>
                </div>
                <div class="card-body">
                    <div class="activity-filters">
                        <div class="figma-search-container activity-filters__search">
                            <i class="fa fa-search" aria-hidden="true"></i>
                            <input type="search" class="figma-search-input" v-model.trim="search"
                                :placeholder="tr('search_activity', 'Search user, record, module…')" @input="onSearch" />
                        </div>
                        <AppSelect v-model="userId" :options="userOptions" :placeholder="tr('all_users', 'All users')"
                            class="activity-filters__select" @change="reload" />
                        <AppSelect v-model="action" :options="actionOptions" :placeholder="tr('all_actions', 'All actions')"
                            class="activity-filters__select" :searchable="false" @change="reload" />
                        <AppSelect v-model="module" :options="moduleOptions" :placeholder="tr('all_modules', 'All modules')"
                            class="activity-filters__select" @change="reload" />
                        <AppDateRange v-model="dateRange" :max-date="today" class="activity-filters__date" @change="reload" />
                        <ExportMenu :load="exportData" filename="activity-log" :title="title || tr('admin_activity', 'Admin activity')"
                            :disabled="!total" />
                        <b-button v-if="showRetention || canDelete" variant="outline-danger" class="activity-filters__delete" @click="clearOpen = true">
                            <i class="bi bi-trash"></i> {{ tr('clear_logs', 'Clear Logs') }}
                        </b-button>
                    </div>

                    <div v-if="loading" class="text-center py-5"><b-spinner></b-spinner></div>
                    <p v-else-if="rows.length === 0" class="text-muted text-center py-5 mb-0">{{ tr('no_activity_yet', 'No activity matches.') }}</p>
                    <ul v-else class="activity-list">
                        <li v-for="row in rows" :key="row.id" class="activity-row" :class="{ open: openId === row.id }">
                            <button type="button" class="activity-row__head" :aria-expanded="openId === row.id ? 'true' : 'false'"
                                @click="openId = openId === row.id ? null : row.id">
                                <span class="activity-when">
                                    <span class="activity-when__date">{{ formatDate(row.created_at) }}</span>
                                    <span class="activity-when__time">{{ formatTime(row.created_at) }}</span>
                                </span>
                                <span class="activity-who">
                                    <span class="activity-who__name" dir="auto">{{ row.user_name || '—' }}</span>
                                    <span class="activity-who__meta" dir="auto">{{ row.user_email }}<template v-if="row.role_name"> · {{ row.role_name }}</template></span>
                                </span>
                                <span class="activity-badge" :class="'activity-badge--' + row.action">{{ actionLabel(row.action) }}</span>
                                <span class="activity-what">
                                    <span class="activity-what__module">{{ moduleLabel(row.module) }}</span>
                                    <span class="activity-what__record" dir="auto" v-if="row.record_label || row.record_id">
                                        {{ row.record_label || ('#' + row.record_id) }}
                                    </span>
                                </span>
                                <i class="fas fa-chevron-down activity-row__chevron" aria-hidden="true"></i>
                            </button>

                            <div class="activity-row__detail" v-if="openId === row.id">
                                <template v-if="changedFields(row).length">
                                    <h6 class="activity-detail-title">{{ tr('what_changed', 'What changed') }}</h6>
                                    <div class="activity-table-wrap">
                                        <!-- Grid, not <table>: global table rules (tbody td … !important) would recolour it. -->
                                        <div class="activity-changes" role="table">
                                            <div class="activity-changes__row activity-changes__row--head" role="row">
                                                <span role="columnheader">{{ tr('field', 'Field') }}</span>
                                                <span role="columnheader">{{ tr('before', 'Before') }}</span>
                                                <span role="columnheader">{{ tr('after', 'After') }}</span>
                                            </div>
                                            <div v-for="(f, i) in changedFields(row)" :key="i" class="activity-changes__row" role="row">
                                                <span class="activity-changes__field" role="cell">
                                                    {{ f.field }}
                                                    <small v-if="f.model" class="d-block">{{ f.model }}</small>
                                                </span>
                                                <span class="activity-changes__old" role="cell" dir="auto">{{ show(f.old) }}</span>
                                                <span class="activity-changes__new" role="cell" dir="auto">{{ show(f.new) }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                                <template v-else-if="requestFields(row).length">
                                    <h6 class="activity-detail-title">{{ tr('submitted_values', 'Submitted values') }}</h6>
                                    <dl class="activity-request">
                                        <template v-for="(f, i) in requestFields(row)" :key="i">
                                            <dt>{{ f.key }}</dt>
                                            <dd dir="auto">{{ show(f.value) }}</dd>
                                        </template>
                                    </dl>
                                </template>
                                <p v-else class="text-muted mb-2">{{ tr('no_field_details', 'No field details were recorded.') }}</p>

                                <div class="activity-meta">
                                    <span><i class="fas fa-link" aria-hidden="true"></i> {{ row.method }} /{{ row.path }}</span>
                                    <span v-if="row.ip"><i class="fas fa-network-wired" aria-hidden="true"></i> {{ row.ip }}</span>
                                    <span v-if="row.user_agent" class="activity-meta__agent" :title="row.user_agent">
                                        <i class="fas fa-desktop" aria-hidden="true"></i> {{ browser(row.user_agent) }}
                                    </span>
                                </div>
                            </div>
                        </li>
                    </ul>

                    <table-pager v-if="total > 0" class="mt-3" v-model:current-page="page" v-model:per-page="perPage" :total-rows="total" :page-options="[5, 10, 20, 50, 100]"
                        @update:current-page="load" @update:per-page="reload" />
                </div>
            </div>
        </div>

        <b-modal v-model="clearOpen" :title="tr('clear_logs', 'Clear Logs')" no-footer centered>
            <p>{{ tr('clear_logs_desc', 'Remove old audit entries to keep the table small. This cannot be undone.') }}</p>
            <label class="form-label">{{ tr('clear_logs_older_than', 'Delete entries older than') }}</label>
            <AppSelect v-model="clearDays" :options="clearOptions" :searchable="false" :allow-empty="false" />
            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline-secondary" @click="clearOpen = false">{{ __('cancel') }}</button>
                <button type="button" class="btn btn-danger" :disabled="deleting" @click="deleteLogs">
                    {{ tr('clear_logs', 'Clear Logs') }} <b-spinner v-if="deleting" small></b-spinner>
                </button>
            </div>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';
import ExportMenu from './ExportMenu.vue';
import { cappedNotice } from '../utils/fetchAllPages';

// Activity log list (admin /logs "Admin activity" tab, seller "Activity log" page). `baseUrl` is the API base
// (e.g. /activity_logs or /seller/activity_logs); it answers GET / (rows), GET /meta and, for admins, POST /settings.
export default {
    name: 'ActivityLogList',
    components: { ExportMenu },
    props: {
        baseUrl: { type: String, required: true },
        showRetention: { type: Boolean, default: false },
        canDelete: { type: Boolean, default: false },
        title: { type: String, default: '' },
        description: { type: String, default: '' },
    },
    data() {
        return {
            rows: [],
            total: 0,
            page: 1,
            perPage: 25,
            deleting: false,
            clearOpen: false,
            clearDays: 90,
            loading: false,
            openId: null,
            search: '',
            searchTimer: null,
            userId: '',
            action: '',
            module: '',
            dateRange: { startDate: null, endDate: null },
            users: [],
            modules: [],
            retentionDays: '',
            maxRetentionDays: 3650,
            retentionError: null,
            savingRetention: false,
            today: moment().format('YYYY-MM-DD'),
        };
    },
    computed: {
        clearOptions() {
            return [
                { id: 90, name: this.tr('days_90', '90 Days') },
                { id: 30, name: this.tr('days_30', '30 Days') },
                { id: 7, name: this.tr('days_7', '7 Days') },
                { id: 0, name: this.tr('everything', 'Everything') },
            ];
        },
        userOptions() {
            return this.users.map(u => ({ id: u.admin_id, name: u.user_email ? u.user_name + ' (' + u.user_email + ')' : u.user_name }));
        },
        actionOptions() {
            return ['create', 'update', 'delete', 'login', 'login_fail'].map(a => ({ id: a, name: this.actionLabel(a) }));
        },
        moduleOptions() {
            return this.modules.map(m => ({ id: m, name: this.moduleLabel(m) }));
        },
    },
    created() {
        this.loadMeta();
        this.load();
    },
    beforeUnmount() {
        clearTimeout(this.searchTimer);
    },
    methods: {
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        apiError(error) {
            this.showError(error?.response?.data?.message || error.message || this.tr('something_went_wrong', 'Something went wrong'));
        },
        loadMeta() {
            axios.get(this.$apiUrl + this.baseUrl + '/meta').then(res => {
                const data = res.data.data || {};
                this.users = data.users || [];
                this.modules = data.modules || [];
                if (data.retention_days !== undefined) this.retentionDays = data.retention_days;
                if (data.max_retention_days) this.maxRetentionDays = data.max_retention_days;
            }).catch(() => {});
        },
        reload() {
            this.page = 1;
            this.load();
        },
        onSearch() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(this.reload, 350);
        },
        filterParams() {
            const params = {};
            if (this.search) params.search = this.search;
            if (this.userId) params.admin_id = this.userId;
            if (this.action) params.action = this.action;
            if (this.module) params.module = this.module;
            if (this.dateRange.startDate && this.dateRange.endDate) {
                params.date_from = moment(this.dateRange.startDate).format('YYYY-MM-DD');
                params.date_to = moment(this.dateRange.endDate).format('YYYY-MM-DD');
            }
            return params;
        },
        /** Every row matching the filters (100 per request, at most 10 000) for the Export menu. */
        async exportData() {
            const max = 10000;
            const rows = [];
            for (let page = 1; rows.length < max; page += 1) {
                const res = await axios.get(this.$apiUrl + this.baseUrl, { params: { ...this.filterParams(), page, per_page: 100 } });
                if (!res.data || res.data.status === 0) throw new Error((res.data && res.data.message) || this.tr('export_load_failed', 'Could not load the rows to export'));
                const batch = (res.data.data && res.data.data.rows) || [];
                rows.push(...batch);
                if (batch.length < 100) break;
            }
            if (rows.length >= max) this.showWarning(cappedNotice(max));
            return {
                columns: [this.__('date'), this.tr('user', 'User'), this.__('email'), this.tr('role', 'Role'), this.tr('action', 'Action'),
                    this.tr('module', 'Module'), this.tr('record', 'Record'), 'IP'],
                rows: rows.slice(0, max).map(r => [
                    r.created_at ? moment(r.created_at).format('YYYY-MM-DD HH:mm:ss') : '', r.user_name || '', r.user_email || '', r.role_name || '',
                    this.actionLabel(r.action), this.moduleLabel(r.module), [r.record_id ? '#' + r.record_id : '', r.record_label || ''].filter(Boolean).join(' '), r.ip || '',
                ]),
            };
        },
        load() {
            this.loading = true;
            this.openId = null;
            const params = { page: this.page, per_page: this.perPage, ...this.filterParams() };
            axios.get(this.$apiUrl + this.baseUrl, { params }).then(res => {
                if (res.data.status === 0) {
                    this.showError(res.data.message);
                    return;
                }
                const data = res.data.data || {};
                this.rows = data.rows || [];
                this.total = data.total || 0;
            }).catch(this.apiError).finally(() => { this.loading = false; });
        },
        formatDate(iso) {
            return iso ? moment(iso).format('DD MMM YYYY') : '';
        },
        formatTime(iso) {
            return iso ? moment(iso).format('hh:mm:ss A') : '';
        },
        actionLabel(action) {
            return {
                create: this.tr('activity_created', 'Created'), update: this.tr('activity_updated', 'Updated'), delete: this.tr('activity_deleted', 'Deleted'),
                login: this.tr('activity_login', 'Signed in'), login_fail: this.tr('activity_login_fail', 'Failed sign-in'),
            }[action] || action;
        },
        // "sellers / update_commission" -> translated key if any, else "Sellers › Update commission".
        moduleLabel(module) {
            if (!module) return '';
            const parts = String(module).split('/');
            return parts.map(p => {
                const t = this.__(p);
                if (t && t !== p) return t;
                const s = p.replace(/[_-]+/g, ' ').trim();
                return s.charAt(0).toUpperCase() + s.slice(1);
            }).join(' › ');
        },
        parse(value) {
            if (typeof value === 'string') {
                try { return JSON.parse(value); } catch (e) { return []; }
            }
            return value || [];
        },
        changedFields(row) {
            const out = [];
            const events = this.parse(row.changes);
            (Array.isArray(events) ? events : []).forEach(ev => {
                const model = events.length > 1 ? ((ev.model || '') + (ev.id ? ' #' + ev.id : '')) : '';
                Object.entries(ev.fields || {}).forEach(([field, pair]) => {
                    const [oldV, newV] = Array.isArray(pair) ? pair : [null, pair];
                    out.push({ field, old: ev.action === 'create' ? null : oldV, new: ev.action === 'delete' ? null : newV, model });
                });
            });
            return out;
        },
        requestFields(row) {
            const data = this.parse(row.request_data);
            return Object.entries(data && typeof data === 'object' ? data : {}).map(([key, value]) => ({ key, value }));
        },
        show(value) {
            if (value === null || value === undefined || value === '') return '—';
            if (typeof value === 'object') return JSON.stringify(value);
            return String(value);
        },
        browser(agent) {
            const a = String(agent || '');
            const name = /Edg\//.test(a) ? 'Edge' : /OPR\//.test(a) ? 'Opera' : /Chrome\//.test(a) ? 'Chrome'
                : /Firefox\//.test(a) ? 'Firefox' : /Safari\//.test(a) ? 'Safari' : '';
            const os = /Windows/.test(a) ? 'Windows' : /Android/.test(a) ? 'Android' : /iPhone|iPad/.test(a) ? 'iOS'
                : /Mac OS X/.test(a) ? 'macOS' : /Linux/.test(a) ? 'Linux' : '';
            return [name, os].filter(Boolean).join(' · ') || a.slice(0, 60);
        },
        blockNonDigitKeys(e) {
            if (['.', ',', '-', '+', 'e', 'E'].includes(e.key)) e.preventDefault();
        },
        validateRetention(value) {
            const n = Number(value);
            if (value === '' || !Number.isInteger(n) || n < 1 || n > this.maxRetentionDays) {
                return this.tr('activity_log_retention_days_max', 'Enter a whole number from 1 to {max}.').replace('{max}', this.maxRetentionDays);
            }
            return null;
        },
        /** Clear Logs: deletes entries older than the chosen number of days (0 = everything). */
        deleteLogs() {
            const text = Number(this.clearDays) === 0
                ? this.tr('clear_logs_confirm_all', 'All entries will be deleted for good. This cannot be undone.')
                : this.tr('clear_logs_confirm', 'Entries older than {days} days will be deleted for good. This cannot be undone.').replace('{days}', this.clearDays);
            this.$confirmAction(text).then(ok => {
                if (!ok) return;
                this.deleting = true;
                axios.delete(this.$apiUrl + this.baseUrl, { params: { older_than_days: Number(this.clearDays) } }).then(res => {
                    if (res.data.status === 1) {
                        this.showMessage('success', res.data.message);
                        this.clearOpen = false;
                        this.page = 1;
                        this.reload();
                        this.loadMeta();
                    } else {
                        this.showError(res.data.message);
                    }
                }).catch(this.apiError).finally(() => { this.deleting = false; });
            });
        },
        saveRetention() {
            this.retentionError = this.validateRetention(this.retentionDays);
            if (this.retentionError) return;
            this.savingRetention = true;
            axios.post(this.$apiUrl + this.baseUrl + '/settings', { retention_days: Number(this.retentionDays) }).then(res => {
                if (res.data.status === 1) {
                    this.showMessage('success', res.data.message);
                    this.reload();
                    this.loadMeta();
                } else {
                    this.showError(res.data.message);
                }
            }).catch(this.apiError).finally(() => { this.savingRetention = false; });
        },
    },
};
</script>

<style scoped>
.activity-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 14px; }
.activity-filters__search { flex: 1 1 220px; min-width: 200px; }
.activity-filters__search .figma-search-input { width: 100%; }
.activity-filters__select { flex: 0 1 180px; min-width: 150px; }
.activity-filters__date { flex: 0 1 230px; min-width: 200px; }

.activity-list { list-style: none; margin: 0; padding: 0; border: 1px solid var(--ui-border); border-radius: var(--ui-radius, 8px); overflow: hidden; }
.activity-row + .activity-row { border-top: 1px solid var(--ui-border); }
.activity-row__head {
    width: 100%; display: grid; grid-template-columns: 118px minmax(160px, 1.2fr) 86px minmax(160px, 1.5fr) 16px;
    align-items: center; gap: 14px; padding: 11px 14px; background: transparent; border: 0; color: var(--ui-text);
    text-align: start; cursor: pointer;
}
.activity-row__head:hover, .activity-row.open .activity-row__head { background: var(--ui-surface-muted); }
.activity-row__chevron { color: var(--ui-text-muted); transition: transform .15s; }
.activity-row.open .activity-row__chevron { transform: rotate(180deg); }

.activity-when { display: flex; flex-direction: column; line-height: 1.3; }
.activity-when__date { font-size: 13px; font-weight: 600; }
.activity-when__time { font-family: ui-monospace, Menlo, monospace; font-size: 12px; color: var(--ui-text-muted); }
.activity-who, .activity-what { display: flex; flex-direction: column; min-width: 0; line-height: 1.35; }
.activity-who__name, .activity-what__module { font-size: 13.5px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.activity-who__meta, .activity-what__record { font-size: 12px; color: var(--ui-text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.activity-badge {
    justify-self: start; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;
    text-transform: uppercase; letter-spacing: .03em;
}
.activity-badge--create { background: color-mix(in srgb, var(--theme-success-500, #22c55e) 14%, transparent); color: var(--theme-success-600, var(--theme-success-500)); }
.activity-badge--update { background: color-mix(in srgb, var(--theme-info-500) 14%, transparent); color: var(--theme-info-500); }
.activity-badge--delete { background: color-mix(in srgb, var(--theme-error-500) 14%, transparent); color: var(--theme-error-500); }
.activity-badge--login { background: color-mix(in srgb, var(--theme-primary-500) 14%, transparent); color: var(--theme-primary-500); }
.activity-badge--login_fail { background: color-mix(in srgb, var(--theme-warning-500, #f59e0b) 16%, transparent); color: var(--theme-warning-600, var(--theme-warning-500, #b45309)); }

.activity-row__detail { padding: 4px 14px 14px; background: var(--ui-surface-muted); }
.activity-detail-title { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--ui-text-muted); margin: 8px 0; }
.activity-table-wrap { overflow-x: auto; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 6px); background: var(--ui-surface); }
.activity-changes { min-width: 520px; font-size: 13px; }
.activity-changes__row { display: grid; grid-template-columns: minmax(140px, .8fr) 1fr 1fr; border-bottom: 1px solid var(--ui-border); }
.activity-changes__row:last-child { border-bottom: 0; }
.activity-changes__row > span { padding: 8px 12px; color: var(--ui-text); min-width: 0; }
.activity-changes__row--head > span { font-size: 12px; color: var(--ui-text-muted); font-weight: 600; background: var(--ui-surface-muted); }
.activity-changes__field { font-weight: 600; }
.activity-changes__field small { font-weight: 400; color: var(--ui-text-muted); }
.activity-changes__row > .activity-changes__old { color: var(--theme-error-500); word-break: break-word; }
.activity-changes__row > .activity-changes__new { color: var(--theme-success-600, var(--theme-success-500)); word-break: break-word; }

.activity-request {
    display: grid; grid-template-columns: minmax(120px, max-content) 1fr; gap: 6px 14px; margin: 0; padding: 10px 12px;
    border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 6px); background: var(--ui-surface); font-size: 13px;
}
.activity-request dt { font-weight: 600; color: var(--ui-text); }
.activity-request dd { margin: 0; color: var(--ui-text-muted); word-break: break-word; }

.activity-meta { display: flex; flex-wrap: wrap; gap: 6px 18px; margin-top: 10px; font-size: 12px; color: var(--ui-text-muted); }
.activity-meta i { margin-inline-end: 4px; }
.activity-meta__agent { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

@media (max-width: 767.98px) {
    .activity-row__head { grid-template-columns: 1fr auto; }
    .activity-when { grid-column: 1; }
    .activity-badge { grid-column: 2; grid-row: 1; justify-self: end; }
    .activity-who, .activity-what { grid-column: 1 / -1; }
    .activity-row__chevron { display: none; }
}
</style>
