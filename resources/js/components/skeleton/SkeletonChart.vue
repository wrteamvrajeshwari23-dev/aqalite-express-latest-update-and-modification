<template>
    <div class="sk-chart" :style="frameStyle" role="status" :aria-label="label">
        <!-- y-axis labels, one per gridline -->
        <div v-if="axis" class="sk-chart__yaxis" aria-hidden="true">
            <skeleton-block v-for="(w, i) in yLabels" :key="'y' + i" class="sk-chart__ylabel"
                :style="{ top: (i * 100 / (gridLines - 1)) + '%', width: w + '%' }" height="9px"></skeleton-block>
        </div>
        <div class="sk-chart__plot">
            <div v-for="i in gridLines" :key="'g' + i" class="sk-chart__grid"
                :class="{ 'sk-chart__grid--base': i === gridLines }"
                :style="{ top: ((i - 1) * 100 / (gridLines - 1)) + '%' }"></div>
            <div v-for="(h, i) in bars" :key="i" class="sk-chart__slot">
                <skeleton-block class="sk-chart__bar" :style="{ height: h + '%', width: barWidth + '%' }"></skeleton-block>
                <skeleton-block v-if="axis" class="sk-chart__xlabel" width="22px" height="9px"></skeleton-block>
            </div>
        </div>
    </div>
</template>

<script>
import SkeletonBlock from './SkeletonBlock.vue';
import { loadingLabel } from './label';
import { recall, remember, widthBucket } from './sizeMemory';

// Placeholder bar chart laid out like the panel's ApexCharts bar charts: y-axis label column,
// dashed gridlines, bars at the chart's columnWidth inside equal slots, x-axis labels under the
// baseline. With remember-as, the height of the real chart that replaces it is remembered, so the
// next placeholder is exactly as tall as the chart will be.
export default {
    name: 'SkeletonChart',
    components: { SkeletonBlock },
    props: {
        height: { type: [String, Number], default: 260 },
        count: { type: Number, default: 12 },
        rememberAs: { type: String, default: '' },
        // Matches the real chart: axis labels on, bars 40% of their slot, 6 gridlines (tickAmount 5).
        axis: { type: Boolean, default: true },
        axisWidth: { type: Number, default: 90 },
        barWidth: { type: Number, default: 40 },
        gridLines: { type: Number, default: 6 },
    },
    computed: {
        label: loadingLabel,
        memoryKey() {
            return this.rememberAs ? 'chart|' + this.rememberAs + '|' + widthBucket() : '';
        },
        boxHeight() {
            const known = this.memoryKey && recall(this.memoryKey);
            const h = known ? known.h : this.height;
            return typeof h === 'number' || /^\d+$/.test(h) ? h + 'px' : h;
        },
        frameStyle() {
            return {
                height: this.boxHeight,
                '--sk-chart-axis': this.axis ? this.axisWidth + 'px' : '0px',
            };
        },
        bars() {
            const pattern = [62, 34, 30, 48, 36, 37, 36, 42, 24, 92, 55, 45];
            return Array.from({ length: this.count }, (_, i) => pattern[i % pattern.length]);
        },
        yLabels() {
            const widths = [86, 86, 86, 86, 86, 26];
            return Array.from({ length: this.gridLines }, (_, i) => widths[i] || 86);
        },
    },
    beforeUnmount() {
        if (!this.memoryKey || !this.$el || !this.$el.parentElement) return;
        const parent = this.$el.parentElement;
        const key = this.memoryKey;
        // the chart draws itself a moment after it mounts
        setTimeout(() => {
            const chart = [...parent.children].find((el) => !el.classList.contains('sk-chart'));
            const h = chart ? Math.round(chart.getBoundingClientRect().height) : 0;
            if (h > 20) remember(key, { h });
        }, 800);
    },
};
</script>
