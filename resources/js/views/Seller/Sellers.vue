<template>
    <div class="sellers-page-container">
        <page-header :title="__('manage_sellers')" :current="__('sellers')" spacing="mb-4" />

        <div class="page-content">
            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <!-- Approved / Inactive / Deleted sellers (requests: Seller Requests page) -->
                        <underline-tabs :model-value="tab" @update:model-value="setTab" id-prefix="sellers" :tabs="tabs" :label="__('sellers')" />
                        <!-- Modern Filter Action Bar -->
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" @update:model-value="onFilterChange" />
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                <div class="view-toggle" role="group" :aria-label="__('view')">
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                                </div>
                                <export-csv-button path="/exports/sellers" :params="() => ({ tab: tab === 'deleted' ? 'all' : tab, deleted: tab === 'deleted' ? 1 : 0, search: filter })" filename="sellers.csv" />
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                                <router-link to="/sellers/create"
                                    class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    v-if="$can('seller_create') && tab !== 'deleted'">
                                    <i class="fa fa-plus"></i>
                                    <span>{{ __('add_seller') }}</span>
                                </router-link>
                            </div>
                        </div>

                        <bulk-action-bar v-if="tab !== 'deleted'" :count="selectedSellers.length" @clear="selectedSellers = []">
                            <!-- Only actions that change something on this tab: approving approved sellers or deactivating
                                 inactive ones would do nothing. -->
                            <button v-if="tab !== 'approved'" type="button" class="btn btn-primary" :disabled="bulkBusy" @click="bulkSellerStatus(1)">
                                <i class="bi bi-check2-circle"></i> {{ __('approve', 'Approve') }}
                            </button>
                            <button v-if="tab !== 'inactive'" type="button" class="btn btn-outline-danger" :disabled="bulkBusy" @click="bulkSellerStatus(3)">
                                <i class="bi bi-slash-circle"></i> {{ __('deactivate', 'Deactivate') }}
                            </button>
                            <template v-if="$can('seller_update')">
                                <span class="seller-bulk-label align-self-center">{{ __('set_category_access', 'Set category access') }}:</span>
                                <button type="button" class="btn btn-outline-primary" :disabled="bulkBusy" @click="bulkCategoryAccess('all')">
                                    <i class="bi bi-grid-3x3-gap"></i> {{ __('all_categories', 'All categories') }}
                                </button>
                                <button type="button" class="btn btn-outline-primary" :disabled="bulkBusy" @click="bulkCategoryAccess('selected')">
                                    <i class="bi bi-ui-checks-grid"></i> {{ __('selected_categories', 'Selected categories') }}
                                </button>
                            </template>
                            <b-spinner v-if="bulkBusy" small class="align-self-center"></b-spinner>
                        </bulk-action-bar>

                        <!-- Grid view -->
                        <div v-if="viewMode === 'grid'">
                            <skeleton-grid v-if="isLoading"></skeleton-grid>
                            <empty-state v-else-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                            <div v-else-if="!gridRecords.length" class="item-grid-state">
                                <i class="bi bi-inbox"></i>{{ __('no_records_to_show') }}
                            </div>
                            <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid item-grid--single-xs">
                                <div v-for="item in pagedItems(gridRecords)" :key="item.id" class="item-card"
                                    :class="{ 'is-selected': selectedSellers.includes(item.id) }">
                                    <label class="item-card-select mb-0">
                                        <input type="checkbox" v-model="selectedSellers" :value="item.id" :aria-label="item.name">
                                    </label>
                                    <div class="item-card-badges">
                                        <span v-if="item.status == 1" class='figma-status-pill status-delivered'>{{ __('approved') }}</span>
                                        <span v-else-if="item.status == 2" class='figma-status-pill status-pending'>{{ __('rejected', 'Rejected') }}</span>
                                        <span v-else-if="item.status == 3" class='figma-status-pill status-cancelled'>{{ __('deactive') }}</span>
                                        <span v-else-if="item.status == 4" class='figma-status-pill badge bg-dark'>{{ __('blocked') }}</span>
                                    </div>
                                    <div class="item-card-media item-card-media--avatar">
                                        <img v-if="item.logo" :src="$storageUrl + item.logo" :alt="item.store_name || item.name" class="item-card-avatar" />
                                        <span v-else class="item-card-avatar">{{ initial(item.name) }}</span>
                                    </div>
                                    <div class="item-card-body">
                                        <div class="item-card-title">{{ item.name }}</div>
                                        <div class="item-card-meta" v-if="item.store_name"><i class="bi bi-shop"></i><span>{{ item.store_name }}</span></div>
                                        <div class="item-card-meta"><i class="bi bi-envelope"></i><span>{{ $filters.emailMask(item.email) }}</span></div>
                                        <div class="item-card-meta"><i class="bi bi-telephone"></i><span>{{ $filters.mobileMask(item.mobile) }}</span></div>
                                        <div class="item-card-stats">
                                            <span class="item-card-chip">#{{ item.id }}</span>
                                            <span class="item-card-chip">{{ __('balance') }}: {{ item.balance }}</span>
                                            <span class="item-card-chip">{{ __('commission') }}: {{ item.commission }}</span>
                                            <span v-if="item.category_access === 'all'" class="item-card-chip seller-all-cats-badge">
                                                <i class="bi bi-grid-3x3-gap"></i>{{ __('all_categories', 'All categories') }}</span>
                                            <span v-else class="item-card-chip" style="cursor: pointer;" v-b-tooltip.hover
                                                :title="item.categories_array"><i class="fa fa-info-circle"></i>{{ __('categories') }}</span>
                                            <span class="item-card-chip" v-if="item.require_products_approval == 1 || item.require_products_approval == 0">
                                                {{ __('require_products_approval') }}:
                                                {{ item.require_products_approval == 1 ? __('yes') : __('no') }}</span>
                                        </div>
                                    </div>
                                    <div class="item-card-footer">
                                        <div>
                                            <span v-if="$can('seller_update') && (item.status == 1 || item.status == 3)"
                                                @click="updateStatusSeller(fullIndex(item), item.id, item.status)"
                                                class="figma-hover-light" v-b-tooltip.hover :title="__('availability')">
                                                <a class="btn btn-sm p-0" :class="item.status == 1 ? 'text-success' : 'text-danger'">
                                                    <i class="fa fs-5" :class="item.status == 1 ? 'fa-toggle-on' : 'fa-toggle-off'"></i></a>
                                            </span>
                                        </div>
                                        <div class="item-card-actions">
                                            <row-actions v-if="tab !== 'deleted'" :view-to="{ name: 'ViewSeller', params: { id: item.id } }" :can-view="$can('seller_list')"
                                                :edit-to="{ name: 'EditSeller', params: { id: item.id } }" :can-edit="$can('seller_update')"
                                                :can-delete="$can('seller_delete')" @delete="deleteSeller(fullIndex(item), item.id)" />
                                            <button v-else-if="$can('seller_delete')" type="button" class="btn btn-sm btn-outline-danger seller-perm-del"
                                                @click="deletePermanently(item.id)">
                                                <i class="bi bi-trash me-1" aria-hidden="true"></i>{{ __('delete_permanently', 'Delete permanently') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <data-table v-else :items="translatedRecords" :fields="fields"
                                 :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                                v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :busy="isLoading" hide-footer>
                                <template v-if="loadError" #empty>
                                    <empty-state icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                        :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                                </template>



                                <template #cell(email)="row">
                                    <span class="figma-text-muted">{{ $filters.emailMask(row.item.email) }}</span>
                                </template>
                                <template #cell(mobile)="row">
                                    <span class="figma-text-muted">{{ $filters.mobileMask(row.item.mobile) }}</span>
                                </template>

                                <template #cell(logo)="row">
                                    <img :src="row.item.logo ? ($storageUrl + row.item.logo) : $placeholderImage" class="rounded-3 border"
                                        height="40" width="40" />
                                </template>

                                <template #cell(status)="row">
                                    <span v-if="row.item.status == 1" class='figma-status-pill status-delivered'>{{
                                        __('approved') }}</span>
                                    <span v-else-if="row.item.status == 2" class='figma-status-pill status-pending'>{{
                                        __('rejected', 'Rejected') }}</span>
                                    <span v-else-if="row.item.status == 3" class='figma-status-pill status-cancelled'>{{
                                        __('deactive') }}</span>
                                    <span v-else-if="row.item.status == 4"
                                        class='figma-status-pill badge bg-dark'>{{ __('blocked') }}</span>
                                </template>

                                <template #cell(require_products_approval)="row">
                                    <span v-if="row.item.require_products_approval == 1"
                                        class='figma-status-pill status-delivered'>{{ __('yes') }}</span>
                                    <span v-else-if="row.item.require_products_approval == 0"
                                        class='figma-status-pill status-cancelled'>{{ __('no') }}</span>
                                </template>

                                <template #cell(availability)="row">
                                    <span v-if="$can('seller_update')"
                                        @click="updateStatusSeller(fullIndex(row.item), row.item.id, row.item.status)"
                                        class="figma-hover-light">
                                        <span class="text-success" v-if="row.item.status == 1">
                                            <a class="btn btn-sm"><i class="fa fa-toggle-on fs-5"></i></a>
                                        </span>
                                        <span class="text-danger" v-if="row.item.status == 3">
                                            <a class="btn btn-sm"><i class="fa fa-toggle-off fs-5"></i></a>
                                        </span>
                                    </span>
                                </template>

                                <template #cell(categories_array)="row">
                                    <span v-if="row.item.category_access === 'all'" class="seller-all-cats-badge">
                                        <i class="bi bi-grid-3x3-gap"></i> {{ __('all_categories', 'All categories') }}
                                    </span>
                                    <div v-else class="d-flex align-items-center gap-2">
                                        <small class="d-inline-flex px-2 py-1 text-muted bg-secondary bg-opacity-10 rounded-2"
                                            style="cursor: pointer;" v-b-tooltip.hover
                                            :title="row.item.categories_array">
                                            <i class="fa fa-info-circle"></i>
                                        </small>
                                        <span class="fw-bold">{{ row.item.bonus_percentage }}</span>
                                    </div>
                                </template>

                                <template #head(select)>
                                    <input type="checkbox" class="form-check-input m-0" :checked="allSellersSelected"
                                        :aria-label="__('select_all', 'Select all')" @change="toggleAllSellers($event.target.checked)">
                                </template>
                                <template #cell(select)="row">
                                    <input type="checkbox" class="form-check-input m-0" :value="row.item.id" v-model="selectedSellers"
                                        :aria-label="__('select', 'Select') + ' ' + row.item.name" @click.stop>
                                </template>
                                <template #cell(actions)="row">
                                    <row-actions v-if="tab !== 'deleted'" :view-to="{ name: 'ViewSeller', params: { id: row.item.id } }" :can-view="$can('seller_list')"
                                        :edit-to="{ name: 'EditSeller', params: { id: row.item.id } }" :can-edit="$can('seller_update')"
                                        :can-delete="$can('seller_delete')" @delete="deleteSeller(fullIndex(row.item), row.item.id)" />
                                    <button v-else-if="$can('seller_delete')" type="button" class="btn btn-sm btn-outline-danger seller-perm-del"
                                        @click="deletePermanently(row.item.id)">
                                        <i class="bi bi-trash me-1" aria-hidden="true"></i>{{ __('delete_permanently', 'Delete permanently') }}
                                    </button>
                                </template>

                        </data-table>

                        <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                            :total-rows="totalRows" :page-options="pageOptions" />
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
<script>
import { confirmSellerDelete } from "../../utils/sellerDelete";
import ViewModeMixin from '../../mixins/ViewModeMixin';
import UnderlineTabs from '../../components/UnderlineTabs.vue';

export default {
    mixins: [ViewModeMixin],
    components: { UnderlineTabs },
    data: function () {
        return {
            fields: [
                { key: 'select', label: '', class: 'text-center' },
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), sortable: true, sortDirection: 'desc' },
                { key: 'store_name', label: __('store_name'), sortable: true, sortDirection: 'desc' },
                { key: 'email', label: __('email'), sortable: true, sortDirection: 'desc' },
                { key: 'mobile', label: __('mobile'), sortable: true, sortDirection: 'desc' },
                { key: 'balance', label: __('balance'), sortable: true, sortDirection: 'desc', formatter: (v) => window.$money(v) },
                { key: 'logo', label: __('logo'), class: 'text-center', sortable: true, sortDirection: 'desc' },
                { key: 'commission', label: __('commission'), sortable: true, sortDirection: 'desc' },
                { key: 'categories_array', label: __('categories'), sortable: true, sortDirection: 'desc' },
                { key: 'status', label: __('status'), sortable: true, sortDirection: 'desc' },
                { key: 'availability', label: __('availability'), class: 'text-center', sortable: true, sortDirection: 'desc' },
                { key: 'require_products_approval', label: __('require_products_approval'), class: 'text-center', sortable: true, sortDirection: 'desc' },
                { key: 'actions', label: __('actions') }
            ],
            totalRows: 1,
            // the fetch loads one page from the API (limit/page), so the grid shows the array as is
            serverPagination: true,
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
            records: [],

            // 'approved' (status 1) | 'inactive' (3) | 'deleted' (soft-deleted); kept in the URL as ?tab=
            tab: ['approved', 'inactive', 'deleted'].includes(this.$route.query.tab) ? this.$route.query.tab : 'approved',
            tabCounts: {},
            selectedSellers: [],
            bulkBusy: false,
            currentLanguageId: null,
            activeLanguages: []
        }
    },
    computed: {
        tabs() {
            const c = this.tabCounts || {};
            return [
                { key: 'approved', label: this.__('approved', 'Approved'), icon: 'bi bi-check2-circle', count: c.approved },
                { key: 'inactive', label: this.__('inactive', 'Inactive'), icon: 'bi bi-pause-circle', count: c.inactive },
                { key: 'deleted', label: this.__('deleted_sellers', 'Deleted sellers'), icon: 'bi bi-trash', count: c.deleted },
            ];
        },
        allSellersSelected() {
            const rows = this.translatedRecords || [];
            return rows.length > 0 && rows.every(r => this.selectedSellers.includes(r.id));
        },
        translatedRecords() {
            // The API filters by tab (approved / inactive), so pages stay full.
            const records = this.records || [];
            if (!this.currentLanguageId || !Array.isArray(records)) {
                return records;
            }
            return records.map(seller => {
                const translatedSeller = { ...seller };
                if (seller.translations && Array.isArray(seller.translations)) {
                    const translation = seller.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );
                    if (translation) {
                        if (translation.name && translation.name.trim() !== '') {
                            translatedSeller.name = translation.name;
                        }
                        if (translation.store_name && translation.store_name.trim() !== '') {
                            translatedSeller.store_name = translation.store_name;
                        }
                    }
                }
                return translatedSeller;
            });
        },
        // Grid view: same records and order as the table (search / status filter are server side).
        gridRecords() {
            return this.gridSort(this.translatedRecords);
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },
    created: function () {
        this.category_id = this.$route.params.id;
        this.$eventBus.$on('recordSaved', (message) => {
            this.showMessage('success', message);
            this.getRecords();
        });

        this.fetchActiveLanguages().then(() => {
            this.getRecords();
        });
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
        // Grid view: same order as the b-table (its sortBy / sortDesc are synced from the list view headers).
        // Position of a card's record in this.records (the delete handler splices that array).
        fullIndex(item) {
            return this.records.findIndex(r => r.id === item.id);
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
                console.error('Language load failed', e);
            }
        },
        // Filters / search start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        },
        toggleAllSellers(on) {
            const ids = (this.translatedRecords || []).map(r => r.id);
            this.selectedSellers = on ? [...new Set([...this.selectedSellers, ...ids])] : this.selectedSellers.filter(id => !ids.includes(id));
        },
        // Approve (1) or deactivate (3) every selected seller, through the same status update as one seller.
        bulkSellerStatus(status) {
            const label = status === 1 ? this.__('approve', 'Approve') : this.__('deactivate', 'Deactivate');
            this.$swal.fire({
                title: this.__('are_you_sure', 'Are you sure?'),
                text: label + ': ' + this.selectedSellers.length + ' ' + this.__('sellers', 'sellers'),
                icon: 'warning', showCancelButton: true,
                confirmButtonText: this.__('yes_sure', 'Yes, sure'), cancelButtonText: this.__('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',             }).then(result => {
                if (!result.value) return;
                this.bulkBusy = true;
                axios.post(this.$apiUrl + '/bulk/sellers/status', { ids: this.selectedSellers, status })
                    .then(({ data }) => {
                        const d = (data && data.data) || {};
                        const lines = (d.errors || []).slice(0, 8).map(e => '#' + e.id + ': ' + String(e.message).replace(/</g, '&lt;'));
                        this.$swal.fire({ icon: d.done ? (d.skipped ? 'warning' : 'success') : 'error', title: data.message || '',
                            html: lines.length ? '<div style="text-align:start;font-size:13px">' + lines.join('<br>') + '</div>' : '' });
                        this.selectedSellers = [];
                        this.getRecords();
                    })
                    .catch(() => this.showError(this.__('something_went_wrong')))
                    .finally(() => { this.bulkBusy = false; });
            });
        },
        // "All categories" (every category of the module, new ones included) or back to each seller's own list.
        bulkCategoryAccess(access) {
            const count = this.selectedSellers.length;
            const choice = access === 'all' ? this.__('all_categories', 'All categories') : this.__('selected_categories', 'Selected categories');
            this.$swal.fire({
                title: this.__('set_category_access', 'Set category access') + ': ' + choice,
                text: (access === 'all'
                    ? this.__('bulk_category_access_all_text', ':count seller(s) will get every category of their module, including categories added later.')
                    : this.__('bulk_category_access_selected_text', ':count seller(s) will keep only the categories chosen for them (and their sub-categories).'))
                    .replace(':count', count),
                icon: 'question', showCancelButton: true,
                confirmButtonText: this.__('yes_sure', 'Yes, sure'), cancelButtonText: this.__('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',             }).then(result => {
                if (!result.value) return;
                this.bulkBusy = true;
                axios.post(this.$apiUrl + '/bulk/sellers/category_access', { ids: this.selectedSellers, category_access: access })
                    .then(({ data }) => {
                        const d = (data && data.data) || {};
                        const lines = (d.errors || []).slice(0, 8).map(e => '#' + e.id + ': ' + String(e.message).replace(/</g, '&lt;'));
                        this.$swal.fire({ icon: d.done ? (d.skipped ? 'warning' : 'success') : 'error', title: data.message || '',
                            html: lines.length ? '<div style="text-align:start;font-size:13px">' + lines.join('<br>') + '</div>' : '' });
                        this.selectedSellers = [];
                        this.getRecords();
                    })
                    .catch(() => this.showError(this.__('something_went_wrong')))
                    .finally(() => { this.bulkBusy = false; });
            });
        },
        getRecords() {
            this.isLoading = true;
            this.loadError = false;
            axios.get(this.$apiUrl + '/sellers', {
                params: {
                    deleted: this.tab === 'deleted' ? 1 : 0,
                    tab: this.tab === 'deleted' ? 'all' : this.tab,
                    search: this.filter,
                    limit: this.perPage,
                    page: this.currentPage
                }
            }).then((response) => {
                this.isLoading = false
                let data = response.data;
                this.records = data.data;
                this.totalRows = data.total
                this.tabCounts = data.tab_counts || {};
            }).catch((error) => {
                this.isLoading = false;
                this.records = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            });
        },
        // Availability toggle: active (1) <-> deactivated (3). Reversible, so the dialog says what happens instead of "can't revert".
        updateStatusSeller(index, id, status) {
            const seller = (this.records || []).find(s => s.id === id);
            const name = seller ? (seller.store_name || seller.name || '#' + id) : '#' + id;
            const deactivate = Number(status) === 1;
            this.$swal.fire({
                title: (deactivate ? this.__('deactivate', 'Deactivate') : this.__('activate', 'Activate')) + ' ' + name + '?',
                text: deactivate
                    ? this.__('deactivate_seller_confirm_text', 'Their store will be hidden until you activate it again.')
                    : this.__('activate_seller_confirm_text', 'Their store will be visible to customers again. You can deactivate it at any time.'),
                confirmButtonText: deactivate ? this.__('deactivate', 'Deactivate') : this.__('activate', 'Activate'),
                cancelButtonText: this.__('cancel', 'Cancel'),
                icon: deactivate ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonColor: deactivate ? 'var(--theme-error-500)' : 'var(--theme-primary-500)',
            }).then(result => {

                if (result.value) {
                    this.isLoading = true;
                    let newStatus = deactivate ? 3 : 1;
                    let postData = {
                        id: id,
                        status: newStatus
                    }
                    axios.post(this.$apiUrl + '/sellers/update_status', postData)
                        .then((response) => {
                            this.isLoading = false
                            this.getRecords();
                            this.showMessage("success", response.data.message);
                        })
                        .catch((error) => {
                            this.isLoading = false;
                            if (!error.fvShown) this.showError(this.__('something_went_wrong'));
                        });
                }
            });
        },
        setTab(tab) {
            if (this.tab === tab) return;
            this.tab = tab;
            this.selectedSellers = [];
            this.$router.replace({ query: { ...this.$route.query, tab } }).catch(() => {});
            if (this.currentPage !== 1) {
                this.currentPage = 1; // the page watcher reloads
            } else {
                this.getRecords();
            }
        },
        // Products (variants, images) go; the seller is soft-deleted and moves to "Deleted sellers".
        deleteSeller(index, id) {
            confirmSellerDelete(this, {
                previewUrl: this.$apiUrl + '/sellers/delete_preview', previewParams: { id },
                deleteUrl: this.$apiUrl + '/sellers/delete', payload: { id },
            }).then(done => { if (done) this.getRecords(); });
        },
        // "Deleted sellers" tab: remove the seller for good.
        deletePermanently(id) {
            confirmSellerDelete(this, {
                previewUrl: this.$apiUrl + '/sellers/delete_preview', previewParams: { id },
                deleteUrl: this.$apiUrl + '/sellers/force_delete', payload: { id }, permanent: true,
            }).then(done => { if (done) this.getRecords(); });
        },
    }
};
</script>

<style scoped>
/* Grid-card footer: availability toggle and the row actions get their own spacing so the toggle does not touch the eye button. */
.item-card-footer { padding: 12px 16px; gap: 12px; flex-wrap: nowrap; }
.item-card-footer > div:first-child { display: inline-flex; align-items: center; min-width: 40px; padding-inline: 2px 4px; }
.item-card-footer .item-card-actions { gap: 8px; }
.seller-perm-del { white-space: nowrap; }
.seller-bulk-label { color: var(--ui-text-muted); font-size: 13px; font-weight: 600; margin-inline-start: 6px; }
/* "All categories" badge: brand tint with its own border so it stays visible on dark cards (STYLE_RULES 3). */
.seller-all-cats-badge { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap;
    color: var(--theme-primary-500); background: var(--ui-primary-soft); border: 1px solid color-mix(in srgb, var(--theme-primary-500) 35%, transparent); }
</style>
