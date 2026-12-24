<template>
    <div class="status-page">
        <page-header :title="__('system_status', 'System Status')"
            :crumbs="[{ label: __('settings', 'Settings'), to: '/system_settings' }]" />

        <div class="figma-main-section-card status-summary mb-3">
            <div class="status-summary__counts">
                <span class="status-pill is-ok"><i class="fa fa-check-circle"></i> <strong>{{ summary.ok }}</strong> {{ __('status_ok', 'OK') }}</span>
                <span class="status-pill is-warn"><i class="fa fa-exclamation-triangle"></i> <strong>{{ summary.warn }}</strong> {{ __('status_warnings', 'Warnings') }}</span>
                <span class="status-pill is-error"><i class="fa fa-times-circle"></i> <strong>{{ summary.error }}</strong> {{ __('status_errors', 'Errors') }}</span>
                <span v-if="summary.local && localCount" class="status-local-note">
                    <i class="fa fa-laptop-code"></i>
                    {{ __('status_local_note', 'Running locally: checks marked Local are fine here and need attention before going live.') }}
                    <strong>({{ localCount }})</strong>
                </span>
            </div>
            <div class="status-summary__right">
                <span v-if="checkedAt" class="status-summary__time">{{ __('last_checked', 'Last checked') }}: {{ checkedAt }}</span>
                <button type="button" class="btn btn-figma-filter status-refresh" @click="load"
                    :title="__('refresh', 'Refresh')" :aria-label="__('refresh', 'Refresh')">
                    <i class="fa fa-refresh" :class="{ 'fa-spin': isLoading }"></i>
                </button>
            </div>
        </div>

        <div v-if="isLoading && !checks.length" class="figma-main-section-card p-4 text-center text-muted">
            <i class="fa fa-spinner fa-spin me-2"></i>{{ __('loading', 'Loading...') }}
        </div>
        <div v-else-if="loadFailed" class="figma-main-section-card p-4 text-center text-muted">
            {{ __('system_status_load_failed', 'Could not load the system status.') }}
            <button type="button" class="btn btn-link p-0 ms-1" @click="load">{{ __('retry', 'Retry') }}</button>
        </div>

        <div v-else class="status-grid">
            <div v-for="c in orderedChecks" :key="c.key" class="figma-main-section-card status-card" :class="'is-' + c.status">
                <span class="status-card__icon"><i class="fa" :class="icon(c.status)"></i></span>
                <div class="status-card__body">
                    <div class="status-card__title">
                        {{ __('status_check_' + c.key, c.title) }}
                        <span v-if="c.local" class="status-local-badge">{{ __('local', 'Local') }}</span>
                    </div>
                    <div class="status-card__detail" dir="auto">{{ c.detail }}</div>
                </div>
                <router-link v-if="c.fix && c.status !== 'ok'" :to="c.fix" class="status-card__fix">
                    {{ __('fix', 'Fix') }} <i class="fa fa-arrow-right"></i>
                </router-link>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';

/**
 * System Status: server and integration health checks (scheduler, queue, storage, disk, mail,
 * SMS, Firebase, versions, environment) from GET api/system_status. Problems first, each with a
 * link to the page that fixes it.
 */
const ORDER = { error: 0, warn: 1, ok: 2 };

export default {
    name: 'SystemStatus',
    data() {
        return { checks: [], summary: { ok: 0, warn: 0, error: 0 }, checkedAt: '', isLoading: false, loadFailed: false };
    },
    computed: {
        localCount() {
            return this.checks.filter(c => c.local).length;
        },
        orderedChecks() {
            return [...this.checks].sort((a, b) => ORDER[a.status] - ORDER[b.status]);
        },
    },
    created() {
        this.load();
    },
    methods: {
        icon(status) {
            return status === 'ok' ? 'fa-check-circle' : status === 'warn' ? 'fa-exclamation-triangle' : 'fa-times-circle';
        },
        load() {
            this.isLoading = true;
            axios.get(this.$apiUrl + '/system_status')
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.checks = data.data.checks || [];
                        this.summary = data.data.summary || this.summary;
                        this.checkedAt = data.data.checked_at || '';
                        this.loadFailed = false;
                    } else {
                        this.loadFailed = true;
                    }
                })
                .catch(() => { this.loadFailed = true; })
                .finally(() => { this.isLoading = false; });
        },
    },
};
</script>

<style scoped>
.status-local-note {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12.5px;
    color: var(--ui-text-muted);
}

.status-local-badge {
    margin-inline-start: 6px;
    padding: 1px 7px;
    border-radius: 999px;
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: .03em;
    text-transform: uppercase;
    color: var(--theme-info-500, #3b82f6);
    border: 1px solid color-mix(in srgb, var(--theme-info-500, #3b82f6) 45%, transparent);
    vertical-align: middle;
}

.status-summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 18px;
}

.status-summary__counts,
.status-summary__right {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.status-summary__time {
    font-size: 12.5px;
    color: var(--ui-text-muted);
}

.status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 12px;
    border-radius: 999px;
    border: 1px solid var(--ui-border);
    font-size: 13px;
    color: var(--ui-text);
}

.status-pill.is-ok i { color: var(--theme-success-500, #22a06b); }
.status-pill.is-warn i { color: var(--theme-warn-500, #f5a623); }
.status-pill.is-error i { color: var(--theme-error-500, #d93025); }

.status-refresh {
    width: 36px;
    height: 36px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.status-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.status-card {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    margin: 0;
}

.status-card__icon {
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
}

.status-card.is-ok .status-card__icon {
    background: color-mix(in srgb, var(--theme-success-500, #22a06b) 12%, transparent);
}

.status-card.is-ok .status-card__icon i { color: var(--theme-success-500, #22a06b); }

.status-card.is-warn .status-card__icon {
    background: color-mix(in srgb, var(--theme-warn-500, #f5a623) 14%, transparent);
}

.status-card.is-warn .status-card__icon i { color: var(--theme-warn-500, #f5a623); }

.status-card.is-error .status-card__icon {
    background: color-mix(in srgb, var(--theme-error-500, #d93025) 12%, transparent);
}

.status-card.is-error .status-card__icon i { color: var(--theme-error-500, #d93025); }

.status-card__body {
    flex: 1;
    min-width: 0;
}

.status-card__title {
    font-size: 14px;
    font-weight: 600;
    color: var(--ui-text);
}

.status-card__detail {
    font-size: 12.5px;
    color: var(--ui-text-muted);
    margin-top: 2px;
    word-break: break-word;
}

.status-card__fix {
    flex: 0 0 auto;
    align-self: center;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    font-size: 12.5px;
    font-weight: 600;
    border-radius: var(--ui-radius);
    /* Outlined: the panel's global link colour is the brand colour, so a filled brand button hides its text. */
    border: 1px solid var(--theme-primary-500);
    background: transparent;
    color: var(--theme-primary-500);
    text-decoration: none;
    white-space: nowrap;
}

.status-card__fix:hover {
    background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent);
}

@media (max-width: 767.98px) {
    .status-grid {
        grid-template-columns: 1fr;
    }
}
</style>
