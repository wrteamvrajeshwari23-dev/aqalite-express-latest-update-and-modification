<template>
    <div>
        <page-header :title="current.label" :crumbs="[{ label: tr('rewards', 'Rewards'), to: '/rewards' }]" spacing="mb-3" />

        <p class="rw-module"><i class="bi bi-grid" aria-hidden="true"></i>
            <span>{{ tr('rewards_module_note', 'Settings, prizes and activity of this module:') }} <b>{{ moduleName }}</b>.
                {{ tr('rewards_module_switch', 'Every module has its own. Switch module at the top of the page.') }}</span></p>


        <div v-if="!loaded" class="card"><div class="card-body text-center py-5">
            <template v-if="loadFailed">
                <p class="mb-3">{{ tr('something_went_wrong', 'Something went wrong') }}</p>
                <button type="button" class="btn btn-ui-secondary" @click="load">{{ tr('retry', 'Retry') }}</button>
            </template>
            <b-spinner v-else small />
        </div></div>

        <!-- ============ Spin the wheel (home-page campaigns, UI builder) ============ -->
        <spin-wheel-campaigns v-else-if="tab === 'spin'" :stats="stats" />

        <!-- ============ Scratch cards ============ -->
        <template v-else-if="tab === 'cards'">
            <div class="rw-stats">
                <div><span>{{ tr('cards_issued_30d', 'Cards issued (30 days)') }}</span><b>{{ stats.cards_issued }}</b></div>
                <div><span>{{ tr('cards_scratched_30d', 'Cards scratched (30 days)') }}</span><b>{{ stats.cards_scratched }}</b></div>
                <div><span>{{ tr('wallet_given_30d', 'Wallet given (30 days)') }}</span><b>{{ money(stats.cards_wallet) }}</b></div>
            </div>
            <div class="rw-grid">
                <form class="card" @submit.prevent="saveSettings('scratch_cards')">
                    <div class="card-header"><h5 class="card-title mb-0">{{ tr('scratch_cards', 'Scratch cards') }}</h5>
                        <p class="rw-desc">{{ tr('scratch_cards_settings_desc', 'Customers get a scratch card only for a wallet recharge or a placed order. The reward is revealed when they scratch it.') }}</p></div>
                    <div class="card-body">
                        <div class="rw-row"><label for="sc_en"><b>{{ tr('enable', 'Enable') }}</b></label>
                            <div class="form-check form-switch m-0"><input id="sc_en" class="form-check-input" type="checkbox" role="switch" v-model="card.enabled" :true-value="1" :false-value="0" :disabled="!canEdit"></div></div>
                        <h6 class="rw-sub">{{ tr('wallet_recharge', 'Wallet recharge') }}</h6>
                        <div class="rw-row"><label for="sc_rc"><b>{{ tr('card_on_recharge', 'A card for each wallet recharge') }}</b></label>
                            <div class="form-check form-switch m-0"><input id="sc_rc" class="form-check-input" type="checkbox" role="switch" v-model="card.on_recharge" :true-value="1" :false-value="0" :disabled="!canEdit"></div></div>
                        <div v-if="card.on_recharge" class="rw-row"><label for="sc_rcmin">{{ tr('minimum_recharge_amount', 'Minimum recharge amount') }}</label>
                            <input id="sc_rcmin" type="number" min="0" step="0.01" class="form-control rw-num" v-model.number="card.recharge_min_amount" :disabled="!canEdit"></div>
                        <h6 class="rw-sub">{{ tr('place_order', 'Place order') }}</h6>
                        <div class="rw-row"><label for="sc_or"><b>{{ tr('card_on_order', 'A card for each order') }}</b></label>
                            <div class="form-check form-switch m-0"><input id="sc_or" class="form-check-input" type="checkbox" role="switch" v-model="card.on_order" :true-value="1" :false-value="0" :disabled="!canEdit"></div></div>
                        <template v-if="card.on_order">
                            <div class="rw-row"><label for="sc_omin">{{ tr('minimum_order_amount', 'Minimum order amount') }}</label>
                                <input id="sc_omin" type="number" min="0" step="0.01" class="form-control rw-num" v-model.number="card.order_min_amount" :disabled="!canEdit"></div>
                            <div class="rw-row"><span id="sc_pay_l">{{ tr('payment_method', 'Payment method') }}</span>
                                <seg-control v-model="card.payment" :options="paymentOptions" labelled-by="sc_pay_l" :disabled="!canEdit" /></div>
                            <div class="rw-row"><span id="sc_unlock_l">{{ tr('card_unlocks', 'Card can be scratched') }}</span>
                                <seg-control v-model="card.unlock" :options="unlockOptions" labelled-by="sc_unlock_l" :disabled="!canEdit" /></div>
                        </template>
                        <h6 class="rw-sub">{{ tr('limits', 'Limits') }}</h6>
                        <div class="rw-row"><label for="sc_exp">{{ tr('card_expiry_days', 'Unscratched cards expire after (days, 0 = never)') }}</label>
                            <input id="sc_exp" type="number" min="0" max="3650" class="form-control rw-num" v-model.number="card.expiry_days" :disabled="!canEdit"></div>
                        <div class="rw-row"><label for="sc_max">{{ tr('max_cards_per_day', 'Max cards per customer per day (0 = no limit)') }}</label>
                            <input id="sc_max" type="number" min="0" class="form-control rw-num" v-model.number="card.max_cards_per_day" :disabled="!canEdit"></div>
                        <div class="rw-row"><label for="sc_budget">{{ tr('daily_wallet_budget', 'Daily wallet budget (0 = no limit)') }}<small>{{ tr('daily_wallet_budget_help', 'When today\'s wallet prizes reach this, the wheel only gives other prizes until tomorrow.') }}</small></label>
                            <input id="sc_budget" type="number" min="0" step="0.01" class="form-control rw-num" v-model.number="card.daily_budget" :disabled="!canEdit"></div>
                    </div>
                    <div v-if="canEdit" class="card-footer d-flex justify-content-end">
                        <b-button type="submit" variant="primary" :disabled="saving"><b-spinner v-if="saving" small /><i v-else class="bi bi-check2"></i> {{ __('save', 'Save') }}</b-button>
                    </div>
                </form>

                <div class="card">
                    <div class="card-header d-flex align-items-center justify-content-between gap-2">
                        <div><h5 class="card-title mb-0">{{ tr('card_rewards', 'Card rewards') }}</h5>
                            <p class="rw-desc">{{ tr('card_rewards_desc_pct', 'Each reward has a chance in %. A recharge card draws from the "Wallet recharge" and "Recharge and order" rewards, an order card from "Place order" and "Recharge and order"; each of the two must add up to 100%. A percentage wallet reward is a share of the recharge or order amount.') }}</p>
                            <p class="rw-pool-totals" v-if="cardRewards.length">
                                <span v-for="p in poolTotals" :key="p.key" :class="p.ok ? 'is-ok' : 'is-bad'">
                                    <i :class="p.ok ? 'bi bi-check-circle' : 'bi bi-exclamation-triangle'" aria-hidden="true"></i>
                                    {{ p.label }}: {{ p.total }}% / 100%
                                </span>
                            </p>
                            <p class="rw-pool-warn" v-if="poolTotals.some(p => !p.ok)">{{ tr('card_chances_not_100', 'Until a card type adds up to 100%, its chances are scaled to 100% when a card is scratched.') }}</p></div>
                        <b-button class="d-inline-flex align-items-center justify-content-center gap-1" v-if="canEdit" size="sm" variant="primary" @click="editCardReward(null)"><i class="bi bi-plus d-inline-flex align-items-center justify-content-center"></i>{{ tr('add', 'Add') }}</b-button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table rw-table mb-0">
                                <thead><tr><th scope="col">{{ tr('title', 'Title') }}</th><th scope="col">{{ tr('for', 'For') }}</th><th scope="col">{{ tr('reward', 'Reward') }}</th><th scope="col" class="text-end">{{ tr('chance', 'Chance') }}</th><th scope="col" class="text-end"><span class="visually-hidden">{{ tr('action', 'Action') }}</span></th></tr></thead>
                                <tbody>
                                    <tr v-for="r in cardRewards" :key="r.id" :class="{ 'is-off': !r.status }">
                                        <td>{{ r.title }}<small v-if="!r.status" class="rw-off">{{ tr('inactive', 'Inactive') }}</small></td>
                                        <td>{{ triggerText(r.trigger) }}</td>
                                        <td>{{ rewardText(r, true) }}</td>
                                        <td class="text-end text-nowrap">{{ pct(r.weight) }}%</td>
                                        <td class="text-end text-nowrap">
                                            <template v-if="canEdit">
                                                <button type="button" class="btn btn-sm rw-icon" :aria-label="tr('edit', 'Edit')" @click="editCardReward(r)"><i class="bi bi-pencil"></i></button>
                                                <button type="button" class="btn btn-sm rw-icon is-danger" :aria-label="tr('delete', 'Delete')" @click="remove('card_rewards', r)"><i class="bi bi-trash"></i></button>
                                            </template>
                                        </td>
                                    </tr>
                                    <tr v-if="!cardRewards.length"><td colspan="5" class="p-0">
                                        <empty-state icon="gift" compact :title="tr('no_card_rewards_yet', 'No card rewards yet')"
                                            :text="tr('scratch_cards_need_rewards', 'Add at least one reward, or every card shows “Better luck next time”.')"
                                            :action-label="canEdit ? tr('add_reward', 'Add reward') : ''" @action="editCardReward(null)" />
                                    </td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- ============ Activity ============ -->
        <div v-else class="card">
            <div class="card-header rw-act-head">
                <div class="rw-seg" role="group" :aria-label="tr('type', 'Type')">
                    <button type="button" :class="{ on: act.type === 'spins' }" :aria-pressed="act.type === 'spins'" @click="act.type = 'spins'; act.status = ''; reloadActivity()">{{ tr('spins', 'Spins') }}</button>
                    <button type="button" :class="{ on: act.type === 'cards' }" :aria-pressed="act.type === 'cards'" @click="act.type = 'cards'; reloadActivity()">{{ tr('scratch_cards', 'Scratch cards') }}</button>
                </div>
                <search-box v-model="act.search" :debounce="300" container-class="rw-search" :placeholder="tr('customer_or_order_id', 'Customer or order ID')" :aria-label="tr('search', 'Search')" @input="reloadActivity" />
                <AppSelect v-if="statusList.length" class="rw-filter" size="sm" v-model="act.status" :allow-empty="false" :aria-label="tr('status', 'Status')" @change="reloadActivity"
                    :options="[{ id: '', name: tr('all_statuses', 'All statuses') }, ...statusList.map(s => ({ id: s, name: statusText(s) }))]" />
            </div>
            <div class="card-body">
                <div v-if="act.loading" class="text-center py-4"><b-spinner small /></div>
                <div v-else class="table-responsive">
                    <table class="table rw-table mb-0">
                        <thead><tr><th scope="col">#</th><th scope="col">{{ tr('customer', 'Customer') }}</th><th scope="col">{{ tr('source', 'Source') }}</th><th scope="col">{{ tr('status', 'Status') }}</th><th scope="col">{{ tr('reward', 'Reward') }}</th><th scope="col">{{ tr('date', 'Date') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="r in act.rows" :key="r.id">
                                <td>{{ r.id }}</td>
                                <td>{{ r.customer || ('#' + r.user_id) }}</td>
                                <td>{{ sourceText(r) }}</td>
                                <td><span class="rw-badge" :class="'is-' + r.status">{{ statusText(r.status) }}</span></td>
                                <td>{{ (act.type === 'spins' ? r.reward_type !== 'none' : r.status === 'used' || r.status === 'scratched') ? (r.title || '') + (r.reward_type === 'wallet' ? ' · ' + money(r.reward_value) : '') : '—' }}</td>
                                <td class="text-nowrap">{{ dateText(r.done_at || r.created_at) }}</td>
                            </tr>
                            <tr v-if="!act.rows.length"><td colspan="6" class="p-0">
                                <empty-state v-if="act.search || act.status" icon="search" compact :title="tr('no_matches', 'No matches')"
                                    :text="tr('try_other_search_or_filters', 'Try another search or filter.')"
                                    :action-label="tr('clear_filters', 'Clear filters')" @action="act.search = ''; act.status = ''; reloadActivity()" />
                                <empty-state v-else icon="clock-history" compact
                                    :title="act.type === 'spins' ? tr('no_spins_yet', 'No spins yet') : tr('no_scratch_cards_yet', 'No scratch cards yet')"
                                    :text="tr('rewards_activity_empty_text', 'Customer spins and scratch cards show here once a campaign or scratch cards are on.')"
                                    :action-label="tr('set_up_rewards', 'Set up rewards')" @action="$router.push(pathOf(act.type === 'spins' ? 'spin' : 'cards'))" />
                            </td></tr>
                        </tbody>
                    </table>
                </div>
                <table-pager v-if="act.total" :current-page="actPage" :per-page="act.limit" :total-rows="act.total" :page-options="pageOptions"
                    @update:current-page="p => { act.offset = (p - 1) * act.limit; loadActivity(); }"
                    @update:per-page="n => { act.limit = Number(n) || 20; reloadActivity(); }" />
            </div>
        </div>

        <!-- Scratch card reward editor -->
        <b-modal v-model="editor.show" :title="editor.title" no-footer no-close-on-backdrop @hidden="editor.row = null">
            <form v-if="editor.row" novalidate @submit.prevent="saveRow">
                <div class="mb-3">
                    <label class="form-label" for="ed_label">{{ tr('title', 'Title') }}</label>
                    <input id="ed_label" class="form-control" maxlength="60" required v-model.trim="editor.row.title">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="ed_trigger">{{ tr('for', 'For') }}</label>
                    <select id="ed_trigger" class="form-select" v-model="editor.row.trigger">
                        <option value="both">{{ triggerText('both') }}</option><option value="recharge">{{ triggerText('recharge') }}</option><option value="order">{{ triggerText('order') }}</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="ed_type">{{ tr('reward', 'Reward') }}</label>
                    <select id="ed_type" class="form-select" v-model="editor.row.reward_type">
                        <option value="wallet">{{ tr('wallet_money', 'Wallet money') }}</option>
                        <option value="promo_code">{{ tr('personal_promo_code', 'Personal promo code') }}</option>
                        <option value="none">{{ tr('better_luck_next_time', 'Better luck next time') }}</option>
                    </select>
                </div>
                <template v-if="editor.row.reward_type !== 'none'">
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="ed_vt">{{ tr('value_type', 'Value type') }}</label>
                            <select id="ed_vt" class="form-select" v-model="editor.row.value_type">
                                <option value="amount">{{ tr('fixed_amount', 'Fixed amount') }}</option>
                                <option value="percentage">{{ tr('percentage', 'Percentage') }}</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="ed_val">{{ editor.row.value_type === 'percentage' ? tr('percent', 'Percent') : tr('amount', 'Amount') }}</label>
                            <input id="ed_val" type="number" min="0" :max="editor.row.value_type === 'percentage' ? 100 : null" step="0.01" class="form-control" v-model.number="editor.row.value" required>
                        </div>
                    </div>
                    <p class="rw-hint" v-if="editor.row.reward_type === 'wallet' && editor.row.value_type === 'percentage'">
                        {{ tr('card_percent_hint', 'A share of the recharge or order amount.') }}</p>
                    <div class="row g-2 mb-3">
                        <div class="col-6" v-if="editor.row.value_type === 'percentage'">
                            <label class="form-label" for="ed_max">{{ tr('maximum_amount', 'Maximum amount (0 = none)') }}</label>
                            <input id="ed_max" type="number" min="0" step="0.01" class="form-control" v-model.number="editor.row.max_amount">
                        </div>
                        <template v-if="editor.row.reward_type === 'promo_code'">
                            <div class="col-6">
                                <label class="form-label" for="ed_minord">{{ tr('minimum_order_amount', 'Minimum order amount') }}</label>
                                <input id="ed_minord" type="number" min="0" step="0.01" class="form-control" v-model.number="editor.row.min_order_amount">
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="ed_valid">{{ tr('code_valid_days', 'Code valid for (days)') }}</label>
                                <input id="ed_valid" type="number" min="1" max="365" class="form-control" v-model.number="editor.row.validity_days">
                            </div>
                        </template>
                    </div>
                </template>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label" for="ed_w">{{ tr('chance_percent', 'Chance (%)') }}</label>
                        <div class="input-group">
                            <input id="ed_w" type="number" min="0" max="100" step="0.01" inputmode="decimal" class="form-control" v-model.number="editor.row.pct" required>
                            <span class="input-group-text">%</span>
                        </div>
                        <small class="rw-hint">{{ editorPoolHint }}</small>
                    </div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input id="ed_status" class="form-check-input" type="checkbox" role="switch" v-model="editor.row.status" :true-value="1" :false-value="0">
                    <label class="form-check-label" for="ed_status">{{ tr('active', 'Active') }}</label>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <b-button variant="outline-secondary" @click="editor.show = false">{{ __('cancel', 'Cancel') }}</b-button>
                    <b-button type="submit" variant="primary" :disabled="saving"><b-spinner v-if="saving" small /> {{ __('save', 'Save') }}</b-button>
                </div>
            </form>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import { h } from 'vue';
import SpinWheelCampaigns from './SpinWheelCampaigns.vue';
import { undoableDelete } from '../../utils/undoDelete';

/* A small segmented control (radio group look) used for payment / unlock choices. */
const SegControl = {
    name: 'SegControl',
    props: { modelValue: String, options: Array, labelledBy: String, disabled: Boolean },
    emits: ['update:modelValue'],
    render() {
        return h('span', { class: 'rw-seg', role: 'radiogroup', 'aria-labelledby': this.labelledBy },
            this.options.map(o => h('button', {
                key: o.value, type: 'button', role: 'radio', 'aria-checked': this.modelValue === o.value ? 'true' : 'false',
                class: { on: this.modelValue === o.value }, disabled: this.disabled,
                onClick: () => this.$emit('update:modelValue', o.value),
            }, o.label)));
    },
};


/** Settings › Rewards is three menu pages (one component): the route's meta.rewardTab picks the section. */
export const REWARD_PAGES = { spin: '/rewards/spin_wheel', cards: '/rewards/scratch_cards', activity: '/rewards/activity' };

export default {
    name: 'Rewards',
    components: { SegControl, SpinWheelCampaigns },
    data() {
        return {
            tab: REWARD_PAGES[this.$route.meta.rewardTab] ? this.$route.meta.rewardTab : 'spin', loaded: false, loadFailed: false, saving: false,
            card: {}, cardRewards: [], stats: {},
            editor: { show: false, kind: 'card_rewards', row: null, title: '' },
            act: { type: 'spins', status: '', search: '', offset: 0, limit: 20, total: 0, rows: [], loading: false },
            pageOptions: [10, 20, 50, 100],
        };
    },
    computed: {
        /** The module picked in the header (every reward setting here is per module; switching reloads the page). */
        moduleName() {
            let list = [];
            try { list = JSON.parse(localStorage.getItem('modules')) || []; } catch (e) { list = []; }
            const id = Number(localStorage.getItem('active_module_id')) || 1;
            const m = list.find(x => Number(x.id) === id) || list.find(x => x.is_default);
            return (m && (m.name || m.title)) || '#' + id;
        },
        canEdit() { return this.$can ? this.$can('manage_rewards') : true; },
        current() { return this.tabs.find(t => t.key === this.tab) || this.tabs[0]; },
        tabs() {
            return [
                { key: 'spin', label: this.tr('spin_the_wheel', 'Spin the wheel'), icon: 'bi bi-bullseye' },
                { key: 'cards', label: this.tr('scratch_cards', 'Scratch cards'), icon: 'bi bi-card-heading' },
                { key: 'activity', label: this.tr('activity', 'Activity'), icon: 'bi bi-clock-history' },
            ];
        },
        paymentOptions() {
            return [{ value: 'both', label: this.tr('cod_and_online', 'COD and online') }, { value: 'cod', label: this.tr('cod_only', 'COD only') }, { value: 'online', label: this.tr('online_only', 'Online only') }];
        },
        unlockOptions() {
            return [{ value: 'delivered', label: this.tr('after_delivery', 'After delivery') }, { value: 'placed', label: this.tr('right_after_order', 'Right after the order') }];
        },
        /** Live totals of the two scratch-card draws (active rewards; "both" counts in each), in %. */
        poolTotals() {
            const sum = t => this.cardRewards.filter(r => Number(r.status) && (r.trigger === t || r.trigger === 'both'))
                .reduce((a, r) => a + Number(r.weight || 0), 0) / 100;
            return [['recharge', this.tr('recharge_cards', 'Recharge cards')], ['order', this.tr('order_cards', 'Order cards')]]
                .filter(([t]) => this.cardRewards.some(r => Number(r.status) && (r.trigger === t || r.trigger === 'both')))
                .map(([key, label]) => { const total = Math.round(sum(key) * 100) / 100; return { key, label, total, ok: Math.abs(total - 100) < 0.001 }; });
        },
        /** In the editor: what is left in each draw this reward belongs to, without this reward. */
        editorPoolHint() {
            const row = this.editor && this.editor.row;
            if (!row) return '';
            const pools = row.trigger === 'both' ? ['recharge', 'order'] : [row.trigger];
            const left = pools.map(t => {
                const others = this.cardRewards.filter(r => r.id !== row.id && Number(r.status) && (r.trigger === t || r.trigger === 'both'))
                    .reduce((a, r) => a + Number(r.weight || 0), 0) / 100;
                return (t === 'recharge' ? this.tr('recharge_cards', 'Recharge cards') : this.tr('order_cards', 'Order cards')) + ': '
                    + (Math.round((100 - others) * 100) / 100) + '% ' + this.tr('chance_room_left', 'free for this reward');
            });
            return this.tr('chance_help', '0 = never picked.') + ' ' + left.join(' · ');
        },
        actPage() { return Math.floor(this.act.offset / this.act.limit) + 1; },
        statusList() { return this.act.type === 'spins' ? ['credited', 'unused', 'used', 'expired', 'no_prize'] : ['available', 'locked', 'scratched', 'expired', 'void']; },
    },
    watch: {
        tab(t) { if (t === 'activity') this.loadActivity(); },
        /** The three menu pages share this component, so moving between them only changes the section. */
        '$route.meta.rewardTab'(t) { if (REWARD_PAGES[t]) this.tab = t; },
    },
    created() {
        this.load();
        if (this.tab === 'activity') this.loadActivity();
    },
    methods: {
        pathOf(tab) { return REWARD_PAGES[tab]; },
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        money(v) { return (this.$currency || '') + (this.$money ? this.$money(v || 0) : Number(v || 0).toFixed(2)); },
        dateText(v) { return window.$dateTime(v); },
        rewardText(r) {
            if (r.reward_type === 'none') return this.tr('better_luck_next_time', 'Better luck next time');
            const v = r.value_type === 'percentage' ? Number(r.value) + '%' + (Number(r.max_amount) > 0 ? ' (' + this.tr('max', 'max') + ' ' + this.money(r.max_amount) + ')' : '') : this.money(r.value);
            return (r.reward_type === 'wallet' ? this.tr('wallet', 'Wallet') : this.tr('promo_code', 'Promo code')) + ' · ' + v;
        },
        pct(w) { return Math.round(Number(w || 0)) / 100; },
        triggerText(t) { return { both: this.tr('recharge_and_order', 'Recharge and order'), recharge: this.tr('wallet_recharge', 'Wallet recharge'), order: this.tr('place_order', 'Place order') }[t] || t; },
        statusText(s) {
            return { available: this.tr('available', 'Available'), locked: this.tr('locked_until_delivery', 'Locked'), used: this.tr('used', 'Used'),
                scratched: this.tr('scratched', 'Scratched'), credited: this.tr('credited', 'Credited'), unused: this.tr('unused', 'Unused'), no_prize: this.tr('no_prize', 'No prize'), expired: this.tr('expired', 'Expired'), void: this.tr('void_order_cancelled', 'Void') }[s] || s;
        },
        sourceText(r) {
            if (this.act.type === 'spins') return r.campaign || this.tr('spin_the_wheel', 'Spin the wheel');
            if (r.source === 'recharge') return this.tr('wallet_recharge', 'Wallet recharge') + (r.source_amount ? ' · ' + this.money(r.source_amount) : '');
            return this.tr('order', 'Order') + ' #' + r.order_id;
        },
        load() {
            this.loadFailed = false;
            axios.get(this.$apiUrl + '/rewards').then(({ data }) => {
                if (data.status !== 1) { this.loadFailed = true; this.showError(data.message); return; }
                const d = data.data;
                this.card = d.scratch_cards; this.cardRewards = d.card_rewards; this.stats = d.stats;
                this.loaded = true;
            }).catch(() => { this.loadFailed = true; this.showError(this.tr('something_went_wrong', 'Something went wrong')); });
        },
        saveSettings(key) {
            this.saving = true;
            axios.post(this.$apiUrl + '/rewards/settings', { key, settings: this.card })
                .then(({ data }) => {
                    if (data.status !== 1) { this.showError(data.message); return; }
                    this.card = data.data;
                    this.showMessage('success', data.message);
                })
                .catch(e => this.showError((e.response && e.response.data && e.response.data.message) || this.tr('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.saving = false; });
        },
        editCardReward(r) {
            this.editor = { show: true, kind: 'card_rewards', title: r ? this.tr('edit_reward', 'Edit reward') : this.tr('add_reward', 'Add reward'),
                row: r ? { ...r, pct: this.pct(r.weight) } : { title: '', trigger: 'both', reward_type: 'wallet', value_type: 'amount', value: 10, max_amount: 0, min_order_amount: 0, validity_days: 7, weight: 0, pct: 0, status: 1 } };
        },
        saveRow() {
            const kind = this.editor.kind;
            const pctVal = Number(this.editor.row.pct);
            if (this.editor.row.pct === '' || !(pctVal >= 0 && pctVal <= 100)) { this.showError(this.tr('chance_between_0_100', 'Each chance must be between 0 and 100%.')); return; }
            // Saved as hundredths of a percent in the existing `weight` field (100 % = 10000); the API is unchanged.
            const { pct, ...row } = this.editor.row;
            row.weight = Math.round(pctVal * 100);
            this.saving = true;
            axios.post(this.$apiUrl + '/rewards/' + kind + '/save', row)
                .then(({ data }) => {
                    if (data.status !== 1) { this.showError(data.message); return; }
                    const list = this.cardRewards;
                    const i = list.findIndex(x => x.id === data.data.id);
                    if (i >= 0) list.splice(i, 1, data.data); else list.push(data.data);
                    this.editor.show = false;
                    this.showMessage('success', data.message);
                })
                .catch(e => this.showError((e.response && e.response.data && e.response.data.message) || this.tr('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.saving = false; });
        },
        // One reward: hidden at once, Undo for a few seconds, then deleted on the server.
        remove(kind, row) {
            const list = this.cardRewards;
            const at = list.findIndex(x => x.id === row.id);
            undoableDelete({
                message: this.tr('reward_deleted', 'Reward deleted'),
                hide: () => { if (at >= 0) list.splice(at, 1); },
                restore: () => { if (!list.some(x => x.id === row.id)) list.splice(Math.min(at < 0 ? list.length : at, list.length), 0, row); },
                commit: () => axios.post(this.$apiUrl + '/rewards/' + kind + '/delete', { id: row.id }),
            });
        },
        // Search, filter, type or page size changed: back to the first page.
        reloadActivity() {
            this.act.offset = 0;
            this.loadActivity();
        },
        loadActivity() {
            this.act.loading = true;
            const req = this.actReq = (this.actReq || 0) + 1;
            axios.get(this.$apiUrl + '/rewards/activity', { params: { type: this.act.type, status: this.act.status || undefined, search: this.act.search || undefined, offset: this.act.offset, limit: this.act.limit } })
                .then(({ data }) => {
                    if (req !== this.actReq) return; // a newer search / page answered first
                    if (data.status === 1) { this.act.rows = data.data.rows; this.act.total = data.data.total; } else this.showError(data.message);
                })
                .catch(() => { if (req === this.actReq) this.showError(this.tr('something_went_wrong', 'Something went wrong')); })
                .finally(() => { if (req === this.actReq) this.act.loading = false; });
        },
    },
};
</script>

<style scoped>
.rw-module { display: flex; align-items: flex-start; gap: 8px; margin: 0 0 12px; padding: 8px 12px; border: 1px solid var(--ui-border); border-radius: 8px;
    background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.85rem; }
.rw-module i { color: var(--theme-primary-500); margin-top: 2px; }
.rw-module b { color: var(--ui-heading); }
.rw-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 14px; }
.rw-stats > div { border: 1px solid var(--ui-border); background: var(--ui-surface); border-radius: var(--ui-radius-sm, 8px); padding: 12px 14px; display: grid; gap: 2px; }
.rw-stats span { color: var(--ui-text-muted); font-size: 0.8rem; }
.rw-stats b { color: var(--ui-heading); font-size: 1.25rem; font-variant-numeric: tabular-nums; }
.rw-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 14px; align-items: start; }
.rw-grid > .card { margin-bottom: 0; }
.rw-desc { color: var(--ui-text-muted); font-size: 0.82rem; margin: 4px 0 0; }
.rw-pool-totals { display: flex; flex-wrap: wrap; gap: 6px 14px; margin: 6px 0 0; font-size: 0.8rem; font-weight: 600; font-variant-numeric: tabular-nums; }
.rw-pool-totals .is-ok { color: var(--theme-success-600, var(--theme-success-500)); }
.rw-pool-totals .is-bad { color: var(--theme-error-500); }
.rw-pool-warn { margin: 2px 0 0; font-size: 0.78rem; color: var(--theme-warning-600, var(--theme-warning-500, #b45309)); }
.rw-row { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 10px 0; border-bottom: 1px solid var(--ui-border); }
.rw-row:last-child { border-bottom: 0; }
.rw-row label, .rw-row > span:first-child { margin: 0; color: var(--ui-text); display: grid; }
.rw-row label b { color: var(--ui-heading); font-weight: 600; }
.rw-row small, .rw-hint { color: var(--ui-text-muted); font-size: 0.78rem; }
.rw-num { width: 130px; flex-shrink: 0; }
.rw-sub { margin: 14px 0 0; padding-top: 12px; border-top: 1px solid var(--ui-border); color: var(--ui-heading); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.03em; }
:deep(.rw-seg) { display: inline-flex; flex-wrap: wrap; border: 1px solid var(--ui-border-strong); border-radius: 8px; overflow: hidden; }
:deep(.rw-seg button) { border: 0; border-inline-start: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); padding: 5px 12px; font-size: 0.82rem; }
:deep(.rw-seg button:first-child) { border-inline-start: 0; }
/* The selected option's frame follows the group's rounded ends (inner radius = 8px - 1px border), also right-to-left. */
:deep(.rw-seg button:first-child) { border-start-start-radius: 7px; border-end-start-radius: 7px; }
:deep(.rw-seg button:last-child) { border-start-end-radius: 7px; border-end-end-radius: 7px; }
:deep(.rw-seg button:hover:not(:disabled):not(.on)) { background: var(--ui-surface-muted); }
:deep(.rw-seg button.on) { background: var(--ui-primary-soft); color: var(--ui-heading); font-weight: 600; box-shadow: inset 0 0 0 1px var(--theme-primary-500); }
:deep(.rw-seg button:disabled) { opacity: 0.6; }
:deep(.rw-seg button:focus-visible) { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
.rw-table th { color: var(--ui-text-muted); font-weight: 600; font-size: 0.8rem; border-color: var(--ui-border); }
.rw-table td { color: var(--ui-text); border-color: var(--ui-border); vertical-align: middle; }
.rw-table tr.is-off td { color: var(--ui-text-muted); }
.rw-swatch { display: inline-block; width: 12px; height: 12px; border-radius: 3px; margin-inline-end: 8px; vertical-align: -1px; box-shadow: 0 0 0 1px var(--ui-border-strong); }
.rw-off { margin-inline-start: 6px; color: var(--ui-text-muted); }
.rw-icon { color: var(--ui-text-muted); border: 1px solid transparent; }
.rw-icon:hover { color: var(--ui-heading); border-color: var(--ui-border); background: var(--ui-surface-muted); }
.rw-icon.is-danger:hover { color: var(--theme-error-600); }
:global(body.theme-dark) .rw-icon.is-danger:hover { color: var(--theme-error-400); }
.rw-act-head { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.rw-filter { width: auto; min-width: 170px; }
.rw-badge { display: inline-block; padding: 1px 9px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; border: 1px solid var(--ui-border-strong); color: var(--ui-text); }
.rw-badge.is-available, .rw-badge.is-unused { border-color: var(--theme-primary-500); color: var(--theme-primary-600); }
.rw-badge.is-used, .rw-badge.is-scratched, .rw-badge.is-credited { border-color: var(--theme-success-500); color: var(--theme-success-700); }
.rw-badge.is-expired, .rw-badge.is-void, .rw-badge.is-no_prize { color: var(--ui-text-muted); }
:global(body.theme-dark) .rw-badge.is-available, :global(body.theme-dark) .rw-badge.is-unused { color: var(--theme-primary-400); border-color: var(--theme-primary-400); }
:global(body.theme-dark) .rw-badge.is-used, :global(body.theme-dark) .rw-badge.is-scratched, :global(body.theme-dark) .rw-badge.is-credited { color: var(--theme-success-400); border-color: var(--theme-success-400); }
/* Search box in the activity header: same width as the status filter */
.rw-act-head :deep(.rw-search) { min-width: 220px; flex: 0 1 280px; }
@media (max-width: 991.98px) { .rw-grid { grid-template-columns: 1fr; } }
@media (max-width: 575.98px) { .rw-row { flex-wrap: wrap; } .rw-num { width: 100%; } }
</style>
