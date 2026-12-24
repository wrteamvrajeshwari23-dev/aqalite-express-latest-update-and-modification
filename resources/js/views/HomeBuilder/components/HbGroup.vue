<template>
    <section class="hb-group">
        <header class="hb-group-head">
            <h4 class="hb-group-title">
                {{ title }}
                <span v-if="count !== null && count !== undefined" class="hb-group-count">{{ count }}</span>
                <Info v-if="hint" :size="13" class="hb-group-info" v-b-tooltip.hover :title="hint" />
            </h4>
            <div class="hb-group-action"><slot name="action" /></div>
        </header>
        <div class="hb-group-body">
            <slot />
        </div>
    </section>
</template>

<script>
import { Info } from 'lucide-vue-next';

/** A titled settings card: the settings panel is a stack of these (content, behaviour, size, spacing). */
export default {
    name: 'HbGroup',
    components: { Info },
    props: {
        title: { type: String, required: true },
        count: { type: [Number, String], default: null },
        hint: { type: String, default: '' },
    },
};
</script>

<style scoped>
.hb-group {
    border: 1px solid var(--ui-border);
    border-radius: 12px;
    background: var(--ui-surface);
    margin-bottom: .75rem;
}
.hb-group-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
    padding: .6rem .8rem;
    border-bottom: 1px solid var(--ui-border);
}
.hb-group-title {
    margin: 0;
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    font-size: .85rem;
    font-weight: 700;
    color: var(--ui-text);
}
.hb-group-count {
    font-size: .7rem;
    font-weight: 700;
    color: var(--ui-text-muted);
    background: var(--ui-surface-muted);
    border-radius: 999px;
    padding: .05rem .45rem;
}
.hb-group-info { color: var(--ui-text-muted); cursor: help; }
.hb-group-action { font-size: .75rem; }
.hb-group-action :deep(a),
.hb-group-action :deep(.hb-link) {
    color: var(--theme-primary-600, var(--theme-primary-500));
    font-weight: 700;
    background: none;
    border: 0;
    padding: 0;
    cursor: pointer;
    text-decoration: none;
}
.hb-group-body { padding: .8rem; }
</style>
