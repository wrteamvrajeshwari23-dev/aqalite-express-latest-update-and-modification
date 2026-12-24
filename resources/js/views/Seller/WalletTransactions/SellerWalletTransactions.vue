<template>
    <div>
        <page-header :title="__('wallet_transactions')" spacing="mb-4"
            :home-to="isSellerRoute ? '/seller/dashboard' : '/dashboard'"
            :crumbs="isSellerRoute ? [] : [{ label: __('sellers'), to: '/sellers' }]" />
        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <!-- the API searches every page (product, message, amount, seller, ids, date, credit / debit) -->
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <ExportMenu :load="exportData" filename="seller_wallet_transactions" :title="__('wallet_transactions')"
                                :disabled="!totalRows" />

                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="getWalletTransactions()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh" aria-hidden="true"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="create_new = true"
                                v-if="login_user && login_user.role && (login_user.role.name === 'Super Admin' || login_user.role.name === 'Admin')">
                                <i class="fa fa-plus"></i>
                                <span>{{ __('add_transactions') }}</span>
                            </button>
                        </div>
                    </div>
                        <data-table :total-rows="totalRows" v-model:current-page="currentPage" @update:current-page="getWalletTransactions()"
                            v-model:per-page="perPage" :page-options="pageOptions" :items="walletTransactions" :fields="visibleFields"
                            :filter="filter" server-search :busy="isLoading">

                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getWalletTransactions()" />
                                <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="filter = ''; onFilterChange()">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else icon="wallet2" compact :title="__('no_wallet_transactions_yet', 'No wallet transactions yet')"
                                    :text="__('no_seller_wallet_transactions_text', 'Order earnings, withdrawals and adjustments appear here.')" />
                            </template>

                            <template #head(amount)>
                                {{ __('amount') }} ({{ $currency }})
                            </template>

                            <template #cell(order_id)="row">
                                <router-link v-if="orderRoute(row.item.order_id)" :to="orderRoute(row.item.order_id)">#{{ row.item.order_id }}</router-link>
                                <span v-else>-</span>
                            </template>



                            <template #cell(type)="row">
                                <span class="badge text-capitalize" :class="getTypeBadgeClass(row.item.type)">
                                    {{ row.item.type }}
                                </span>
                            </template>

                            <template #cell(module_name)="row">
                                <span class="badge text-capitalize" :class="row.item.module_id === 2 ? 'bg-info' : 'bg-primary'">
                                    {{ row.item.module_name || __('grocery', 'Grocery') }}
                                </span>
                            </template>

                            <template #cell(status)="row">
                                <span class="badge" :class="getStatusBadgeClass(row.item.status)">
                                    {{ row.item.status === 1 ? __('active') : __('deactive') }}
                                </span>
                            </template>

                            <template #cell(created_at)="row">
                                {{ row.item.created_at }}
                            </template>
                            <template #cell(amount)="row">
                                {{ $money(row.item.amount) }}
                            </template>
                            <template #cell(actions)="row">
                                <div class="d-flex gap-2 justify-content-center">
                                    <button type="button" class="figma-action-btn" @click="row.toggleDetails" v-b-tooltip.hover
                                        :title="__('view')" :aria-label="__('view')" :aria-expanded="row.detailsShowing ? 'true' : 'false'">
                                        <base-icon v-if="row.detailsShowing" name="Eye" hoverName="Type=Hover (1)"
                                            width="24" height="24" />
                                        <base-icon v-else name="Eye" hoverName="Type=Hover (1)" width="24"
                                            height="24" />
                                    </button>
                                </div>
                            </template>

                            <template #row-details="row">
                                <b-card no-body class="p-3 p-md-4 txn-details mb-0">
                                    <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                                        <h6 class="mb-0 font-weight-bold"><i class="fa fa-file-text-o me-1 text-primary"></i> {{
                                            __('transaction_details') }}</h6>
                                    </div>

                                    <div class="row g-4 text-break">
                                        <!-- Column 1: IDs -->
                                        <div class="col-md-3">
                                            <div class="mb-3">
                                                <label class="text-muted small text-uppercase fw-bold d-block">{{
                                                    __('id') }}</label>
                                                <span class="fs-6">#{{ row.item.id }}</span>
                                            </div>
                                            <div class="mb-3">
                                                <label class="text-muted small text-uppercase fw-bold d-block">{{
                                                    __('order_id') }}</label>
                                                <router-link v-if="orderRoute(row.item.order_id)" class="fs-6" :to="orderRoute(row.item.order_id)">#{{ row.item.order_id }}</router-link>
                                                <span v-else class="fs-6">-</span>
                                            </div>
                                            <div v-if="!isSellerRoute" class="mb-3">
                                                <label class="text-muted small text-uppercase fw-bold d-block">{{
                                                    __('seller_id') }}</label>
                                                <span class="fs-6">{{ row.item.seller_id }}</span>
                                            </div>
                                            <div class="mb-0">
                                                <label class="text-muted small text-uppercase fw-bold d-block">{{
                                                    __('module') }}</label>
                                                <span class="fs-6">{{ row.item.module_name || __('grocery', 'Grocery') }}</span>
                                            </div>
                                        </div>

                                        <!-- Column 2: Item Info -->
                                        <div class="col-md-5">
                                            <div class="mb-0">
                                                <label class="text-muted small text-uppercase fw-bold d-block">{{
                                                    __('product') }}</label>
                                                <span class="fs-6">{{ row.item.product_name }}</span>
                                            </div>
                                        </div>

                                        <!-- Column 3: Financials & Status -->
                                        <div class="col-md-4">
                                            <div class="mb-3">
                                                <label class="text-muted small text-uppercase fw-bold d-block">{{
                                                    __('amount') }}</label>
                                                <span class="fs-6 fw-bold">{{ $currency }}{{ $money(row.item.amount) }}</span>
                                            </div>
                                            <div class="mb-3">
                                                <label class="text-muted small text-uppercase fw-bold d-block">{{
                                                    __('type') }}</label>
                                                <span class="fs-6 text-capitalize">{{ row.item.type }}</span>
                                            </div>
                                            <div class="mb-0">
                                                <label class="text-muted small text-uppercase fw-bold d-block">{{
                                                    __('status') }}</label>
                                                <span class="fs-6">{{ row.item.status === 1 ? __('active') :
                                                    __('deactive') }}</span>
                                            </div>
                                        </div>

                                        <!-- Message Row -->
                                        <div
                                            class="col-12 mt-3">
                                            <div class="txn-message">
                                            <label class="text-muted small text-uppercase fw-bold d-block mb-1">{{
                                                __('message') }}</label>
                                            <p class="mb-0 text-dark fs-6 white-space-pre-wrap">{{ row.item.message }}
                                            </p>
                                            </div>
                                        </div>
                                    </div>
                                </b-card>
                            </template>

                        </data-table>
                </div>
            </div>
        </section>
        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record" :sellers="sellers"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>
<script>
import EditRecord from './Edit';
import Auth from '../../../Auth.js';
import ExportMenu from '../../../components/ExportMenu.vue';
import { loadPagedRows } from '../../../utils/pagedRows';

export default {
    components: {
        'app-edit-record': EditRecord,
        ExportMenu,
    },

    data: function () {
        return {
            // Server-paged, newest first; the API cannot sort by column, so column sorting (visible page only) is off.
            fields: [
                { key: 'id', label: __('id') },
                { key: 'seller_id', label: __('seller_id') },
                { key: 'name', label: __('seller_name') },
                { key: 'module_name', label: __('module') },
                { key: 'order_id', label: __('order_id') },
                { key: 'order_item_id', label: __('order_item_id') },
                { key: 'product_name', label: __('product_name') },
                { key: 'type', label: __('type') },
                { key: 'amount', label: __('amount') },
                { key: 'status', label: __('status') },
                { key: 'created_at', label: __('date') },
                { key: 'actions', label: __('actions'), class: 'text-center' },
            ],
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage || 5,
            pageOptions: this.$pageOptions || [5, 10, 20, 50],
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            page: 1,

            isLoading: false,
            loadError: false,
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            create_new: null,
            edit_record: null,

            sellers: null,
            walletTransactions: [],
            login_user: Auth.user,
            currentLanguageId: null,
            activeLanguages: []
        }
    },
    computed: {
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        // A seller only sees their own rows: the seller id / name columns say nothing there
        visibleFields() {
            return this.isSellerRoute ? this.fields.filter(f => !['seller_id', 'name'].includes(f.key)) : this.fields;
        },
        isSellerRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/seller/');
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
    },
    created: function () {
        this.$eventBus.$on('sellerWalletTransactionsSaved', this.onSaved);
        this.fetchActiveLanguages().then(() => {
            this.getWalletTransactions();
        });
    },
    beforeUnmount() {
        this.$eventBus.$off('sellerWalletTransactionsSaved', this.onSaved);
    },
    watch: {
        perPage() {
            // the page buttons already reload on change (@input) - only reload here when the page stays 1
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getWalletTransactions();
            }
        }
    },
    methods: {
        onSaved(message) {
            this.showMessage("success", message);
            this.getWalletTransactions();
            this.create_new = null;
        },
        // Search starts again from page 1 (the page buttons reload on their own)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            }
            this.getWalletTransactions();
        },
        // The order page of this panel (manual adjustments have no order)
        orderRoute(orderId) {
            if (!orderId || orderId === '-' || Number(orderId) <= 0) return null;
            return { name: this.isSellerRoute ? 'SellerViewOrder' : 'ViewOrder', params: { id: orderId } };
        },
        // Every row matching the search (paged requests of 200)
        async exportData() {
            const rows = await loadPagedRows(async ({ limit, offset }) => {
                const { data } = await axios.get(this.$apiUrl + '/seller_wallet_transactions', { params: { limit, offset, search: this.filter || undefined } });
                const d = data && data.data;
                return { rows: Array.isArray(d) ? d : ((d && d.walletTransactions) || []), total: data && data.total };
            });
            const cols = this.visibleFields.filter(f => f.key !== 'actions');
            return {
                columns: cols.map(f => (f.key === 'amount' ? f.label + ' (' + this.$currency + ')' : f.label)),
                rows: rows.map(r => cols.map(f => {
                    if (f.key === 'status') return Number(r.status) === 1 ? this.__('active') : this.__('deactive');
                    if (f.key === 'amount') return this.$money(r.amount);
                    if (f.key === 'name') return this.getTranslatedName(r);
                    return r[f.key] ?? '';
                })),
            };
        },
        async fetchActiveLanguages() {
            try {
                const res = await axios.get(this.$apiUrl + '/active_languages');
                if (res.data.status === 1 && Array.isArray(res.data.data)) {
                    this.activeLanguages = res.data.data;
                    const appLocale = window.appLocale || 'en';
                    const currentLang = this.activeLanguages.find(
                        l => l.code === appLocale
                    );
                    if (currentLang) {
                        this.currentLanguageId = currentLang.id;
                    } else {
                        const def = this.activeLanguages.find(l => l.is_default === 1);
                        if (def) this.currentLanguageId = def.id;
                    }
                }
            } catch (e) {
                // names then show in the default language; the list still loads
            }
        },
        getTranslatedName(item) {
            if (!this.currentLanguageId) {
                return item.name || '';
            }
            if (item.translations && Array.isArray(item.translations)) {
                const translation = item.translations.find(
                    t => t.language_id === this.currentLanguageId
                );
                if (translation && translation.name && translation.name.trim() !== '') {
                    return translation.name;
                }
            }
            return item.name || '';
        },
        getWalletTransactions() {
            this.isLoading = true;
            this.loadError = false;
            axios.get(this.$apiUrl + '/seller_wallet_transactions', {
                params: {
                    limit: this.perPage,
                    offset: (this.currentPage - 1) * this.perPage,
                    search: this.filter || undefined,
                }
            })
                .then((response) => {
                    this.isLoading = false;
                    if (Array.isArray(response.data.data)) {
                        this.walletTransactions = response.data.data;
                    } else if (response.data.data) {
                        this.walletTransactions = response.data.data.walletTransactions || [];
                        this.sellers = response.data.data.sellers || [];
                    } else {
                        this.walletTransactions = [];
                    }
                    this.totalRows = Number(response.data.total) || 0;
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.walletTransactions = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
        getTypeBadgeClass(type) {
            if (!type) {
                return 'bg-secondary';
            }
            const normalized = String(type).toLowerCase();

            if (['credit', 'add', 'added', 'receive', 'received'].includes(normalized)) {
                return 'bg-success';
            }
            if (['debit', 'deduct', 'deducted', 'withdraw', 'payout'].includes(normalized)) {
                return 'bg-danger';
            }

            return 'bg-secondary';
        },
        getStatusBadgeClass(status) {
            return status === 1 ? 'bg-success' : 'bg-danger';
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
        },
    }
};
</script>

<style scoped>
/* Expanded transaction details inside the table */
.txn-details {
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    box-shadow: none;
    text-align: start;
}

.txn-details label {
    font-size: 11px;
    letter-spacing: 0.04em;
}

.txn-details .fs-6 {
    font-size: 13px !important; /* compact detail values (Bootstrap .fs-6 is !important) */
}

.txn-message {
    padding: 12px 14px;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
}
</style>
