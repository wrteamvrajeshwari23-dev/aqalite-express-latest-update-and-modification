<template>
    <div>
        <page-header :title="isAdminPanel ? __('withdrawal_requests') : __('manage_withdrawal_requests')" :home-to="panelPath('/dashboard')"
            :spacing="isAdminPanel ? 'mb-4' : 'mb-2'" />
        <section class="section">
            <!-- Seller / delivery boy: their own wallet balance and the request buttons -->
            <withdrawal-balance-card v-if="!isAdminPanel" class="mb-3" :balance="balance" :loading="balanceLoading"
                :can-request="panelCan(null, 'seller_withdrawal_create')" @request="openForm" />

            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                        </div>
                        <div class="d-flex gap-2 align-items-center flex-wrap wr-actions">
                            <button v-if="isAdminPanel" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                <base-icon name="Funnel" width="24" height="24" useCurrentColor />
                                <span>{{ __('filters', 'Filters') }}</span>
                            </button>
                            <ExportMenu v-if="isAdminPanel" :load="exportData" filename="withdrawal_requests" :title="__('withdrawal_requests')"
                                :disabled="!totalRows" />
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getRecords()"
                                v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                        </div>
                    </div>

                    <b-collapse v-if="isAdminPanel" v-model="showFilters">
                        <div class="figma-filter-section">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('filter_by_role') }}</label>
                                        <AppSelect v-model="type" :placeholder="__('all_roles', 'All roles')" :searchable="false" :allow-empty="false" @change="onFilterChange"
                                            :options="[{ id: '', name: __('all_roles') }, { id: 'seller', name: __('seller') }, { id: 'delivery_boy', name: __('delivery_boy') }]" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </b-collapse>

                    <!-- Status quick filter (sent to the API); pending first, as those need a decision -->
                    <div class="wr-chips-row">
                        <status-filter-chips v-model="status" :label="__('filter_by_status')" @change="onFilterChange" :options="statusChipOptions" />
                    </div>

                    <bulk-action-bar v-if="canBulk" :count="selected.length" @clear="selected = []">
                        <button type="button" class="btn btn-outline-danger" :disabled="bulkBusy" @click="bulkReject">
                            <i class="bi bi-x-circle"></i> {{ __('reject', 'Reject') }}
                        </button>
                        <span class="wr-bulk-note">{{ __('withdrawal_bulk_approve_note', 'Approve one at a time: each approval needs its payment receipt.') }}</span>
                    </bulk-action-bar>

                        <data-table hide-footer :items="withdrawalRequests" :fields="visibleFields"
                             :filter="filter" server-search
                            v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection" :busy="isLoading">

                            <template #head(select)>
                                <input type="checkbox" class="form-check-input" :checked="pageAllSelected" :disabled="!pagePendingIds.length"
                                    :aria-label="__('select_all', 'Select all')"
                                    @change="selected = togglePage(selected, pagePendingIds, $event.target.checked)">
                            </template>
                            <template #cell(select)="row">
                                <input v-if="Number(row.item.status) === 0" type="checkbox" class="form-check-input" v-model="selected"
                                    :value="row.item.id" :aria-label="__('select', 'Select')">
                            </template>
                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                                <empty-state v-else-if="filtersActive" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else-if="isAdminPanel && status === '0'" icon="check2-circle" compact :title="__('no_pending_withdrawal_requests', 'No pending withdrawal requests')"
                                    :text="__('no_pending_withdrawal_requests_text', 'Nothing is waiting for a decision. Pick All to see past requests.')" />
                                <empty-state v-else-if="isAdminPanel" icon="wallet2" compact :title="__('no_withdrawal_requests_yet', 'No withdrawal requests')"
                                    :text="__('no_withdrawal_requests_text', 'Payout requests from sellers and delivery boys appear here.')" />
                                <empty-state v-else icon="wallet2" compact :title="__('no_withdrawal_requests_yet', 'No withdrawal requests')"
                                    :text="__('no_own_withdrawal_requests_text', 'Your payout requests and their status appear here.')" />
                            </template>

                            <template #head(amount)="row">
                                {{ __('amount') + ' (' + $currency + ')' }}
                            </template>

                            <template #cell(status)="row">
                                <span :class="[isAdminPanel ? 'badge' : 'figma-status-pill', statusClass(row.item.status)]">{{ statusText(row.item.status) }}</span>
                            </template>
                            <template #cell(receipt_image)="row">
                                <receipt-thumb :url="row.item.receipt_image_url" :size="isAdminPanel ? 44 : undefined" :name="__('receipt_image') + ' #' + row.item.id" />
                            </template>
                            <template #cell(message)="row">
                                <expandable-text :text="row.item.message" />
                            </template>
                            <template #cell(remark)="row">
                                <expandable-text :text="row.item.remark" />
                            </template>
                            <template #cell(created_at)="row">
                                {{ $dateTime(row.item.created_at) }}
                            </template>
                            <template #cell(actions)="row">
                                <!-- only pending requests can be decided; approved / rejected ones open read-only -->
                                <row-actions center :can-edit="$can('withdrawal_request_update') && Number(row.item.status) === 0"
                                    :can-view="Number(row.item.status) !== 0 || !$can('withdrawal_request_update')"
                                    :can-delete="$can('withdrawal_request_delete') && Number(row.item.status) === 0"
                                    @view="openRecord(row.item, true)" @edit="openRecord(row.item, false)" @delete="deleteWithdrawalRequests(row.item)" />
                            </template>

                        </data-table>

                </div>
                <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                    :total-rows="totalRowsFilter" :page-options="pageOptions" />

            </div>
        </section>
        <!-- Admin: approve / reject (or view) a request -->
        <app-edit-record v-if="isAdminPanel && (create_new || edit_record)" :record="edit_record" :read-only="viewOnly" @modalClose="hideModal()"></app-edit-record>
        <!-- Seller / delivery boy: request a withdrawal from their own wallet -->
        <withdrawal-request-modal v-if="!isAdminPanel && create_new" :type="panel"
            :title-key="pick({ admin: 'withdrawal_request', seller: 'withdraw_request', delivery_boy: 'withdrawal_request' })"
            :balance="balance" :prefill-amount="prefillAmount" @saved="onSaved" @modalClose="hideModal()" />
    </div>
</template>
<script>
import EditRecord from './Edit';
import PanelContext from '../../mixins/PanelContext';
import WithdrawalRequestModal from '../../components/WithdrawalRequestModal.vue';
import WithdrawalBalanceCard from '../../components/Finance/WithdrawalBalanceCard.vue';
import ExportMenu from '../../components/ExportMenu.vue';
import ExpandableText from '../../components/ExpandableText.vue';
import ReceiptThumb from '../../components/ReceiptThumb.vue';
import StatusFilterChips from '../../components/Orders/StatusFilterChips.vue';
import { runBulk, togglePage } from '../../utils/panelBulk';
import { undoableDelete } from '../../utils/undoDelete';

/**
 * Withdrawal requests, one page for every panel (PanelContext):
 *   admin         every request; approve / reject (Edit.vue), bulk reject, delete, role filter, export   $apiUrl
 *   seller        own requests, balance card, "Request withdrawal" (seller_withdrawal_create)           $apiUrl
 *   delivery boy  own requests, balance card, "Request withdrawal"                                       $deliveryBoyApiUrl
 * Each panel calls the same list endpoint and params as before (seller / delivery boy: status, search, limit, offset).
 */
export default {
    mixins: [PanelContext],
    components: {
        'app-edit-record': EditRecord,
        WithdrawalRequestModal,
        WithdrawalBalanceCard,
        ExportMenu,
        ExpandableText,
        ReceiptThumb,
        StatusFilterChips,
    },
    data: function () {
        return {
            // The API pages on the server, newest first, and cannot sort by column: column sorting only re-ordered the
            // visible page, so it is off.
            fields: [
                { key: 'id', label: __('id'), thClass: 'text-nowrap' },
                { key: 'type', label: __('type'), thClass: 'text-nowrap' },
                { key: 'name', label: __('name'), thClass: 'text-nowrap' },
                { key: 'amount', label: __('amount'), thClass: 'text-nowrap', formatter: (v) => window.$money(v) },
                { key: 'message', label: __('message'), thClass: 'text-nowrap' },
                { key: 'status', label: __('status'), thClass: 'text-nowrap' },
                { key: 'remark', label: __('remark'), thClass: 'text-nowrap' },
                { key: 'receipt_image', label: __('receipt_image'), class: 'text-center', thClass: 'text-nowrap' },
                { key: 'created_at', label: __('date'), thClass: 'text-nowrap' },
                { key: 'actions', label: __('actions'), thClass: 'text-nowrap', class: 'text-center' }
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
            create_new: null,
            edit_record: null,
            withdrawalRequests: [],
            // admin: pending first (those wait for a decision); seller / delivery boy: all their own requests
            status: this.$route && /^\/(seller|delivery_boy)(\/|$)/.test(this.$route.path) ? "" : "0",
            viewOnly: false,
            loadError: false,
            remark: "",
            type: "",
            showFilters: false,
            selected: [],
            bulkBusy: false,
            // seller / delivery boy wallet (the list API returns the available balance)
            balance: 0,
            balanceLoading: true,
            prefillAmount: null,
        }
    },
    computed: {
        canBulk() {
            return this.isAdminPanel && this.$can('withdrawal_request_update');
        },
        visibleFields() {
            // seller: own requests only, so no type / name columns (the delivery boy page always showed them)
            const hidden = this.pick({ admin: [], seller: ['type', 'name', 'actions'], delivery_boy: ['actions'] });
            const fields = this.fields.filter(f => !hidden.includes(f.key));
            return this.canBulk ? [{ key: 'select', label: '', class: 'text-center' }, ...fields] : fields;
        },
        listUrl() {
            return this.pick({ admin: this.$apiUrl, seller: this.$apiUrl, delivery_boy: this.$deliveryBoyApiUrl }) + '/withdrawal_requests/get';
        },
        // Only pending requests can be rejected, so only they get a checkbox.
        pagePendingIds() {
            return (this.withdrawalRequests || []).filter(r => Number(r.status) === 0).map(r => r.id);
        },
        pageAllSelected() {
            return this.pagePendingIds.length > 0 && this.pagePendingIds.every(id => this.selected.includes(id));
        },
        // admin: the status chips are not "filters" (an empty pending list says so itself); own lists: any status counts
        filtersActive() {
            return !!(this.filter || (this.isAdminPanel ? this.type !== '' : this.status !== ''));
        },
        statusChipOptions() {
            return [
                { value: '0', label: this.__('pending'), tone: 'warn' },
                { value: '1', label: this.__('approved'), tone: 'success' },
                { value: '2', label: this.__('rejected'), tone: 'error' },
                { value: '', label: this.__('all', 'All') },
            ];
        },
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        filteredWithdrawRequests: function () {
            const query = this.filter ? this.filter.toLowerCase() : '';
            return this.withdrawalRequests.filter(request => {
                return (
                    (request.type && request.type.toLowerCase().includes(query)) ||
                    (request.remark && request.remark.toLowerCase().includes(query))
                );
            });
        },
        totalRowsFilter: function () {
            // the API returns one page, so the row count comes from the server
            return this.totalRows;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRowsFilter);
        }
    },
    created: function () {
        this.$eventBus.$on('withdrawalRequestSaved', this.onSaved);
        this.getRecords();
    },
    beforeUnmount() {
        this.$eventBus.$off('withdrawalRequestSaved', this.onSaved);
    },
    watch: {
        currentPage() {
            this.getRecords();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        },
    },
    methods: {
        togglePage,
        onSaved(message) {
            this.showMessage("success", message);
            this.getRecords();
            this.create_new = null;
        },
        // seller / delivery boy: open the request form ("Withdraw all" passes the whole balance)
        openForm(amount = null) {
            this.prefillAmount = amount;
            this.create_new = true;
        },
        clearFilters() {
            this.filter = '';
            this.type = '';
            if (!this.isAdminPanel) this.status = '';
            this.onFilterChange();
        },
        statusText(status) {
            return { 0: this.__('pending'), 1: this.__('approved'), 2: this.__('rejected') }[Number(status)] || this.__('undefine', 'Undefined');
        },
        statusClass(status) {
            return { 0: 'bg-warning', 1: 'bg-success', 2: 'bg-danger' }[Number(status)] || 'bg-secondary';
        },
        openRecord(item, readOnly) {
            this.viewOnly = readOnly;
            this.edit_record = item;
        },
        listParams() {
            const params = { status: this.status, search: this.filter || undefined };
            if (this.isAdminPanel) params.type = this.type;
            return params;
        },
        // Every row matching the filters (paged requests of 200).
        async exportData() {
            const all = [];
            const limit = 200;
            for (let offset = 0; offset < 10000; offset += limit) {
                const { data } = await axios.get(this.$apiUrl + '/withdrawal_requests/get', { params: { ...this.listParams(), limit, offset } });
                const rows = (data && data.data && Array.isArray(data.data.withdraw_requests)) ? data.data.withdraw_requests : [];
                all.push(...rows);
                if (rows.length < limit || all.length >= (Number(data.total) || 0)) break;
            }
            const statusText = { 0: this.__('pending'), 1: this.__('approved'), 2: this.__('rejected') };
            const cols = this.fields.filter(f => !['actions', 'receipt_image'].includes(f.key));
            return {
                columns: cols.map(f => f.label),
                rows: all.map(r => cols.map(f => (f.key === 'status' ? (statusText[Number(r.status)] ?? r.status) : (r[f.key] ?? '')))),
            };
        },
        // Reject every selected pending request with one remark (no balance change). Approval stays one at a time.
        bulkReject() {
            this.bulkBusy = true;
            runBulk(this, {
                url: '/withdrawal_requests/bulk_reject', ids: this.selected,
                text: this.__('reject_selected_withdrawals', 'Reject :count withdrawal requests?').replace(':count', this.selected.length),
                danger: true, remark: 'required', remarkLabel: this.__('remark_for_rejection', 'Reason for rejection (sent with each request)'),
            }).then(changed => {
                if (changed) { this.selected = []; this.getRecords(); }
            }).finally(() => { this.bulkBusy = false; });
        },
        // Filters start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        },
        getRecords() {
            this.isLoading = true;
            this.loadError = false;
            let param = {
                // paged on the server, so the search runs there too (it only searched the loaded page)
                ...this.listParams(),
                "limit": this.perPage,
                "offset": (this.currentPage - 1) * this.perPage
            }
            axios.get(this.listUrl, {
                params: param
            }).then((response) => {
                const data = (response.data && response.data.data) || {};
                this.withdrawalRequests = data.withdraw_requests || [];
                this.totalRows = Number(response.data.total) || 0;
                if (data.balance !== undefined) this.balance = data.balance;
                this.isLoading = false;
                this.balanceLoading = false;
            }).catch((error) => {
                this.isLoading = false;
                this.balanceLoading = false;
                this.withdrawalRequests = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            });
        },
        // ADMIN-82: only pending requests can be deleted (the server refuses the others too). The row hides at once
        // with an Undo toast; the delete is sent after a few seconds.
        deleteWithdrawalRequests(item) {
            const id = item.id;
            if (Number(item.status) !== 0) {
                this.showError(__('only_pending_withdrawal_requests_can_be_deleted', 'Only pending withdrawal requests can be deleted.'));
                return;
            }
            undoableDelete({
                message: this.__('withdrawal_request_deleted', 'Withdrawal request #:id deleted').replace(':id', id),
                hide: () => {
                    this.withdrawalRequests = this.withdrawalRequests.filter(r => r.id !== id);
                    this.selected = this.selected.filter(x => x !== id);
                },
                restore: () => this.getRecords(),
                commit: () => axios.post(this.$apiUrl + '/withdrawal_requests/delete', { id }),
            }).then(done => { if (done) this.getRecords(); });
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
            this.viewOnly = false
            this.prefillAmount = null
        },
    }
};
</script>

<style scoped>
.wr-bulk-note {
    align-self: center;
    font-size: 12px;
    color: var(--ui-text-muted);
}

/* Toolbar buttons wrap instead of running out of the card; on a phone each button shares the row width */
.wr-actions { max-width: 100%; }
.wr-actions .btn-figma-filter { white-space: nowrap; }
@media (max-width: 767.98px) {
    .wr-actions { width: 100%; }
    .wr-actions .btn-figma-filter { flex: 1 1 auto; justify-content: center; }
}

.wr-chips-row {
    padding: 12px 16px;
    border-bottom: 1px solid var(--ui-border);
}
</style>
