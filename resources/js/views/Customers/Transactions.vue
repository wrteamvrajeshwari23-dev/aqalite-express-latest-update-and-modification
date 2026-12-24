<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('transactions_list')" />
            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                <search-box v-model="filter" @input="onSearch" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <export-csv-button path="/exports/transactions" :params="() => ({ search: filter })" filename="transactions.csv" />
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="getTransactions()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <data-table :items="transactions" :fields="fields" :filter="filter" server-search
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc"
                                :sort-direction="sortDirection" :busy="isLoading" :total-rows="totalRows"
                                v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions">

                                <template #empty>
                                    <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                        :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getTransactions()" />
                                    <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                        :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                    <empty-state v-else icon="receipt" compact :title="__('no_data_found', 'No data found')" />
                                </template>
                                <template #head(amount)="row">
                                    {{ __('amount') }} ({{ $currency }})
                                </template>
                                <template #cell(txn_id)="row">
                                    <span class="small text-muted text-break">{{ row.item.txn_id }}</span>
                                </template>
                                <template #cell(transaction_date)="row">
                                    <span class="text-nowrap">{{ $dateTime(row.item.transaction_date) }}</span>
                                </template>
                                <template #cell(status)="row">
                                    <span v-if="row.item.status" class="figma-status-pill text-capitalize"
                                        :class="['success', 'settlement', 'capture', 'paid', 'completed'].includes(String(row.item.status).toLowerCase()) ? 'bg-success'
                                            : (['pending', 'awaiting_payment', 'processing'].includes(String(row.item.status).toLowerCase()) ? 'bg-warning'
                                            : (['failed', 'failure', 'cancel', 'cancelled', 'canceled', 'deny', 'expire', 'refund'].includes(String(row.item.status).toLowerCase()) ? 'bg-danger' : 'bg-info'))">
                                        {{ row.item.status }}
                                    </span>
                                </template>
                            </data-table>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
<script>
export default {
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), sortable: true },
                { key: 'order_id', label: __('order_id'), sortable: true },
                { key: 'type', label: __('type'), sortable: true },
                { key: 'txn_id', label: __('txn_id'), sortable: true },
                { key: 'amount', label: __('amount'), sortable: true, formatter: (v) => window.$money(v) },
                { key: 'message', label: __('message'), sortable: true },
                { key: 'transaction_date', label: __('transaction_date'), sortable: true },
                { key: 'status', label: __('status'), sortable: true }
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
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            transactions: [],
            loadError: false,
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
            this.getTransactions();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getTransactions();
            }
        },
    },
    created: function () {
        this.getTransactions();
    },
    methods: {
        // ADMIN-160: search runs on the server over all pages (the count follows it); a new search starts at page 1
        onSearch() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getTransactions();
        },
        getTransactions() {
            this.isLoading = true;
            this.loadError = false;
            const search = (this.filter || '').toString().trim() || undefined;
            axios.get(this.$apiUrl + '/transactions', { params: { limit: this.perPage, page: this.currentPage, search } })
                .then((response) => {
                    this.isLoading = false
                    this.transactions = response.data.data;
                    this.totalRows = response.data.total
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.transactions = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
    }
};
</script>
