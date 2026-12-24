<template>
    <div v-if="visible" class="setup-card figma-main-section-card mb-3">
        <div class="setup-card__head">
            <div class="setup-card__title-wrap">
                <span class="setup-card__icon"><i class="fas fa-tasks"></i></span>
                <div class="min-w-0">
                    <h3 class="setup-card__title">{{ t('setup_progress', 'Setup progress') }}</h3>
                    <p class="setup-card__sub">
                        {{ t('setup_progress_sub', 'Finish these steps so registration, ordering and delivery work properly.') }}
                        <span v-if="moduleName" class="setup-card__module">{{ t('module', 'Module') }}: {{ moduleName }}</span>
                    </p>
                </div>
            </div>
            <div class="setup-card__head-actions">
                <span class="setup-card__count"><strong>{{ summary.done }}</strong> / {{ summary.total }} {{ t('done', 'done') }}</span>
                <router-link to="/setup_checklist" class="btn-figma-columns text-decoration-none setup-card__link">
                    <span>{{ t('view_checklist', 'View checklist') }}</span>
                    <i class="fa fa-arrow-right"></i>
                </router-link>
                <button type="button" class="setup-card__toggle" @click="toggle"
                    :aria-expanded="!collapsed" :title="collapsed ? t('show', 'Show') : t('hide', 'Hide')">
                    <i class="fa" :class="collapsed ? 'fa-chevron-down' : 'fa-chevron-up'"></i>
                </button>
            </div>
        </div>

        <div class="setup-card__bar" role="progressbar" :aria-valuenow="summary.percent" aria-valuemin="0" aria-valuemax="100">
            <span :style="{ width: summary.percent + '%' }"></span>
        </div>
        <div class="setup-card__bar-legend">
            <span>{{ summary.percent }}% {{ t('complete', 'complete') }}</span>
            <span>{{ remaining }} {{ t('steps_remaining', 'steps remaining') }}</span>
        </div>

        <template v-if="!collapsed">
            <ol class="setup-stepper">
                <li v-for="(step, i) in steps" :key="step.scope + step.key"
                    class="setup-stepper__step" :class="{ 'is-done': step.done, 'is-next': nextStep === step }">
                    <button type="button" class="setup-stepper__dot" @click="open(step)"
                        :title="title(step) + (step.done ? '' : ' — ' + missing(step).join(', '))">
                        <i v-if="step.done" class="fa fa-check"></i>
                        <span v-else>{{ i + 1 }}</span>
                    </button>
                    <span class="setup-stepper__label">{{ title(step) }}</span>
                </li>
            </ol>

            <div v-if="nextStep" class="setup-card__next">
                <div class="min-w-0">
                    <span class="setup-card__next-label">{{ t('next_step', 'Next step') }}</span>
                    <strong>{{ title(nextStep) }}</strong>
                    <span class="setup-card__next-missing" v-if="missing(nextStep).length">
                        — {{ t('missing', 'Missing') }}: {{ missing(nextStep).join(', ') }}
                    </span>
                </div>
                <button type="button" class="btn btn-figma-filter setup-card__go" @click="open(nextStep)">
                    {{ t('set_up_now', 'Set up now') }} <i class="fa fa-arrow-right ms-1"></i>
                </button>
            </div>
        </template>
    </div>
</template>

<script>
import axios from 'axios';
import { setupTr, stepTitle, stepMissing, openStep } from '../utils/setupSteps';

const COLLAPSE_KEY = 'emarket.setup_card.collapsed';

/**
 * Dashboard card: setup progress of the general steps plus the current module's steps, as a
 * progress bar and a clickable stepper. Hidden once everything for this module is done.
 */
export default {
    name: 'SetupProgressCard',
    data() {
        let collapsed = false;
        try { collapsed = localStorage.getItem(COLLAPSE_KEY) === '1'; } catch (e) { /* ignore */ }
        return { data: null, collapsed };
    },
    computed: {
        summary() {
            return (this.data && this.data.summary) || { done: 0, total: 0, percent: 0 };
        },
        currentModule() {
            if (!this.data) return null;
            return (this.data.modules || []).find(m => m.id === this.data.current_module_id) || null;
        },
        moduleName() {
            return this.currentModule ? this.currentModule.name : '';
        },
        // Counted general steps, then this module's steps.
        steps() {
            if (!this.data) return [];
            const general = (this.data.global || []).filter(s => s.counted);
            return [...general, ...(this.currentModule ? this.currentModule.items : [])];
        },
        nextStep() {
            return this.steps.find(s => !s.done) || null;
        },
        remaining() {
            return Math.max(0, this.summary.total - this.summary.done);
        },
        visible() {
            return !!this.data && this.summary.total > 0 && this.summary.done < this.summary.total;
        },
    },
    created() {
        this.load();
    },
    methods: {
        t(key, fallback) { return setupTr(this, key, fallback); },
        title(step) { return stepTitle(this, step); },
        missing(step) { return stepMissing(this, step); },
        open(step) { openStep(this, step); },
        load() {
            axios.get(this.$apiUrl + '/setup_progress')
                .then(({ data }) => { if (data && data.status === 1) this.data = data.data; })
                .catch(() => {});
        },
        toggle() {
            this.collapsed = !this.collapsed;
            try { localStorage.setItem(COLLAPSE_KEY, this.collapsed ? '1' : '0'); } catch (e) { /* ignore */ }
        },
    },
};
</script>

<style scoped>
.setup-card {
    padding: 16px 18px;
}

.setup-card__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.setup-card__title-wrap {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.setup-card__icon {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: var(--theme-primary-50, var(--ui-border));
    color: var(--theme-primary-600, var(--ui-text));
}

.setup-card__title {
    font-size: 15px;
    font-weight: 600;
    margin: 0;
    color: var(--ui-text);
}

.setup-card__sub {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--ui-text-muted);
}

.setup-card__module {
    margin-inline-start: 6px;
    padding: 1px 8px;
    border-radius: 999px;
    border: 1px solid var(--ui-border);
    font-size: 11.5px;
    white-space: nowrap;
}

.setup-card__head-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.setup-card__count {
    font-size: 13px;
    color: var(--ui-text-muted);
}

.setup-card__count strong {
    color: var(--ui-text);
    font-size: 15px;
}

.setup-card__link {
    gap: 6px;
}

.setup-card__toggle {
    width: 32px;
    height: 32px;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
    background: transparent;
    color: var(--ui-text-muted);
}

.setup-card__bar {
    margin-top: 14px;
    height: 8px;
    border-radius: 999px;
    background: var(--ui-border);
    overflow: hidden;
}

.setup-card__bar span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: var(--theme-success-500, #22a06b);
    transition: width .4s ease;
}

.setup-card__bar-legend {
    display: flex;
    justify-content: space-between;
    margin-top: 6px;
    font-size: 12px;
    color: var(--ui-text-muted);
}

.setup-stepper {
    list-style: none;
    margin: 16px 0 0;
    padding: 0 0 4px;
    display: flex;
    overflow-x: auto;
    scrollbar-width: thin;
}

.setup-stepper__step {
    position: relative;
    flex: 1 0 66px;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 6px;
}

/* connector line between steps */
.setup-stepper__step + .setup-stepper__step::before {
    content: '';
    position: absolute;
    top: 14px;
    inset-inline-end: calc(50% + 16px);
    width: calc(100% - 32px);
    height: 2px;
    background: var(--ui-border);
}

.setup-stepper__step.is-done + .setup-stepper__step.is-done::before {
    background: var(--theme-success-500, #22a06b);
}

.setup-stepper__dot {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    border: 2px solid var(--ui-border-strong);
    background: var(--ui-surface, transparent);
    color: var(--ui-text-muted);
    font-size: 12px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    position: relative;
    z-index: 1;
}

.is-done .setup-stepper__dot {
    background: var(--theme-success-500, #22a06b);
    border-color: var(--theme-success-500, #22a06b);
    color: #fff;
}

.is-next .setup-stepper__dot {
    border-color: var(--theme-warn-500, #f5a623);
    color: var(--theme-warn-600, #c77c02);
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--theme-warn-500, #f5a623) 20%, transparent);
}

.setup-stepper__label {
    font-size: 11px;
    line-height: 1.25;
    color: var(--ui-text-muted);
    padding: 0 4px;
    max-width: 96px;
}

.is-done .setup-stepper__label {
    color: var(--ui-text);
}

.setup-card__next {
    margin-top: 14px;
    padding: 10px 12px;
    border-radius: var(--ui-radius);
    background: color-mix(in srgb, var(--theme-warn-500, #f5a623) 10%, transparent);
    border: 1px solid color-mix(in srgb, var(--theme-warn-500, #f5a623) 30%, transparent);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: 13px;
    color: var(--ui-text);
}

.setup-card__next-label {
    display: inline-block;
    margin-inline-end: 6px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: var(--theme-warn-700, #a86400);
}

.setup-card__next-missing {
    color: var(--ui-text-muted);
}

.setup-card__go {
    white-space: nowrap;
}

@media (max-width: 575.98px) {
    .setup-card__head-actions {
        width: 100%;
        justify-content: space-between;
    }
}
</style>
