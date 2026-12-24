<template>
    <div class="cron-page">
        <page-header :title="__('cron_jobs', 'Cron Jobs')" :crumbs="[{ label: __('settings', 'Settings'), to: '/system_settings' }]">
            <template #actions>
                <button v-if="!demo" type="button" class="btn btn-figma-filter cron-icon-btn" @click="load"
                    :title="__('refresh', 'Refresh')" :aria-label="__('refresh', 'Refresh')">
                    <i class="fa fa-refresh" :class="{ 'fa-spin': isLoading }" aria-hidden="true"></i>
                </button>
            </template>
        </page-header>

        <div v-if="demo" class="card settings-section-card">
            <div class="card-body text-center py-5">
                <i class="fas fa-lock cron-demo-icon" aria-hidden="true"></i>
                <p class="cron-muted mt-3 mb-0" dir="auto">{{ __('cron_jobs_hidden_in_demo', 'Cron jobs are not available in the demo.') }}</p>
            </div>
        </div>

        <div v-else-if="isLoading && !loaded" class="figma-main-section-card p-4 text-center cron-muted">
            <i class="fa fa-spinner fa-spin me-2" aria-hidden="true"></i>{{ __('loading', 'Loading...') }}
        </div>
        <div v-else-if="loadFailed && !loaded" class="figma-main-section-card p-4 text-center cron-muted">
            {{ __('cron_jobs_load_failed', 'Could not load the cron jobs.') }}
            <button type="button" class="btn btn-link p-0 ms-1" @click="load">{{ __('retry', 'Retry') }}</button>
        </div>

        <template v-else-if="loaded">
            <!-- ===== Status ===== -->
            <div class="cron-stats mb-3">
                <div class="figma-main-section-card cron-stat" :class="status.cron_active ? 'is-ok' : 'is-error'">
                    <span class="cron-stat__icon"><i class="fas fa-clock" aria-hidden="true"></i></span>
                    <div class="cron-stat__body">
                        <div class="cron-stat__label">{{ __('cron_status', 'Cron status') }}</div>
                        <div class="cron-stat__value">{{ status.cron_active ? __('active', 'Active') : __('inactive', 'Inactive') }}</div>
                        <div class="cron-stat__hint" :title="status.last_heartbeat || ''">
                            {{ __('last_heartbeat', 'Last heartbeat') }}: {{ status.last_heartbeat_human || __('never', 'Never') }}
                        </div>
                    </div>
                </div>
                <div class="figma-main-section-card cron-stat" :class="status.queue_driver === 'sync' ? 'is-info' : 'is-ok'">
                    <span class="cron-stat__icon"><i class="fas fa-layer-group" aria-hidden="true"></i></span>
                    <div class="cron-stat__body">
                        <div class="cron-stat__label">{{ __('queue_driver', 'Queue driver') }}</div>
                        <div class="cron-stat__value">{{ status.queue_driver }}</div>
                        <div class="cron-stat__hint">
                            {{ status.worker_alive ? __('queue_worker_running', 'A worker or the scheduler is processing jobs') : __('queue_worker_not_seen', 'No worker seen in the last 3 minutes') }}
                        </div>
                    </div>
                </div>
                <div class="figma-main-section-card cron-stat" :class="status.pending_jobs > 0 ? 'is-warn' : 'is-ok'">
                    <span class="cron-stat__icon"><i class="fas fa-hourglass-half" aria-hidden="true"></i></span>
                    <div class="cron-stat__body">
                        <div class="cron-stat__label">{{ __('pending_jobs', 'Pending jobs') }}</div>
                        <div class="cron-stat__value">{{ status.pending_jobs === null ? '—' : status.pending_jobs }}</div>
                        <div class="cron-stat__hint">{{ __('pending_jobs_hint', 'Jobs waiting in the database queue') }}</div>
                    </div>
                </div>
                <div class="figma-main-section-card cron-stat" :class="status.failed_jobs > 0 ? 'is-error' : 'is-ok'">
                    <span class="cron-stat__icon"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i></span>
                    <div class="cron-stat__body">
                        <div class="cron-stat__label">{{ __('failed_jobs', 'Failed jobs') }}</div>
                        <div class="cron-stat__value">{{ status.failed_jobs === null ? '—' : status.failed_jobs }}</div>
                        <div class="cron-stat__hint">{{ __('failed_jobs_hint', 'Jobs that failed after every retry') }}</div>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <!-- ===== Setup guide ===== -->
                <div class="col-12 col-xl-6">
                    <div class="card settings-section-card h-100">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('cron_setup_guide', 'Cron job setup guide') }}</h4>
                            <p class="settings-card-desc">{{ __('cron_setup_guide_desc', 'Add one cron job that runs every minute. It runs every scheduled task below at its own time.') }}</p>
                        </div>
                        <div class="card-body">
                            <segmented-control v-model="guideTab" :options="guideTabs" :label="__('cron_setup_guide', 'Cron job setup guide')" class="mb-3" />

                            <template v-if="guideTab === 'ssh'">
                                <ol class="cron-steps">
                                    <li>{{ __('cron_ssh_step1', 'Connect to the server over SSH as the user that runs the website.') }}</li>
                                    <li>{{ __('cron_ssh_step2', 'Run crontab -e to edit that user\'s cron jobs.') }}</li>
                                    <li>{{ __('cron_ssh_step3', 'Add this line at the end, save and close.') }}</li>
                                </ol>
                                <div class="cron-code">
                                    <code dir="ltr">{{ setup.crontab }}</code>
                                    <button type="button" class="cron-copy" v-clipboard="setup.crontab" @click="copied"
                                        :title="__('copy', 'Copy')" :aria-label="__('copy', 'Copy')"><i class="far fa-copy" aria-hidden="true"></i></button>
                                </div>
                            </template>

                            <template v-else-if="guideTab === 'panel'">
                                <ol class="cron-steps">
                                    <li>{{ __('cron_panel_step1', 'Open Cron Jobs in your hosting panel (cPanel, Plesk, DirectAdmin, hPanel …).') }}</li>
                                    <li>{{ __('cron_panel_step2', 'Choose "Once per minute" (* * * * *).') }}</li>
                                    <li>{{ __('cron_panel_step3', 'Paste this as the command and save.') }}</li>
                                </ol>
                                <div class="cron-code">
                                    <code dir="ltr">{{ setup.panel_command }}</code>
                                    <button type="button" class="cron-copy" v-clipboard="setup.panel_command" @click="copied"
                                        :title="__('copy', 'Copy')" :aria-label="__('copy', 'Copy')"><i class="far fa-copy" aria-hidden="true"></i></button>
                                </div>
                            </template>

                            <template v-else>
                                <ol class="cron-steps">
                                    <li>{{ __('cron_php_step1', 'For panels that ask for a PHP binary and a script path instead of a command.') }}</li>
                                    <li>{{ __('cron_php_step2', 'Choose "Once per minute" and use these values.') }}</li>
                                </ol>
                                <label class="cron-label">{{ __('php_binary', 'PHP binary') }}</label>
                                <div class="cron-code mb-2">
                                    <code dir="ltr">{{ setup.php_binary }}</code>
                                    <button type="button" class="cron-copy" v-clipboard="setup.php_binary" @click="copied"
                                        :title="__('copy', 'Copy')" :aria-label="__('copy', 'Copy')"><i class="far fa-copy" aria-hidden="true"></i></button>
                                </div>
                                <label class="cron-label">{{ __('script_and_arguments', 'Script and arguments') }}</label>
                                <div class="cron-code mb-2">
                                    <code dir="ltr">{{ setup.artisan_path }} schedule:run</code>
                                    <button type="button" class="cron-copy" v-clipboard="setup.artisan_path + ' schedule:run'" @click="copied"
                                        :title="__('copy', 'Copy')" :aria-label="__('copy', 'Copy')"><i class="far fa-copy" aria-hidden="true"></i></button>
                                </div>
                                <label class="cron-label">{{ __('full_command', 'Full command') }}</label>
                                <div class="cron-code">
                                    <code dir="ltr">{{ setup.panel_php_command }}</code>
                                    <button type="button" class="cron-copy" v-clipboard="setup.panel_php_command" @click="copied"
                                        :title="__('copy', 'Copy')" :aria-label="__('copy', 'Copy')"><i class="far fa-copy" aria-hidden="true"></i></button>
                                </div>
                            </template>

                            <p class="cron-note mt-3 mb-0">
                                <i class="fas fa-info-circle" aria-hidden="true"></i>
                                {{ __('cron_setup_check', 'Within two minutes of adding it, Cron status above turns Active.') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- ===== Queue worker ===== -->
                <div class="col-12 col-xl-6">
                    <div class="card settings-section-card h-100">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('queue_worker', 'Queue worker') }}</h4>
                            <p class="settings-card-desc">{{ __('queue_worker_desc', 'Optional, recommended for busy stores. The scheduler already processes queued jobs every minute; a permanent worker sends push notifications, emails and SMS within seconds.') }}</p>
                        </div>
                        <div class="card-body">
                            <label class="cron-label">{{ __('worker_command', 'Worker command') }}</label>
                            <div class="cron-code mb-3">
                                <code dir="ltr">{{ setup.worker }}</code>
                                <button type="button" class="cron-copy" v-clipboard="setup.worker" @click="copied"
                                    :title="__('copy', 'Copy')" :aria-label="__('copy', 'Copy')"><i class="far fa-copy" aria-hidden="true"></i></button>
                            </div>
                            <label class="cron-label">{{ __('supervisor_config', 'Supervisor config') }}
                                <small class="cron-muted">(/etc/supervisor/conf.d/emarket-worker.conf)</small></label>
                            <div class="cron-code cron-code--block mb-3">
                                <pre dir="ltr">{{ setup.supervisor }}</pre>
                                <button type="button" class="cron-copy" v-clipboard="setup.supervisor" @click="copied"
                                    :title="__('copy', 'Copy')" :aria-label="__('copy', 'Copy')"><i class="far fa-copy" aria-hidden="true"></i></button>
                            </div>
                            <label class="cron-label">{{ __('restart_workers_after_update', 'Restart workers after every update') }}</label>
                            <div class="cron-code">
                                <code dir="ltr">{{ setup.queue_restart }}</code>
                                <button type="button" class="cron-copy" v-clipboard="setup.queue_restart" @click="copied"
                                    :title="__('copy', 'Copy')" :aria-label="__('copy', 'Copy')"><i class="far fa-copy" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ===== Scheduled tasks ===== -->
                <div class="col-12">
                    <div class="card settings-section-card">
                        <div class="card-header cron-head">
                            <div>
                                <h4 class="card-title float-none">{{ __('scheduled_tasks', 'Scheduled tasks') }}</h4>
                                <p class="settings-card-desc">{{ __('scheduled_tasks_desc', 'Every task the cron job runs, and when it runs next. Run now runs one task straight away (stopped after 2 minutes).') }}</p>
                            </div>
                            <div class="cron-head__actions">
                                <b-button size="sm" variant="outline-primary" :disabled="!!runningId" @click="run(runAllId, __('run_all_due_tasks', 'Run all due tasks'))">
                                    <b-spinner v-if="runningId === runAllId" small></b-spinner>
                                    <i v-else class="fas fa-play" aria-hidden="true"></i> {{ __('run_all_due_tasks', 'Run all due tasks') }}
                                </b-button>
                                <b-button size="sm" variant="outline-primary" :disabled="!!runningId" @click="run(queueId, __('process_queued_jobs', 'Process queued jobs'))">
                                    <b-spinner v-if="runningId === queueId" small></b-spinner>
                                    <i v-else class="fas fa-tasks" aria-hidden="true"></i> {{ __('process_queued_jobs', 'Process queued jobs') }}
                                </b-button>
                            </div>
                        </div>
                        <div class="card-body pt-0">
                            <data-table :items="tasks" :fields="taskFields" hide-footer :busy="isLoading && !tasks.length"
                                :empty-text="__('no_scheduled_tasks', 'No scheduled tasks.')">
                                <template #cell(command)="row">
                                    <code class="cron-cmd" dir="ltr">{{ row.item.command }}</code>
                                    <div class="cron-desc" dir="auto">{{ row.item.description }}</div>
                                </template>
                                <template #cell(frequency)="row">
                                    <span class="cron-freq">{{ frequencyLabel(row.item.frequency) }}</span>
                                    <div class="cron-expr" dir="ltr">{{ row.item.expression }}</div>
                                </template>
                                <template #cell(next_run)="row">
                                    <span class="cron-muted">{{ row.item.next_run || '—' }}</span>
                                    <span v-if="row.item.running" class="cron-running">{{ __('running', 'Running') }}</span>
                                </template>
                                <template #cell(actions)="row">
                                    <span v-if="!row.item.runnable" class="cron-muted">{{ __('runs_automatically', 'Automatic') }}</span>
                                    <b-button v-else size="sm" variant="outline-primary" class="cron-run-btn" :disabled="!!runningId || row.item.running"
                                        @click="run(row.item.id, row.item.command)">
                                        <b-spinner v-if="runningId === row.item.id" small></b-spinner>
                                        <i v-else class="fas fa-play" aria-hidden="true"></i> {{ __('run_now', 'Run now') }}
                                    </b-button>
                                </template>
                            </data-table>
                        </div>
                    </div>
                </div>

                <!-- ===== Background jobs ===== -->
                <div class="col-12">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('background_jobs', 'Background jobs') }}</h4>
                            <p class="settings-card-desc">{{ __('background_jobs_desc', 'Work the panel hands to the queue so pages stay fast. They run on the queues: ') }}<code dir="ltr">{{ setup.queues }}</code></p>
                        </div>
                        <div class="card-body">
                            <ul class="cron-jobs">
                                <li v-for="job in jobs" :key="job.class" class="cron-job">
                                    <i class="fas fa-cog cron-job__icon" aria-hidden="true"></i>
                                    <div class="min-w-0">
                                        <code class="cron-cmd" dir="ltr">{{ job.class }}</code>
                                        <div class="cron-desc" dir="auto">{{ job.description }}</div>
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Run result -->
        <b-modal v-model="showResult" :title="result.title" size="lg" no-fade>
            <div class="cron-result-head">
                <span class="cron-badge" :class="result.ok ? 'is-ok' : 'is-error'">
                    <i class="fas" :class="result.ok ? 'fa-check-circle' : 'fa-times-circle'" aria-hidden="true"></i>
                    {{ result.ok ? __('finished', 'Finished') : __('failed', 'Failed') }}
                </span>
                <span class="cron-muted">{{ __('duration', 'Duration') }}: {{ result.duration }} s</span>
                <span v-if="result.exit_code !== null && result.exit_code !== undefined" class="cron-muted">{{ __('exit_code', 'Exit code') }}: {{ result.exit_code }}</span>
            </div>
            <pre class="cron-output" dir="ltr">{{ result.output }}</pre>
            <template #footer>
                <div class="d-flex justify-content-end gap-2 w-100">
                    <b-button variant="outline-primary" v-clipboard="result.output" @click="copied">
                        <i class="far fa-copy" aria-hidden="true"></i> {{ __('copy', 'Copy') }}
                    </b-button>
                    <b-button variant="secondary" @click="showResult = false">{{ __('close', 'Close') }}</b-button>
                </div>
            </template>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import { isDemoMode } from '../../utils/demoMode';
import SegmentedControl from '../../components/SegmentedControl.vue';

// Settings > System > Cron Jobs (main Super Admin only; SystemToolsApiController checks it too).
// "Run now" sends only a task id from the schedule; the server looks it up and refuses anything else.
const FREQUENCY_KEYS = {
    'Every minute': 'every_minute',
    'Hourly': 'hourly',
};

export default {
    name: 'CronJobs',
    components: { SegmentedControl },
    data() {
        return {
            demo: isDemoMode(),
            isLoading: false,
            loaded: false,
            loadFailed: false,
            status: {},
            setup: {},
            tasks: [],
            jobs: [],
            runAllId: 'schedule-run',
            queueId: 'process-queue',
            guideTab: 'ssh',
            runningId: null,
            showResult: false,
            result: { title: '', ok: true, output: '', duration: 0, exit_code: null },
        };
    },
    computed: {
        guideTabs() {
            return [
                { value: 'ssh', label: this.__('cron_tab_ssh', 'SSH / Crontab'), icon: 'fas fa-terminal' },
                { value: 'panel', label: this.__('cron_tab_panel', 'Hosting panel (command)'), icon: 'fas fa-server' },
                { value: 'php', label: this.__('cron_tab_php', 'Hosting panel (PHP script)'), icon: 'fab fa-php' },
            ];
        },
        taskFields() {
            return [
                { key: 'command', label: this.__('task', 'Task') },
                { key: 'frequency', label: this.__('runs', 'Runs') },
                { key: 'next_run', label: this.__('next_run', 'Next run') },
                { key: 'actions', label: this.__('action', 'Action'), class: 'text-end' },
            ];
        },
    },
    created() {
        if (!this.demo) this.load();
    },
    methods: {
        load() {
            this.isLoading = true;
            return axios.get(this.$apiUrl + '/cron_jobs')
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        const d = data.data || {};
                        this.status = d.status || {};
                        this.setup = d.setup || {};
                        this.tasks = d.tasks || [];
                        this.jobs = d.jobs || [];
                        this.runAllId = d.run_all_id || this.runAllId;
                        this.queueId = d.queue_id || this.queueId;
                        this.loaded = true;
                        this.loadFailed = false;
                    } else {
                        this.loadFailed = true;
                        if (data && data.message) this.showError(data.message);
                    }
                })
                .catch(error => {
                    this.loadFailed = true;
                    this.showError(error?.response?.data?.message || this.__('cron_jobs_load_failed', 'Could not load the cron jobs.'));
                })
                .finally(() => { this.isLoading = false; });
        },
        frequencyLabel(text) {
            // "Every 15 minutes", "Daily at 02:30" ... come from the server in English; the two fixed ones are translated.
            const key = FREQUENCY_KEYS[text];
            return key ? this.__(key, text) : text;
        },
        copied() {
            this.showMessage('success', this.__('copied_to_clipboard', 'Copied to clipboard'));
        },
        run(id, title) {
            if (this.runningId) return;
            this.runningId = id;
            axios.post(this.$apiUrl + '/cron_jobs/run', { id }, { timeout: 180000 })
                .then(({ data }) => {
                    const d = (data && data.data) || {};
                    if (d.status) this.status = d.status;
                    if (d.output === undefined) {
                        // Refused (not in the schedule, demo, no access): no result to show.
                        if (data && data.message) this.showError(data.message);
                        return;
                    }
                    this.result = { title, ok: data.status === 1, output: d.output, duration: d.duration, exit_code: d.exit_code };
                    this.showResult = true;
                    this.refreshTasks();
                })
                .catch(error => this.showError(error?.response?.data?.message || this.__('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.runningId = null; });
        },
        refreshTasks() {
            axios.get(this.$apiUrl + '/cron_jobs').then(({ data }) => {
                if (data && data.status === 1) {
                    this.tasks = data.data.tasks || this.tasks;
                    this.status = data.data.status || this.status;
                }
            }).catch(() => {});
        },
    },
};
</script>

<style scoped>
.cron-muted { color: var(--ui-text-muted); font-size: 12.5px; }
.cron-demo-icon { font-size: 2rem; color: var(--ui-text-muted); }

.cron-icon-btn {
    width: 36px; height: 36px; padding: 0;
    display: inline-flex; align-items: center; justify-content: center;
}

/* Status cards (same look as System Status) */
.cron-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}
.cron-stat {
    display: flex; align-items: flex-start; gap: 12px;
    padding: 14px 16px; margin: 0;
}
.cron-stat__icon {
    width: 38px; height: 38px; flex: 0 0 38px; border-radius: 10px;
    display: inline-flex; align-items: center; justify-content: center; font-size: 16px;
    --tone: var(--theme-success-500);
    background: color-mix(in srgb, var(--tone) 13%, transparent);
    color: var(--tone);
}
.cron-stat.is-warn .cron-stat__icon { --tone: var(--theme-warn-500); }
.cron-stat.is-error .cron-stat__icon { --tone: var(--theme-error-500); }
.cron-stat.is-info .cron-stat__icon { --tone: var(--theme-info-500); }
.cron-stat__body { min-width: 0; flex: 1; }
.cron-stat__label { font-size: 12.5px; color: var(--ui-text-muted); }
.cron-stat__value { font-size: 18px; font-weight: 700; color: var(--ui-heading); line-height: 1.3; word-break: break-word; }
.cron-stat__hint { font-size: 12px; color: var(--ui-text-muted); margin-top: 2px; }

/* Setup guide + worker */
.cron-steps { padding-inline-start: 18px; margin-bottom: 12px; color: var(--ui-text); font-size: 13.5px; }
.cron-steps li { margin-bottom: 4px; }
.cron-label { display: block; font-size: 12.5px; font-weight: 600; color: var(--ui-text); margin-bottom: 4px; }
.cron-code {
    position: relative;
    display: flex; align-items: flex-start; gap: 8px;
    padding: 10px 44px 10px 12px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm, 6px);
    background: var(--ui-surface-muted);
}
.cron-code code,
.cron-code pre {
    margin: 0; flex: 1; min-width: 0;
    font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px; line-height: 1.5;
    color: var(--ui-text); background: transparent; padding: 0;
    white-space: pre-wrap; word-break: break-all; text-align: left;
}
.cron-copy {
    position: absolute; top: 6px; inset-inline-end: 6px;
    width: 30px; height: 30px; padding: 0;
    display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid var(--ui-border-strong);
    border-radius: var(--ui-radius-sm, 6px);
    background: var(--ui-surface); color: var(--ui-text-muted);
    cursor: pointer;
}
.cron-copy:hover, .cron-copy:focus-visible { color: var(--theme-primary-500); border-color: var(--theme-primary-500); }
.cron-note { font-size: 12.5px; color: var(--ui-text-muted); }
.cron-note i { color: var(--theme-info-500); }

/* Scheduled tasks */
.cron-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; }
.cron-head__actions { display: flex; flex-wrap: wrap; gap: 8px; }
.cron-cmd {
    font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px;
    color: var(--theme-primary-500); background: transparent; padding: 0;
}
.cron-desc { font-size: 12.5px; color: var(--ui-text-muted); margin-top: 2px; white-space: normal; }
.cron-freq { font-size: 13px; color: var(--ui-text); white-space: nowrap; }
.cron-expr { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 11.5px; color: var(--ui-text-muted); }
.cron-run-btn { white-space: nowrap; }
.cron-running {
    display: inline-block; margin-inline-start: 6px; padding: 1px 8px; border-radius: 999px;
    font-size: 11px; font-weight: 600; color: var(--theme-info-500);
    border: 1px solid color-mix(in srgb, var(--theme-info-500) 45%, transparent);
}

/* Background jobs */
.cron-jobs {
    list-style: none; margin: 0; padding: 0;
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px;
}
.cron-job {
    display: flex; align-items: flex-start; gap: 10px;
    padding: 10px 12px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm, 6px);
    background: var(--ui-surface);
}
.cron-job__icon { color: var(--ui-text-muted); margin-top: 3px; }

/* Run result modal */
.cron-result-head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 10px; }
.cron-badge {
    display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px;
    font-size: 12.5px; font-weight: 600;
    --tone: var(--theme-success-500);
    color: var(--tone);
    background: color-mix(in srgb, var(--tone) 12%, transparent);
    border: 1px solid color-mix(in srgb, var(--tone) 35%, transparent);
}
.cron-badge.is-error { --tone: var(--theme-error-500); }
.cron-output {
    margin: 0; max-height: 50vh; overflow: auto; padding: 12px;
    border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 6px);
    background: var(--ui-surface-muted); color: var(--ui-text);
    font-size: 12px; line-height: 1.5; white-space: pre-wrap; word-break: break-word; text-align: left;
}

@media (max-width: 1199.98px) {
    .cron-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 767.98px) {
    .cron-stats, .cron-jobs { grid-template-columns: 1fr; }
}
</style>
