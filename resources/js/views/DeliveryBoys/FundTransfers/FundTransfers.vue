<template>
    <div>
        <!-- One page for the admin (every rider, filters, add) and the delivery boy panel (/delivery_boy/fund_transfers:
             own transfers only through the delivery boy API, search + export, no rider filter or actions). -->
        <page-header :title="__('fund_transfers')" spacing="mb-4" :home-to="isDeliveryBoyPanel ? '/delivery_boy/dashboard' : undefined" />
        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <!-- searched on the server (rider name / mobile, message, id), all pages -->
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                        </div>
                        <div class="d-flex gap-2 flex-wrap ft-actions">
                            <button v-if="isAdminPanel" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                <base-icon name="Funnel" width="24" height="24" useCurrentColor />
                                <span>{{ __('filters', 'Filters') }}</span>
                            </button>
                            <ExportMenu :load="exportData" filename="fund_transfers" :title="__('fund_transfers')" :disabled="!totalRows" />
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="getFundTransfers()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh" aria-hidden="true"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="create_new = true" v-if="isAdminPanel && $can('fund_transfers_create')">
                                <i class="fa fa-plus" aria-hidden="true"></i>
                                <span>{{ __('add_fund_transfers') }}</span>
                            </button>
                        </div>
                    </div>
                    <b-collapse v-if="isAdminPanel" v-model="showFilters">
                        <div class="figma-filter-section">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('from_to_date') }}</label>
                                        <AppDateRange v-model="dateRange" :max-date="maxDate" @change="onFilterChange" />
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('delivery_boy') }}</label>
                                        <AppSelect id="ft_delivery_boy" v-model="deliveryBoy" :allow-empty="false" :placeholder="__('all_delivery_boy')"
                                            :options="[{ id: '', name: __('all_delivery_boy') }, ...(deliveryBoys || []).map(b => ({ id: b.id, name: getTranslatedName(b) }))]"
                                            @update:model-value="$nextTick(onFilterChange)" />
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="figma-filter-group">
                                        <label class="figma-filter-label">{{ __('type') }}</label>
                                        <AppSelect id="ft_type" v-model="type" :allow-empty="false" :placeholder="__('all', 'All')"
                                            :options="[{ id: '', name: __('all', 'All') }, { id: 'credit', name: __('credit') }, { id: 'debit', name: __('debit') }]"
                                            @update:model-value="$nextTick(onFilterChange)" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </b-collapse>
                    <data-table :items="fundTransfers" :fields="fields"
                        :filter="filter" server-search :busy="isLoading"
                        :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage"
                        :page-options="pageOptions">

                        <template #empty>
                            <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getFundTransfers()" />
                            <empty-state v-else-if="filtersActive" icon="search" compact :title="__('no_matches', 'No matches')"
                                :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                            </empty-state>
                            <empty-state v-else icon="arrow-left-right" compact :title="__('no_fund_transfers_yet', 'No fund transfers yet')"
                                :text="isDeliveryBoyPanel ? __('no_own_fund_transfers_text', 'Payments to you and changes to your balance appear here.')
                                    : __('no_fund_transfers_text', 'Payments to delivery boys and their balance changes appear here.')" />
                        </template>
                        <template #emptyfiltered>
                            <empty-state icon="search" compact :title="__('no_matches', 'No matches')"
                                :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                            </empty-state>
                        </template>

                        <template #head(opening_balance)="row">
                            {{ __('opening_balance') }}{{ ' (' + $currency + ')' }}
                        </template>
                        <template #head(closing_balance)="row">
                            {{ __('closing_balance') }}{{ ' (' + $currency + ')' }}
                        </template>
                        <template #head(amount)="row">
                            {{ __('amount') }}{{ ' (' + $currency + ')' }}
                        </template>

                        <template #cell(type)="row">
                            <span v-if="row.item.type === 'credit'" class="figma-status-pill status-delivered">{{ __('credit') }}</span>
                            <span v-else class="figma-status-pill status-cancelled">{{ __('debit') }}</span>
                        </template>

                        <template #cell(status)="row">
                            <span v-if="row.item.status === 1 || row.item.status === '1'"
                                class="figma-status-pill status-delivered">{{ __('active') }}</span>
                            <span v-else class="figma-status-pill status-cancelled">{{ __('deactive') }}</span>
                        </template>

                        <template #cell(name)="row">
                            {{ getTranslatedName(row.item) }}
                        </template>

                        <template #cell(created_at)="row">
                            <span class="text-nowrap">{{ $dateTime(row.item.created_at) }}</span>
                        </template>
                </data-table>
                </div>
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="isAdminPanel && (create_new || edit_record)" :record="edit_record" :deliveryBoys="deliveryBoys"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>

<script>
import EditRecord from './Edit';
import ExportMenu from '../../../components/ExportMenu.vue';
import { loadPagedRows } from '../../../utils/pagedRows';
import moment from 'moment';
import PanelContext from '../../../mixins/PanelContext';

// Delivery boy panel: the rider's own transfers (their name / id / mobile columns would repeat on every row)
const RIDER_HIDDEN_FIELDS = ['delivery_boy_id', 'name', 'mobile'];

export default {
    mixins: [PanelContext],
    components: {
        'app-edit-record': EditRecord,
        ExportMenu,
    },
    data: function () {
        return {
            // No Address column (riders' address is a custom field, mostly empty here). Not sortable: the list is paged
            // on the server and a column click only sorted the loaded page.
            allFields: [
                { key: 'id', label: __('id') },
                { key: 'delivery_boy_id', label: __('d_boy_id') },
                { key: 'name', label: __('name') },
                { key: 'mobile', label: __('mobile') },
                { key: 'opening_balance', label: __('opening_balance'), formatter: (v) => window.$money(v) },
                { key: 'closing_balance', label: __('closing_balance'), formatter: (v) => window.$money(v) },
                { key: 'amount', label: __('amount'), formatter: (v) => window.$money(v) },
                { key: 'type', label: __('type') },
                { key: 'message', label: __('message') },
                { key: 'status', label: __('status') },
                { key: 'created_at', label: __('date_created') }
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

            deliveryBoys: [],
            fundTransfers: [],
            showFilters: false,
            dateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            deliveryBoy: '',
            type: '',
            currentLanguageId: null,
            activeLanguages: []
        }
    },
    computed: {
        fields() {
            return this.isDeliveryBoyPanel ? this.allFields.filter(f => !RIDER_HIDDEN_FIELDS.includes(f.key)) : this.allFields;
        },
        // Admin: /api/fund_transfers (every rider); delivery boy: /api/delivery_boy/fund_transfers (own rows only)
        listUrl() {
            return (this.isDeliveryBoyPanel ? this.$deliveryBoyApiUrl : this.$apiUrl) + '/fund_transfers';
        },
        filtersActive() {
            return !!(this.dateRange.startDate || this.deliveryBoy !== '' || this.type !== '' || (this.filter && String(this.filter).trim()));
        },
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
            this.getFundTransfers();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getFundTransfers();
            }
        },
    },
    created: function () {
        if (this.isDeliveryBoyPanel) {
            this.getFundTransfers();
            return;
        }
        this.$eventBus.$on('fundTransfersSaved', this.onSaved);
        this.fetchActiveLanguages().then(() => {
            this.getFundTransfers();
        });
    },
    beforeUnmount() {
        this.$eventBus.$off('fundTransfersSaved', this.onSaved);
    },
    methods: {
        onSaved(message) {
            this.showMessage("success", message);
            this.getFundTransfers();
            this.create_new = null;
        },
        // Optional API filters: rider, date range, type, search
        // (the delivery boy API takes only search / limit / page)
        listParams() {
            if (this.isDeliveryBoyPanel) {
                return { search: this.filter && String(this.filter).trim() ? String(this.filter).trim() : undefined };
            }
            return {
                delivery_boy_id: this.deliveryBoy || undefined,
                startDate: this.dateRange.startDate ? moment(this.dateRange.startDate).format('YYYY-MM-DD') : undefined,
                endDate: this.dateRange.endDate ? moment(this.dateRange.endDate).format('YYYY-MM-DD') : undefined,
                type: this.type || undefined,
                search: this.filter && String(this.filter).trim() ? String(this.filter).trim() : undefined,
            };
        },
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1; // the page watcher reloads
            } else {
                this.getFundTransfers();
            }
        },
        clearFilters() {
            this.dateRange = { startDate: null, endDate: null };
            this.deliveryBoy = '';
            this.type = '';
            this.filter = '';
            this.onFilterChange();
        },
        // Every transfer matching the filters (paged requests of 200)
        async exportData() {
            const rows = await loadPagedRows(async ({ limit, page }) => {
                const { data } = await axios.get(this.listUrl, { params: { ...this.listParams(), limit, page } });
                return { rows: this.rowsOf(data), total: data && data.total };
            });
            const money = ['opening_balance', 'closing_balance', 'amount'];
            return {
                columns: this.fields.map(f => (money.includes(f.key) ? f.label + ' (' + this.$currency + ')' : f.label)),
                rows: rows.map(r => this.fields.map(f => {
                    if (money.includes(f.key)) return this.$money(r[f.key]);
                    if (f.key === 'name') return this.getTranslatedName(r);
                    if (f.key === 'type') return r.type === 'credit' ? this.__('credit') : this.__('debit');
                    if (f.key === 'status') return String(r.status) === '1' ? this.__('active') : this.__('deactive');
                    if (f.key === 'created_at') return this.$dateTime(r.created_at);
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
        // Admin response: data { fundTransfers, deliveryBoys }; delivery boy response: data = the rows.
        rowsOf(body) {
            const data = body && body.data;
            if (Array.isArray(data)) return data;
            return (data && data.fundTransfers) || [];
        },
        getFundTransfers() {
            this.isLoading = true;
            this.loadError = false;
            const req = this.listReq = (this.listReq || 0) + 1;
            axios.get(this.listUrl, { params: { ...this.listParams(), limit: this.perPage, page: this.currentPage } })
                .then((response) => {
                    if (req !== this.listReq) return; // a newer search / page answered first
                    const data = (response.data && response.data.data) || {};
                    this.deliveryBoys = Array.isArray(data) ? [] : (data.deliveryBoys || []);
                    this.fundTransfers = this.rowsOf(response.data);
                    this.totalRows = Number(response.data.total) || 0;
                })
                .catch((error) => {
                    this.fundTransfers = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                })
                .finally(() => { this.isLoading = false; });
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
        },
    }
};
</script>

<style scoped>
/* Phone: the toolbar buttons share the row instead of running out of the card */
@media (max-width: 767.98px) {
    .ft-actions { width: 100%; }
    .ft-actions > * { flex: 1 1 auto; }
    .ft-actions :deep(.btn-figma-filter) { justify-content: center; white-space: nowrap; }
}
</style>
