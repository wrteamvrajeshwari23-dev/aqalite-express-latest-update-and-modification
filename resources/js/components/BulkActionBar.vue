<template>
    <div v-if="count > 0" class="bulk-bar" role="region" :aria-label="__('bulk_actions', 'Bulk actions')">
        <span class="bulk-bar__count"><strong>{{ count }}</strong> {{ __('selected', 'selected') }}</span>
        <div class="bulk-bar__actions">
            <slot></slot>
        </div>
        <button type="button" class="bulk-bar__clear" @click="$emit('clear')">
            <i class="bi bi-x"></i> {{ __('clear_selection', 'Clear selection') }}
        </button>
    </div>
</template>

<script>
/**
 * Bar shown while list rows are selected: count, action buttons (slot) and "Clear selection".
 *   <bulk-action-bar :count="selected.length" @clear="selected = []"> <button …>Approve</button> </bulk-action-bar>
 */
export default {
    name: 'BulkActionBar',
    props: { count: { type: Number, default: 0 } },
    emits: ['clear'],
};
</script>

<style scoped>
.bulk-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin: 0 16px 12px;
    padding: 8px 12px;
    border-radius: var(--ui-radius);
    border: 1px solid color-mix(in srgb, var(--theme-primary-500) 40%, transparent);
    background: color-mix(in srgb, var(--theme-primary-500) 8%, transparent);
    color: var(--ui-text);
    font-size: 13px;
}

.bulk-bar__count strong {
    font-size: 14px;
}

.bulk-bar__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    flex: 1;
}

.bulk-bar__actions :deep(.btn) {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    font-size: 12.5px;
    line-height: 1.4;
}

/* Icon and text sit on one centre line (the icon font's own line box made the icon ride high). */
.bulk-bar__actions :deep(.btn i),
.bulk-bar__clear i {
    display: inline-flex;
    align-items: center;
    line-height: 1;
}

.bulk-bar__clear {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border: 0;
    background: transparent;
    color: var(--ui-text-muted);
    font-size: 13px;
    height: 34px; /* same height as the bar's controls (AppSelect sm, buttons) */
    padding: 0 10px;
    border-radius: var(--ui-radius);
}

.bulk-bar__clear:hover {
    color: var(--ui-text);
}

@media (max-width: 575.98px) {
    .bulk-bar__actions {
        flex-basis: 100%;
        order: 3;
    }
}
</style>
