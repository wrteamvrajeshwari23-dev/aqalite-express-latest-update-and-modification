<template>
    <div class="ui-tabs" role="tablist" :aria-label="label || null">
        <button v-for="(tab, i) in tabs" :key="tab.key" ref="tab" type="button" role="tab" class="ui-tabs__tab"
            :id="idPrefix + '-tab-' + tab.key" :aria-controls="idPrefix + '-panel-' + tab.key"
            :aria-selected="tab.key === modelValue ? 'true' : 'false'" :tabindex="tab.key === modelValue ? 0 : -1"
            :class="{ 'is-active': tab.key === modelValue }" @click="select(tab.key)" @keydown="onKey($event, i)">
            <i v-if="tab.icon" :class="tab.icon" aria-hidden="true"></i>
            {{ tab.label }}
            <span v-if="tab.count !== undefined && tab.count !== null" class="ui-tabs__count">{{ tab.count }}</span>
        </button>
    </div>
</template>

<script>
/**
 * Full-width underline tab bar (WAI-ARIA tabs: arrow keys / Home / End move between tabs).
 * The panel the tab controls should carry id `${idPrefix}-panel-${key}`, role="tabpanel" and
 * aria-labelledby `${idPrefix}-tab-${key}`.
 *
 *   <underline-tabs v-model="doc" id-prefix="inv" :tabs="[{ key: 'invoice', label: 'Invoice', icon: 'bi bi-receipt' }]" />
 * A tab may carry `count` (shown as a small pill after the label).
 */
export default {
    name: 'UnderlineTabs',
    props: {
        modelValue: { type: String, default: '' },
        tabs: { type: Array, default: () => [] },
        idPrefix: { type: String, default: 'tabs' },
        label: { type: String, default: '' },
    },
    emits: ['update:modelValue'],
    methods: {
        select(key) {
            if (key !== this.modelValue) this.$emit('update:modelValue', key);
        },
        onKey(e, i) {
            const n = this.tabs.length;
            let next = null;
            if (e.key === 'ArrowRight') next = (i + 1) % n;
            else if (e.key === 'ArrowLeft') next = (i - 1 + n) % n;
            else if (e.key === 'Home') next = 0;
            else if (e.key === 'End') next = n - 1;
            if (next === null) return;
            e.preventDefault();
            this.select(this.tabs[next].key);
            this.$nextTick(() => this.$refs.tab && this.$refs.tab[next] && this.$refs.tab[next].focus());
        },
    },
};
</script>

<style scoped>
.ui-tabs {
    display: flex;
    width: 100%;
    overflow-x: auto;
    scrollbar-width: none;
    border-bottom: 1px solid var(--ui-border);
}

.ui-tabs::-webkit-scrollbar {
    display: none;
}

.ui-tabs__tab {
    flex: 1 1 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-width: max-content;
    margin-bottom: -1px;
    padding: 12px 18px;
    font-size: 14px;
    font-weight: 600;
    white-space: nowrap;
    color: var(--ui-text-muted);
    background: transparent;
    border: 0;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    transition: color .15s ease, border-color .15s ease;
}

.ui-tabs__tab:hover:not(.is-active) {
    color: var(--ui-text);
}

.ui-tabs__tab.is-active {
    color: var(--theme-primary-500);
    border-bottom-color: var(--theme-primary-500);
}

.ui-tabs__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 999px;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
}

.ui-tabs__tab.is-active .ui-tabs__count {
    color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-primary-500) 35%, transparent);
}

.ui-tabs__tab:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: -2px;
    border-radius: var(--ui-radius-sm) var(--ui-radius-sm) 0 0;
}

@media (max-width: 575.98px) {
    .ui-tabs__tab {
        padding: 10px 12px;
        font-size: 13px;
    }
}
</style>
