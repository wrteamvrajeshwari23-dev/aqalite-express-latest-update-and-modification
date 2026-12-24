<template>
    <div class="report-page">
        <page-header :title="t(cfg.title)" :crumbs="[{ label: t('reports', 'Reports') }]">
            <template #subtitle>
                <p class="rp-subtitle">{{ t(cfg.subtitle) }}</p>
            </template>
        </page-header>

        <section class="section">
            <!-- ================= Filters ================= -->
            <div class="figma-main-section-card rp-filters">
                <div class="card-body">
                    <div class="rp-filter-row">
                        <div class="rp-periods" v-if="!cfg.pointInTime" role="group" :aria-label="t('period', 'Period')">
                            <button v-for="p in periods" :key="p.key" type="button" class="rp-chip"
                                :class="{ active: period === p.key }" @click="setPeriod(p.key)">{{ t(p.label) }}</button>
                            <div class="rp-range">
                                <AppDateRange v-model="dateRange" :max-date="maxDate" :presets="[]" :clearable="period === 'custom'" size="sm"
                                    :placeholder="t('custom_range', 'Custom range')" :class="{ 'is-active': period === 'custom' }"
                                    @change="applyCustomRange" />
                            </div>
                        </div>
                        <div class="rp-live" v-else>
                            <span class="rp-live-dot"></span> {{ t('live_stock_snapshot', 'Live stock — shows stock as it is right now') }}
                        </div>

                        <div class="rp-selects">
                            <div class="rp-select" v-if="!isSellerPanel">
                                <label>{{ t('seller', 'Seller') }}</label>
                                <AppSelect v-model="sellerId" :options="sellerOptions" label-key="name" track-by="id"
                                    :allow-empty="false" :searchable="sellerOptions.length > 6"
                                    :placeholder="t('search_sellers', 'Search sellers…')" @update:model-value="onFilter" />
                            </div>
                            <div class="rp-select" v-if="cfg.orderTypeFilter">
                                <label>{{ t('order_type', 'Order type') }}</label>
                                <AppSelect v-model="orderType" :options="orderTypeOptions" label-key="label" track-by="id"
                                    :allow-empty="false" :searchable="false" @update:model-value="onFilter" />
                            </div>
                            <div class="rp-select" v-if="cfg.stateFilter">
                                <label>{{ t('stock_status', 'Stock status') }}</label>
                                <AppSelect v-model="stockState" :options="stockStateOptions" label-key="label" track-by="id"
                                    :allow-empty="false" :searchable="false" @update:model-value="onFilter" />
                            </div>
                        </div>
                    </div>

                    <div class="rp-scope">
                        <span class="rp-scope-pill">
                            <i class="fas fa-store" aria-hidden="true"></i>
                            {{ isSellerPanel ? t('your_store_only', 'Your store only') : (data.seller ? data.seller.name : t('all_sellers', 'All sellers')) }}
                        </span>
                        <span class="rp-scope-pill" v-if="!cfg.pointInTime && data.range">
                            <i class="far fa-clock" aria-hidden="true"></i>
                            <bdi v-if="data.range.start" dir="ltr">{{ fmtDate(data.range.start) + ' – ' + fmtDate(data.range.end) }}</bdi>
                            <template v-else>{{ t('all_time', 'All time') }}</template>
                        </span>
                        <span class="rp-scope-pill rp-scope-pill--drill" v-if="drillLabel">
                            <i class="fas fa-filter" aria-hidden="true"></i> {{ drillLabel }}
                            <button type="button" class="rp-scope-x" @click="clearDrill" :aria-label="t('clear', 'Clear')">×</button>
                        </span>
                        <div class="rp-actions">
                            <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="load" :disabled="isLoading">
                                <i class="fa fa-refresh" :class="{ 'fa-spin': isLoading }" aria-hidden="true"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <ExportMenu :load="exportRows" :handlers="serverExports" :disabled="isLoading || !data.rows.length"
                                :filename="type + '-report-' + today" :title="t(cfg.title || type)"
                                :hint="t('export_report_hint', 'Rows of this report for the selected period and filters')" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Dates in the link were wrong (end before start, unreadable): say what is shown instead (ADMIN-66) -->
            <div class="rp-notice" v-if="data.notice" role="status">
                <i class="fas fa-info-circle" aria-hidden="true"></i>
                <span>{{ t(data.notice) }}</span>
            </div>

            <!-- ================= KPIs ================= -->
            <div class="rp-kpis">
                <template v-if="isLoading && !data.summary.length">
                    <div class="rp-kpi rp-skel" v-for="n in 4" :key="'s' + n"><span></span><span></span></div>
                </template>
                <div v-else class="rp-kpi" v-for="(k, i) in data.summary" :key="k.label" :class="{ 'rp-kpi--lead': i === 0, 'rp-stale': isLoading }">
                    <div class="rp-kpi-label">{{ t(k.label) }}</div>
                    <div class="rp-kpi-value">{{ fmt(k.value, k.type) }}</div>
                    <div class="rp-kpi-trend" v-if="k.trend" :class="k.trend.up ? 'up' : 'down'">
                        <i :class="k.trend.up ? 'fas fa-arrow-up' : 'fas fa-arrow-down'" aria-hidden="true"></i>
                        {{ k.trend.pct }}% <span>{{ t('vs_previous_period', 'vs previous period') }}</span>
                    </div>
                </div>
            </div>

            <!-- ================= Delivery mode split (sales) ================= -->
            <div class="rp-modes" v-if="data.mode_breakdown">
                <div class="rp-mode" v-for="m in data.mode_breakdown" :key="m.mode">
                    <span class="rp-mode-icon"><i :class="modeIcons[m.mode]" aria-hidden="true"></i></span>
                    <div class="rp-mode-text">
                        <div class="rp-kpi-label">{{ t(m.label) }}</div>
                        <div class="rp-mode-value">{{ money(m.revenue) }}</div>
                    </div>
                    <div class="rp-mode-orders"><strong>{{ m.orders }}</strong> {{ t('orders', 'orders') }}</div>
                </div>
            </div>

            <!-- ================= Chart ================= -->
            <div class="figma-main-section-card rp-chart" v-if="cfg.chart && (isLoading || chartSeries.length)">
                <div class="card-body">
                    <h6 class="rp-section-title">{{ t(cfg.chart.title, '') }}</h6>
                    <div v-if="isLoading" class="rp-chart-skel"></div>
                    <apexcharts v-else :key="type + chartKey" :type="cfg.chart.type" height="300" :options="chartOptions" :series="chartSeries" />
                </div>
            </div>

            <!-- ================= Table ================= -->
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <h6 class="rp-section-title mb-0">{{ t('details', 'Details') }}
                            <span class="rp-count">{{ filteredRows }}</span></h6>
                        <div class="rp-search"><search-box v-model="search" :placeholder="__('search')" /></div>
                    </div>
                    <!-- sort-by / sort-desc are bound: <b-table> only sorts when the page keeps the sort state (ADMIN-80) -->
                    <data-table :items="data.rows" :fields="fields" local-paging
                        v-model:sort-by="sortBy" v-model:sort-desc="sortDesc"
                        v-model:current-page="currentPage" v-model:per-page="perPage" :total-rows="filteredRows"
                        :page-options="$pageOptions" :filter="search" :busy="isLoading" @filtered="onFiltered"
                        :empty-text="t('no_data_for_period', 'No data for this period.')">
                        <template v-for="c in columns" :key="c.key" #[`cell(${c.key})`]="{ item }">
                            <div v-if="c.format === 'product'" class="rp-product">
                                <img v-if="item.image" :src="item.image" class="rp-thumb" alt="" loading="lazy" />
                                <span v-else class="rp-thumb rp-thumb--ph">{{ initials(item[c.key]) }}</span>
                                <router-link v-if="linkFor(c, item)" :to="linkFor(c, item)" class="rp-link">{{ item[c.key] }}</router-link>
                                <span v-else>{{ item[c.key] }}</span>
                            </div>
                            <span v-else-if="c.format === 'badge'" class="badge" :class="'bg-' + (c.map[item[c.key]] || 'secondary')">
                                {{ t(item[c.key], humanize(item[c.key])) }}
                            </span>
                            <button v-else-if="cfg.drill && c.key === columns[0].key" type="button" class="rp-link rp-drill" @click="drill(item)">
                                {{ fmt(item[c.key], c.format) }} <i class="fas fa-arrow-right" aria-hidden="true"></i>
                            </button>
                            <router-link v-else-if="linkFor(c, item)" :to="linkFor(c, item)" class="rp-link">{{ fmt(item[c.key], c.format) }}</router-link>
                            <span v-else :class="{ 'rp-num': ['money', 'number', 'percent'].includes(c.format) }">{{ fmt(item[c.key], c.format) }}</span>
                        </template>
                    </data-table>
                </div>
            </div>
        </section>
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';
import VueApexCharts from '../../utils/apexcharts';
import ExportMenu from '../../components/ExportMenu.vue';
import { REPORTS, PERIODS, ORDER_TYPES, FALLBACK_LABELS } from './reportConfig.js';

const EMPTY = () => ({ summary: [], rows: [], sellers: [], seller: null, range: null, currency: '', decimal_point: 2 });

export default {
    name: 'ReportPage',
    components: { apexcharts: VueApexCharts, ExportMenu },
    data() {
        const q = this.$route.query;
        return {
            data: EMPTY(),
            isLoading: false,
            period: q.period || 'last_30_days',
            dateRange: q.start_date && q.end_date ? { startDate: new Date(q.start_date), endDate: new Date(q.end_date) } : { startDate: null, endDate: null },
            orderType: q.order_type || 'all',
            sellerId: Number(q.seller_id) || 0,
            stockState: q.state || '',
            drillFilter: { tax_head: q.tax_head || '', rate: q.rate || '' },
            search: '',
            sortBy: '',
            sortDesc: false,
            currentPage: 1,
            perPage: (this.$pageOptions || []).includes(20) ? 20 : 10,
            filteredRows: 0,
            chartKey: 0,
            maxDate: new Date(),
            periods: PERIODS,
            modeIcons: { doorstep: 'fas fa-truck', express: 'fas fa-bolt', selfpickup: 'fas fa-store' },
            requestId: 0,
        };
    },
    computed: {
        type() { return this.$route.params.type; },
        cfg() { return REPORTS[this.type] || REPORTS.sales; },
        today() { return moment().format('YYYY-MM-DD'); },
        serverExports() {
            return { pdf: () => this.download('pdf'), csv: () => this.download('csv') };
        },
        isSellerPanel() { return this.$route.meta.panel === 'seller'; },
        basePath() { return this.isSellerPanel ? '/seller/reports' : '/reports'; },
        apiBase() { return this.$apiUrl + (this.isSellerPanel ? '/seller/reports/' : '/reports/'); },
        columns() {
            return this.cfg.columns.filter(c => !(c.adminOnly && (this.isSellerPanel || this.sellerId)));
        },
        fields() {
            return this.columns.map(c => ({
                key: c.key,
                label: this.t(c.label),
                sortable: true,
                thClass: ['money', 'number', 'percent'].includes(c.format) ? 'text-end' : '',
                tdClass: ['money', 'number', 'percent'].includes(c.format) ? 'text-end' : '',
            }));
        },
        sellerOptions() {
            return [{ id: 0, name: this.t('all_sellers', 'All sellers') }, ...(this.data.sellers || [])];
        },
        orderTypeOptions() { return ORDER_TYPES.map(o => ({ id: o.id, label: this.t(o.label) })); },
        stockStateOptions() {
            const s = this.data.states || {};
            return [{ id: '', label: this.t('all', 'All') }].concat(
                ['in_stock', 'low_stock', 'out_of_stock', 'unlimited'].map(k => ({ id: k, label: this.t(k, this.humanize(k)) + (s[k] !== undefined ? ' (' + s[k] + ')' : '') })));
        },
        customLabel() {
            const { startDate, endDate } = this.dateRange || {};
            return startDate && endDate ? '\u2066' + this.fmtDate(startDate) + ' – ' + this.fmtDate(endDate) + '\u2069' : this.t('custom_range', 'Custom range');
        },
        drillLabel() {
            const f = this.drillFilter;
            if (this.type !== 'tax_orders' || (!f.tax_head && !f.rate)) return '';
            return [f.tax_head, f.rate !== '' ? f.rate + '%' : ''].filter(Boolean).join(' ');
        },
        chartRows() {
            const c = this.cfg.chart;
            if (!c) return [];
            let rows = (c.from ? this.data[c.from] : this.data.rows) || [];
            if (c.limit) rows = [...rows].sort((a, b) => (b[c.valueKey] || 0) - (a[c.valueKey] || 0)).slice(0, c.limit);
            return rows;
        },
        chartSeries() {
            const c = this.cfg.chart;
            if (!c || !this.chartRows.length) return [];
            const values = this.chartRows.map(r => Number(r[c.valueKey]) || 0);
            if (values.every(v => v === 0)) return [];
            return c.type === 'donut' ? values : [{ name: this.t(c.title, ''), data: values }];
        },
        chartOptions() {
            const c = this.cfg.chart || {};
            // Colours from the theme variables (light / dark aware): body first (theme-dark overrides), then :root.
            const cssVar = (name) => getComputedStyle(document.body).getPropertyValue(name).trim()
                || getComputedStyle(document.documentElement).getPropertyValue(name).trim();
            const primary = cssVar('--theme-primary-500');
            const muted = cssVar('--ui-text-muted');
            const palette = ['--theme-primary-500', '--theme-success-500', '--theme-info-500', '--theme-error-500', '--theme-warn-500',
                '--theme-primary-300', '--theme-info-300', '--theme-neutral-500'].map(cssVar).filter(Boolean);
            const labels = this.chartRows.map(r => c.labelKey === 'period' ? this.fmtPeriod(r.period) : String(r[c.labelKey] ?? ''));
            const valueFmt = v => (c.valueFormat === 'money' ? this.money(v) : this.num(v));
            const base = {
                chart: { toolbar: { show: false }, fontFamily: 'inherit', foreColor: muted || undefined, animations: { speed: 350 } },
                colors: c.type === 'donut' ? palette : (primary ? [primary] : undefined),
                dataLabels: { enabled: false },
                tooltip: { theme: document.body.classList.contains('theme-dark') ? 'dark' : 'light', y: { formatter: valueFmt } },
                legend: { position: 'bottom' },
            };
            if (c.type === 'donut') {
                return { ...base, labels, stroke: { width: 0 }, plotOptions: { pie: { donut: { size: '68%' } } } };
            }
            return {
                ...base,
                xaxis: { categories: labels, labels: { rotate: -30, trim: true, maxHeight: 70, formatter: c.horizontal ? valueFmt : undefined } },
                yaxis: { labels: { formatter: c.horizontal ? undefined : valueFmt, maxWidth: 200 } },
                grid: { borderColor: cssVar('--ui-border') || undefined, strokeDashArray: 4 },
                plotOptions: { bar: { horizontal: !!c.horizontal, borderRadius: 5, columnWidth: '45%', barHeight: '60%' } },
                stroke: { curve: 'smooth', width: c.type === 'area' ? 2.5 : 0 },
                fill: c.type === 'area' ? { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.02 } } : {},
            };
        },
    },
    watch: {
        '$route.params.type'() {
            if (!this.$route.params.type) return;
            this.data = EMPTY();
            this.search = '';
            this.sortBy = '';
            this.sortDesc = false;
            this.currentPage = 1;
            this.drillFilter = { tax_head: this.$route.query.tax_head || '', rate: this.$route.query.rate || '' };
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        // Translation with an English fallback (new report labels may not be in every language file yet).
        t(key, fallback) {
            if (!key) return fallback || '';
            const v = this.__(key);
            return v && v !== key ? v : (fallback !== undefined && fallback !== '' ? fallback : (FALLBACK_LABELS[key] || this.humanize(key)));
        },
        humanize(s) { return String(s ?? '').replace(/_/g, ' ').replace(/\b\w/g, m => m.toUpperCase()); },
        params() {
            const p = { period: this.period, order_type: this.cfg.orderTypeFilter ? this.orderType : 'all' };
            if (this.period === 'custom' && this.dateRange.startDate) {
                p.start_date = moment(this.dateRange.startDate).format('YYYY-MM-DD');
                p.end_date = moment(this.dateRange.endDate).format('YYYY-MM-DD');
            }
            if (!this.isSellerPanel && this.sellerId) p.seller_id = this.sellerId;
            if (this.cfg.stateFilter && this.stockState) p.state = this.stockState;
            if (this.type === 'tax_orders') {
                if (this.drillFilter.tax_head) p.tax_head = this.drillFilter.tax_head;
                if (this.drillFilter.rate !== '') p.rate = this.drillFilter.rate;
            }
            return p;
        },
        load() {
            const id = ++this.requestId;
            this.isLoading = true;
            const params = this.params();
            this.$router.replace({ query: Object.fromEntries(Object.entries(params).filter(([k, v]) => v !== '' && !(k === 'order_type' && v === 'all'))) }).catch(() => { });
            axios.get(this.apiBase + this.type, { params })
                .then(res => {
                    if (id !== this.requestId) return;
                    if (res.data.status === 1) {
                        this.data = Object.assign(EMPTY(), res.data.data);
                        this.syncRange();
                        this.filteredRows = this.data.rows.length;
                        this.currentPage = 1;
                        this.chartKey++;
                    } else {
                        this.showError(res.data.message);
                    }
                })
                .catch(err => { if (id === this.requestId) this.showError(err?.response?.data?.message || err.message); })
                .finally(() => { if (id === this.requestId) this.isLoading = false; });
        },
        // The server may swap reversed custom dates or fall back to the default period: show what it used.
        syncRange() {
            const d = this.data;
            if (!d.notice || !d.period) return;
            this.period = d.period;
            this.dateRange = d.period === 'custom' && d.range && d.range.start
                ? { startDate: new Date(d.range.start + 'T00:00:00'), endDate: new Date(d.range.end + 'T00:00:00') }
                : { startDate: null, endDate: null };
            const query = { ...this.$route.query, period: d.period };
            if (d.period === 'custom') { query.start_date = d.range.start; query.end_date = d.range.end; } else { delete query.start_date; delete query.end_date; }
            this.$router.replace({ query }).catch(() => { });
        },
        onFilter() { this.load(); },
        setPeriod(key) {
            this.period = key;
            this.dateRange = { startDate: null, endDate: null };
            this.load();
        },
        applyCustomRange(range) {
            // × on the custom range: back to the default period (Last 30 days)
            if (!range || !range.startDate) {
                if (this.period === 'custom') this.setPeriod('last_30_days');
                return;
            }
            this.dateRange = range;
            this.period = 'custom';
            this.load();
        },
        onFiltered(items) {
            this.filteredRows = items.length;
            this.currentPage = 1;
        },
        drill(row) {
            const d = this.cfg.drill;
            const query = { ...this.params() };
            Object.entries(d.params).forEach(([param, key]) => { query[param] = row[key]; });
            this.$router.push({ path: this.basePath + '/' + d.to, query });
        },
        clearDrill() {
            this.drillFilter = { tax_head: '', rate: '' };
            this.load();
        },
        linkFor(col, item) {
            if (!col.link) return null;
            const id = item[col.linkId || 'link_id'];
            if (!id) return null;
            const seller = this.isSellerPanel;
            switch (col.link) {
                case 'product': return (seller ? '/seller' : '') + '/manage_products/view/' + id;
                case 'order': return (seller ? '/seller' : '') + '/orders/view/' + id;
                case 'customer': return seller ? null : '/users/view/' + id;
                case 'delivery_boy': return seller ? null : '/delivery_boys/view/' + id;
            }
            return null;
        },
        // Excel gets raw numbers (sortable, summable); print / copy get the values as shown in the table.
        exportRows(format) {
            const raw = format === 'xlsx';
            return {
                columns: this.columns.map(c => this.t(c.label)),
                rows: this.data.rows.map(r => this.columns.map(c => {
                    const v = r[c.key];
                    if (raw && ['money', 'number', 'percent'].includes(c.format)) return v === null || v === undefined || v === '' ? '' : Number(v);
                    if (c.format === 'product') return v ?? '';
                    return this.fmt(v, c.format);
                })),
            };
        },
        // The server's own report files (PDF with the report layout, CSV).
        download(format) {
            const columns = JSON.stringify(this.columns.map(c => ({ key: c.key, label: this.t(c.label), format: c.format })));
            return axios.get(this.apiBase + this.type + '/export', { params: { ...this.params(), format, columns }, responseType: 'blob' })
                .then(res => {
                    const url = URL.createObjectURL(res.data);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = this.type + '-report-' + moment().format('YYYY-MM-DD') + '.' + format;
                    a.click();
                    URL.revokeObjectURL(url);
                });
        },

        // ---- formatting ----
        money(v) {
            const dp = Number.isInteger(this.data.decimal_point) ? this.data.decimal_point : 2;
            const n = Number(v) || 0;
            // Absurd amounts (a price typed as 1e25) in short form instead of a 30-digit number.
            const text = Math.abs(n) >= 1e12
                ? n.toLocaleString(undefined, { notation: 'compact', maximumFractionDigits: 1 })
                : n.toLocaleString(undefined, { minimumFractionDigits: dp, maximumFractionDigits: dp });
            return (this.data.currency || this.$currency || '') + ' ' + text;
        },
        num(v) { return (Number(v) || 0).toLocaleString(); },
        fmt(v, format) {
            if (v === null || v === undefined || v === '') return format === 'number' ? '—' : '—';
            switch (format) {
                case 'money': return this.money(v);
                case 'number': return this.num(v);
                case 'percent': return (Number(v) || 0).toFixed(1) + '%';
                case 'date': return this.fmtPeriod(v);
                case 'label': return this.t(v, this.humanize(v));
                case 'text': return typeof v === 'number' ? v : v;
                default: return v;
            }
        },
        fmtDate(d) { return window.$date(d); },
        fmtPeriod(p) {
            const s = String(p);
            if (/^\d{4}-\d{2}$/.test(s)) return moment(s + '-01').format('MMM YYYY');
            if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return window.$date(s);
            return s;
        },
        initials(name) { return String(name || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase(); },
    },
};
</script>

<style scoped>
.rp-notice {
    display: flex; align-items: center; gap: 8px; margin-bottom: 16px; padding: 10px 14px; border-radius: var(--ui-radius);
    border: 1px solid color-mix(in srgb, var(--theme-info-500) 45%, transparent);
    background: color-mix(in srgb, var(--theme-info-500) 10%, transparent); color: var(--ui-text); font-size: 13.5px;
}
.rp-notice i { color: var(--theme-info-500); }
.rp-subtitle { margin: 2px 0 0; color: var(--ui-text-muted); font-size: 13.5px; }
.rp-filters { margin-bottom: 16px; }
.rp-filters > .card-body, .rp-chart > .card-body { padding: 18px 20px !important; }
.rp-filter-row { display: flex; justify-content: space-between; align-items: flex-end; gap: 14px; flex-wrap: wrap; }
.rp-periods { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.rp-chip {
    display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; cursor: pointer;
    border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); font-size: 13px; white-space: nowrap;
}
.rp-chip:hover { border-color: var(--ui-border-strong); }
.rp-chip.active { background: var(--theme-primary-500, #f59e0b); border-color: var(--theme-primary-500, #f59e0b); color: #fff; font-weight: 600; }
.rp-range { min-width: 230px; }
/* The custom range field reads as a chip, filled like the active period chips when a custom range is applied. */
.rp-range :deep(.app-date__trigger) { border-radius: 999px; font-size: 13px; }
.rp-range :deep(.app-date.is-active .app-date__trigger) { background: var(--theme-primary-500); border-color: var(--theme-primary-500); color: #fff; font-weight: 600; }
.rp-range :deep(.app-date.is-active .app-date__icon) { fill: #fff; }
/* × on the filled chip: white like its text (the muted grey vanished on the brand colour) */
.rp-range :deep(.app-date.is-active .app-date__clear) { color: #fff; opacity: .9; font-size: 18px; font-weight: 600; }
.rp-range :deep(.app-date.is-active .app-date__clear:hover),
.rp-range :deep(.app-date.is-active .app-date__clear:focus-visible) { opacity: 1; color: #fff; background: rgba(255, 255, 255, .22); outline: none; }
.rp-live { display: inline-flex; align-items: center; gap: 8px; color: var(--ui-text-muted); font-size: 13.5px; }
.rp-live-dot { width: 8px; height: 8px; border-radius: 50%; background: #22c55e; box-shadow: 0 0 0 4px rgba(34, 197, 94, .18); }
.rp-selects { display: flex; gap: 10px; flex-wrap: wrap; }
.rp-select { min-width: 190px; }
.rp-select label { display: block; font-size: 12px; color: var(--ui-text-muted); margin-bottom: 4px; }

/* Filter dropdowns: one clean field (no box-in-a-box search input), list not clipped by the card */
.rp-filters { overflow: visible !important; position: relative; z-index: 6; }
.rp-select :deep(.multiselect) { min-height: 40px; }
.rp-select :deep(.multiselect__tags) {
    min-height: 40px; display: flex; align-items: center; padding: 0 36px 0 12px !important;
    border: 1px solid var(--ui-border) !important; border-radius: var(--ui-radius, 8px) !important; background: var(--ui-surface) !important;
}
.rp-select :deep(.multiselect--active .multiselect__tags) {
    border-color: var(--theme-primary-500, #f59e0b) !important;
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-primary-500, #f59e0b) 18%, transparent) !important;
}
.rp-select :deep(.multiselect__input),
.rp-select :deep(.multiselect__single),
.rp-select :deep(.multiselect__placeholder) {
    border: 0 !important; outline: 0 !important; box-shadow: none !important; background: transparent !important;
    margin: 0 !important; padding: 0 !important; min-height: 0 !important; height: auto !important;
    font-size: 14px; line-height: 38px; color: var(--ui-text);
}
.rp-select :deep(.multiselect__input:focus),
.rp-select :deep(.multiselect__input:focus-visible) {
    border: 0 !important; outline: 0 !important; box-shadow: none !important; background: transparent !important;
}
.rp-select :deep(.multiselect__input) { width: 100% !important; }
.rp-select :deep(.multiselect__input::placeholder) { color: var(--ui-text-muted); opacity: 1; }
.rp-select :deep(.multiselect__placeholder) { color: var(--ui-text-muted); }
.rp-select :deep(.multiselect__select) { height: 38px; top: 1px; }
.rp-select :deep(.multiselect__content-wrapper) {
    margin-top: 4px; max-height: 280px !important; border: 1px solid var(--ui-border) !important;
    border-radius: var(--ui-radius, 8px) !important; box-shadow: var(--ui-shadow-lg); background: var(--ui-surface) !important; z-index: 30;
}
.rp-select :deep(.multiselect__option) { padding: 10px 12px; min-height: 0; font-size: 14px; line-height: 1.35; color: var(--ui-text); }
.rp-select :deep(.multiselect__option--highlight) { background: var(--ui-surface-muted) !important; color: var(--ui-heading) !important; }
.rp-select :deep(.multiselect__option--selected) {
    background: var(--ui-primary-soft) !important; color: var(--theme-primary-500, #f59e0b) !important; font-weight: 600;
}
.rp-select :deep(.multiselect__option--selected)::after {
    content: '\2713'; position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none !important; color: inherit;
}
.rp-scope { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--ui-border); }
/* Tint of the text colour: shows on the card in both themes (--ui-surface-muted equals the dark card colour). */
.rp-scope-pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: color-mix(in srgb, var(--ui-text) 8%, transparent); color: var(--ui-text); font-size: 12.5px; }
.rp-scope-pill--drill { background: var(--ui-primary-soft); }
.rp-scope-x { border: 0; background: none; color: inherit; font-size: 15px; line-height: 1; padding: 0 0 0 4px; cursor: pointer; }
.rp-actions { margin-left: auto; display: flex; gap: 8px; align-items: center; }

.rp-kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; margin-bottom: 16px; }
.rp-kpi { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg, 12px); padding: 14px 16px; min-height: 92px; }
.rp-kpi--lead { border-color: var(--theme-primary-500, #f59e0b); background: var(--ui-primary-soft); }
.rp-kpi-label { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--ui-text-muted); }
.rp-kpi-value { font-size: 22px; font-weight: 700; color: var(--ui-heading); margin-top: 6px; font-variant-numeric: tabular-nums; word-break: break-word; }
.rp-kpi-trend { margin-top: 4px; font-size: 12px; font-weight: 600; }
.rp-kpi-trend span { font-weight: 400; color: var(--ui-text-muted); }
.rp-kpi-trend.up { color: var(--theme-success-500); }
.rp-kpi-trend.down { color: var(--theme-error-500); }
.rp-stale .rp-kpi-value { opacity: .5; }
.rp-skel span { display: block; height: 10px; width: 55%; border-radius: 6px; background: var(--ui-surface-muted); }
.rp-skel span + span { height: 20px; width: 75%; margin-top: 12px; }

.rp-modes { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; margin-bottom: 16px; }
.rp-mode { display: flex; align-items: center; gap: 12px; background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg, 12px); padding: 12px 16px; }
.rp-mode-icon { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; background: var(--ui-primary-soft); color: var(--theme-primary-500, #f59e0b); }
.rp-mode-text { flex: 1; }
.rp-mode-value { font-size: 17px; font-weight: 700; color: var(--ui-heading); }
.rp-mode-orders { font-size: 12.5px; color: var(--ui-text-muted); text-align: end; }
.rp-mode-orders strong { display: block; font-size: 16px; color: var(--ui-heading); }

.rp-chart { margin-bottom: 16px; }
.rp-section-title { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--ui-text-muted); margin-bottom: 8px; }
body.theme-dark .rp-section-title { color: var(--ui-text-muted) !important; }
.rp-chart-skel { height: 300px; border-radius: var(--ui-radius, 8px); background: var(--ui-surface-muted); }
.rp-count { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 999px; background: var(--ui-surface-muted); font-size: 11.5px; }
.rp-search { min-width: 240px; }

.rp-product { display: flex; align-items: center; gap: 10px; min-width: 200px; }
.rp-thumb { width: 34px; height: 34px; border-radius: 8px; object-fit: cover; flex: none; border: 1px solid var(--ui-border); }
.rp-thumb--ph { display: grid; place-items: center; background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 11px; font-weight: 700; }
.rp-link { color: var(--theme-primary-500, #f59e0b); font-weight: 600; text-decoration: none; }
.rp-link:hover { text-decoration: underline; }
.rp-drill { border: 0; background: none; padding: 0; display: inline-flex; gap: 6px; align-items: center; }
.rp-num { font-variant-numeric: tabular-nums; }
@media (max-width: 767.98px) {
    .rp-actions { margin-left: 0; width: 100%; }
    .rp-select { min-width: 0; flex: 1; }
}
</style>
