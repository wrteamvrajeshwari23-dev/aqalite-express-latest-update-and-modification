<template>
    <!-- Chat > Top complaints (admin): counts of the AI topic tags on customer chats, and an optional AI read of them. -->
    <b-modal v-model="show" size="lg" :title="tr('top_complaints', 'Top complaints')" no-footer @shown="load">
        <div class="tc-head">
            <div class="tc-range" role="group" :aria-label="tr('period', 'Period')">
                <button v-for="d in [7, 30]" :key="d" type="button" :class="{ 'is-active': days === d }" :aria-pressed="days === d ? 'true' : 'false'"
                    @click="days = d; load()">{{ tr('last_n_days', 'Last :n days').replace(':n', d) }}</button>
            </div>
            <small v-if="data" class="tc-meta">{{ tr('chats_tagged', ':n chats tagged').replace(':n', data.tagged) }}<template v-if="data.untagged"> · {{ tr('chats_waiting_tag', ':n waiting to be tagged').replace(':n', data.untagged) }}</template></small>
        </div>

        <div v-if="loading" class="text-center py-4"><b-spinner small /></div>
        <template v-else-if="data">
            <p v-if="!data.tags.length" class="tc-empty">{{ tr('top_complaints_empty', 'No tagged customer chats in this period yet. Chats are tagged automatically every 30 minutes while AI in chat is on.') }}</p>
            <template v-else>
                <ul class="tc-bars">
                    <li v-for="t in data.tags" :key="t.tag">
                        <span class="tc-bar-label">{{ tagName(t.tag) }}</span>
                        <span class="tc-bar-track"><span class="tc-bar-fill" :style="{ width: Math.max(4, Math.round(t.count / max * 100)) + '%' }"></span></span>
                        <span class="tc-bar-count">{{ t.count }}</span>
                    </li>
                </ul>
                <template v-if="data.issues.length">
                    <h6 class="tc-sub">{{ tr('common_issues', 'Common issues') }}</h6>
                    <ul class="tc-issues">
                        <li v-for="(i, k) in data.issues" :key="k"><span>{{ i.text }}</span><span class="tc-issue-count">× {{ i.count }}</span></li>
                    </ul>
                </template>
                <div v-if="data.ai_available" class="tc-ai">
                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="summarising" @click="summarise">
                        <b-spinner v-if="summarising" small /><i v-else class="bi bi-lightbulb" aria-hidden="true"></i>
                        {{ tr('ai_what_to_fix', 'What should we fix? (AI)') }}
                    </button>
                    <small class="tc-ai-hint">{{ tr('ai_complaints_hint', 'Only these counts are sent to AI, never the chats.') }}</small>
                    <p v-if="summary" class="tc-summary">{{ summary }}</p>
                </div>
            </template>
        </template>
    </b-modal>
</template>

<script>
import axios from 'axios';

export default {
    name: 'ChatComplaintsReport',
    props: { modelValue: { type: Boolean, default: false }, base: { type: String, required: true } },
    emits: ['update:modelValue'],
    data() { return { days: 7, data: null, loading: false, summary: '', summarising: false }; },
    computed: {
        show: { get() { return this.modelValue; }, set(v) { this.$emit('update:modelValue', v); } },
        max() { return Math.max(1, ...((this.data && this.data.tags) || []).map(t => t.count)); },
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        tagName(t) {
            const names = { refund: 'Refund', return: 'Return', delivery_delay: 'Delivery delay', damaged_item: 'Damaged item', wrong_item: 'Wrong item',
                missing_item: 'Missing item', payment_issue: 'Payment issue', order_status: 'Order status', cancellation: 'Cancellation',
                product_question: 'Product question', coupon: 'Coupon', account: 'Account', other: 'Other' };
            return this.tr('chat_tag_' + t, names[t] || t);
        },
        load() {
            this.loading = true; this.summary = '';
            axios.get(this.base + '/complaints', { params: { days: this.days } })
                .then(r => { if (r.data.status === 1) this.data = r.data.data; else this.showError(this.tr(r.data.message, r.data.message)); })
                .catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.loading = false; });
        },
        summarise() {
            this.summarising = true;
            axios.post(this.base + '/complaints/summary', { days: this.days, lang: localStorage.getItem('lang') || undefined })
                .then(r => { if (r.data.status === 1) this.summary = r.data.data.text; else this.showError(this.tr(r.data.message, r.data.message)); })
                .catch(() => this.showError(this.tr('ai_request_failed', 'The AI could not answer. Try again.')))
                .finally(() => { this.summarising = false; });
        },
    },
};
</script>

<style scoped>
.tc-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 14px; }
.tc-range { display: inline-flex; border: 1px solid var(--ui-border); border-radius: 999px; padding: 2px; background: var(--ui-surface-muted); }
.tc-range button { border: 0; background: transparent; color: var(--ui-text-muted); border-radius: 999px; padding: 3px 12px; font-size: 13px; }
.tc-range button.is-active { background: var(--ui-surface); color: var(--ui-heading); font-weight: 600; box-shadow: 0 0 0 1px var(--ui-border); }
.tc-meta { color: var(--ui-text-muted); }
.tc-empty { color: var(--ui-text-muted); margin: 8px 0; }
.tc-bars { list-style: none; padding: 0; margin: 0 0 16px; display: grid; gap: 8px; }
.tc-bars li { display: grid; grid-template-columns: 140px 1fr 40px; align-items: center; gap: 10px; }
.tc-bar-label { color: var(--ui-text); font-size: 13.5px; }
.tc-bar-track { height: 10px; border-radius: 999px; background: var(--ui-surface-muted); border: 1px solid var(--ui-border); overflow: hidden; }
.tc-bar-fill { display: block; height: 100%; border-radius: inherit; background: var(--theme-primary-500); }
.tc-bar-count { text-align: end; color: var(--ui-heading); font-weight: 600; font-variant-numeric: tabular-nums; }
.tc-sub { color: var(--ui-heading); font-size: 14px; font-weight: 600; margin: 4px 0 8px; }
.tc-issues { list-style: none; padding: 0; margin: 0 0 14px; border: 1px solid var(--ui-border); border-radius: 8px; }
.tc-issues li { display: flex; justify-content: space-between; gap: 10px; padding: 7px 12px; color: var(--ui-text); font-size: 13.5px; }
.tc-issues li + li { border-top: 1px solid var(--ui-border); }
.tc-issue-count { color: var(--ui-text-muted); white-space: nowrap; }
.tc-ai { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding-top: 12px; border-top: 1px solid var(--ui-border); }
.tc-ai .btn { display: inline-flex; align-items: center; gap: 6px; }
.tc-ai-hint { color: var(--ui-text-muted); }
.tc-summary { flex-basis: 100%; margin: 4px 0 0; white-space: pre-line; color: var(--ui-text); background: var(--ui-surface-muted); border: 1px solid var(--ui-border); border-radius: 8px; padding: 10px 12px; }
@media (max-width: 575.98px) { .tc-bars li { grid-template-columns: 110px 1fr 32px; } }
</style>
