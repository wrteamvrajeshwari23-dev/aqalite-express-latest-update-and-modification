<template>
    <!-- Seller: cash register sessions of the POS (opened / closed by the seller or its seller users; a seller user sees its own). -->
    <div>
        <div class="page-heading">
            <page-header :title="__('cash_registers', 'Cash registers')" home-to="/seller/dashboard" spacing="mb-2" />

            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="figma-filter-section">
                            <div class="row g-3 align-items-end">
                                <div class="col-md-12 col-lg-3">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('search') }}</label>
                                        <div class="pos-reg-field"><search-box v-model="search" :debounce="300" container-class="w-100" :placeholder="__('search_register_note_user', 'Register #, note or user')" @input="reload" /></div>
                                    </div>
                                </div>
                                <div class="col-md-5 col-lg-3">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('date_range') }}</label>
                                        <div class="pos-reg-field"><AppDateRange v-model="dateRange" :max-date="maxDate" @change="reload" /></div>
                                    </div>
                                </div>
                                <div class="col-md-4 col-lg-3" v-if="!sellerUser">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('opened_by', 'Opened by') }}</label>
                                        <div class="pos-reg-field"><AppSelect v-model="adminId" :options="openedByOptions" :allow-empty="false" @change="reload" /></div>
                                    </div>
                                </div>
                                <div class="col-md-3 d-flex justify-content-md-end" :class="sellerUser ? 'col-lg-6' : 'col-lg-3'">
                                    <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                        <i class="fa fa-refresh"></i>
                                        <span>{{ __('refresh') }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <data-table :items="rows" :fields="fields" :busy="isLoading" :total-rows="totalRows"
                            :current-page="currentPage" :per-page="perPage"
                            @update:current-page="onPage" @update:per-page="onPerPage">
                            <template #empty>
                                <empty-state v-if="filtersActive" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('try_other_search_or_filters', 'Try another search or filter.')"
                                    :action-label="__('clear_filters', 'Clear filters')" @action="clearFilters" />
                                <empty-state v-else icon="cash-stack" compact :title="__('no_registers_found', 'No cash registers in this period')"
                                    :text="__('pos_registers_empty_text', 'Open a cash register in the point of sale to start a session.')"
                                    :action-label="__('open_pos', 'Open POS')" :action-to="{ name: 'SellerPointOfSale' }" />
                            </template>
                            <template #cell(opened_at)="row">
                                <div class="fw-semibold">{{ formatDate(row.item.opened_at) }}</div>
                                <small class="pos-reg-muted">#{{ row.item.id }}</small>
                            </template>
                            <template #cell(opened_by)="row">
                                {{ (row.item.opened_by && row.item.opened_by.name) || '-' }}
                            </template>
                            <template #cell(opening_cash)="row">{{ money(row.item.opening_cash) }}</template>
                            <template #cell(cash_sales)="row">{{ money(row.item.cash_sales) }}</template>
                            <template #cell(cash_refunds)="row">
                                <span v-if="Number(row.item.cash_refunds) > 0" class="pos-reg-minus">- {{ money(row.item.cash_refunds) }}</span>
                                <span v-else>{{ money(0) }}</span>
                            </template>
                            <template #cell(cash_in_out)="row">
                                <div class="pos-reg-plus">+ {{ money(row.item.cash_in) }}</div>
                                <div class="pos-reg-minus">- {{ money(row.item.cash_out) }}</div>
                            </template>
                            <template #cell(expected_cash)="row">
                                <span class="fw-semibold">{{ money(row.item.expected_cash) }}</span>
                            </template>
                            <template #cell(counted_cash)="row">
                                <span v-if="row.item.closed_at">{{ money(row.item.counted_cash) }}</span>
                                <span v-else class="pos-reg-muted">-</span>
                            </template>
                            <template #cell(difference)="row">
                                <span v-if="!row.item.closed_at" class="pos-reg-muted">-</span>
                                <span v-else :class="diffClass(row.item.difference)">{{ signed(row.item.difference) }}</span>
                            </template>
                            <template #cell(closed_at)="row">
                                <template v-if="row.item.closed_at">
                                    <div>{{ formatDate(row.item.closed_at) }}</div>
                                    <small v-if="row.item.closed_by && row.item.closed_by.name" class="pos-reg-muted">{{ row.item.closed_by.name }}</small>
                                </template>
                                <span v-else class="figma-status-pill bg-success">{{ __('open', 'Open') }}</span>
                            </template>
                            <template #cell(notes)="row">
                                <div v-if="row.item.opening_note" class="pos-reg-note">
                                    <span class="pos-reg-note-label">{{ __('opening', 'Opening') }}:</span> {{ row.item.opening_note }}
                                </div>
                                <div v-if="row.item.closing_note" class="pos-reg-note">
                                    <span class="pos-reg-note-label">{{ __('closing', 'Closing') }}:</span> {{ row.item.closing_note }}
                                </div>
                                <span v-if="!row.item.opening_note && !row.item.closing_note" class="pos-reg-muted">-</span>
                            </template>
                        </data-table>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';
import Auth from '../../Auth.js';
import { isSellerUser } from '../../SellerUser.js';

export default {
    name: 'PosRegisters',
    data() {
        return {
            isLoading: false,
            rows: [],
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage,
            maxDate: new Date(),
            dateRange: { startDate: moment().subtract(29, 'days').startOf('day').toDate(), endDate: moment().endOf('day').toDate() },
            adminId: '',
            search: '',
            sellerUsers: [],
            sellerUser: isSellerUser(Auth.user),
            fields: [
                { key: 'opened_at', label: __('opened_at', 'Opened at') },
                { key: 'opened_by', label: __('opened_by', 'Opened by') },
                { key: 'opening_cash', label: __('opening_cash', 'Opening cash'), class: 'text-end' },
                { key: 'cash_sales', label: __('cash_sales', 'Cash sales'), class: 'text-end' },
                { key: 'cash_refunds', label: __('refunds', 'Refunds'), class: 'text-end' },
                { key: 'cash_in_out', label: __('cash_in_out', 'Cash in / out'), class: 'text-end' },
                { key: 'expected_cash', label: __('expected_cash', 'Expected'), class: 'text-end' },
                { key: 'counted_cash', label: __('counted_cash', 'Counted'), class: 'text-end' },
                { key: 'difference', label: __('difference', 'Difference'), class: 'text-end' },
                { key: 'closed_at', label: __('closed_at', 'Closed at') },
                { key: 'notes', label: __('notes', 'Notes') },
            ],
        };
    },
    computed: {
        /** Search or "Opened by" set: an empty list then means "no matches" (the date range always applies). */
        filtersActive() {
            return !!this.search || (this.adminId !== '' && this.adminId !== null && this.adminId !== undefined);
        },
        /** admin_id filter: the login (admins.id) that opened the register. Auth.user is the signed-in admins row, so
         *  its id is the owner's admin_id; seller users come with their admin_id from seller/users. */
        openedByOptions() {
            const me = Auth.user || {};
            return [
                { id: '', name: __('everyone', 'Everyone') },
                ...(me.id ? [{ id: me.id, name: __('me_seller', 'Me (seller)') }] : []),
                ...this.sellerUsers.map(u => ({ id: u.admin_id, name: u.name })),
            ];
        },
    },
    mounted() {
        if (!this.sellerUser) this.getSellerUsers();
        this.getRecords();
    },
    methods: {
        // Owner only: the "Opened by" filter lists the seller and its seller users.
        getSellerUsers() {
            axios.get(this.$sellerApiUrl + '/users').then(({ data }) => {
                if (data && data.status === 1 && Array.isArray(data.data)) this.sellerUsers = data.data;
            }).catch(() => { /* the filter then only offers "Everyone" and the seller */ });
        },
        clearFilters() {
            this.search = '';
            this.adminId = '';
            this.reload();
        },
        reload() {
            this.currentPage = 1;
            this.getRecords();
        },
        onPage(page) {
            this.currentPage = page;
            this.getRecords();
        },
        onPerPage(size) {
            this.perPage = size;
            this.reload();
        },
        getRecords() {
            const params = { page: this.currentPage, per_page: this.perPage };
            if (this.dateRange && this.dateRange.startDate) {
                params.from = moment(this.dateRange.startDate).format('YYYY-MM-DD');
                params.to = moment(this.dateRange.endDate || this.dateRange.startDate).format('YYYY-MM-DD');
            }
            if (this.adminId !== '' && this.adminId !== null && this.adminId !== undefined) params.admin_id = this.adminId;
            if (this.search) params.search = this.search;
            this.isLoading = true;
            const req = this.listReq = (this.listReq || 0) + 1;
            axios.get(this.$sellerApiUrl + '/pos/registers', { params }).then(({ data }) => {
                if (req !== this.listReq) return; // a newer filter / page answered first
                if (data && data.status === 1) {
                    this.rows = Array.isArray(data.data) ? data.data : [];
                    this.totalRows = Number(data.total) || this.rows.length;
                } else {
                    this.rows = [];
                    this.totalRows = 0;
                    if (data && data.message) this.showError(data.message);
                }
            }).catch(e => {
                if (req === this.listReq) this.showError((e.response && e.response.data && e.response.data.message) || __('something_went_wrong', 'Something went wrong'));
            }).finally(() => {
                if (req === this.listReq) this.isLoading = false;
            });
        },
        money(v) {
            return this.$currency + ' ' + this.$money(Number(v) || 0);
        },
        signed(v) {
            const n = Number(v) || 0;
            return (n > 0 ? '+ ' : n < 0 ? '- ' : '') + this.money(Math.abs(n));
        },
        diffClass(v) {
            const n = Number(v) || 0;
            return n > 0 ? 'pos-reg-plus fw-semibold' : (n < 0 ? 'pos-reg-minus fw-semibold' : 'pos-reg-muted');
        },
        formatDate(value) {
            return value ? moment(value).format('DD MMM YYYY, hh:mm A') : '-';
        },
    },
};
</script>

<style scoped>
/* Both filter fields sit in the same 40px box, so their labels and edges line up (the date range's own wrapper is a few px taller) */
.pos-reg-field {
    height: 40px;
}

.pos-reg-muted {
    color: var(--ui-text-muted);
}

.pos-reg-plus {
    color: var(--theme-success-500);
}

.pos-reg-minus {
    color: var(--theme-error-500);
}

.pos-reg-note {
    max-width: 260px;
    font-size: 13px;
    color: var(--ui-text);
    overflow-wrap: anywhere;
}

.pos-reg-note-label {
    color: var(--ui-text-muted);
    font-weight: 600;
}
</style>
