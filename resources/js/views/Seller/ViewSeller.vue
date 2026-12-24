<template>
    <user-view-shell :title="__('seller_details')" :list-route="{ to: { name: 'Sellers' }, label: __('sellers') }"
        :loading="loading" :not-found="!loading && !seller">
        <template #actions>
            <router-link v-if="seller && $can('chat_list')" :to="'/chat?with=seller&id=' + seller.id"
                class="btn btn-figma-filter d-inline-flex align-items-center gap-2"><i class="bi bi-chat-dots"></i> {{ __('chat', 'Chat') }}</router-link>
            <a v-if="seller && seller.store_url" :href="seller.store_url" target="_blank" rel="noopener"
                class="btn btn-figma-filter d-inline-flex align-items-center gap-2"><i class="bi bi-shop"></i> {{ __('view_store') }}</a>
<router-link v-if="seller" :to="{ name: 'SellerInvoiceSettings', params: { id: seller.id } }"
                class="btn btn-figma-filter d-inline-flex align-items-center gap-2"><i class="bi bi-receipt"></i> {{ __('invoice_settings', 'Invoice & Receipt Settings') }}</router-link>
                        <router-link v-if="seller && perm.update" :to="{ name: 'EditSeller', params: { id: seller.id } }"
                class="btn btn-figma-filter d-inline-flex align-items-center gap-2"><i class="bi bi-pencil"></i> {{ __('edit') }}</router-link>
        </template>

        <template v-if="seller">
            <user-profile-header :name="seller.store_name || seller.name" :subtitle="seller.store_name ? seller.name : ''"
                :avatar-url="seller.logo_url || ''" square :status="statusPill" :contacts="contacts" :meta="metaLine" :remark="seller.remark || ''">
                <template #badges>
                    <span v-if="seller.module" class="figma-status-pill bg-primary">{{ seller.module }}</span>
                    <registration-review-badges type="seller" :id="seller.id" autoload :manage="!!perm.update" @changed="loadSummary()" />
                </template>
                <template #aside>
                    <div v-if="perm.update && [1, 3].includes(seller.status)" class="uv-switch" :class="seller.status === 1 ? 'is-on' : 'is-off'">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" :checked="seller.status === 1"
                                :disabled="savingStatus" @change="toggleStatus($event)">
                        </div>
                        <span>{{ seller.status === 1 ? __('active') : __('deactive') }}</span>
                    </div>
                    <div class="uv-chips">
                        <span class="uv-chip">{{ __('commission') }}: <b>{{ seller.commission }}%</b></span>
                        <span class="uv-chip">{{ __('categories') }}: <b>{{ seller.category_access === 'all'
                            ? __('all_categories', 'All categories')
                            : __('n_selected_categories', ':count selected').replace(':count', seller.selected_categories_count || 0) }}</b></span>
                        <span class="uv-chip">{{ __('delivery_fleet') }}: <b>{{ seller.uses_own_fleet ? __('own_fleet') : __('shared_fleet') }}</b></span>
                        <span v-if="seller.require_products_approval" class="uv-chip"><b>{{ __('products_need_approval') }}</b></span>
                    </div>
                    <div class="uv-docs">
                        <template v-for="d in documents" :key="d.key">
                            <a v-if="d.url" :href="d.url" target="_blank" rel="noopener" class="uv-doc" data-preview data-preview-group="seller-documents" :data-preview-name="d.label"><i class="bi bi-file-earmark-text"></i> {{ d.label }}</a>
                            <span v-else class="uv-doc is-missing" aria-disabled="true" :title="__('file_not_available', 'File not available')">
                                <i class="bi bi-file-earmark-x"></i> {{ d.label }}
                                <span class="uv-doc-na">{{ __('file_not_available', 'File not available') }}</span>
                            </span>
                        </template>
                    </div>
                </template>
            </user-profile-header>

            <div v-if="taxLine.length" class="uv-bank">
                <span v-for="t in taxLine" :key="t.key">{{ t.label }}: <b>{{ t.value }}</b></span>
            </div>

            <kpi-tiles :tiles="tiles" />

            <view-tabs v-model="tab" :tabs="tabs" />

            <user-analytics v-if="tab === 'analytics'" :data="analytics" :loading="analyticsLoading" :currency="cur"
                :chart-title="__('sales_last_12_months')" :count-label="__('orders')" :amount-label="__('total_sales')" />

            <api-data-table v-else :key="tab" :url="tabUrl(tab)" :fields="fieldsFor(tab)" :export-name="'seller-' + seller.id + '-' + tab">
                <template #cell(order_number)="{ item }"><table-cell type="order" :value="item.order_number" :id="tab === 'orders' ? item.id : item.order_id" /></template>
                <template #cell(customer_name)="{ item }">
                    <table-cell type="text2" :value="item.customer_name" :sub="tab === 'orders' ? item.items_count + ' ' + __('items') : ''" />
                </template>
                <template #cell(items_preview)="{ item }"><table-cell :value="item.items_preview" clamp /></template>
                <template #cell(final_total)="{ item }"><table-cell type="money" :value="item.final_total" :currency="cur" /></template>
                <template #cell(sub_total)="{ item }"><table-cell type="money" :value="item.sub_total" :currency="cur" /></template>
                <template #cell(balance)="{ item }"><table-cell type="money" :value="item.balance" :currency="cur" /></template>
                <template #cell(cash_received)="{ item }"><table-cell type="money" :value="item.cash_received" :currency="cur" /></template>
                <template #cell(price)="{ item }"><table-cell type="money" :value="item.price" :currency="cur" /></template>
                <template #cell(amount)="{ item }">
                    <table-cell v-if="tab === 'wallet'" type="signed" :value="item.amount" :sign="item.type" :currency="cur" />
                    <table-cell v-else type="money" :value="item.amount" :currency="cur" />
                </template>
                <template #cell(type)="{ item }"><table-cell type="pill" :value="txnPill(item.type)" /></template>
                <template #cell(active_status)="{ item }"><table-cell type="pill" :value="orderPill(item.active_status)" /></template>
                <template #cell(status)="{ item }"><table-cell type="pill" :value="statusFor(item)" /></template>
                <template #cell(is_approved)="{ item }">
                    <table-cell type="pill" :value="Number(item.is_approved) === 1 ? { label: __('approved'), tone: 'success' } : { label: __('pending'), tone: 'warning' }" />
                </template>
                <template #cell(is_online)="{ item }">
                    <table-cell type="pill" :value="Number(item.is_online) === 1 ? { label: __('online'), tone: 'success' } : { label: __('offline'), tone: 'secondary' }" />
                </template>
                <template #cell(product_name)="{ item }">
                    <table-cell type="product" :value="item.product_name" :image="item.image_url || ''"
                        :sub="tab === 'products' ? (item.category_name || '') : (item.variant_name || '')" />
                </template>
                <template #cell(stock)="{ item }"><span :class="stockClass(item.stock)">{{ item.stock === null ? __('unlimited') : item.stock }}</span></template>
                <template #cell(rate)="{ item }"><table-cell type="rating" :value="item.rate" /></template>
                <template #cell(review)="{ item }"><table-cell :value="item.review" clamp /></template>
                <template #cell(reason)="{ item }"><table-cell type="text2" :value="item.reason" :sub="item.remarks || ''" /></template>
                <template #cell(message)="{ item }"><table-cell :value="item.message" clamp /></template>
                <template #cell(name)="{ item }">
                    <router-link :to="{ name: 'ViewDeliveryBoy', params: { id: item.id } }" class="fw-bold">{{ item.name }}</router-link>
                </template>
                <template #cell(created_at)="{ item }"><table-cell type="datetime" :value="item.created_at" /></template>
                <template #cell(date)="{ item }"><table-cell type="datetime" :value="item.date" /></template>
                <template #cell(receipt_url)="{ item }">
                    <a v-if="item.receipt_url" :href="item.receipt_url" target="_blank" rel="noopener" class="figma-action-btn" data-preview :data-preview-name="__('receipt')" :title="__('receipt')"><i class="bi bi-receipt"></i></a>
                    <span v-else>—</span>
                </template>
            </api-data-table>
        </template>
    </user-view-shell>
</template>

<script>
import axios from 'axios';
import UserViewMixin from '../../components/UserView/UserViewMixin.js';
import { accountStatusPill, returnPill, formatDate } from '../../components/UserView/userView.js';
import RegistrationReviewBadges from '../../components/RegistrationReviewBadges.vue';

/** Admin dashboard for one seller: store profile, sales / commission KPIs, orders, products, money, returns, ratings, fleet. */
export default {
    name: 'ViewSeller',
    mixins: [UserViewMixin],
    components: { RegistrationReviewBadges },
    data() {
        return { seller: null, apiBase: '/sellers/view/' };
    },
    computed: {
        statusPill() { return accountStatusPill(this.seller.status); },
        contacts() {
            return [
                { icon: 'bi bi-telephone', text: this.$filters.mobileMask(this.seller.mobile || '') },
                { icon: 'bi bi-envelope', text: this.$filters.emailMask(this.seller.email || '') },
                { icon: 'bi bi-geo-alt', text: [this.seller.city, this.seller.address].filter(Boolean).join(' · ') },
            ];
        },
        metaLine() { return __('joined') + ' ' + formatDate(this.seller.created_at) + ' · ' + __('id') + ' #' + this.seller.id; },
        documents() {
            return [
                { key: 'id', label: __('national_identity_card'), url: this.seller.national_identity_card_url },
                { key: 'addr', label: __('address_proof'), url: this.seller.address_proof_url },
            ];
        },
        taxLine() {
            const s = this.seller;
            return [
                { key: 'tax', label: s.tax_name || __('tax_number'), value: s.tax_number },
                { key: 'pan', label: __('pan_number'), value: s.pan_number },
                { key: 'fssai', label: __('fssai_lic_no'), value: s.fssai_lic_no },
            ].filter(x => x.value);
        },
        tiles() {
            const s = this.stats;
            return [
                { key: 'wallet', label: __('wallet_balance'), value: this.money(s.wallet_balance), icon: 'bi bi-wallet2', tone: 'primary' },
                { key: 'sales', label: __('total_sales'), value: this.money(s.total_sales), icon: 'bi bi-graph-up', tone: 'success' },
                { key: 'commission', label: __('admin_commission'), value: this.money(s.admin_commission), icon: 'bi bi-percent', tone: 'info' },
                { key: 'pending', label: __('pending_withdrawals'), value: this.money(s.pending_withdrawals), icon: 'bi bi-hourglass-split', tone: 'warning' },
                { key: 'orders', label: __('total_orders'), value: s.total_orders || 0, icon: 'bi bi-bag', tone: 'primary' },
                { key: 'delivered', label: __('delivered_orders'), value: s.delivered_orders || 0, icon: 'bi bi-check2-circle', tone: 'success' },
                { key: 'products', label: __('products'), value: (s.products_active || 0) + ' / ' + (s.products_total || 0), sub: __('active') + ' / ' + __('total'), icon: 'bi bi-box-seam', tone: 'info' },
                { key: 'rating', label: __('store_rating'), value: (s.avg_rating || 0) + ' ★', sub: (s.ratings_count || 0) + ' ' + __('ratings'), icon: 'bi bi-star', tone: 'warning' },
            ];
        },
        tabs() {
            const c = this.counts, p = this.perm;
            return [
                { key: 'orders', label: __('orders'), icon: 'bi bi-bag', count: c.orders, hidden: !p.orders },
                { key: 'products', label: __('products'), icon: 'bi bi-box-seam', count: c.products, hidden: !p.products },
                { key: 'wallet', label: __('wallet_transactions'), icon: 'bi bi-wallet2', count: c.wallet, hidden: !p.wallet },
                { key: 'withdrawals', label: __('withdrawal_requests'), icon: 'bi bi-building', count: c.withdrawals, hidden: !p.withdrawals },
                { key: 'returns', label: __('return_requests'), icon: 'bi bi-arrow-counterclockwise', count: c.returns, hidden: !p.returns },
                { key: 'ratings', label: __('ratings_reviews'), icon: 'bi bi-star', count: c.ratings, hidden: !p.ratings },
                { key: 'fleet', label: __('delivery_fleet'), icon: 'bi bi-truck', count: c.fleet, hidden: !p.fleet || (!c.fleet && !this.seller.uses_own_fleet) },
                { key: 'analytics', label: __('analytics'), icon: 'bi bi-bar-chart' },
            ];
        },
    },
    methods: {
        applySummary(d) {
            this.seller = d.profile;
            this.seller.status = Number(this.seller.status);
        },
        statusFor(item) {
            if (this.tab === 'withdrawals') return this.withdrawalPill(item.status);
            if (this.tab === 'returns') return returnPill(item.status);
            if (this.tab === 'fleet') return accountStatusPill(item.status);
            if (this.tab === 'products' || this.tab === 'ratings') {
                return Number(item.status) === 1 ? { label: __('active'), tone: 'success' } : { label: __('deactive'), tone: 'secondary' };
            }
            return this.genericStatus(item.status);
        },
        stockClass(stock) {
            if (stock === null) return 'text-success fw-bold';
            return Number(stock) <= 0 ? 'text-danger fw-bold' : (Number(stock) < 10 ? 'text-warning fw-bold' : 'fw-bold');
        },
        fieldsFor(tab) {
            const F = (key, label, extra = {}) => ({ key, label: __(label), ...extra });
            const statusCol = F('status', 'status', { exportValue: r => this.statusFor(r).label });
            switch (tab) {
                case 'orders': return [F('order_number', 'order_id'), F('customer_name', 'customer'), F('items_preview', 'items'),
                    F('final_total', 'seller_amount'), F('payment_method', 'payment_method'),
                    F('active_status', 'status', { exportValue: r => this.orderPill(r.active_status).label }), F('created_at', 'date')];
                case 'products': return [F('id', 'id'), F('product_name', 'product'), F('price', 'price'), F('stock', 'stock'),
                    F('variants', 'variants'), statusCol, F('is_approved', 'approval', { exportValue: r => (Number(r.is_approved) === 1 ? __('approved') : __('pending')) })];
                case 'wallet': return [F('id', 'id'), F('order_number', 'order_id'), F('type', 'type'), F('amount', 'amount'),
                    F('message', 'message'), F('date', 'date')];
                case 'withdrawals': return [F('id', 'id'), F('amount', 'amount'), statusCol, F('message', 'message'), F('remark', 'remark'),
                    F('receipt_url', 'receipt', { export: false }), F('created_at', 'date')];
                case 'returns': return [F('id', 'id'), F('order_number', 'order_id'), F('product_name', 'product'), F('quantity', 'quantity'),
                    F('sub_total', 'amount'), F('customer_name', 'customer'), F('reason', 'reason'), statusCol, F('created_at', 'date')];
                case 'ratings': return [F('product_name', 'product'), F('customer_name', 'customer'), F('rate', 'rating'), F('review', 'review'),
                    statusCol, F('created_at', 'date')];
                case 'fleet': return [F('id', 'id'), F('name', 'name'), F('mobile', 'mobile'), F('city', 'city'), F('is_online', 'online'),
                    F('balance', 'wallet_balance'), F('cash_received', 'cash_in_hand'), statusCol];
            }
            return [];
        },
        toggleStatus(e) {
            const target = e.target;
            const next = target.checked ? 1 : 3;
            this.confirmStatus(next === 1 ? __('activate_this_seller') : __('deactivate_this_seller')).then(ok => {
                if (!ok) { target.checked = this.seller.status === 1; return; }
                this.savingStatus = true;
                axios.post(this.$apiUrl + '/sellers/update_status', { id: this.seller.id, status: next, remark: '' }).then(res => {
                    if (res.data.status === 1) { this.seller.status = next; this.showMessage('success', res.data.message); }
                    else { target.checked = this.seller.status === 1; this.showError(res.data.message); }
                }).catch(() => { target.checked = this.seller.status === 1; this.showError(__('something_went_wrong')); })
                    .finally(() => { this.savingStatus = false; });
            });
        },
    },
};
</script>

<style scoped src="../../components/UserView/userView.css"></style>
