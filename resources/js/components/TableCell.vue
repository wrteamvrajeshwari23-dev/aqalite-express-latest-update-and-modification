<template>
    <!-- money: ₹120.00 · signed: +₹120.00 / -₹120.00 (green / red by `sign`) -->
    <span v-if="type === 'money'" class="tc-money">{{ money(value) }}</span>
    <span v-else-if="type === 'signed'" class="tc-money" :class="isCredit ? 'tc-credit' : 'tc-debit'">{{ isCredit ? '+' : '−' }}{{ money(value) }}</span>

    <span v-else-if="type === 'date'" class="tc-date">{{ fmtDate(value, false) }}</span>
    <span v-else-if="type === 'datetime'" class="tc-date">{{ fmtDate(value, true) }}</span>

    <!-- pill: value = { label, tone } -->
    <span v-else-if="type === 'pill'" class="figma-status-pill" :class="'bg-' + ((value && value.tone) || 'secondary')">{{ (value && value.label) || '—' }}</span>

    <!-- order: value = order number, `id` = order id → opens the order -->
    <router-link v-else-if="type === 'order' && id" :to="{ name: 'ViewOrder', params: { id } }" class="tc-link">{{ value || ('#' + id) }}</router-link>

    <!-- product: value = name, `image` = url, `sub` = second line -->
    <span v-else-if="type === 'product'" class="tc-product">
        <span class="tc-thumb">
            <img v-if="image" :src="image" alt="" loading="lazy" @error="$event.target.style.visibility = 'hidden'">
            <i v-else class="bi bi-image"></i>
        </span>
        <span class="tc-product-text">
            <span class="tc-product-name">{{ value || '—' }}</span>
            <span v-if="sub" class="tc-sub">{{ sub }}</span>
        </span>
    </span>

    <!-- rating: value = 1..5 -->
    <span v-else-if="type === 'rating'" class="tc-rating" :aria-label="value + '/5'">
        <i v-for="n in 5" :key="n" class="bi" :class="n <= Math.round(Number(value) || 0) ? 'bi-star-fill' : 'bi-star'"></i>
    </span>

    <!-- text with a muted second line -->
    <span v-else-if="type === 'text2'" class="tc-text2"><span>{{ value || '—' }}</span><span v-if="sub" class="tc-sub">{{ sub }}</span></span>

    <span v-else class="tc-text" :class="{ 'tc-clamp': clamp }" :title="clamp ? value : undefined">{{ value === null || value === undefined || value === '' ? '—' : value }}</span>
</template>

<script>
import { formatDate } from './UserView/userView.js';

/**
 * One cell renderer for every list table, so money, dates, pills, order links and product thumbs look
 * the same everywhere. <table-cell type="money" :value="item.amount" :currency="cur" />
 * Types: money | signed (+sign) | date | datetime | pill | order (+id) | product (+image, sub) | rating | text2 (+sub) | text (+clamp).
 */
export default {
    name: 'TableCell',
    props: {
        type: { type: String, default: 'text' },
        value: { type: [String, Number, Object, Boolean], default: null },
        currency: { type: String, default: '' },
        sign: { type: String, default: 'credit' }, // signed: 'credit' | 'debit'
        id: { type: [String, Number], default: null },
        image: { type: String, default: '' },
        sub: { type: [String, Number], default: '' },
        clamp: { type: Boolean, default: false },
    },
    computed: {
        isCredit() { return String(this.sign).toLowerCase() !== 'debit'; },
    },
    methods: {
        money(v) {
            if (v === null || v === undefined || v === '') return '—';
            return (this.currency || this.$currency || '') + Number(v).toFixed(this.$decimalPoint ?? 2);
        },
        fmtDate(v, t) { return formatDate(v, t); },
    },
};
</script>

<style scoped>
.tc-money { font-weight: 700; white-space: nowrap; }
.tc-credit { color: var(--theme-success-600, #16a34a); }
.tc-debit { color: var(--theme-error-600, #dc2626); }
.tc-date { white-space: nowrap; font-size: .85em; color: var(--ui-text-muted); }
.tc-link { font-weight: 700; color: var(--theme-primary-600, var(--theme-primary-500)); text-decoration: none; white-space: nowrap; }
.tc-link:hover { text-decoration: underline; }
.tc-product { display: inline-flex; align-items: center; gap: .6rem; min-width: 0; text-align: start; }
.tc-thumb {
    width: 40px; height: 40px; flex: 0 0 40px; border-radius: 9px; overflow: hidden;
    display: inline-flex; align-items: center; justify-content: center;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border); color: var(--ui-text-subtle);
}
.tc-thumb img { width: 100%; height: 100%; object-fit: cover; }
.tc-product-text, .tc-text2 { display: inline-flex; flex-direction: column; min-width: 0; text-align: start; }
.tc-product-name { font-weight: 700; color: var(--ui-text); overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
.tc-sub { font-size: .78em; color: var(--ui-text-muted); }
.tc-rating { color: var(--theme-warn-500, #f59e0b); white-space: nowrap; }
.tc-clamp { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; max-width: 320px; }
</style>
