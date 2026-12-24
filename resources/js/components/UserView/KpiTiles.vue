<template>
    <div ref="grid" class="uv-kpis" :style="{ '--uv-kpi-cols': cols }">
        <div v-for="t in tiles" :key="t.key" class="uv-kpi" :class="'tone-' + (t.tone || 'primary')">
            <span class="uv-kpi-icon"><i :class="t.icon || 'bi bi-graph-up'"></i></span>
            <div class="uv-kpi-body">
                <div class="uv-kpi-label">{{ t.label }}</div>
                <div class="uv-kpi-value" :class="{ 'is-small': t.small }" :title="loading ? null : String(t.value ?? '')">
                    <skeleton-value v-if="loading" width="4em"></skeleton-value>
                    <template v-else>{{ t.value }}</template>
                </div>
                <div v-if="t.sub && !loading" class="uv-kpi-sub">{{ t.sub }}</div>
            </div>
        </div>
    </div>
</template>

<script>
import SkeletonValue from '../skeleton/SkeletonValue.vue';

/**
 * Row of number tiles. tiles: [{ key, label, value, sub?, icon: 'bi bi-…', tone?, small? }]
 * tone: primary | success | warning | danger | info | secondary. Rows stay even: all tiles in one row
 * when each gets at least `minWidth` px, else half per row (6 → 3+3, 8 → 4+4), else two per row.
 */
export default {
    name: 'KpiTiles',
    components: { SkeletonValue },
    props: {
        tiles: { type: Array, required: true },
        loading: { type: Boolean, default: false },
        minWidth: { type: Number, default: 175 },
    },
    data() {
        return { width: 0, ro: null };
    },
    computed: {
        cols() {
            const n = this.tiles.length || 1;
            const fits = c => this.width && (this.width - (c - 1) * 13.6) / c >= this.minWidth;
            if (!this.width || fits(n)) return n;
            const half = Math.ceil(n / 2);
            if (half > 2 && fits(half)) return half;
            return fits(2) ? 2 : 1;
        },
    },
    mounted() {
        this.ro = new ResizeObserver(entries => { this.width = entries[0].contentRect.width; });
        this.ro.observe(this.$refs.grid);
    },
    beforeUnmount() { if (this.ro) this.ro.disconnect(); },
};
</script>

<style scoped>
.uv-kpis {
    display: grid;
    grid-template-columns: repeat(var(--uv-kpi-cols), minmax(0, 1fr));
    gap: .85rem;
}
.uv-kpi {
    --tone: var(--theme-primary-500);
    display: flex;
    align-items: center;
    gap: .75rem;
    min-width: 0;
    padding: .9rem 1rem;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: 12px;
}
.uv-kpi.tone-success { --tone: var(--theme-success-500, #16a34a); }
.uv-kpi.tone-warning { --tone: var(--theme-warn-500, #d97706); }
.uv-kpi.tone-danger { --tone: var(--theme-error-500, #dc2626); }
.uv-kpi.tone-info { --tone: var(--theme-info-500, #0891b2); }
.uv-kpi.tone-secondary { --tone: var(--ui-text-muted); }
.uv-kpi-icon {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    border-radius: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    color: var(--tone);
    background: color-mix(in srgb, var(--tone) 13%, transparent);
}
/* The body is a size container so the value can shrink its font to the tile width instead of wrapping. */
.uv-kpi-body { flex: 1 1 auto; min-width: 0; container-type: inline-size; }
.uv-kpi-label {
    font-size: .7rem;
    font-weight: 700;
    letter-spacing: .04em;
    line-height: 1.25;
    text-transform: uppercase;
    color: var(--ui-text-muted);
}
/* Amounts never break inside a number: one line, font fitted to the tile (about 11 characters at full size). */
.uv-kpi-value {
    font-size: clamp(.85rem, 11.5cqi, 1.25rem);
    font-weight: 800;
    line-height: 1.2;
    color: var(--ui-text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    font-variant-numeric: tabular-nums;
}
.uv-kpi-value.is-small { font-size: clamp(.8rem, 9cqi, .95rem); font-weight: 700; }
.uv-kpi-sub { font-size: .74rem; color: var(--ui-text-muted); margin-top: .1rem; }
@media (max-width: 575.98px) {
    .uv-kpis { gap: .6rem; }
    .uv-kpi { padding: .65rem .7rem; gap: .55rem; }
    .uv-kpi-icon { width: 34px; height: 34px; flex-basis: 34px; font-size: .95rem; border-radius: 9px; }
    .uv-kpi-value { font-size: clamp(.8rem, 11.5cqi, 1.02rem); font-weight: 700; }
}
</style>
