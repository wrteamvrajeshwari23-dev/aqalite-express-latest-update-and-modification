<template>
    <div class="figma-main-section-card module-compare mb-3">
        <div class="module-compare__head">
            <div class="min-w-0">
                <h5 class="dash-section-title mb-0">{{ __('module_comparison', 'Module comparison') }}</h5>
                <p class="module-compare__sub">{{ __('module_comparison_desc', 'Every module side by side for the selected dates.') }}</p>
            </div>
            <div class="module-compare__range">
                <AppDateRange v-model="range" :clearable="false" :max-date="today" size="sm" class="module-compare__preset"
                    :aria-label="__('date_range', 'Date range')" />
            </div>
        </div>

        <div class="module-compare__table-wrap">
            <table class="module-compare__table">
                <thead>
                    <tr>
                        <th>{{ __('module', 'Module') }}</th>
                        <th class="num">{{ __('orders', 'Orders') }}</th>
                        <th class="num">{{ __('revenue', 'Revenue') }}</th>
                        <th class="share">{{ __('revenue_share', 'Share of revenue') }}</th>
                        <th class="num">{{ __('avg_order_value', 'Avg. order') }}</th>
                        <th class="num">{{ __('cancelled', 'Cancelled') }}</th>
                        <th class="num">{{ __('products', 'Products') }}</th>
                        <th class="num">{{ __('sellers', 'Sellers') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="isLoading && !rows.length">
                        <td colspan="8" class="text-center text-muted py-3"><i class="fa fa-spinner fa-spin me-1"></i>{{ __('loading', 'Loading...') }}</td>
                    </tr>
                    <tr v-for="m in rows" :key="m.id" :class="{ 'is-current': m.id === currentModuleId }">
                        <td class="name">
                            {{ m.name }}
                            <span v-if="m.id === currentModuleId" class="module-compare__badge">{{ __('current', 'Current') }}</span>
                        </td>
                        <td class="num">{{ m.orders }}</td>
                        <td class="num">{{ money(m.revenue) }}</td>
                        <td class="share">
                            <div class="module-compare__share">
                                <div class="module-compare__bar" :title="share(m) + '%'"><span :style="{ width: share(m) + '%' }"></span></div>
                                <small>{{ share(m) }}%</small>
                            </div>
                        </td>
                        <td class="num">{{ money(m.avg_order_value) }}</td>
                        <td class="num">{{ m.cancelled }}</td>
                        <td class="num">{{ m.products }}</td>
                        <td class="num">{{ m.sellers }}</td>
                    </tr>
                </tbody>
                <tfoot v-if="rows.length">
                    <tr>
                        <td>{{ __('total', 'Total') }}</td>
                        <td class="num">{{ totals.orders }}</td>
                        <td class="num">{{ money(totals.revenue) }}</td>
                        <td colspan="5" class="text-muted small">{{ rangeLabel }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';

/**
 * Dashboard card: every active module side by side (orders, revenue, share, average order,
 * cancelled, products, sellers) for a preset or custom date range. GET api/dashboard/module_comparison
 */
export default {
    name: 'ModuleComparisonCard',
    data() {
        return {
            // Default: the "Last 1 month" preset (see DATE_RANGE_PRESETS in config/ui.js).
            range: { startDate: moment().subtract(1, 'month').add(1, 'day').startOf('day').toDate(), endDate: moment().endOf('day').toDate() },
            today: moment().format('YYYY-MM-DD'),
            rows: [],
            totals: { orders: 0, revenue: 0 },
            served: { start: '', end: '' },
            isLoading: false,
            seq: 0,
        };
    },
    computed: {
        dates() {
            return [moment(this.range.startDate), moment(this.range.endDate)];
        },
        currentModuleId() {
            return Number(localStorage.getItem('active_module_id') || 0) || null;
        },
        rangeLabel() {
            if (!this.served.start) return '';
            return '\u2066' + moment(this.served.start).format('DD MMM YYYY') + ' – ' + moment(this.served.end).format('DD MMM YYYY') + '\u2069'; // LRI…PDI: date range stays in order in RTL
        },
    },
    watch: {
        dates() { this.load(); },
    },
    created() {
        this.load();
    },
    methods: {
        money(v) {
            const n = Number(v || 0);
            return (this.$currency || '') + ' ' + n.toLocaleString(undefined, { maximumFractionDigits: 2 });
        },
        share(m) {
            const total = Number(this.totals.revenue || 0);
            return total > 0 ? Math.round((Number(m.revenue || 0) * 1000) / total) / 10 : 0;
        },
        load() {
            const [start, end] = this.dates;
            if (!start.isValid() || !end.isValid() || start.isAfter(end)) return;
            const seq = ++this.seq;
            this.isLoading = true;
            axios.get(this.$apiUrl + '/dashboard/module_comparison', {
                params: { startDate: start.format('YYYY-MM-DD'), endDate: end.format('YYYY-MM-DD') },
            }).then(({ data }) => {
                if (seq !== this.seq || !data || data.status !== 1) return;
                this.rows = data.data.modules || [];
                this.totals = data.data.totals || { orders: 0, revenue: 0 };
                this.served = { start: data.data.start, end: data.data.end };
            }).catch(() => {}).finally(() => {
                if (seq === this.seq) this.isLoading = false;
            });
        },
    },
};
</script>

<style scoped>
.module-compare {
    padding: 16px 18px;
}

.module-compare__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}

.module-compare__sub {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--ui-text-muted);
}

.module-compare__range {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.module-compare__preset {
    min-width: 260px;
}

.module-compare__table-wrap {
    overflow-x: auto;
}

.module-compare__table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    color: var(--ui-text);
}

/* Explicit theme colours: the panel's generic table rules made the header white and the text dark in dark mode. */
.module-compare__table thead th {
    background: var(--ui-surface-muted) !important;
    color: var(--ui-text-muted) !important;
}

.module-compare__table tbody tr,
.module-compare__table tbody td,
.module-compare__table tfoot td {
    background: transparent !important;
    color: var(--ui-text) !important;
}

.module-compare__table th {
    font-size: 11.5px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: var(--ui-text-muted);
    padding: 8px 10px;
    border-bottom: 1px solid var(--ui-border);
    white-space: nowrap;
    text-align: start;
}

.module-compare__table td {
    padding: 10px;
    border-bottom: 1px solid color-mix(in srgb, var(--ui-text) 10%, transparent) !important;
    white-space: nowrap;
}

.module-compare__table .num {
    text-align: end;
    font-variant-numeric: tabular-nums;
}

.module-compare__table .name {
    font-weight: 600;
}

.module-compare__table tr.is-current td {
    background: color-mix(in srgb, var(--theme-primary-500) 8%, transparent) !important;
}

.module-compare__table tfoot td {
    font-weight: 600;
    border-bottom: 0;
}

.module-compare__table .share {
    min-width: 160px;
}

.module-compare__share {
    display: flex;
    align-items: center;
    gap: 8px;
}

.module-compare__share small {
    color: var(--ui-text-muted);
    min-width: 42px;
}

.module-compare__bar {
    flex: 1;
    height: 8px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--ui-text) 12%, transparent);
    overflow: hidden;
}

.module-compare__bar span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: var(--theme-primary-500);
    transition: width .3s ease;
}

.module-compare__badge {
    margin-inline-start: 6px;
    font-size: 10.5px;
    font-weight: 600;
    padding: 1px 7px;
    border-radius: 999px;
    border: 1px solid var(--ui-border-strong);
    color: var(--ui-text-muted);
    text-transform: uppercase;
}
</style>
