<template>
    <router-link v-if="visible" to="/system_status" class="status-header-btn text-decoration-none"
        :class="summary.error ? 'is-error' : 'is-warn'" :title="tooltip" :aria-label="tooltip">
        <i class="fas fa-heartbeat status-header-btn__icon"></i>
        <span class="status-header-btn__text">{{ __('system_status', 'System Status') }}</span>
        <span v-if="summary.error" class="status-header-btn__count is-error">{{ summary.error }}</span>
        <span v-if="summary.warn" class="status-header-btn__count is-warn">{{ summary.warn }}</span>
    </router-link>
</template>

<script>
import axios from 'axios';

const REFRESH_MS = 60000;

/**
 * Header quick action: shown while System Status has any warning or error, with the counts
 * (red = errors, amber = warnings). Opens /system_status; hidden on that page itself.
 * The checks look at disk, storage and settings, so they are re-read at most once a minute.
 */
export default {
    name: 'SystemStatusHeaderButton',
    data() {
        return { summary: null, lastFetch: 0 };
    },
    emits: ['state'],
    computed: {
        // the same state for the phone profile menu, which stands in for this button there
        state() {
            return this.visible ? this.summary : null;
        },
        visible() {
            const path = (this.$route && this.$route.path) || '';
            return !!this.summary && (this.summary.error > 0 || this.summary.warn > 0) && path !== '/system_status';
        },
        tooltip() {
            if (!this.summary) return '';
            const parts = [];
            if (this.summary.error) parts.push(this.summary.error + ' ' + this.__('errors', 'errors'));
            if (this.summary.warn) parts.push(this.summary.warn + ' ' + this.__('warnings', 'warnings'));
            return this.__('system_status', 'System Status') + ': ' + parts.join(', ');
        },
    },
    watch: {
        state: {
            immediate: true,
            handler(value) { this.$emit('state', value); },
        },
        // Leaving the status page (where things may have been fixed) re-checks straight away.
        '$route.path'(to, from) {
            this.load(from === '/system_status');
        },
    },
    created() {
        this.load(true);
    },
    methods: {
        load(force = false) {
            const now = Date.now();
            if (!force && now - this.lastFetch < REFRESH_MS) return;
            this.lastFetch = now;
            axios.get(this.$apiUrl + '/system_status')
                .then(({ data }) => {
                    const s = data && data.status === 1 && data.data ? data.data.summary : null;
                    this.summary = s ? { ok: Number(s.ok || 0), warn: Number(s.warn || 0), error: Number(s.error || 0) } : null;
                })
                .catch(() => { this.summary = null; });
        },
    },
};
</script>

<style scoped>
.status-header-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 40px;
    padding: 0 10px 0 12px;
    border-radius: 999px;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface);
    color: var(--ui-text);
    font-size: 13px;
    white-space: nowrap;
}

.status-header-btn.is-error {
    border-color: color-mix(in srgb, var(--theme-error-500, #dc2626) 45%, transparent);
    background: color-mix(in srgb, var(--theme-error-500, #dc2626) 8%, transparent);
}

.status-header-btn.is-warn {
    border-color: color-mix(in srgb, var(--theme-warn-500, #f5a623) 45%, transparent);
    background: color-mix(in srgb, var(--theme-warn-500, #f5a623) 8%, transparent);
}

.status-header-btn:hover {
    color: var(--ui-text);
    filter: brightness(1.08);
}

.status-header-btn__icon {
    font-size: 14px;
}

.is-error .status-header-btn__icon {
    color: var(--theme-error-500, #dc2626);
}

.is-warn .status-header-btn__icon {
    color: var(--theme-warn-500, #f5a623);
}

.status-header-btn__count {
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    line-height: 20px;
    text-align: center;
    color: #fff;
}

.status-header-btn__count.is-error {
    background: var(--theme-error-500, #dc2626);
}

.status-header-btn__count.is-warn {
    background: var(--theme-warn-500, #f5a623);
}

/* Tablets: icon and counts only */
@media (max-width: 991.98px) {
    .status-header-btn__text {
        display: none;
    }
}

/* Phones: a round icon button like the other header buttons, with one corner badge
   (errors in red, otherwise warnings in amber). */
@media (max-width: 767.98px) {
    .status-header-btn {
        position: relative;
        width: 34px;
        height: 34px;
        padding: 0;
        gap: 0;
        justify-content: center;
        border-radius: 50%;
    }

    .status-header-btn__count {
        position: absolute;
        top: -5px;
        inset-inline-end: -5px;
        min-width: 17px;
        height: 17px;
        padding: 0 4px;
        font-size: 10px;
        line-height: 17px;
        box-shadow: 0 0 0 2px var(--ui-surface);
    }

    .status-header-btn.is-error .status-header-btn__count.is-warn {
        display: none;
    }
}
</style>
