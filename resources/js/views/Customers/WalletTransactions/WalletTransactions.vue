<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('manage_customer_wallet')" />
            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                <!-- searches every page on the server (id, customer, type, amount, transaction id, message) -->
                                <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <ExportMenu :load="exportData" filename="customer_wallet_transactions" :title="__('manage_customer_wallet')"
                                    :disabled="!totalRows" />
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getWalletTransactions()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh" aria-hidden="true"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="create_new = true">
                                    <i class="fa fa-plus" aria-hidden="true"></i>
                                    <span>{{ __('add_transactions') }}</span>
                                </button>
                            </div>
                        </div>
                            <data-table :items="walletTransactions" :fields="fields" :total-rows="totalRows"
                                v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions"
                                :filter="filter" server-search :filter-included-fields="filterOn"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection" :busy="isLoading">

                                <template #empty>
                                    <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                        :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getWalletTransactions()" />
                                    <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                        :text="__('no_matches_text', 'Nothing matches your search or filters.')"
                                        :action-label="__('clear_filters', 'Clear filters')" @action="filter = ''; onFilterChange()" />
                                    <empty-state v-else icon="wallet2" compact :title="__('no_wallet_transactions_yet', 'No wallet transactions yet')"
                                        :text="__('no_customer_wallet_transactions_text', 'Wallet top-ups, refunds, cashback and adjustments appear here.')"
                                        :action-label="__('add_transactions')" @action="create_new = true" />
                                </template>


                                <template #head(amount)="row">
                                    {{ __('amount') }} ({{ $currency }})
                                </template>

                                <template #cell(amount)="row">
                                    {{ $formatAmount(row.item.amount) }}
                                </template>

                                <template #cell(type)="row">
                                    <span v-if="row.item.type === 'credit'" class="figma-status-pill bg-success">{{ __('credit')
                                        }}</span>
                                    <span v-else class="figma-status-pill bg-danger">{{ __('debit') }}</span>
                                </template>

                                <template #cell(transaction_date)="row">
                                    {{ $dateTime(row.item.transaction_date) }}
                                </template>
                                <template #cell(updated_at)="row">
                                    {{ $dateTime(row.item.updated_at) }}
                                </template>

                            </data-table>
                    </div>
                </div>
            </section>
        </div>
        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>
<script>
import EditRecord from './Edit';
import ExportMenu from '../../../components/ExportMenu.vue';
import { loadPagedRows } from '../../../utils/pagedRows';

export default {
    components: {
        'app-edit-record': EditRecord,
        ExportMenu,
    },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'user_id', label: __('user_id'), sortable: true },
                { key: 'name', label: __('user_name'), sortable: true },
                { key: 'type', label: __('type'), sortable: true },
                { key: 'payment_type', label: __('payment_type'), sortable: true },
                { key: 'txn_id', label: __('txn_id'), sortable: true },
                { key: 'amount', label: __('amount'), sortable: true },
                { key: 'message', label: __('message'), sortable: true },
                { key: 'transaction_date', label: __('transaction_date'), sortable: true },
                { key: 'updated_at', label: __('last_updated'), sortable: true }
            ],
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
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

            walletTransactions: [],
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
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },
    watch: {
        currentPage() {
            this.getWalletTransactions();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getWalletTransactions();
            }
        },
    },
    created: function () {
        this.$eventBus.$on('walletTransactionsSaved', this.onSaved);
        this.getWalletTransactions();
    },
    beforeUnmount() {
        this.$eventBus.$off('walletTransactionsSaved', this.onSaved);
    },
    methods: {
        // A new search starts again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getWalletTransactions();
            }
        },
        onSaved(message) {
            this.showMessage("success", message);
            this.getWalletTransactions();
            this.create_new = null;
        },
        getWalletTransactions() {
            this.isLoading = true;
            this.loadError = false;
            axios.get(this.$apiUrl + '/wallet_transactions', { params: { limit: this.perPage, page: this.currentPage, filter: this.filter || undefined } })
                .then((response) => {
                    const data = (response.data && response.data.data) || {};
                    this.walletTransactions = data.walletTransactions || [];
                    this.totalRows = Number(response.data.total) || 0;
                })
                .catch((error) => {
                    this.walletTransactions = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                })
                .finally(() => { this.isLoading = false; });
        },
        // Every transaction matching the search (paged requests of 200)
        async exportData() {
            const rows = await loadPagedRows(async ({ limit, page }) => {
                const { data } = await axios.get(this.$apiUrl + '/wallet_transactions', { params: { limit, page, filter: this.filter || undefined } });
                return { rows: (data && data.data && data.data.walletTransactions) || [], total: data && data.total };
            });
            const cols = this.fields;
            return {
                columns: cols.map(f => (f.key === 'amount' ? f.label + ' (' + this.$currency + ')' : f.label)),
                rows: rows.map(r => cols.map(f => {
                    if (f.key === 'amount') return this.$money(r.amount);
                    if (f.key === 'type') return r.type === 'credit' ? this.__('credit') : this.__('debit');
                    return r[f.key] ?? '';
                })),
            };
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
        },
    }
};
</script>
