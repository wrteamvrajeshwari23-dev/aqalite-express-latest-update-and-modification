<template>
    <user-view-shell :title="__('delivery_boy_details')" :list-route="{ to: { name: 'DeliveryBoys' }, label: __('delivery_boys') }"
        :loading="loading" :not-found="!loading && !boy">
        <template #actions>
            <button v-if="boy && $can('cash_collection_create')" type="button" class="btn btn-figma-filter d-inline-flex align-items-center gap-2"
                :disabled="!(Number(stats.cash_in_hand) > 0)" @click="collectOpen = true"
                :title="Number(stats.cash_in_hand) > 0 ? '' : __('no_cash_to_collect', 'This delivery boy holds no cash.')">
                <i class="bi bi-cash-stack"></i> {{ __('collect_cash', 'Collect cash') }}</button>
            <button v-if="boy && $can('fund_transfers_create')" type="button" class="btn btn-figma-filter d-inline-flex align-items-center gap-2"
                :disabled="!(Number(stats.wallet_balance) > 0)" @click="payOpen = true"
                :title="Number(stats.wallet_balance) > 0 ? '' : __('no_balance_to_pay', 'This delivery boy has no balance to pay.')">
                <i class="bi bi-wallet2"></i> {{ __('pay_balance', 'Pay balance') }}</button>
            <router-link v-if="boy && $can('chat_list')" :to="'/chat?with=delivery_boy&id=' + boy.id"
                class="btn btn-figma-filter d-inline-flex align-items-center gap-2"><i class="bi bi-chat-dots"></i> {{ __('chat', 'Chat') }}</router-link>
            <router-link v-if="boy && perm.update" :to="{ name: 'EditDeliveryBoy', params: { id: boy.id } }"
                class="btn btn-figma-filter d-inline-flex align-items-center gap-2"><i class="bi bi-pencil"></i> {{ __('edit') }}</router-link>
        </template>

        <template v-if="boy">
            <user-profile-header :name="boy.name" :status="statusPill" :contacts="contacts" :meta="metaLine" :remark="boy.remark || ''"
                :subtitle="boy.owner_seller ? __('fleet_of') + ' ' + boy.owner_seller.store_name : ''">
                <template #badges>
                    <span class="figma-status-pill" :class="boy.is_online ? 'bg-success' : 'bg-secondary'">
                        <i class="bi bi-circle-fill" style="font-size:.5rem"></i> {{ boy.is_online ? __('on_duty', 'On Duty') : __('off_duty', 'Off Duty') }}
                    </span>
                    <registration-review-badges type="delivery_boy" :id="boy.id" autoload :manage="!!perm.update" @changed="loadSummary()" />
                </template>
                <template #aside>
                    <div v-if="perm.update" class="uv-switch" :class="boy.status === 1 ? 'is-on' : 'is-off'">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" :checked="boy.status === 1"
                                :disabled="savingStatus" @change="toggleStatus($event)">
                        </div>
                        <span>{{ boy.status === 1 ? __('active') : __('deactive') }}</span>
                    </div>
                    <div class="uv-chips">
                        <span class="uv-chip">{{ __('bonus_type') }}: <b>{{ boy.bonus_type === 1 ? __('commission') : __('fixed_or_salaried') }}</b></span>
                        <span v-if="boy.bonus_type === 1" class="uv-chip">{{ __('bonus') }}: <b>{{ boy.bonus_percentage }}%</b></span>
                        <span v-if="boy.bonus_type === 1 && (boy.bonus_min_amount || boy.bonus_max_amount)" class="uv-chip">
                            {{ __('min') }}/{{ __('max') }}: <b>{{ money(boy.bonus_min_amount) }} – {{ money(boy.bonus_max_amount) }}</b></span>
                    </div>
                    <div class="uv-docs">
                        <template v-for="d in documents" :key="d.key">
                            <a v-if="d.url" :href="d.url" target="_blank" rel="noopener" class="uv-doc" data-preview data-preview-group="delivery-boy-documents" :data-preview-name="d.label"><i class="bi bi-file-earmark-text"></i> {{ d.label }}</a>
                            <span v-else class="uv-doc is-missing" aria-disabled="true" :title="__('file_not_available', 'File not available')">
                                <i class="bi bi-file-earmark-x"></i> {{ d.label }}
                                <span class="uv-doc-na">{{ __('file_not_available', 'File not available') }}</span>
                            </span>
                        </template>
                    </div>
                </template>
            </user-profile-header>

            <div v-if="bankLine.length" class="uv-bank">
                <span v-for="b in bankLine" :key="b.key">{{ b.label }}: <b>{{ b.value }}</b></span>
            </div>

            <kpi-tiles :tiles="tiles" />

            <div class="uv-counters">
                <div class="uv-counter"><span><i class="bi bi-truck"></i>{{ __('remaining_to_deliver') }}</span><b>{{ stats.remaining_to_deliver || 0 }}</b></div>
                <div class="uv-counter"><span><i class="bi bi-check2-circle"></i>{{ __('delivered') }}</span><b>{{ stats.delivered || 0 }}</b></div>
                <div class="uv-counter"><span><i class="bi bi-arrow-counterclockwise"></i>{{ __('returns_completed') }}</span><b>{{ stats.returns_completed || 0 }} / {{ stats.returns_assigned || 0 }}</b></div>
            </div>

            <view-tabs v-model="tab" :tabs="tabs" />

            <api-data-table :key="tab" :url="tabUrl(tab)" :fields="fieldsFor(tab)" :export-name="'delivery-boy-' + boy.id + '-' + tab">
                <template #cell(order_number)="{ item }"><table-cell type="order" :value="item.order_number" :id="tab === 'orders' ? item.id : item.order_id" /></template>
                <template #cell(type)="{ item }"><table-cell type="pill" :value="typePill(item.type)" /></template>
                <template #cell(amount)="{ item }">
                    <table-cell v-if="tab === 'settlements'" type="signed" :value="item.amount" :sign="item.type" :currency="cur" />
                    <table-cell v-else type="money" :value="item.amount" :currency="cur" />
                </template>
                <template #cell(closing_balance)="{ item }"><table-cell type="money" :value="item.closing_balance" :currency="cur" /></template>
                <template #cell(final_total)="{ item }"><table-cell type="money" :value="item.final_total" :currency="cur" /></template>
                <template #cell(delivery_boy_bonus_amount)="{ item }"><table-cell type="money" :value="item.delivery_boy_bonus_amount" :currency="cur" /></template>
                <template #cell(status)="{ item }">
                    <table-cell type="pill" :value="tab === 'withdrawals' ? withdrawalPill(item.status) : genericStatus(item.status)" />
                </template>
                <template #cell(active_status)="{ item }"><table-cell type="pill" :value="orderPill(item.active_status)" /></template>
                <template #cell(message)="{ item }"><table-cell :value="item.message" clamp /></template>
                <template #cell(customer_name)="{ item }"><table-cell type="text2" :value="item.customer_name" :sub="item.items_count + ' ' + __('items')" /></template>
                <template #cell(created_at)="{ item }"><table-cell type="datetime" :value="item.created_at" /></template>
                <template #cell(date)="{ item }"><table-cell type="datetime" :value="item.date" /></template>
                <template #cell(paid_on)="{ item }"><table-cell type="date" :value="item.paid_on" /></template>
                <template #cell(receipt_url)="{ item }">
                    <a v-if="item.receipt_url" :href="item.receipt_url" target="_blank" rel="noopener" class="figma-action-btn" data-preview :data-preview-name="__('receipt')" :title="__('receipt')"><i class="bi bi-receipt"></i></a>
                    <span v-else>—</span>
                </template>
            </api-data-table>
        </template>

        <!-- Collect cash / Pay balance with this rider pre-selected -->
        <cash-collect-dialog v-if="collectOpen && boy" :rider="riderForDialog" :delivery-boys="[]" @modalClose="collectOpen = false" />
        <pay-balance-dialog v-if="payOpen && boy" :rider="riderForDialog" :delivery-boys="[]" @modalClose="payOpen = false" />
    </user-view-shell>
</template>

<script>
import axios from 'axios';
import UserViewMixin from '../../components/UserView/UserViewMixin.js';
import { accountStatusPill, txnTypePill, formatDate } from '../../components/UserView/userView.js';
import RegistrationReviewBadges from '../../components/RegistrationReviewBadges.vue';
import CashCollectDialog from './CashCollection/Edit.vue';
import PayBalanceDialog from './FundTransfers/Edit.vue';

/** Admin dashboard for one delivery boy: profile, earnings / cash KPIs, workload and money history. */
export default {
    name: 'ViewDeliveryBoy',
    mixins: [UserViewMixin],
    components: { RegistrationReviewBadges, CashCollectDialog, PayBalanceDialog },
    data() {
        return { boy: null, apiBase: '/delivery_boys/view/', collectOpen: false, payOpen: false };
    },
    created() {
        this.$eventBus.$on('transactionsSaved', this.onMoneySaved);
        this.$eventBus.$on('fundTransfersSaved', this.onMoneySaved);
    },
    beforeUnmount() {
        this.$eventBus.$off('transactionsSaved', this.onMoneySaved);
        this.$eventBus.$off('fundTransfersSaved', this.onMoneySaved);
    },
    computed: {
        // The rider as the Collect cash / Pay balance dialogs expect it (amounts from the loaded stats).
        riderForDialog() {
            return { id: this.boy.id, name: this.boy.name, mobile: this.boy.mobile,
                cash_received: this.stats.cash_in_hand || 0, balance: this.stats.wallet_balance || 0 };
        },
        statusPill() { return accountStatusPill(this.boy.status); },
        contacts() {
            const cities = (this.boy.cities && this.boy.cities.length) ? this.boy.cities.join(', ') : this.boy.city;
            return [
                { icon: 'bi bi-telephone', text: this.$filters.mobileMask(this.boy.mobile || '') },
                { icon: 'bi bi-envelope', text: this.$filters.emailMask(this.boy.email || '') },
                { icon: 'bi bi-geo-alt', text: cities || '' },
                { icon: 'bi bi-calendar-event', text: this.boy.dob ? formatDate(this.boy.dob) : '' },
            ];
        },
        metaLine() { return __('joined') + ' ' + formatDate(this.boy.created_at) + ' · ' + __('id') + ' #' + this.boy.id; },
        documents() {
            return [
                { key: 'dl', label: __('driving_license'), url: this.boy.driving_license_url },
                { key: 'id', label: __('national_identity_card'), url: this.boy.national_identity_card_url },
            ];
        },
        bankLine() {
            const b = this.boy.bank || {};
            return [
                { key: 'bank', label: __('bank_name'), value: b.bank_name },
                { key: 'holder', label: __('account_name'), value: b.account_name },
                { key: 'acc', label: __('account_number'), value: b.account_number },
                { key: 'ifsc', label: __('ifsc_code'), value: b.ifsc },
            ].filter(x => x.value);
        },
        tiles() {
            const s = this.stats;
            return [
                { key: 'bal', label: __('wallet_balance'), value: this.money(s.wallet_balance), sub: __('pending') + ': ' + this.money(s.pending_withdrawals), icon: 'bi bi-wallet2', tone: 'primary' },
                { key: 'earned', label: __('total_earned'), value: this.money(s.total_earned), sub: __('salary') + ': ' + this.money(s.salary_total), icon: 'bi bi-graph-up', tone: 'success' },
                { key: 'withdrawn', label: __('total_withdrawn'), value: this.money(s.total_withdrawn), icon: 'bi bi-building', tone: 'info' },
                { key: 'cash', label: __('cash_in_hand'), value: this.money(s.cash_in_hand), sub: __('collected') + ': ' + this.money(s.cash_collected), icon: 'bi bi-cash', tone: 'warning', formatter: (v) => window.$money(v) },
                { key: 'deposited', label: __('cash_deposited'), value: this.money(s.cash_deposited), icon: 'bi bi-box-arrow-in-down', tone: 'secondary' },
            ];
        },
        tabs() {
            const c = this.counts, p = this.perm;
            return [
                { key: 'settlements', label: __('settlement_history'), icon: 'bi bi-arrow-left-right', count: c.settlements, hidden: !p.settlements },
                { key: 'cash', label: __('cash_collection'), icon: 'bi bi-cash-stack', count: c.cash, hidden: !p.cash, formatter: (v) => window.$money(v) },
                { key: 'withdrawals', label: __('withdrawal_requests'), icon: 'bi bi-building', count: c.withdrawals, hidden: !p.withdrawals },
                { key: 'salary', label: __('salary_transactions'), icon: 'bi bi-calendar2-check', count: c.salary, hidden: !p.salary, formatter: (v) => window.$money(v) },
                { key: 'orders', label: __('orders'), icon: 'bi bi-bag', count: c.orders, hidden: !p.orders },
            ];
        },
    },
    methods: {
        applySummary(d) {
            this.boy = d.profile;
            this.boy.status = Number(this.boy.status);
        },
        typePill(type) {
            if (type === 'COD') return { label: __('cash_collected'), tone: 'warning' };
            if (type === 'delivery_boy_cash_collection') return { label: __('cash_deposited'), tone: 'success' };
            return txnTypePill(type);
        },
        fieldsFor(tab) {
            const F = (key, label, extra = {}) => ({ key, label: __(label), ...extra });
            switch (tab) {
                case 'settlements': return [F('id', 'id'), F('type', 'type'), F('amount', 'amount'), F('closing_balance', 'closing_balance'),
                    F('message', 'message'), F('created_at', 'date')];
                case 'cash': return [F('id', 'id'), F('order_number', 'order_id'), F('type', 'type'), F('amount', 'amount'),
                    F('message', 'message'), F('date', 'date')];
                case 'withdrawals': return [F('id', 'id'), F('amount', 'amount'), F('status', 'status', { exportValue: r => this.withdrawalPill(r.status).label }),
                    F('message', 'message'), F('remark', 'remark'), F('receipt_url', 'receipt', { export: false }), F('created_at', 'date')];
                case 'salary': return [F('id', 'id'), F('amount', 'amount'), F('message', 'message'), F('paid_on', 'paid_on')];
                case 'orders': return [F('order_number', 'order_id'), F('customer_name', 'customer'), F('final_total', 'amount'),
                    F('delivery_boy_bonus_amount', 'bonus'), F('payment_method', 'payment_method'),
                    F('active_status', 'status', { exportValue: r => this.orderPill(r.active_status).label }), F('created_at', 'date')];
            }
            return [];
        },
        onMoneySaved(message) {
            this.showMessage('success', message);
            this.loadSummary();
        },
        // Deactivating: say what the rider still has open (orders to deliver, cash in hand), with a link to the orders.
        confirmDeactivate() {
            const open = Number(this.stats.remaining_to_deliver) || 0;
            const cash = Number(this.stats.cash_in_hand) || 0;
            const esc = (v) => { const d = document.createElement('div'); d.textContent = v ?? ''; return d.innerHTML; };
            const lines = [];
            if (open > 0) lines.push(esc(__('rider_has_open_orders', 'Orders still to deliver: :count').replace(':count', open)));
            if (cash > 0) lines.push(esc(__('rider_holds_cash', 'Cash in hand: :amount').replace(':amount', this.money(cash))));
            let html = '<p class="mb-2">' + esc(__('deactivate_this_delivery_boy')) + '</p>';
            if (lines.length) {
                html += '<ul class="text-start mb-2">' + lines.map(l => '<li>' + l + '</li>').join('') + '</ul>';
            }
            if (open > 0 && this.perm.orders) {
                html += '<button type="button" class="btn btn-link p-0" data-rider-orders>' + esc(__('view_rider_orders', 'View this delivery boy\'s orders')) + '</button>';
            }
            return this.$swal.fire({
                title: __('are_you_sure'),
                html,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: __('deactivate', 'Deactivate'),
                cancelButtonText: __('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-error-500)',
                didOpen: (popup) => {
                    const link = popup.querySelector('[data-rider-orders]');
                    if (link) link.addEventListener('click', () => { this.tab = 'orders'; this.$swal.close(); });
                },
            }).then(r => !!(r && r.isConfirmed));
        },
        toggleStatus(e) {
            const target = e.target;
            const next = target.checked ? 1 : 3;
            (next === 1 ? this.confirmStatus(__('activate_this_delivery_boy')) : this.confirmDeactivate()).then(ok => {
                if (!ok) { target.checked = this.boy.status === 1; return; }
                this.savingStatus = true;
                axios.post(this.$apiUrl + '/delivery_boys/update-status', { id: this.boy.id, status: next }).then(res => {
                    if (res.data.status === 1) { this.boy.status = next; this.showMessage('success', res.data.message); }
                    else { target.checked = this.boy.status === 1; this.showError(res.data.message); }
                }).catch(() => { target.checked = this.boy.status === 1; this.showError(__('something_went_wrong')); })
                    .finally(() => { this.savingStatus = false; });
            });
        },
    },
};
</script>

<style scoped src="../../components/UserView/userView.css"></style>
