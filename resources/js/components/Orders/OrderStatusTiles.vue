<template>
    <!-- Status tiles above an order list (same slim tiles as the dashboard's Today strip). A tile with a `status`
         is a toggle button that filters the list by that status; a tile without one only shows its count. -->
    <div class="row g-3 mb-4" role="group" :aria-label="label || null">
        <div class="col-6 col-md-3" v-for="tile in tiles" :key="tile.key">
            <component :is="isClickable(tile) ? 'button' : 'div'" :type="isClickable(tile) ? 'button' : null"
                class="figma-kpi-card-v2 orders-tile w-100 h-100"
                :class="{ 'orders-tile--button': isClickable(tile), 'is-active': isActive(tile) }"
                :aria-pressed="isClickable(tile) ? (isActive(tile) ? 'true' : 'false') : null"
                :title="tile.hint || null"
                @click="isClickable(tile) && toggle(tile)">
                <span class="d-flex align-items-center gap-2 min-w-0">
                    <span class="figma-stat-icon-box orders-tile-icon" :class="tile.iconBgClass">
                        <base-icon :name="tile.icon" width="20" height="20" />
                    </span>
                    <span class="d-flex flex-column text-start min-w-0">
                        <span class="figma-stat-label mb-0 orders-tile-label">{{ tile.label }}</span>
                        <span class="figma-stat-value mb-0 orders-tile-value">
                            <skeleton-value v-if="loading" width="2em"></skeleton-value>
                            <template v-else>{{ tile.value }}</template>
                        </span>
                    </span>
                </span>
            </component>
        </div>
    </div>
</template>

<script>
/**
 * Order status tiles that double as a status filter (admin Orders, Self-pickup orders).
 *
 *   <order-status-tiles :tiles="statusTiles" :loading="statusCountsLoading" v-model="status"
 *       :label="__('order_status')" @update:model-value="handleFilterChange" />
 *
 * tiles: [{ key, label, value, icon, iconBgClass, status?, hint? }]
 *   status - the status id the tile filters by; leave it out for a count-only tile (not clickable)
 *   hint   - optional tooltip (e.g. what a combined tile filters by)
 * modelValue: the list's current status filter ('' = all). Clicking the active tile again clears it.
 */
export default {
    name: 'OrderStatusTiles',
    props: {
        tiles: { type: Array, default: () => [] },
        modelValue: { type: [String, Number], default: '' },
        loading: { type: Boolean, default: false },
        label: { type: String, default: '' },
    },
    emits: ['update:modelValue'],
    methods: {
        isClickable(tile) {
            return tile.status !== undefined && tile.status !== null && tile.status !== '';
        },
        isActive(tile) {
            return this.isClickable(tile) && String(this.modelValue) === String(tile.status);
        },
        toggle(tile) {
            this.$emit('update:modelValue', this.isActive(tile) ? '' : tile.status);
        },
    },
};
</script>

<style scoped>
/* Slim tile: 64px tall, 36px icon, 18px value */
.figma-kpi-card-v2.orders-tile {
    min-height: 64px !important;
    padding: 10px 14px !important;
    display: flex;
    align-items: center;
    font: inherit;
    text-align: start;
}

.orders-tile--button {
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
}

.orders-tile--button:hover {
    border-color: var(--ui-border-strong) !important;
}

.orders-tile--button:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 2px;
}

.orders-tile--button.is-active {
    border-color: var(--theme-primary-500) !important;
    background: var(--ui-primary-soft) !important;
    box-shadow: 0 0 0 1px var(--theme-primary-500);
}

.orders-tile .orders-tile-label {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    white-space: normal;
    line-height: 1.2;
}

.orders-tile .orders-tile-value {
    display: block;
    font-size: 18px !important;
    font-weight: 700;
    line-height: 1.25;
    color: var(--ui-heading);
}

.orders-tile-icon {
    width: 36px !important;
    height: 36px !important;
    min-width: 36px;
    border-radius: 9px !important;
    font-size: 15px;
}

@media (max-width: 575.98px) {
    .figma-kpi-card-v2.orders-tile {
        padding: 10px !important;
    }
}
</style>
