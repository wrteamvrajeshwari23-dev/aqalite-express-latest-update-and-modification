<template>
    <div class="backup-page">
        <page-header :title="__('database_backup', 'Database Backup')" :crumbs="[{ label: __('settings', 'Settings'), to: '/system_settings' }]" />

        <div v-if="demo" class="card settings-section-card">
            <div class="card-body text-center py-5">
                <i class="fas fa-lock backup-demo-icon" aria-hidden="true"></i>
                <p class="backup-muted mt-3 mb-0" dir="auto">{{ __('database_backup_hidden_in_demo', 'Database backups are not available in the demo.') }}</p>
            </div>
        </div>

        <template v-else>
            <div class="backup-warning mb-3" role="note">
                <i class="fas fa-shield-alt backup-warning__icon" aria-hidden="true"></i>
                <div>
                    <strong>{{ __('backup_keep_safe_title', 'Keep backups safe') }}</strong>
                    <p class="mb-0" dir="auto">{{ __('backup_keep_safe_text', 'A backup holds every customer, order, password hash and API key of the store. Download it only to a safe place and never share it. Backups are kept in a private folder on the server, never in a public one.') }}</p>
                </div>
            </div>

            <div class="card settings-section-card">
                <div class="card-header backup-head">
                    <div>
                        <h4 class="card-title float-none">{{ __('backups', 'Backups') }}</h4>
                        <p class="settings-card-desc">
                            {{ __('backups_desc', 'Full SQL dump of the database (tables and data), gzip-compressed when the server supports it.') }}
                            {{ __('backups_keep_newest', 'Only the newest :count backups are kept; creating another deletes the oldest.').replace(':count', maxBackups) }}
                        </p>
                    </div>
                    <div class="backup-head__actions">
                        <button type="button" class="btn btn-figma-filter backup-icon-btn" @click="load" :disabled="isLoading"
                            :title="__('refresh', 'Refresh')" :aria-label="__('refresh', 'Refresh')">
                            <i class="fa fa-refresh" :class="{ 'fa-spin': isLoading }" aria-hidden="true"></i>
                        </button>
                        <b-button variant="primary" :disabled="creating" @click="create">
                            <b-spinner v-if="creating" small></b-spinner>
                            <i v-else class="fas fa-plus" aria-hidden="true"></i>
                            {{ creating ? __('creating_backup', 'Creating backup…') : __('create_backup', 'Create backup') }}
                        </b-button>
                    </div>
                </div>
                <div class="card-body pt-0">
                    <p v-if="creating" class="backup-muted mb-2">
                        <i class="fas fa-info-circle" aria-hidden="true"></i>
                        {{ __('creating_backup_hint', 'This can take a minute on a large database. Keep this page open.') }}
                    </p>

                    <div v-if="isLoading && !loaded" class="text-center py-5"><b-spinner></b-spinner></div>
                    <empty-state v-else-if="!backups.length" icon="hdd-stack" :title="__('no_backups_yet', 'No backups yet')"
                        :text="__('no_backups_yet_text', 'Create a backup before big changes such as an update or a bulk import.')"
                        :action-label="__('create_backup', 'Create backup')" @action="create" />
                    <data-table v-else :items="backups" :fields="fields" hide-footer>
                        <template #cell(name)="row">
                            <span class="backup-file">
                                <i class="fas fa-file-archive backup-file__icon" aria-hidden="true"></i>
                                <code dir="ltr">{{ row.item.name }}</code>
                            </span>
                        </template>
                        <template #cell(size)="row">{{ formatSize(row.item.size) }}</template>
                        <template #cell(created_at)="row">
                            <span :title="row.item.created_at">{{ row.item.created_at }}</span>
                        </template>
                        <template #cell(actions)="row">
                            <div class="backup-actions">
                                <b-button size="sm" variant="outline-primary" :disabled="downloading === row.item.name"
                                    @click="download(row.item)" :title="__('download', 'Download')">
                                    <b-spinner v-if="downloading === row.item.name" small></b-spinner>
                                    <i v-else class="fas fa-download" aria-hidden="true"></i>
                                    <span class="d-none d-md-inline"> {{ __('download', 'Download') }}</span>
                                </b-button>
                                <b-button size="sm" variant="outline-danger" @click="confirmDelete(row.item)" :title="__('delete', 'Delete')">
                                    <i class="fas fa-trash-alt" aria-hidden="true"></i>
                                    <span class="d-none d-md-inline"> {{ __('delete', 'Delete') }}</span>
                                </b-button>
                            </div>
                        </template>
                    </data-table>
                </div>
            </div>
        </template>
    </div>
</template>

<script>
import axios from 'axios';
import { isDemoMode, demoBlocksDatabaseDownload } from '../../utils/demoMode';

// Settings > System > Database Backup (main Super Admin only; SystemToolsApiController checks it too).
// Files live in storage/app/backups on the server; the API only accepts backup file names, never paths.
export default {
    name: 'DatabaseBackup',
    data() {
        return {
            demo: isDemoMode(),
            backups: [],
            maxBackups: 10,
            isLoading: false,
            loaded: false,
            creating: false,
            downloading: null,
        };
    },
    computed: {
        fields() {
            return [
                { key: 'name', label: this.__('file', 'File') },
                { key: 'size', label: this.__('size', 'Size') },
                { key: 'created_at', label: this.__('created_at', 'Created') },
                { key: 'actions', label: this.__('action', 'Action'), class: 'text-end' },
            ];
        },
    },
    created() {
        if (!this.demo) this.load();
    },
    methods: {
        apiError(error) {
            this.showError(error?.response?.data?.message || error?.message || this.__('something_went_wrong', 'Something went wrong'));
        },
        load() {
            this.isLoading = true;
            return axios.get(this.$apiUrl + '/database_backups')
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.backups = data.data.backups || [];
                        this.maxBackups = data.data.max_backups || this.maxBackups;
                        this.loaded = true;
                    } else if (data && data.message) {
                        this.showError(data.message);
                    }
                })
                .catch(this.apiError)
                .finally(() => { this.isLoading = false; });
        },
        create() {
            if (this.creating) return;
            this.creating = true;
            // A big database takes a while: no client-side timeout shorter than the server's.
            axios.post(this.$apiUrl + '/database_backups', {}, { timeout: 0 })
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.backups = data.data.backups || this.backups;
                        this.showMessage('success', this.__('backup_created', 'Backup created.'));
                    } else if (data && data.message) {
                        this.showError(data.message);
                    }
                })
                .catch(this.apiError)
                .finally(() => { this.creating = false; });
        },
        download(item) {
            // Demo mode: no database download for anyone, only the demo warning.
            if (demoBlocksDatabaseDownload()) return;
            this.downloading = item.name;
            axios.get(this.$apiUrl + '/database_backups/download', { params: { file: item.name }, responseType: 'blob', timeout: 0 })
                .then(res => {
                    const url = URL.createObjectURL(res.data);
                    const link = document.createElement('a');
                    link.href = url;
                    link.download = item.name;
                    link.click();
                    setTimeout(() => URL.revokeObjectURL(url), 1000);
                })
                .catch(async error => {
                    // Blob response: read the JSON error message out of it.
                    let message = '';
                    try { message = JSON.parse(await error?.response?.data?.text?.())?.message || ''; } catch (e) { message = ''; }
                    this.showError(message || this.__('something_went_wrong', 'Something went wrong'));
                })
                .finally(() => { this.downloading = null; });
        },
        confirmDelete(item) {
            this.$swal.fire({
                title: this.__('delete_backup_title', 'Delete this backup?'),
                text: item.name + ' — ' + this.__('delete_backup_text', 'The file is removed from the server. This cannot be undone.'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: this.__('delete', 'Delete'),
                cancelButtonText: this.__('cancel', 'Cancel'),
            }).then(result => {
                if (!result.isConfirmed) return;
                axios.post(this.$apiUrl + '/database_backups/delete', { file: item.name })
                    .then(({ data }) => {
                        if (data && data.status === 1) {
                            this.backups = data.data.backups || this.backups.filter(b => b.name !== item.name);
                            this.showMessage('success', this.__('backup_deleted', 'Backup deleted.'));
                        } else if (data && data.message) {
                            this.showError(data.message);
                        }
                    })
                    .catch(this.apiError);
            });
        },
        formatSize(bytes) {
            const n = Number(bytes) || 0;
            if (n < 1024) return n + ' B';
            const units = ['KB', 'MB', 'GB'];
            let v = n / 1024;
            let i = 0;
            while (v >= 1024 && i < units.length - 1) { v /= 1024; i++; }
            return v.toFixed(v < 10 ? 1 : 0) + ' ' + units[i];
        },
    },
};
</script>

<style scoped>
.backup-muted { color: var(--ui-text-muted); font-size: 12.5px; }
.backup-demo-icon { font-size: 2rem; color: var(--ui-text-muted); }

.backup-warning {
    display: flex; align-items: flex-start; gap: 12px;
    padding: 14px 16px;
    border-radius: var(--ui-radius, 8px);
    border: 1px solid color-mix(in srgb, var(--theme-warn-500) 45%, transparent);
    background: color-mix(in srgb, var(--theme-warn-500) 10%, transparent);
    color: var(--ui-text);
    font-size: 13.5px;
}
.backup-warning strong { color: var(--ui-heading); }
.backup-warning__icon { color: var(--theme-warn-500); font-size: 18px; margin-top: 2px; }

.backup-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; }
.backup-head__actions { display: flex; align-items: center; gap: 8px; }
.backup-icon-btn {
    width: 36px; height: 36px; padding: 0;
    display: inline-flex; align-items: center; justify-content: center;
}

.backup-file { display: inline-flex; align-items: center; gap: 8px; min-width: 0; }
.backup-file__icon { color: var(--ui-text-muted); }
.backup-file code {
    font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px;
    color: var(--ui-text); background: transparent; padding: 0; word-break: break-all;
}
.backup-actions { display: inline-flex; gap: 6px; justify-content: flex-end; }
</style>
