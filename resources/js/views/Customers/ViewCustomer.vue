<template>
    <user-view-shell :title="__('customer_details')" :list-route="{ to: { name: 'Customers' }, label: __('customers') }"
        :loading="loading" :not-found="!loading && !user" module-filter v-model:module="moduleId">
        <template #actions>
            <button v-if="user && $can('manage_customer_wallet')" type="button" class="btn btn-figma-filter d-inline-flex align-items-center gap-2"
                @click="walletOpen = true"><i class="bi bi-wallet2"></i> {{ __('adjust_wallet', 'Adjust wallet') }}</button>
            <router-link v-if="user && $can('chat_list')" :to="'/chat?with=customer&id=' + user.id"
                class="btn btn-figma-filter d-inline-flex align-items-center gap-2"><i class="bi bi-chat-dots"></i> {{ __('chat', 'Chat') }}</router-link>
        </template>
        <template v-if="user">
            <user-profile-header :name="user.name" :avatar-url="user.profile_url || ''" :status="statusPill"
                :contacts="contacts" :meta="metaLine">
                <template #aside>
                    <div v-if="perm.update" class="uv-switch" :class="user.status === 1 ? 'is-on' : 'is-off'">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" :checked="user.status === 1"
                                :disabled="savingStatus" @change="toggleStatus($event)">
                        </div>
                        <span>{{ user.status === 1 ? __('active') : __('deactive') }}</span>
                    </div>
                    <div class="uv-aside-line"><i class="bi bi-person-badge"></i> {{ __('login_type') }}: <b>{{ user.type || '—' }}</b></div>
                    <div v-if="user.referral_code" class="uv-aside-line"><i class="bi bi-gift"></i> {{ __('referral_code') }}: <b>{{ user.referral_code }}</b></div>
                    <template v-if="business">
                        <div class="uv-aside-line"><i class="bi bi-building"></i> {{ __('legal_company_name', 'Legal company name') }}: <b>{{ business.legal_name }}</b></div>
                        <div class="uv-aside-line"><i class="bi bi-receipt"></i> {{ businessLabel }}: <b>{{ business.tax_id }}</b></div>
                    </template>
                </template>
            </user-profile-header>

            <kpi-tiles :tiles="tiles" />

            <view-tabs v-model="tab" :tabs="tabs" />

            <user-analytics v-if="tab === 'analytics'" :data="analytics" :loading="analyticsLoading" :currency="cur"
                :chart-title="__('spend_last_12_months')" :count-label="__('orders')" :amount-label="__('total_spent')" />

            <div v-else-if="tab === 'addresses'" class="uv-addresses">
                <api-data-table :url="tabUrl('addresses')" :fields="addressFields" export-name="customer-addresses">
                    <template #cell(type)="{ item }">
                        <span class="figma-status-pill bg-info">{{ item.type || '—' }}</span>
                        <span v-if="Number(item.is_default) === 1" class="figma-status-pill bg-primary ms-1">{{ __('default') }}</span>
                    </template>
                    <template #cell(address)="{ item }">
                        <table-cell type="text2" :value="fullAddress(item)" :sub="item.name + ' · ' + (item.mobile || '')" />
                    </template>
                    <template #cell(map)="{ item }">
                        <a v-if="item.latitude && item.longitude" :href="`https://www.openstreetmap.org/?mlat=${item.latitude}&mlon=${item.longitude}#map=17/${item.latitude}/${item.longitude}`"
                            target="_blank" rel="noopener" class="figma-action-btn" v-b-tooltip.hover :title="__('view_on_map')"><i class="bi bi-geo-alt"></i></a>
                    </template>
                </api-data-table>
            </div>

            <api-data-table v-else :key="tab + '-' + reloadKey" :url="tabUrl(tab)" :fields="fieldsFor(tab)" :params="tabParams"
                :export-name="'customer-' + user.id + '-' + tab">
                <template #cell(order_number)="{ item }"><table-cell type="order" :value="item.order_number" :id="tab === 'orders' ? item.id : item.order_id" /></template>
                <template #cell(items_preview)="{ item }"><table-cell type="text2" :value="item.items_preview" :sub="item.items_count + ' ' + __('items')" clamp /></template>
                <template #cell(final_total)="{ item }"><table-cell type="money" :value="item.final_total" :currency="cur" /></template>
                <template #cell(active_status)="{ item }"><table-cell type="pill" :value="orderPill(item.active_status)" /></template>
                <template #cell(created_at)="{ item }"><table-cell type="datetime" :value="item.created_at" /></template>
                <template #cell(date)="{ item }"><table-cell type="datetime" :value="item.date" /></template>
                <template #cell(amount)="{ item }">
                    <table-cell v-if="tab === 'wallet'" type="signed" :value="item.amount" :sign="item.type" :currency="cur" />
                    <table-cell v-else type="money" :value="item.amount" :currency="cur" />
                </template>
                <template #cell(type)="{ item }"><table-cell type="pill" :value="tab === 'wallet' ? txnPill(item.type) : { label: item.type, tone: 'info' }" /></template>
                <template #cell(status)="{ item }"><table-cell type="pill" :value="genericStatus(item.status)" /></template>
                <template #cell(message)="{ item }"><table-cell :value="item.message" clamp /></template>
                <template #cell(product_name)="{ item }"><table-cell type="product" :value="item.product_name" :image="item.image_url || ''" :sub="item.seller_name || ''" /></template>
                <template #cell(price)="{ item }"><table-cell type="money" :value="item.discounted_price || item.price" :currency="cur" /></template>
                <template #cell(stock)="{ item }"><span :class="stockClass(item.stock)">{{ item.stock === null ? __('unlimited') : item.stock }}</span></template>
                <template #cell(description)="{ item }"><table-cell type="text2" :value="item.description" :sub="item.product_name || ''" /></template>
            </api-data-table>

            <!-- Credit / debit this customer's wallet (same dialog and API as Manage Customer Wallet) -->
            <wallet-edit v-if="walletOpen" :record="null" :customer="walletCustomer" @modalClose="walletOpen = false" />
        </template>
    </user-view-shell>
</template>

<script>
import axios from 'axios';
import UserViewMixin from '../../components/UserView/UserViewMixin.js';
import { customerStatusPill, formatDate } from '../../components/UserView/userView.js';
import WalletEdit from './WalletTransactions/Edit.vue';

/** Admin dashboard for one customer: profile, KPIs, orders / addresses / analytics / money / cart / favourites. */
export default {
    name: 'ViewCustomer',
    mixins: [UserViewMixin],
    components: { WalletEdit },
    data() {
        return { user: null, business: null, businessLabel: 'GSTIN', apiBase: '/customers/view/', walletOpen: false, reloadKey: 0 };
    },
    created() {
        this.$eventBus.$on('walletTransactionsSaved', this.onWalletSaved);
    },
    beforeUnmount() {
        this.$eventBus.$off('walletTransactionsSaved', this.onWalletSaved);
    },
    computed: {
        // The customer picked in the wallet dialog (it cannot be changed there)
        walletCustomer() {
            const u = this.user || {};
            const balance = u.balance !== undefined && u.balance !== null ? u.balance : this.stats.wallet_balance;
            return { id: u.id, name: u.name, mobile: u.mobile, email: u.email, balance };
        },
        statusPill() { return customerStatusPill(this.user.status); },
        contacts() {
            return [
                { icon: 'bi bi-telephone', text: [this.user.country_code, this.$filters.mobileMask(this.user.mobile || '')].filter(Boolean).join(' ') },
                { icon: 'bi bi-envelope', text: this.$filters.emailMask(this.user.email || '') },
            ];
        },
        metaLine() { return __('customer_since') + ' ' + formatDate(this.user.created_at) + ' · ' + __('id') + ' #' + this.user.id; },
        tiles() {
            const s = this.stats;
            return [
                { key: 'orders', label: __('total_orders'), value: s.total_orders || 0, icon: 'bi bi-bag', tone: 'primary' },
                { key: 'delivered', label: __('delivered'), value: s.delivered || 0, icon: 'bi bi-check2-circle', tone: 'success' },
                { key: 'spent', label: __('total_spent'), value: this.money(s.total_spent), icon: 'bi bi-cash-stack', tone: 'warning' },
                { key: 'avg', label: __('avg_order_value'), value: this.money(s.avg_order_value), icon: 'bi bi-calculator', tone: 'info' },
                { key: 'wallet', label: __('wallet_balance'), value: this.money(s.wallet_balance), icon: 'bi bi-wallet2', tone: 'success' },
                { key: 'last', label: __('last_order'), value: s.last_order_at ? formatDate(s.last_order_at) : '—', icon: 'bi bi-clock-history', tone: 'secondary', small: true },
            ];
        },
        tabs() {
            const c = this.counts, p = this.perm;
            return [
                { key: 'orders', label: __('orders'), icon: 'bi bi-bag', count: c.orders, hidden: !p.orders },
                { key: 'addresses', label: __('addresses'), icon: 'bi bi-geo-alt', count: c.addresses },
                { key: 'analytics', label: __('analytics'), icon: 'bi bi-bar-chart', hidden: !p.orders },
                { key: 'transactions', label: __('order_transactions'), icon: 'bi bi-receipt', count: c.transactions, hidden: !p.transactions },
                { key: 'wallet', label: __('wallet_transactions'), icon: 'bi bi-wallet2', count: c.wallet, hidden: !p.wallet },
                { key: 'cart', label: __('cart_items'), icon: 'bi bi-cart3', count: c.cart },
                { key: 'favourites', label: __('favourites'), icon: 'bi bi-heart', count: c.favourites, hidden: !p.favourites },
                { key: 'requests', label: __('product_requests'), icon: 'bi bi-bell', count: c.requests },
            ];
        },
        addressFields() {
            return [
                { key: 'type', label: __('type') },
                { key: 'address', label: __('address'), exportValue: r => this.fullAddress(r) },
                { key: 'city', label: __('city') },
                { key: 'pincode', label: __('pincode') },
                { key: 'map', label: '', export: false },
            ];
        },
    },
    methods: {
        onWalletSaved(message) {
            if (!this.walletOpen) return; // saved from another page
            this.walletOpen = false;
            this.showMessage('success', message);
            this.reloadKey++;
            this.loadSummary();
        },
        applySummary(d) {
            this.user = d.user;
            this.business = d.business_details || null;
            this.businessLabel = d.business_tax_id_label || 'GSTIN';
            this.user.status = Number(this.user.status);
        },
        fieldsFor(tab) {
            const F = (key, label, extra = {}) => ({ key, label: __(label), ...extra });
            switch (tab) {
                case 'orders': return [F('order_number', 'order_id'), F('items_preview', 'items'), F('module_name', 'module'),
                    F('final_total', 'amount'), F('payment_method', 'payment_method'), F('active_status', 'status', { exportValue: r => this.orderPill(r.active_status).label }), F('created_at', 'date')];
                case 'transactions': return [F('order_number', 'order_id'), F('txn_id', 'transaction_id'), F('type', 'payment_method'),
                    F('amount', 'amount'), F('status', 'status'), F('message', 'message'), F('date', 'date')];
                case 'wallet': return [F('id', 'id'), F('order_number', 'order_id'), F('type', 'type'), F('amount', 'amount'),
                    F('message', 'message'), F('date', 'date')];
                case 'cart': return [F('product_name', 'product'), F('measurement', 'variant'), F('qty', 'quantity'), F('price', 'price'),
                    F('stock', 'stock'), F('created_at', 'added_on')];
                case 'favourites': return [F('product_name', 'product'), F('price', 'price'), F('stock', 'stock'), F('created_at', 'added_on')];
                case 'requests': return [F('id', 'id'), F('description', 'request'), F('status', 'status'), F('admin_notes', 'admin_notes'), F('created_at', 'date')];
            }
            return [];
        },
        fullAddress(a) {
            return [a.house_no, a.address, a.landmark, a.area, a.city, a.state, a.country].filter(Boolean).join(', ') + (a.pincode ? ' - ' + a.pincode : '');
        },
        stockClass(stock) {
            if (stock === null) return 'text-success fw-bold';
            return Number(stock) <= 0 ? 'text-danger fw-bold' : (Number(stock) < 10 ? 'text-warning fw-bold' : 'fw-bold');
        },
        toggleStatus(e) {
            const target = e.target;
            const next = target.checked ? 1 : 0;
            this.confirmStatus(next === 1 ? __('activate_this_customer') : __('deactivate_this_customer')).then(ok => {
                if (!ok) { target.checked = this.user.status === 1; return; }
                this.savingStatus = true;
                axios.post(this.$apiUrl + '/customers/change', { id: this.user.id }).then(res => {
                    if (res.data.status === 1) { this.user.status = next; this.showMessage('success', res.data.message); }
                    else { target.checked = this.user.status === 1; this.showError(res.data.message); }
                }).catch(() => { target.checked = this.user.status === 1; this.showError(__('something_went_wrong')); })
                    .finally(() => { this.savingStatus = false; });
            });
        },
    },
};
</script>

<style scoped src="../../components/UserView/userView.css"></style>
