<template>
    <!-- One row of toggle chips that set a list's status filter (seller orders, delivery boy orders). Scrolls sideways
         on narrow screens instead of wrapping into many rows. -->
    <div class="sfc" role="group" :aria-label="label || null">
        <button v-for="opt in options" :key="String(opt.value)" type="button" class="sfc-chip"
            :class="{ 'is-active': isActive(opt) }" :aria-pressed="isActive(opt) ? 'true' : 'false'"
            :disabled="disabled" @click="select(opt)">
            <span v-if="opt.tone" class="sfc-chip__dot" :class="'sfc-chip__dot--' + opt.tone" aria-hidden="true"></span>
            <span class="sfc-chip__label">{{ opt.label }}</span>
            <span v-if="opt.count !== undefined && opt.count !== null" class="sfc-chip__count">
                <skeleton-value v-if="loading" width="1.2em"></skeleton-value>
                <template v-else>{{ opt.count }}</template>
            </span>
        </button>
    </div>
</template>

<script>
/**
 * Status filter chips.
 *
 *   <status-filter-chips v-model="quickFilter" :options="chips" :loading="countsLoading"
 *       :label="__('order_status')" @update:model-value="onChip" />
 *
 * options: [{ value, label, count?, tone? }]  value is what v-model gets ('' for "All"); count is optional;
 *          tone ('warn' | 'success' | 'error' | 'info') adds a coloured dot.
 * Emits update:modelValue on every click and change only when the value really changes.
 * Shared by order lists (seller, delivery boy) and the admin withdrawals list.
 * The chip whose value equals modelValue is shown active (aria-pressed="true").
 */
export default {
    name: 'StatusFilterChips',
    props: {
        modelValue: { type: [String, Number], default: '' },
        options: { type: Array, default: () => [] },
        loading: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        label: { type: String, default: '' },
    },
    emits: ['update:modelValue', 'change'],
    methods: {
        isActive(opt) {
            return String(opt.value) === String(this.modelValue);
        },
        select(opt) {
            const changed = !this.isActive(opt);
            this.$emit('update:modelValue', opt.value);
            if (changed) this.$emit('change', opt.value);
        },
    },
};
</script>

<style scoped>
.sfc {
    display: flex;
    gap: 8px;
    padding: 12px 20px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: thin;
    border-bottom: 1px solid var(--ui-border);
}

.sfc-chip {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 36px;
    padding: 6px 12px;
    border-radius: 999px;
    border: 1px solid var(--ui-border-strong);
    background: var(--ui-surface);
    color: var(--ui-text);
    font-size: 13px;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.sfc-chip:hover:not(:disabled) {
    background: var(--ui-surface-muted);
}

.sfc-chip:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 2px;
}

.sfc-chip.is-active {
    background: var(--ui-primary-soft);
    border-color: var(--theme-primary-500);
    color: var(--theme-primary-600);
}

.sfc-chip:disabled {
    opacity: 0.6;
    cursor: default;
}

.sfc-chip__count {
    min-width: 22px;
    padding: 1px 7px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    text-align: center;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    color: var(--ui-text-muted);
}

.sfc-chip.is-active .sfc-chip__count {
    background: var(--theme-primary-500);
    border-color: var(--theme-primary-500);
    color: #fff;
}

/* Optional status dot (tone) */
.sfc-chip__dot { width: 8px; height: 8px; border-radius: 50%; background: var(--ui-text-muted); }
.sfc-chip__dot--warn { background: var(--theme-warn-500); }
.sfc-chip__dot--success { background: var(--theme-success-500); }
.sfc-chip__dot--error { background: var(--theme-error-500); }
.sfc-chip__dot--info { background: var(--theme-info-500); }

/* The global dark reset forces light text on spans: keep the chip's own colours */
:global(body.theme-dark) .sfc-chip .sfc-chip__label { color: inherit !important; }
:global(body.theme-dark) .sfc-chip.is-active { color: var(--theme-primary-300); }
:global(body.theme-dark) .sfc-chip .sfc-chip__count { color: var(--ui-text-muted) !important; }
:global(body.theme-dark) .sfc-chip.is-active .sfc-chip__count { color: #fff !important; }

@media (max-width: 767.98px) {
    .sfc { padding: 10px 12px; }
    .sfc-chip { min-height: 40px; }
}
</style>
