<template>
    <div class="uv-analytics">
        <div v-if="loading" class="uv-an-grid">
            <skeleton-chart class="uv-an-wide"></skeleton-chart>
            <skeleton-block height="220px"></skeleton-block>
            <skeleton-block height="220px"></skeleton-block>
        </div>
        <div v-else class="uv-an-grid">
            <section class="uv-card uv-an-wide">
                <div class="uv-card-head">
                    <h6>{{ chartTitle }}</h6>
                    <div class="uv-an-totals">
                        <span><b>{{ sum(monthly.counts) }}</b> {{ countLabel }}</span>
                        <span><b>{{ money(sum(monthly.amounts)) }}</b> {{ amountLabel }}</span>
                    </div>
                </div>
                <apexcharts type="bar" height="290" :options="chartOptions" :series="series"></apexcharts>
            </section>

            <section class="uv-card">
                <div class="uv-card-head"><h6>{{ __('order_status_breakdown') }}</h6></div>
                <div v-if="!breakdown.length" class="uv-empty">{{ __('no_records_found') }}</div>
                <div v-for="s in breakdown" :key="s.id" class="uv-bar-row">
                    <div class="uv-bar-top"><span>{{ statusLabel(s) }}</span><b>{{ s.count }}</b></div>
                    <div class="uv-bar"><i :class="'bg-tone-' + pill(s.id).tone" :style="{ width: pct(s.count, breakdownMax) + '%' }"></i></div>
                </div>
            </section>

            <section class="uv-card">
                <div class="uv-card-head">
                    <h6>{{ __('top_products') }}</h6>
                </div>
                <div v-if="!(data.top_products || []).length" class="uv-empty">{{ __('no_records_found') }}</div>
                <ol class="uv-rank">
                    <li v-for="p in data.top_products || []" :key="p.product_id">
                        <span class="uv-rank-name">{{ p.name }}</span>
                        <span class="uv-rank-val">{{ p.qty }} × · {{ money(p.amount) }}</span>
                    </li>
                </ol>
                <template v-if="(data.top_categories || []).length">
                    <div class="uv-card-head mt-3"><h6>{{ __('top_categories') }}</h6></div>
                    <div v-for="c in data.top_categories" :key="c.id" class="uv-bar-row">
                        <div class="uv-bar-top"><span>{{ c.name }}</span><b>{{ money(c.amount) }}</b></div>
                        <div class="uv-bar"><i class="bg-tone-primary" :style="{ width: pct(c.amount, categoryMax) + '%' }"></i></div>
                    </div>
                </template>
            </section>
        </div>
    </div>
</template>

<script>
import VueApexCharts from '../../utils/apexcharts.js';
import SkeletonChart from '../skeleton/SkeletonChart.vue';
import SkeletonBlock from '../skeleton/SkeletonBlock.vue';
import { orderStatusPill } from './userView.js';

/**
 * Analytics tab of the customer and seller dashboards.
 * data: { monthly: { labels, counts, amounts }, status_breakdown: [{id, name, count}], top_products, top_categories }
 */
export default {
    name: 'UserAnalytics',
    components: { apexcharts: VueApexCharts, SkeletonChart, SkeletonBlock },
    props: {
        data: { type: Object, default: () => ({}) },
        loading: { type: Boolean, default: false },
        currency: { type: String, default: '' },
        chartTitle: { type: String, default: '' },
        countLabel: { type: String, default: '' },
        amountLabel: { type: String, default: '' },
    },
    computed: {
        monthly() { return this.data.monthly || { labels: [], counts: [], amounts: [] }; },
        breakdown() { return this.data.status_breakdown || []; },
        breakdownMax() { return Math.max(1, ...this.breakdown.map(s => s.count)); },
        categoryMax() { return Math.max(1, ...(this.data.top_categories || []).map(c => c.amount)); },
        series() { return [{ name: this.amountLabel, data: this.monthly.amounts || [] }]; },
        chartOptions() {
            const counts = this.monthly.counts || [];
            const dark = document.body.classList.contains('theme-dark');
            const muted = this.$themeColor(dark ? 'neutral-400' : 'neutral-600', '#6b7280');
            return {
                chart: { toolbar: { show: false }, fontFamily: 'Nunito, sans-serif', background: 'transparent' },
                theme: { mode: dark ? 'dark' : 'light' },
                colors: [this.$themeColor('primary-500', '#435ebe')],
                plotOptions: { bar: { borderRadius: 5, columnWidth: '52%' } },
                dataLabels: { enabled: false },
                grid: { borderColor: this.$themeColor(dark ? 'neutral-800' : 'neutral-200', '#e5e7eb'), strokeDashArray: 4 },
                xaxis: { categories: this.monthly.labels || [], labels: { style: { colors: muted } }, axisBorder: { show: false }, axisTicks: { show: false } },
                yaxis: { labels: { style: { colors: muted }, formatter: v => this.money(v, 0) } },
                tooltip: {
                    theme: dark ? 'dark' : 'light',
                    y: { formatter: (v, o) => `${this.money(v)} · ${counts[o.dataPointIndex] || 0} ${this.countLabel}` },
                },
            };
        },
    },
    methods: {
        sum(a) { return (a || []).reduce((t, v) => t + Number(v || 0), 0); },
        pct(v, max) { return Math.max(2, Math.round((Number(v) / max) * 100)); },
        pill(id) { return orderStatusPill(id); },
        statusLabel(s) { return this.pill(s.id).label || s.name; },
        money(v, decimals) {
            const d = decimals === undefined ? (this.$decimalPoint ?? 2) : decimals;
            return (this.currency || this.$currency || '') + Number(v || 0).toFixed(d);
        },
    },
};
</script>

<style scoped>
.uv-an-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
.uv-an-wide { grid-column: 1 / -1; }
.uv-card { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 12px; padding: 1rem 1.1rem; min-width: 0; }
.uv-card-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .75rem; }
.uv-card-head h6 { margin: 0; font-weight: 800; color: var(--ui-text); }
.uv-an-totals { display: flex; gap: 1rem; font-size: .82rem; color: var(--ui-text-muted); }
.uv-an-totals b { color: var(--ui-text); }
.uv-empty { font-size: .85rem; color: var(--ui-text-muted); padding: .5rem 0; }
.uv-bar-row + .uv-bar-row { margin-top: .6rem; }
.uv-bar-top { display: flex; justify-content: space-between; gap: .5rem; font-size: .83rem; color: var(--ui-text); }
.uv-bar { height: 8px; margin-top: .3rem; border-radius: 999px; background: var(--ui-surface-muted); overflow: hidden; }
.uv-bar i { display: block; height: 100%; border-radius: 999px; transition: width .3s; }
.bg-tone-primary { background: var(--theme-primary-500); }
.bg-tone-success { background: var(--theme-success-500); }
.bg-tone-warning { background: var(--theme-warn-500); }
.bg-tone-danger { background: var(--theme-error-500); }
.bg-tone-info { background: var(--theme-info-500); }
.bg-tone-secondary { background: var(--ui-text-subtle); }
.uv-rank { list-style: none; counter-reset: rank; margin: 0; padding: 0; }
.uv-rank li { counter-increment: rank; display: flex; align-items: center; gap: .6rem; padding: .45rem 0; border-bottom: 1px dashed var(--ui-border); font-size: .85rem; }
.uv-rank li:last-child { border-bottom: 0; }
.uv-rank li::before {
    content: counter(rank);
    width: 22px; height: 22px; flex: 0 0 22px; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .72rem; font-weight: 800;
    background: var(--ui-primary-soft); color: var(--theme-primary-600, var(--theme-primary-500));
}
.uv-rank-name { flex: 1 1 auto; min-width: 0; color: var(--ui-text); font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.uv-rank-val { flex: 0 0 auto; color: var(--ui-text-muted); }
@media (max-width: 991.98px) { .uv-an-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
