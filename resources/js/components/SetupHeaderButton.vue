<template>
    <router-link v-if="visible" to="/setup_checklist" class="setup-header-btn text-decoration-none"
        :title="label + ' — ' + summary.done + ' / ' + summary.total + ' ' + t('done', 'done')"
        :aria-label="label + ' ' + summary.percent + '%'">
        <span class="setup-header-btn__ring" :style="{ '--p': summary.percent }">
            <i class="fas fa-tasks"></i>
        </span>
        <span class="setup-header-btn__text">
            {{ t('setup', 'Setup') }} <strong>{{ summary.percent }}%</strong>
        </span>
    </router-link>
</template>

<script>
import axios from 'axios';
import { setupTr } from '../utils/setupSteps';

const REFRESH_MS = 15000;
// The dashboard has the full progress card and the checklist page is the destination itself.
const HIDDEN_ON = ['/dashboard', '/setup_checklist'];

/**
 * Header quick action: setup progress (general + current module) as a small ring and "Setup 57%".
 * Shown only while setup is incomplete and the page is not the dashboard; opens the checklist.
 * Re-checks on navigation (at most every 15 s) so it disappears soon after the last step is done.
 */
export default {
    name: 'SetupHeaderButton',
    data() {
        return { summary: null, lastFetch: 0 };
    },
    emits: ['state'],
    computed: {
        // the same state for the phone profile menu, which stands in for this button there
        state() {
            return this.visible ? this.summary : null;
        },
        label() {
            return this.t('setup_progress', 'Setup progress');
        },
        visible() {
            const path = (this.$route && this.$route.path) || '';
            return !!this.summary && this.summary.total > 0 && this.summary.done < this.summary.total
                && !HIDDEN_ON.includes(path);
        },
    },
    watch: {
        state: {
            immediate: true,
            handler(value) { this.$emit('state', value); },
        },
        '$route.path'() {
            this.load();
        },
    },
    created() {
        this.load(true);
    },
    methods: {
        t(key, fallback) { return setupTr(this, key, fallback); },
        load(force = false) {
            const now = Date.now();
            if (!force && now - this.lastFetch < REFRESH_MS) return;
            this.lastFetch = now;
            axios.get(this.$apiUrl + '/setup_progress')
                .then(({ data }) => { this.summary = data && data.status === 1 ? data.data.summary : null; })
                .catch(() => { this.summary = null; });
        },
    },
};
</script>

<style scoped>
.setup-header-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 40px;
    padding: 0 12px 0 6px;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--theme-warn-500, #f5a623) 45%, transparent);
    background: color-mix(in srgb, var(--theme-warn-500, #f5a623) 10%, transparent);
    color: var(--ui-text);
    font-size: 13px;
    white-space: nowrap;
}

.setup-header-btn:hover {
    background: color-mix(in srgb, var(--theme-warn-500, #f5a623) 18%, transparent);
    color: var(--ui-text);
}

.setup-header-btn__ring {
    --p: 0;
    width: 28px;
    height: 28px;
    flex: 0 0 28px;
    border-radius: 50%;
    background: conic-gradient(var(--theme-warn-500, #f5a623) calc(var(--p) * 1%), var(--ui-border) 0);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    position: relative;
}

.setup-header-btn__ring::after {
    content: '';
    position: absolute;
    inset: 3px;
    border-radius: 50%;
    background: var(--ui-surface, #fff);
}

.setup-header-btn__ring i {
    position: relative;
    z-index: 1;
    font-size: 11px;
    color: var(--theme-warn-600, #c77c02);
}

.setup-header-btn__text strong {
    font-weight: 700;
}

/* Phones: a round 34px button like the other header buttons, the ring fills it */
@media (max-width: 767.98px) {
    .setup-header-btn {
        width: 34px;
        height: 34px;
        padding: 0;
        justify-content: center;
        border-radius: 50%;
    }

    .setup-header-btn__ring {
        width: 26px;
        height: 26px;
        flex-basis: 26px;
    }

    .setup-header-btn__text {
        display: none;
    }
}
</style>
