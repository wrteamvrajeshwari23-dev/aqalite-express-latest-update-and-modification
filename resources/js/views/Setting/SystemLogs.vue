<template>
    <div class="system-logs">
        <div class="page-heading">
            <div class="page-title">
                <div class="settings-page-head">
                    <div class="settings-page-head__main">
                        <router-link to="/system_settings" class="settings-back-link">
                            <i class="fas fa-arrow-left settings-back-link__icon" aria-hidden="true"></i>
                            <span>{{ __('settings') }}</span>
                        </router-link>
                        <h3>{{ tr('system_logs', 'Logs') }}</h3>
                    </div>
                    <nav :aria-label="__('breadcrumb', 'Breadcrumb')" class="breadcrumb-header">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><router-link to="/dashboard">{{ __('dashboard') }}</router-link></li>
                            <li class="breadcrumb-item"><router-link to="/system_settings">{{ __('settings') }}</router-link></li>
                            <li class="breadcrumb-item active" aria-current="page">{{ tr('system_logs', 'Logs') }}</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section v-if="demo" class="section">
            <div class="card settings-section-card">
                <div class="card-body text-center py-5">
                    <i class="fas fa-lock logs-demo-icon" aria-hidden="true"></i>
                    <h5 class="mt-3 mb-2" dir="auto">{{ tr('logs_hidden_in_demo_title', 'Logs are hidden in the demo') }}</h5>
                    <p class="logs-demo-text mb-0" dir="auto">{{ tr('logs_hidden_in_demo_text', 'Logs are not available in the demo. They can contain private server details, so they are hidden here. Thank you for understanding.') }}</p>
                </div>
            </div>
        </section>

        <div v-else class="logs-tabs">
            <segmented-control v-model="tab" :options="tabOptions" :label="tr('system_logs', 'Logs')" />
        </div>

        <!-- Admin activity: who added, changed or deleted what in the admin panel (ActivityLogApiController). -->
        <section v-if="!demo && tab === 'activity'" class="section">
            <activity-log-list base-url="/activity_logs" show-retention />
        </section>

        <section v-else-if="!demo" class="section">
            <div class="row g-4">
                <!-- ===== Left: retention setting + days ===== -->
                <div class="col-12 col-lg-4 col-xxl-3">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ tr('log_retention', 'Keep logs for') }}</h4>
                            <p class="settings-card-desc">{{ tr('log_retention_desc', 'Older days are deleted automatically, every day and whenever you save.') }}</p>
                        </div>
                        <div class="card-body">
                            <form @submit.prevent="saveRetention">
                                <label for="retention_days" class="form-label">{{ tr('log_retention_days', 'Number of days') }} <i class="text-danger">*</i></label>
                                <div class="input-group">
                                    <!-- Whole, positive numbers only: ".", ",", "-", "+" and "e" are blocked while typing and pasting -->
                                    <input type="number" id="retention_days" class="form-control" :class="{ 'is-invalid': retentionError }"
                                        v-model="retentionDays" required min="1" :max="maxRetentionDays" step="1"
                                        inputmode="numeric" pattern="[0-9]*" placeholder="7"
                                        @keydown="blockNonDigitKeys" @paste="onRetentionPaste" @input="retentionError = validateRetention(retentionDays)" />
                                    <span class="input-group-text">{{ tr('days', 'days') }}</span>
                                </div>
                                <div class="invalid-feedback d-block" v-if="retentionError">{{ retentionError }}</div>
                                <small class="settings-help d-block" v-else>
                                    {{ tr('log_retention_help', 'Whole number from 1 to 365. With 5, only today and the 4 days before it are kept.') }}
                                </small>
                                <div class="mt-3 d-flex justify-content-end">
                                    <b-button type="submit" variant="primary" :disabled="savingRetention">
                                        {{ __('update') }} <b-spinner v-if="savingRetention" small></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="card settings-section-card settings-section-card--stacked">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ tr('log_days', 'Days') }}</h4>
                            <p class="settings-card-desc">{{ tr('log_days_desc', 'Pick a day to see its log entries.') }}</p>
                        </div>
                        <div class="card-body p-2">
                            <div v-if="loadingDates" class="text-center py-4"><b-spinner small></b-spinner></div>
                            <p v-else-if="dates.length === 0" class="text-muted text-center py-4 mb-0">{{ tr('no_logs_yet', 'No logs yet.') }}</p>
                            <ul v-else class="log-days" role="listbox">
                                <li v-for="day in dates" :key="day.date">
                                    <button type="button" class="log-day" :class="{ active: day.date === selectedDate }"
                                        role="option" :aria-selected="day.date === selectedDate" @click="selectDate(day.date)">
                                        <span class="log-day__date">
                                            <i class="far fa-calendar-alt" aria-hidden="true"></i>
                                            {{ formatDay(day.date) }}
                                        </span>
                                        <span class="log-day__size">{{ formatSize(day.size) }}</span>
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- ===== Right: entries of the selected day ===== -->
                <div class="col-12 col-lg-8 col-xxl-9">
                    <div class="card settings-section-card">
                        <div class="card-header log-entries-head">
                            <div>
                                <h4 class="card-title float-none">{{ selectedDate ? formatDay(selectedDate) : tr('system_logs', 'Logs') }}</h4>
                                <p class="settings-card-desc" v-if="selectedDate">
                                    {{ total }} {{ total === 1 ? tr('log_entry', 'entry') : tr('log_entries', 'entries') }}
                                </p>
                            </div>
                            <div class="log-entries-head__actions" v-if="selectedDate">
                                <b-button size="sm" variant="outline-primary" @click="download" :disabled="downloading">
                                    <i class="fas fa-download" aria-hidden="true"></i> {{ tr('download', 'Download') }}
                                </b-button>
                                <b-button size="sm" variant="outline-danger" @click="confirmDelete">
                                    <i class="fas fa-trash-alt" aria-hidden="true"></i> {{ tr('delete', 'Delete') }}
                                </b-button>
                            </div>
                        </div>
                        <div class="card-body">
                            <template v-if="selectedDate">
                                <div class="log-toolbar">
                                    <div class="log-levels" role="group" :aria-label="tr('log_level', 'Level')">
                                        <button type="button" class="log-level-chip" :class="{ active: !level }" @click="setLevel('')">
                                            {{ tr('all', 'All') }} <span class="log-level-chip__count">{{ allCount }}</span>
                                        </button>
                                        <button v-for="(count, name) in levelCounts" :key="name" type="button"
                                            class="log-level-chip" :class="['log-level-chip--' + levelTone(name), { active: level === name }]"
                                            @click="setLevel(name)">
                                            {{ name }} <span class="log-level-chip__count">{{ count }}</span>
                                        </button>
                                    </div>
                                    <div class="figma-search-container log-search">
                                        <i class="fa fa-search" aria-hidden="true"></i>
                                        <input type="search" class="figma-search-input" v-model.trim="search"
                                            :placeholder="tr('search_logs', 'Search in this day…')" @input="onSearch" />
                                    </div>
                                </div>

                                <div v-if="loadingEntries" class="text-center py-5"><b-spinner></b-spinner></div>
                                <p v-else-if="entries.length === 0" class="text-muted text-center py-5 mb-0">{{ tr('no_log_entries', 'No entries match.') }}</p>
                                <ul v-else class="log-entries">
                                    <li v-for="(entry, i) in entries" :key="page + '-' + i" class="log-entry" :class="{ open: openIndex === i }">
                                        <button type="button" class="log-entry__head" @click="openIndex = openIndex === i ? null : i"
                                            :aria-expanded="openIndex === i ? 'true' : 'false'">
                                            <span class="log-badge" :class="'log-badge--' + levelTone(entry.level)">{{ entry.level }}</span>
                                            <span class="log-entry__time">{{ entry.time }}</span>
                                            <span class="log-entry__msg">{{ entry.message }}</span>
                                            <i class="fas fa-chevron-down log-entry__chevron" v-if="entry.detail" aria-hidden="true"></i>
                                        </button>
                                        <div class="log-entry__detail" v-if="openIndex === i && entry.detail">
                                            <pre>{{ entry.detail }}</pre>
                                            <small class="text-muted" v-if="entry.truncated">{{ tr('log_detail_truncated', 'Shortened — download the day to see everything.') }}</small>
                                        </div>
                                    </li>
                                </ul>

                                <div class="log-pager" v-if="pageCount > 1">
                                    <b-button size="sm" variant="outline-secondary" :disabled="page <= 1" @click="goToPage(page - 1)">
                                        <i class="fas fa-chevron-left" aria-hidden="true"></i>
                                    </b-button>
                                    <span>{{ page }} / {{ pageCount }}</span>
                                    <b-button size="sm" variant="outline-secondary" :disabled="page >= pageCount" @click="goToPage(page + 1)">
                                        <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                    </b-button>
                                </div>
                            </template>
                            <p v-else-if="!loadingDates" class="text-muted text-center py-5 mb-0">{{ tr('no_logs_yet', 'No logs yet.') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<script>
import axios from 'axios';
import { isDemoMode } from '../../utils/demoMode';
import ActivityLogList from '../../components/ActivityLogList.vue';
import SegmentedControl from '../../components/SegmentedControl.vue';

// Settings > System > Logs. Date-wise application logs (Super Admin only, see router + LogsApiController).
export default {
    name: 'SystemLogs',
    components: { ActivityLogList, SegmentedControl },
    data() {
        return {
            // "system" = application log files, "activity" = admin activity (create / edit / delete). ?tab=activity opens it.
            tab: this.$route.query.tab === 'activity' ? 'activity' : 'system',
            demo: isDemoMode(),
            dates: [],
            loadingDates: false,
            selectedDate: null,
            entries: [],
            levelCounts: {},
            total: 0,
            page: 1,
            perPage: 50,
            level: '',
            search: '',
            searchTimer: null,
            loadingEntries: false,
            openIndex: null,
            downloading: false,
            retentionDays: '',
            maxRetentionDays: 365,
            retentionError: null,
            savingRetention: false,
        };
    },
    computed: {
        tabOptions() {
            return [
                { value: 'system', label: this.tr('system_logs_tab', 'System logs'), icon: 'fas fa-file-alt' },
                { value: 'activity', label: this.tr('admin_activity', 'Admin activity'), icon: 'fas fa-user-clock' },
            ];
        },
        pageCount() {
            return Math.max(1, Math.ceil(this.total / this.perPage));
        },
        allCount() {
            return Object.values(this.levelCounts).reduce((sum, n) => sum + n, 0);
        },
    },
    created() {
        // Demo mode: the server refuses the logs, so do not ask for them.
        if (!this.demo) this.loadDates();
    },
    methods: {
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        apiError(error) {
            this.showError(error?.response?.data?.message || error.message || this.tr('something_went_wrong', 'Something went wrong'));
        },
        loadDates(keepSelection = false) {
            this.loadingDates = true;
            return axios.get(this.$apiUrl + '/logs')
                .then(res => {
                    const data = res.data.data || {};
                    this.dates = data.dates || [];
                    this.retentionDays = data.retention_days ?? '';
                    this.maxRetentionDays = data.max_retention_days || 365;
                    const stillThere = keepSelection && this.dates.some(d => d.date === this.selectedDate);
                    if (!stillThere) {
                        this.selectedDate = null;
                        if (this.dates.length) {
                            this.selectDate(this.dates[0].date);
                        }
                    }
                })
                .catch(this.apiError)
                .finally(() => { this.loadingDates = false; });
        },
        selectDate(date) {
            this.selectedDate = date;
            this.level = '';
            this.search = '';
            this.page = 1;
            this.loadEntries();
        },
        setLevel(level) {
            this.level = level;
            this.page = 1;
            this.loadEntries();
        },
        onSearch() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => { this.page = 1; this.loadEntries(); }, 350);
        },
        goToPage(page) {
            this.page = page;
            this.loadEntries();
        },
        loadEntries() {
            if (!this.selectedDate) {
                return;
            }
            this.loadingEntries = true;
            this.openIndex = null;
            const params = { page: this.page, per_page: this.perPage };
            if (this.level) params.level = this.level;
            if (this.search) params.search = this.search;
            axios.get(this.$apiUrl + '/logs/' + this.selectedDate, { params })
                .then(res => {
                    const data = res.data.data || {};
                    this.entries = data.entries || [];
                    this.total = data.total || 0;
                    this.levelCounts = data.level_counts || {};
                })
                .catch(this.apiError)
                .finally(() => { this.loadingEntries = false; });
        },
        download() {
            this.downloading = true;
            axios.get(this.$apiUrl + '/logs/' + this.selectedDate + '/download', { responseType: 'blob' })
                .then(res => {
                    const url = URL.createObjectURL(res.data);
                    const link = document.createElement('a');
                    link.href = url;
                    link.download = 'laravel-' + this.selectedDate + '.log';
                    link.click();
                    URL.revokeObjectURL(url);
                })
                .catch(this.apiError)
                .finally(() => { this.downloading = false; });
        },
        confirmDelete() {
            const date = this.selectedDate;
            this.$swal.fire({
                title: this.tr('delete_log_title', 'Delete this day’s logs?'),
                text: this.formatDay(date) + ' — ' + this.tr('delete_log_text', 'This cannot be undone.'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: this.tr('delete', 'Delete'),
                cancelButtonText: this.tr('cancel', 'Cancel'),
            }).then(result => {
                if (!result.isConfirmed) return;
                axios.post(this.$apiUrl + '/logs/' + date + '/delete')
                    .then(res => {
                        if (res.data.status === 1) {
                            this.showMessage('success', res.data.message);
                            this.loadDates();
                        } else {
                            this.showError(res.data.message);
                        }
                    })
                    .catch(this.apiError);
            });
        },

        // ---- "Keep logs for N days": whole, positive numbers only ----
        validateRetention(value) {
            const text = String(value ?? '').trim();
            if (text === '') return this.tr('log_retention_days_required', 'Enter how many days of logs to keep.');
            if (!/^\d+$/.test(text) || Number(text) < 1) return this.tr('log_retention_days_whole_number', 'Enter a whole number of 1 or more, without decimals or a minus sign.');
            if (Number(text) > this.maxRetentionDays) return this.tr('log_retention_days_max', 'You can keep logs for at most 365 days.');
            return null;
        },
        blockNonDigitKeys(event) {
            if (['.', ',', '-', '+', 'e', 'E'].includes(event.key)) {
                event.preventDefault();
            }
        },
        onRetentionPaste(event) {
            const text = (event.clipboardData || window.clipboardData).getData('text').trim();
            if (!/^\d+$/.test(text)) {
                event.preventDefault();
                this.retentionError = this.validateRetention(text);
            }
        },
        saveRetention() {
            this.retentionError = this.validateRetention(this.retentionDays);
            if (this.retentionError) return;
            this.savingRetention = true;
            axios.post(this.$apiUrl + '/logs/settings', { retention_days: String(parseInt(this.retentionDays, 10)) })
                .then(res => {
                    if (res.data.status === 1) {
                        const deleted = (res.data.data && res.data.data.deleted_dates) || [];
                        this.showMessage('success', res.data.message + (deleted.length ? ' (' + this.tr('log_days_deleted', 'deleted') + ': ' + deleted.join(', ') + ')' : ''));
                        this.loadDates(true);
                    } else {
                        this.showError(res.data.message);
                    }
                })
                .catch(this.apiError)
                .finally(() => { this.savingRetention = false; });
        },

        // ---- display helpers ----
        levelTone(level) {
            if (['emergency', 'alert', 'critical', 'error'].includes(level)) return 'danger';
            if (level === 'warning') return 'warning';
            if (level === 'notice' || level === 'info') return 'info';
            return 'muted';
        },
        formatDay(date) {
            const d = new Date(date + 'T00:00:00');
            return isNaN(d) ? date : d.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
        },
        formatSize(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / 1024 / 1024).toFixed(1) + ' MB';
        },
    },
};
</script>

<style scoped>
.logs-demo-icon { font-size: 32px; color: var(--ui-text-muted); }
.logs-demo-text { max-width: 520px; margin-inline: auto; color: var(--ui-text-muted); }
.log-days { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; max-height: 420px; overflow: auto; }
.log-day {
    width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 8px;
    padding: 10px 12px; border: 1px solid transparent; border-radius: var(--ui-radius, 8px);
    background: transparent; color: var(--ui-text); text-align: start; cursor: pointer;
}
.log-day:hover { background: var(--ui-surface-muted); }
.log-day.active { background: var(--ui-primary-soft); border-color: var(--bs-primary, currentColor); font-weight: 600; }
.log-day__date { display: inline-flex; align-items: center; gap: 8px; }
.log-day__size { font-size: 12px; color: var(--ui-text-muted); white-space: nowrap; }

.log-entries-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.log-entries-head__actions { display: flex; gap: 8px; }

.log-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
.log-levels { display: flex; flex-wrap: wrap; gap: 6px; }
.log-level-chip {
    display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px;
    border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text);
    font-size: 12.5px; text-transform: capitalize; cursor: pointer;
}
.log-level-chip.active { border-color: var(--bs-primary, currentColor); background: var(--ui-primary-soft); font-weight: 600; }
.log-level-chip__count { font-size: 11px; color: var(--ui-text-muted); }
.log-search { flex: 0 1 280px; min-width: 200px; }
.log-search .figma-search-input { width: 100%; }

.log-entries { list-style: none; margin: 0; padding: 0; border: 1px solid var(--ui-border); border-radius: var(--ui-radius, 8px); overflow: hidden; }
.log-entry + .log-entry { border-top: 1px solid var(--ui-border); }
.log-entry__head {
    width: 100%; display: flex; align-items: center; gap: 12px; padding: 10px 14px;
    background: transparent; border: 0; color: var(--ui-text); text-align: start; cursor: pointer;
}
.log-entry__head:hover, .log-entry.open .log-entry__head { background: var(--ui-surface-muted); }
.log-entry__time { font-family: ui-monospace, Menlo, monospace; font-size: 12.5px; color: var(--ui-text-muted); flex: none; }
.log-entry__msg { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13.5px; }
.log-entry.open .log-entry__msg { white-space: normal; word-break: break-word; }
.log-entry__chevron { color: var(--ui-text-muted); transition: transform .15s; flex: none; }
.log-entry.open .log-entry__chevron { transform: rotate(180deg); }
.log-entry__detail { padding: 0 14px 12px; background: var(--ui-surface-muted); }
.log-entry__detail pre {
    margin: 0; max-height: 360px; overflow: auto; padding: 12px; border-radius: var(--ui-radius-sm, 6px);
    background: var(--ui-surface); border: 1px solid var(--ui-border); color: var(--ui-text);
    font-size: 12px; line-height: 1.5; white-space: pre-wrap; word-break: break-word;
}

.log-badge {
    flex: none; min-width: 64px; text-align: center; padding: 2px 8px; border-radius: 999px;
    font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em;
}
.log-badge--danger, .log-level-chip--danger .log-level-chip__count { color: var(--theme-error-500); }
.log-badge--danger { background: color-mix(in srgb, var(--theme-error-500) 14%, transparent); }
.log-badge--warning { background: color-mix(in srgb, var(--theme-warn-500) 16%, transparent); color: var(--theme-warn-600); }
.log-badge--info { background: color-mix(in srgb, var(--theme-info-500) 12%, transparent); color: var(--theme-info-500); }
.log-badge--muted { background: var(--ui-surface-muted); color: var(--ui-text-muted); }

.log-pager { display: flex; align-items: center; justify-content: center; gap: 12px; margin-top: 14px; color: var(--ui-text-muted); }
.settings-section-card--stacked { margin-top: 1.5rem; }
.logs-tabs { max-width: 420px; margin-bottom: 1rem; }
</style>
