<template>
    <div>
        <!-- One page for the admin (every rider), the seller (own riders, /seller/delivery_fleet/cash_collection) and the
             delivery boy (own cash, /delivery_boy/cash_collection: cash in hand / collected cards, searched on the server,
             date filter, no rider filter or Collect). -->
        <page-header :title="__('cash_collection')" spacing="mb-4"
            :home-to="pick({ admin: '/dashboard', seller: '/seller/dashboard', delivery_boy: '/delivery_boy/dashboard' })" />
        <section class="section">
            <!-- Delivery boy: own cash in hand and cash handed in -->
            <div class="row g-3 mb-4" v-if="isDeliveryBoyPanel">
                <div class="col-12 col-sm-6 col-md-4 kpi-col-full-phone">
                    <div class="figma-kpi-card-v2 w-100 h-100">
                        <div class="d-flex align-items-center gap-3">
                            <div class="figma-stat-icon-box bg-stat-purple flex-shrink-0">
                                <i class="fa fa-handshake-o" aria-hidden="true"></i>
                            </div>
                            <div class="d-flex flex-column overflow-hidden text-start">
                                <span class="figma-stat-label mb-0 text-truncate">{{ __('cash_in_hand') }}</span>
                                <h4 class="figma-stat-value mb-0 text-truncate">{{ $currency }}{{ $money(cash_in_hand) }}</h4>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-md-4 kpi-col-full-phone">
                    <div class="figma-kpi-card-v2 w-100 h-100">
                        <div class="d-flex align-items-center gap-3">
                            <div class="figma-stat-icon-box bg-stat-green flex-shrink-0">
                                <i class="fa fa-money" aria-hidden="true"></i>
                            </div>
                            <div class="d-flex flex-column overflow-hidden text-start">
                                <span class="figma-stat-label mb-0 text-truncate">{{ __('cash_collected') }}</span>
                                <h4 class="figma-stat-value mb-0 text-truncate">{{ $currency }}{{ $money(Math.abs(Number(cash_collected) || 0)) }}</h4>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Cash still held by the delivery boys: total, and the riders holding the most (each with Collect) -->
            <div class="figma-main-section-card cash-summary mb-3" v-if="summary">
                <div class="cash-summary__total">
                    <span class="cash-summary__label">{{ __('total_cash_outstanding', 'Total cash outstanding') }}</span>
                    <span class="cash-summary__value">{{ $currency }}{{ $money(summary.total_outstanding) }}</span>
                    <span class="cash-summary__sub">{{ __('riders_holding_cash', 'Delivery boys holding cash') }}: {{ summary.riders_holding_cash || 0 }}</span>
                </div>
                <div class="cash-summary__top">
                    <span class="cash-summary__label">{{ __('top_riders_holding_cash', 'Holding the most cash') }}</span>
                    <div v-if="!(summary.top_riders || []).length" class="cash-summary__none">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>{{ __('no_cash_outstanding', 'No delivery boy is holding cash.') }}
                    </div>
                    <ul v-else class="cash-summary__list">
                        <li v-for="r in summary.top_riders" :key="r.id" class="cash-summary__rider">
                            <span class="cash-summary__name">{{ getTranslatedName(r) }}</span>
                            <span class="cash-summary__amount">{{ $currency }}{{ $money(r.cash_received) }}</span>
                            <button v-if="canCollect" type="button" class="btn btn-sm btn-outline-primary" @click="openCollect(r)">
                                <i class="bi bi-cash-stack me-1" aria-hidden="true"></i>{{ __('collect', 'Collect') }}
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <!-- Every panel searches every page on the server (id, order id, rider, type, amount, message). -->
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                        </div>
                        <div class="d-flex gap-2 flex-wrap cc-actions">
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                <base-icon name="Funnel" width="24" height="24" useCurrentColor />
                                <span>{{ __('filters', 'Filters') }}</span>
                            </button>
                            <ExportMenu :load="exportData" filename="cash_collection" :title="__('cash_collection')" :disabled="!totalRows" />
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="getTransactions()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh" aria-hidden="true"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="openCollect(null)" v-if="canCollect">
                                <i class="fa fa-plus" aria-hidden="true"></i>
                                <span>{{ __('add_cash_collection') }}</span>
                            </button>
                        </div>
                    </div>

                    <b-collapse v-model="showFilters">
                        <div class="figma-filter-section">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('from_to_date') }}</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <AppDateRange v-model="dateRange" :max-date="maxDate" @change="onFilterChange" />
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4" v-if="!isDeliveryBoyPanel">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('type') }}</label>
                                        <AppSelect id="cash_type" v-model="type" :allow-empty="false" :placeholder="__('all', 'All')"
                                            :options="[{ id: '', name: __('all', 'All') }, { id: 'cod', name: __('cash_collected_cod', 'COD collected') }, { id: 'collection', name: __('cash_handed_in', 'Cash handed in') }]"
                                            @update:model-value="$nextTick(onFilterChange)" />
                                    </div>
                                </div>
                                <div class="col-md-4" v-if="!isDeliveryBoyPanel">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('delivery_boy') }}</label>
                                        <AppSelect id="delivery_boy" v-model="deliveryBoy" :options="[{ id: '', name: __('all_delivery_boy') }, ...(deliveryBoys || []).map(b => ({ id: b.id, name: getTranslatedName(b) }))]"
                                            :allow-empty="false" :placeholder="__('all_delivery_boy')" @update:model-value="$nextTick(onFilterChange)" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </b-collapse>
                        <data-table :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions" :items="transactions" :fields="fields"
                            :filter="filter" server-search :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                            v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                            :busy="isLoading">

                            <!-- Delivery boy: total of the COD amounts matching the search / dates -->
                            <template v-if="isDeliveryBoyPanel" #footer-start>
                                <span class="cc-total">{{ __('total_amount') }}: <strong>{{ $currency }}{{ $money(total_amount) }}</strong></span>
                            </template>

                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getTransactions()" />
                                <empty-state v-else-if="filtersActive || filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else icon="cash-stack" compact :title="__('no_cash_collection_yet', 'No cash collections yet')"
                                    :text="isDeliveryBoyPanel ? __('no_own_cash_collection_text', 'Cash you collect on delivery and hand in appears here.')
                                        : __('no_cash_collection_text', 'Cash-on-delivery amounts and cash handed in by delivery boys appear here.')" />
                            </template>

                            <template #cell(amount)="row">
                                {{ $money(cashAmount(row.item)) }}
                            </template>
                            <template #cell(delivery_boy_bonus_amount)="row">
                                {{ $money(row.item.delivery_boy_bonus_amount) }}
                            </template>
                            <template #cell(status)="row">
                                <span class="figma-status-pill" :class="statusClass(row.item.status)">{{ statusText(row.item.status) }}</span>
                            </template>
                            <template #cell(order_id)="row">
                                <router-link v-if="isDeliveryBoyPanel && hasOrder(row.item)" :to="{ name: 'DeliveryBoyOrder', params: { id: row.item.order_id } }">
                                    #{{ row.item.order_id }}
                                </router-link>
                                <span v-else-if="isDeliveryBoyPanel">-</span>
                                <template v-else>{{ row.item.order_id }}</template>
                            </template>
                            <template #cell(transaction_date)="row">
                                <span class="text-nowrap">{{ $dateTime(row.item.transaction_date) }}</span>
                            </template>
                            <template #cell(type)="row">
                                <span class="figma-status-pill" :class="isHandIn(row.item) ? 'status-delivered' : 'status-pending'">{{ typeLabel(row.item) }}</span>
                            </template>
                            <template #cell(name)="row">
                                {{ getTranslatedName(row.item) }}
                            </template>
                        </data-table>
                </div>
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="!isDeliveryBoyPanel && (create_new || edit_record)" :record="edit_record" :deliveryBoys="deliveryBoys" :rider="collectRider"
            :save-url="isSellerPanel ? $apiUrl + '/seller/delivery_fleet/cash_collection/save' : ''"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>

<script>
import EditRecord from './Edit';
import moment from "moment";
import ExportMenu from '../../../components/ExportMenu.vue';
import { loadPagedRows } from '../../../utils/pagedRows';
import PanelContext from '../../../mixins/PanelContext';

export default {
    name: "range_dates",
    mixins: [PanelContext],
    components: {
        'app-edit-record': EditRecord,
        ExportMenu,
    },
    data: function () {
        return {
            dateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            // Not sortable: the list is paged on the server and a column click only sorted the loaded page.
            allFields: [
                { key: 'id', label: __('id') },
                { key: 'name', label: __('name') },
                { key: 'mobile', label: __('mobile') },
                { key: 'order_id', label: __('order_id') },
                { key: 'final_total', label: __('final_total') + ' (' + this.$currency + ')', formatter: (v) => (v === '-' ? '-' : window.$money(v)) },
                { key: 'amount', label: __('amount') + ' (' + this.$currency + ')' },
                { key: 'type', label: __('type') },
                { key: 'delivery_boy_bonus_amount', label: __('bonus_amount') + ' (' + this.$currency + ')' },
                { key: 'message', label: __('message') },
                { key: 'transaction_date', label: __('date_time') }
            ],
            // Delivery boy: their own rows (no name / mobile / bonus), with the status the API sends
            riderFields: [
                { key: 'id', label: __('id') },
                { key: 'order_id', label: __('order_id') },
                { key: 'message', label: __('message') },
                { key: 'amount', label: __('amount') + ' (' + this.$currency + ')' },
                { key: 'status', label: __('status') },
                { key: 'transaction_date', label: __('date_time') }
            ],
            cash_in_hand: 0,
            cash_collected: 0,
            total_amount: 0,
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

            deliveryBoys: null,
            deliveryBoy: "",
            type: "",
            summary: null,
            collectRider: null,
            transactions: [],
            showFilters: false,
            currentLanguageId: null,
            activeLanguages: []
        }
    },
    computed: {
        fields() {
            return this.isDeliveryBoyPanel ? this.riderFields : this.allFields;
        },
        // Seller panel (/seller/delivery_fleet/cash_collection): the seller's own riders only, through the seller routes.
        // Delivery boy panel: their own rows through the delivery boy API.
        listUrl() {
            return this.pick({
                admin: this.$apiUrl + '/cash_collection',
                seller: this.$apiUrl + '/seller/delivery_fleet/cash_collection',
                delivery_boy: this.$deliveryBoyApiUrl + '/cash_collection',
            });
        },
        // Collect cash: admin cash_collection_create, seller seller_delivery_boy_create; never the delivery boy.
        canCollect() {
            return !this.isDeliveryBoyPanel && this.panelCan('cash_collection_create', 'seller_delivery_boy_create');
        },
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        filtersActive() {
            return !!(this.dateRange.startDate || this.deliveryBoy !== '' || this.type !== '');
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
        if (this.isDeliveryBoyPanel) {
            this.getTransactions();
            return;
        }
        this.$eventBus.$on('transactionsSaved', this.onSaved);
        this.fetchActiveLanguages().then(() => {
            this.getTransactions();
        });
    },
    beforeUnmount() {
        this.$eventBus.$off('transactionsSaved', this.onSaved);
    },
    methods: {
        onSaved(message) {
            this.showMessage("success", message);
            this.getTransactions();
            this.create_new = null;
        },
        // A cash hand-in row carries its amount in collected_amount (the API sets amount to 0 there)
        cashAmount(item) {
            return this.isHandIn(item) ? item.collected_amount : item.amount;
        },
        isHandIn(item) {
            return item.type === 'Delivery Boy Cash Collection' || item.type === 'delivery_boy_cash_collection';
        },
        hasOrder(item) {
            return item.order_id && item.order_id !== '-' && Number(item.order_id) > 0;
        },
        statusText(status) {
            if (status === null || status === undefined || status === '') return '-';
            const key = String(status).toLowerCase();
            const label = this.__(key);
            return label && label !== key ? label : key.charAt(0).toUpperCase() + key.slice(1);
        },
        // Real colour per status
        statusClass(status) {
            const key = String(status || '').toLowerCase();
            if (['success', 'completed', 'received', 'collected', 'paid', '1'].includes(key)) return 'status-delivered';
            if (['pending', 'processing', 'awaiting'].includes(key)) return 'status-pending';
            if (['failed', 'failure', 'cancelled', 'canceled', 'rejected', 'refunded', '0', '2'].includes(key)) return 'status-cancelled';
            return 'bg-secondary';
        },
        typeLabel(item) {
            return this.isHandIn(item) ? this.__('cash_handed_in', 'Cash handed in') : this.__('cash_collected_cod', 'COD collected');
        },
        // Collect cash: from the summary (rider pre-selected) or the Add button (pick a rider).
        openCollect(rider) {
            if (rider) {
                const full = (this.deliveryBoys || []).find(d => String(d.id) === String(rider.id));
                this.collectRider = { ...rider, name: this.getTranslatedName(rider), ...(full ? { cash_received: full.cash_received } : {}) };
            } else {
                this.collectRider = null;
            }
            this.create_new = true;
        },
        clearFilters() {
            this.dateRange = { startDate: null, endDate: null };
            this.deliveryBoy = '';
            this.type = '';
            this.filter = '';
            this.onFilterChange();
        },
        listParams() {
            if (this.isDeliveryBoyPanel) {
                // the delivery boy API takes dates + search (all pages), no rider / type
                return {
                    startDate: this.dateRange.startDate ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                    endDate: this.dateRange.endDate ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                    search: this.filter || undefined,
                };
            }
            return {
                startDate: this.dateRange.startDate ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : "",
                endDate: this.dateRange.endDate ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : "",
                delivery_boy_id: this.deliveryBoy,
                type: this.type || undefined,
                search: this.filter || undefined,
            };
        },
        // Every row matching the date / delivery boy filters (paged requests of 200)
        async exportData() {
            const rows = await loadPagedRows(async ({ limit, page }) => {
                const { data } = await axios.get(this.listUrl, { params: { ...this.listParams(), limit, page } });
                return { rows: (data && data.data && data.data.transactions) || [], total: data && data.total };
            });
            return {
                columns: this.fields.map(f => f.label),
                rows: rows.map(r => this.fields.map(f => {
                    if (f.key === 'amount') return this.$money(this.cashAmount(r));
                    if (f.key === 'final_total' || f.key === 'delivery_boy_bonus_amount') return this.$money(r[f.key]);
                    if (f.key === 'name') return this.getTranslatedName(r);
                    if (f.key === 'type') return this.typeLabel(r);
                    if (f.key === 'status') return this.statusText(r.status);
                    if (f.key === 'transaction_date') return this.$dateTime(r.transaction_date);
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
            // If no language is set, return main table name
            if (!this.currentLanguageId) {
                return item.name || '';
            }

            // Check if item has translations array
            if (item.translations && Array.isArray(item.translations)) {
                const translation = item.translations.find(
                    t => t.language_id === this.currentLanguageId
                );

                // Use translation if it exists and has value
                if (translation && translation.name && translation.name.trim() !== '') {
                    return translation.name;
                }
            }

            // Fallback: Use main table name if no translation found
            return item.name || '';
        },
        // Filters / search start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getTransactions();
            }
        },
        getTransactions() {
            this.isLoading = true;
            this.loadError = false;
            const param = { ...this.listParams(), limit: this.perPage, page: this.currentPage };
            axios.get(this.listUrl, {
                params: param
            }).then((response) => {
                const data = (response.data && response.data.data) || {};
                this.transactions = data.transactions || [];
                this.deliveryBoys = data.deliveryBoys || [];
                this.summary = data.summary || null;
                this.cash_in_hand = data.cash_in_hand || 0;
                this.cash_collected = data.cash_collected || 0;
                this.total_amount = Number(data.total_amount || 0);
                this.totalRows = Number(response.data.total) || 0;
            }).catch((error) => {
                this.transactions = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            }).finally(() => {
                this.isLoading = false;
            });
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
            this.collectRider = null
        },
    }
};
</script>

<style scoped>
/* Summary above the list: total cash the riders hold + the riders holding the most */
.cash-summary {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) 2fr;
    gap: 16px;
    padding: 16px;
}

.cash-summary__total {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding-right: 16px;
    border-right: 1px solid var(--ui-border);
}

.cash-summary__label {
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.02em;
    color: var(--ui-text-muted);
}

.cash-summary__value {
    font-size: 26px;
    font-weight: 700;
    color: var(--ui-heading);
}

.cash-summary__sub {
    font-size: 13px;
    color: var(--ui-text-muted);
}

.cash-summary__none {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 8px;
    color: var(--ui-text-muted);
}

.cash-summary__list {
    list-style: none;
    margin: 8px 0 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.cash-summary__rider {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 6px 10px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
}

.cash-summary__name {
    flex: 1 1 auto;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--ui-text);
    font-weight: 600;
}

.cash-summary__amount {
    font-weight: 700;
    color: var(--ui-heading);
    white-space: nowrap;
}

/* Delivery boy: total of the matching COD amounts, in the table footer */
.cc-total {
    font-size: 13px;
    color: var(--ui-text-muted);
}

.cc-total strong {
    color: var(--ui-heading);
}

@media (max-width: 767.98px) {
    /* Phone: the toolbar buttons share the row instead of running out of the card */
    .cc-actions { width: 100%; }
    .cc-actions > * { flex: 1 1 auto; }
    .cc-actions :deep(.btn-figma-filter) { justify-content: center; white-space: nowrap; }

    .cash-summary {
        grid-template-columns: 1fr;
    }

    .cash-summary__total {
        padding-right: 0;
        padding-bottom: 12px;
        border-right: 0;
        border-bottom: 1px solid var(--ui-border);
    }
}
</style>
