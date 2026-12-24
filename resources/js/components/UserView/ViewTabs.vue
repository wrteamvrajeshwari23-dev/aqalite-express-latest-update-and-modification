<template>
    <div class="uv-tabs" role="tablist">
        <button v-for="t in visibleTabs" :key="t.key" type="button" role="tab" class="uv-tab"
            :class="{ 'is-active': modelValue === t.key }" :aria-selected="modelValue === t.key"
            @click="$emit('update:modelValue', t.key)">
            <i v-if="t.icon" :class="t.icon"></i>
            <span>{{ t.label }}</span>
            <span v-if="t.count !== undefined && t.count !== null" class="uv-tab-count">{{ t.count }}</span>
        </button>
    </div>
</template>

<script>
/** Tab strip (wraps on wide screens, scrolls sideways on phones). tabs: [{ key, label, icon?: 'bi bi-…', count?, hidden? }]; v-model = active key. */
export default {
    name: 'ViewTabs',
    props: {
        tabs: { type: Array, required: true },
        modelValue: { type: String, default: '' },
    },
    emits: ['update:modelValue'],
    computed: {
        visibleTabs() { return this.tabs.filter(t => !t.hidden); },
    },
};
</script>

<style scoped>
.uv-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: .35rem;
    padding: .35rem;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: 12px;
}
/* Phones: one scrollable line instead of a tall stack of wrapped tabs. */
@media (max-width: 575.98px) {
    .uv-tabs { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: thin; }
}
.uv-tab {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    height: 38px;
    padding: 0 .9rem;
    border: 0;
    border-radius: 9px;
    background: transparent;
    color: var(--ui-text-muted);
    font-size: .86rem;
    font-weight: 700;
    white-space: nowrap;
    transition: background-color .15s, color .15s;
}
.uv-tab:hover { color: var(--ui-text); background: var(--ui-surface-muted); }
.uv-tab.is-active {
    color: var(--theme-primary-600, var(--theme-primary-500));
    background: var(--ui-primary-soft);
}
.uv-tab-count {
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: .72rem;
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
}
.uv-tab.is-active .uv-tab-count { background: var(--theme-primary-500); color: #fff; }
</style>
