<template>
    <div class="setup-page">
        <page-header :title="t('setup_checklist', 'Setup Checklist')" />

        <div v-if="isLoading && !data" class="figma-main-section-card p-4 text-center text-muted">
            <i class="fa fa-spinner fa-spin me-2"></i>{{ t('loading', 'Loading...') }}
        </div>

        <template v-else-if="data">
            <!-- Overview -->
            <div class="figma-main-section-card setup-overview mb-3">
                <div class="setup-overview__ring" :style="{ '--p': summary.percent }">
                    <span>{{ summary.percent }}%</span>
                </div>
                <div class="setup-overview__text">
                    <h3>{{ allDone ? t('setup_all_done', 'Everything is set up') : t('setup_minimum_title', 'Minimum setup to start the system') }}</h3>
                    <p>
                        {{ t('setup_overview_desc', 'Without these settings and data, seller registration, delivery boy registration and customer ordering will not work properly. General steps apply to every module; categories, attributes and delivery time slots are needed in each module.') }}
                    </p>
                    <p class="setup-overview__count">
                        <strong>{{ summary.done }}</strong> / {{ summary.total }} {{ t('done', 'done') }}
                        <span v-if="currentModule">({{ t('general', 'General') }} + {{ currentModule.name }})</span>
                    </p>
                    <div class="setup-overview__modules">
                        <a v-for="m in data.modules" :key="m.id" :href="'#setup-module-' + m.id" @click="expand('m' + m.id)"
                            class="setup-chip" :class="m.done === m.total ? 'is-done' : 'is-todo'">
                            <i class="fa" :class="m.done === m.total ? 'fa-check-circle' : 'fa-exclamation-circle'"></i>
                            {{ m.name }} {{ m.done }}/{{ m.total }}
                        </a>
                    </div>
                </div>
                <button type="button" class="btn btn-figma-filter setup-overview__refresh" @click="load"
                    :title="t('refresh', 'Refresh')" :aria-label="t('refresh', 'Refresh')">
                    <i class="fa fa-refresh" :class="{ 'fa-spin': isLoading }"></i>
                </button>
            </div>

            <div class="setup-toolbar">
                <button type="button" class="setup-toolbar__btn" @click="setAll(false)">
                    <i class="fa fa-angle-double-down"></i> {{ t('expand_all', 'Expand all') }}
                </button>
                <button type="button" class="setup-toolbar__btn" @click="setAll(true)">
                    <i class="fa fa-angle-double-up"></i> {{ t('collapse_all', 'Collapse all') }}
                </button>
            </div>

            <!-- General -->
            <div class="figma-main-section-card setup-section mb-3">
                <button type="button" class="setup-section__head" @click="toggle('general')"
                    :aria-expanded="!isCollapsed('general')">
                    <i class="fa fa-chevron-down setup-section__chevron" :class="{ 'is-collapsed': isCollapsed('general') }"></i>
                    <div class="setup-section__titles">
                        <h4>{{ t('setup_general_steps', 'General (all modules)') }}</h4>
                        <p>{{ t('setup_general_steps_desc', 'Set once for the whole system.') }}</p>
                    </div>
                    <div class="setup-section__progress" :class="{ 'is-complete': generalDone >= generalTotal }">
                        <div class="setup-section__progress-top">
                            <span class="setup-section__pct">{{ pct(generalDone, generalTotal) }}%</span>
                            <span class="setup-section__count">{{ generalDone }} / {{ generalTotal }}</span>
                        </div>
                        <div class="setup-section__bar"><span :style="{ width: pct(generalDone, generalTotal) + '%' }"></span></div>
                    </div>
                </button>
                <ul class="setup-list" v-show="!isCollapsed('general')">
                    <li v-for="item in data.global" :key="item.key" class="setup-row"
                        :class="rowClass(item)">
                        <span class="setup-row__status"><i class="fa" :class="statusIcon(item)"></i></span>
                        <span class="setup-row__icon"><i :class="icon(item)"></i></span>
                        <div class="setup-row__body">
                            <div class="setup-row__title">
                                {{ title(item) }}
                                <span v-if="item.optional" class="setup-badge">{{ item.counted ? t('optional', 'Optional') : t('recommended', 'Recommended') }}</span>
                            </div>
                            <div class="setup-row__desc">{{ desc(item) }}</div>
                            <div v-if="!item.done && missing(item).length" class="setup-row__missing">
                                <span v-for="m in missing(item)" :key="m" class="setup-missing">{{ m }}</span>
                            </div>
                        </div>
                        <button type="button" class="setup-row__go" :class="item.done ? 'is-review' : 'is-action'" @click="open(item)">
                            {{ item.done ? t('review', 'Review') : t('set_up_now', 'Set up now') }}
                            <i class="fa fa-arrow-right"></i>
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Per module -->
            <div v-for="m in orderedModules" :key="m.id" :id="'setup-module-' + m.id"
                class="figma-main-section-card setup-section mb-3">
                <button type="button" class="setup-section__head" @click="toggle('m' + m.id)"
                    :aria-expanded="!isCollapsed('m' + m.id)">
                    <i class="fa fa-chevron-down setup-section__chevron" :class="{ 'is-collapsed': isCollapsed('m' + m.id) }"></i>
                    <div class="setup-section__titles">
                        <h4>
                            {{ m.name }}
                            <span v-if="m.id === data.current_module_id" class="setup-badge setup-badge--current">{{ t('current_module', 'Current module') }}</span>
                        </h4>
                        <p>{{ t('setup_module_steps_desc', 'Data kept separately for this module.') }}</p>
                    </div>
                    <div class="setup-section__progress" :class="{ 'is-complete': m.done >= m.total }">
                        <div class="setup-section__progress-top">
                            <span class="setup-section__pct">{{ pct(m.done, m.total) }}%</span>
                            <span class="setup-section__count">{{ m.done }} / {{ m.total }}</span>
                        </div>
                        <div class="setup-section__bar"><span :style="{ width: pct(m.done, m.total) + '%' }"></span></div>
                    </div>
                </button>
                <ul class="setup-list" v-show="!isCollapsed('m' + m.id)">
                    <li v-for="item in m.items" :key="item.key" class="setup-row" :class="rowClass(item)">
                        <span class="setup-row__status"><i class="fa" :class="statusIcon(item)"></i></span>
                        <span class="setup-row__icon"><i :class="icon(item)"></i></span>
                        <div class="setup-row__body">
                            <div class="setup-row__title">{{ title(item) }}</div>
                            <div class="setup-row__desc">{{ desc(item) }}</div>
                            <div v-if="!item.done && missing(item).length" class="setup-row__missing">
                                <span v-for="x in missing(item)" :key="x" class="setup-missing">{{ x }}</span>
                            </div>
                        </div>
                        <button type="button" class="setup-row__go" :class="item.done ? 'is-review' : 'is-action'" @click="open(item)"
                            :title="m.id !== data.current_module_id ? t('switches_module', 'Switches the panel to this module') : ''">
                            {{ item.done ? t('review', 'Review') : t('set_up_now', 'Set up now') }}
                            <i class="fa" :class="m.id !== data.current_module_id ? 'fa-exchange-alt' : 'fa-arrow-right'"></i>
                        </button>
                    </li>
                </ul>
            </div>
        </template>

        <div v-else class="figma-main-section-card p-4 text-center text-muted">
            {{ t('setup_load_failed', 'Could not load the setup checklist.') }}
            <button type="button" class="btn btn-link p-0 ms-1" @click="load">{{ t('retry', 'Retry') }}</button>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import { setupTr, stepTitle, stepDesc, stepIcon, stepMissing, openStep } from '../../utils/setupSteps';

const COLLAPSE_KEY = 'emarket.setup_checklist.collapsed';

/**
 * Setup Checklist: every minimum setup step with what is missing and a button to the page that
 * fixes it. General steps once, then each active module (current module first). Opening a step of
 * another module switches the panel to that module.
 */
export default {
    name: 'SetupChecklist',
    data() {
        let saved = null;
        try { saved = JSON.parse(localStorage.getItem(COLLAPSE_KEY) || 'null'); } catch (e) { /* ignore */ }
        // section key ('general', 'm<id>') -> collapsed? Unsaved sections: collapsed when complete.
        return { data: null, isLoading: false, collapsed: saved && typeof saved === 'object' ? saved : {} };
    },
    computed: {
        summary() {
            return (this.data && this.data.summary) || { done: 0, total: 0, percent: 0 };
        },
        currentModule() {
            return this.data ? (this.data.modules || []).find(m => m.id === this.data.current_module_id) : null;
        },
        orderedModules() {
            if (!this.data) return [];
            const list = [...(this.data.modules || [])];
            return list.sort((a, b) => (b.id === this.data.current_module_id) - (a.id === this.data.current_module_id));
        },
        countedGeneral() {
            return this.data ? this.data.global.filter(i => i.counted) : [];
        },
        generalDone() {
            return this.countedGeneral.filter(i => i.done).length;
        },
        generalTotal() {
            return this.countedGeneral.length;
        },
        allDone() {
            return this.summary.done >= this.summary.total && this.data && this.data.summary.all_modules_done;
        },
    },
    created() {
        this.load();
    },
    methods: {
        t(key, fallback) { return setupTr(this, key, fallback); },
        title(item) { return stepTitle(this, item); },
        desc(item) { return stepDesc(this, item); },
        icon(item) { return stepIcon(item); },
        missing(item) { return stepMissing(this, item); },
        open(item) { openStep(this, item); },
        pct(done, total) {
            return total ? Math.floor((done * 100) / total) : 100;
        },
        sectionComplete(key) {
            if (!this.data) return false;
            if (key === 'general') return this.generalDone >= this.generalTotal;
            const m = (this.data.modules || []).find(x => 'm' + x.id === key);
            return m ? m.done >= m.total : false;
        },
        isCollapsed(key) {
            return key in this.collapsed ? !!this.collapsed[key] : this.sectionComplete(key);
        },
        toggle(key) {
            this.collapsed = { ...this.collapsed, [key]: !this.isCollapsed(key) };
            this.saveCollapsed();
        },
        expand(key) {
            this.collapsed = { ...this.collapsed, [key]: false };
            this.saveCollapsed();
        },
        setAll(value) {
            const keys = ['general', ...((this.data && this.data.modules) || []).map(m => 'm' + m.id)];
            this.collapsed = Object.fromEntries(keys.map(k => [k, value]));
            this.saveCollapsed();
        },
        saveCollapsed() {
            try { localStorage.setItem(COLLAPSE_KEY, JSON.stringify(this.collapsed)); } catch (e) { /* ignore */ }
        },
        rowClass(item) {
            if (item.done) return 'is-done';
            return item.optional ? 'is-optional' : 'is-todo';
        },
        statusIcon(item) {
            if (item.done) return 'fa-check-circle';
            return item.optional ? 'fa-info-circle' : 'fa-exclamation-circle';
        },
        load() {
            this.isLoading = true;
            axios.get(this.$apiUrl + '/setup_progress')
                .then(({ data }) => { this.data = data && data.status === 1 ? data.data : null; })
                .catch(() => { this.data = null; })
                .finally(() => { this.isLoading = false; });
        },
    },
};
</script>

<style scoped>
.setup-overview {
    position: relative;
    display: flex;
    align-items: center;
    gap: 20px;
    padding: 20px;
}

.setup-overview__ring {
    --p: 0;
    width: 92px;
    height: 92px;
    flex: 0 0 92px;
    border-radius: 50%;
    background: conic-gradient(var(--theme-success-500, #22a06b) calc(var(--p) * 1%), var(--ui-border) 0);
    display: flex;
    align-items: center;
    justify-content: center;
}

.setup-overview__ring span {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    background: var(--ui-surface, #fff);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    font-weight: 700;
    color: var(--ui-text);
}

.setup-overview__text {
    min-width: 0;
    flex: 1;
    padding-inline-end: 44px;
}

.setup-overview__text h3 {
    font-size: 17px;
    font-weight: 600;
    margin: 0 0 4px;
    color: var(--ui-text);
}

.setup-overview__text p {
    margin: 0 0 6px;
    font-size: 13px;
    color: var(--ui-text-muted);
    max-width: 760px;
}

.setup-overview__count strong {
    font-size: 15px;
    color: var(--ui-text);
}

.setup-overview__modules {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.setup-overview__refresh {
    position: absolute;
    top: 16px;
    inset-inline-end: 16px;
    width: 36px;
    height: 36px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.setup-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 12px;
    text-decoration: none;
    border: 1px solid var(--ui-border);
    color: var(--ui-text);
}

.setup-chip.is-done { color: var(--ui-text); }
.setup-chip.is-done i { color: var(--theme-success-500, #22a06b); }
.setup-chip.is-todo i { color: var(--theme-warn-500, #f5a623); }

.setup-section {
    padding: 0;
    overflow: hidden;
}

.setup-toolbar {
    display: flex;
    justify-content: flex-end;
    gap: 6px;
    margin: -4px 0 8px;
}

.setup-toolbar__btn {
    border: 0;
    background: transparent;
    color: var(--ui-text-muted);
    font-size: 12.5px;
    padding: 4px 8px;
    border-radius: var(--ui-radius);
}

.setup-toolbar__btn:hover {
    color: var(--ui-text);
    background: color-mix(in srgb, var(--ui-border) 50%, transparent);
}

.setup-section__head {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    border: 0;
    border-bottom: 1px solid var(--ui-border);
    background: transparent;
    text-align: start;
    color: inherit;
    cursor: pointer;
}

.setup-section__head[aria-expanded="false"] {
    border-bottom-color: transparent;
}

.setup-section__chevron {
    flex: 0 0 auto;
    font-size: 12px;
    color: var(--ui-text-muted);
    transition: transform .2s ease;
}

.setup-section__chevron.is-collapsed {
    transform: rotate(-90deg);
}

[dir="rtl"] .setup-section__chevron.is-collapsed {
    transform: rotate(90deg);
}

.setup-section__titles {
    flex: 1;
    min-width: 0;
}

.setup-section__head h4 {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    color: var(--ui-text);
    display: flex;
    align-items: center;
    gap: 8px;
}

.setup-section__head p {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--ui-text-muted);
}

.setup-section__progress {
    flex: 0 0 200px;
}

.setup-section__progress-top {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin-bottom: 5px;
}

.setup-section__pct {
    font-size: 14px;
    font-weight: 700;
    color: var(--theme-warn-600, #c77c02);
}

.setup-section__progress.is-complete .setup-section__pct {
    color: var(--theme-success-600, #1b7f55);
}

.setup-section__count {
    font-size: 12.5px;
    color: var(--ui-text-muted);
    white-space: nowrap;
}

.setup-section__bar {
    height: 6px;
    border-radius: 999px;
    background: var(--ui-border);
    overflow: hidden;
}

.setup-section__bar span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: var(--theme-warn-500, #f5a623);
    transition: width .4s ease;
}

.setup-section__progress.is-complete .setup-section__bar span {
    background: var(--theme-success-500, #22a06b);
}

.setup-list {
    list-style: none;
    margin: 0;
    padding: 0;
}

.setup-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 18px;
    border-bottom: 1px solid var(--ui-border);
}

.setup-row:last-child {
    border-bottom: 0;
}

.setup-row__status {
    font-size: 18px;
    width: 20px;
    flex: 0 0 20px;
}

.is-done .setup-row__status i { color: var(--theme-success-500, #22a06b); }
.is-todo .setup-row__status i { color: var(--theme-warn-500, #f5a623); }
.is-optional .setup-row__status i { color: var(--ui-text-muted); }

.is-todo .setup-row__icon {
    background: color-mix(in srgb, var(--theme-warn-500, #f5a623) 12%, transparent);
}

.is-todo .setup-row__icon i { color: var(--theme-warn-600, #c77c02); }
.is-done .setup-row__icon i { color: var(--theme-success-600, #1b7f55); }

.setup-row__icon {
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: color-mix(in srgb, var(--ui-border) 60%, transparent);
    color: var(--ui-text-muted);
    font-size: 14px;
}

.setup-row__body {
    flex: 1;
    min-width: 0;
}

.setup-row__title {
    font-size: 14px;
    font-weight: 600;
    color: var(--ui-text);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.setup-row__desc {
    font-size: 12.5px;
    color: var(--ui-text-muted);
    margin-top: 1px;
}

.setup-row__missing {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 6px;
}

.setup-missing {
    font-size: 11.5px;
    padding: 1px 8px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--theme-warn-500, #f5a623) 12%, transparent);
    color: var(--theme-warn-700, #a86400);
    border: 1px solid color-mix(in srgb, var(--theme-warn-500, #f5a623) 30%, transparent);
}

.setup-badge {
    font-size: 10.5px;
    font-weight: 600;
    padding: 1px 8px;
    border-radius: 999px;
    border: 1px solid var(--ui-border);
    color: var(--ui-text-muted);
    text-transform: uppercase;
    letter-spacing: .03em;
}

.setup-badge--current {
    border-color: color-mix(in srgb, var(--theme-success-500, #22a06b) 40%, transparent);
    color: var(--theme-success-600, #1b7f55);
}

.setup-row__go {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    font-size: 12.5px;
    font-weight: 600;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border-strong);
    background: transparent;
    color: var(--ui-text);
    white-space: nowrap;
}

.setup-row__go.is-action {
    background: var(--theme-primary-500, #2f80ed);
    border-color: var(--theme-primary-500, #2f80ed);
    color: #fff;
}

@media (max-width: 575.98px) {
    .setup-section__head {
        flex-wrap: wrap;
    }

    .setup-section__progress {
        flex: 1 0 100%;
        padding-inline-start: 24px;
    }

    .setup-overview {
        flex-direction: column;
        align-items: flex-start;
    }

    .setup-overview__text {
        padding-inline-end: 0;
    }

    .setup-row {
        flex-wrap: wrap;
    }

    .setup-row__go {
        margin-inline-start: 32px;
    }
}
</style>
