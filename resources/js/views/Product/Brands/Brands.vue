<template>
    <div>
        <page-header :title="__('brands')" :home-to="panelPath('/dashboard')" />

        <!-- Global Background Colors Section -->
        <ItemsBgColors v-if="isAdminPanel" v-model:mode="globalSettings.brand_background_color_mode"
            v-model:light="globalSettings.brand_background_color_light_theme"
            v-model:dark="globalSettings.brand_background_color_dark_theme"
            :saving="isSavingGlobal" :title="__('items_background_colors', 'Items Background Colors')" @save="saveGlobalColors" />

        <section class="section">
            <div class="card figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onSearch" />
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <div class="view-toggle" role="group" :aria-label="__('view')">
                                <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                            </div>
                            <ExportMenu :load="exportData" filename="brands" :title="__('brands')" :disabled="!totalRows" />
                            <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="getRecords()"
                                v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh', 'Refresh') }}</span>
                            </button>
                            <button v-if="isAdminPanel" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="edit_record = true">
                                <i class="fa fa-plus"></i>
                                <span>{{ __('add_brand') }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Grid view (same rows / handlers as the table list view; API pages on the server) -->
                    <div v-if="viewMode === 'grid'">
                        <skeleton-grid v-if="isLoading"></skeleton-grid>
                        <template v-else-if="!translatedBrands.length">
                            <empty-state v-if="filter" icon="search" :title="__('no_matches', 'No matches')"
                                :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearSearch">{{ __('clear_search', 'Clear search') }}</button>
                            </empty-state>
                            <empty-state v-else icon="award" :title="__('no_brands_yet', 'No brands yet')"
                                :text="__('no_brands_yet_text', 'Add brands so products can show and be filtered by their brand.')"
                                :action-label="isAdminPanel ? __('add_brand') : ''" @action="edit_record = true" />
                        </template>
                        <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid">
                            <div v-for="brand in pagedItems(translatedBrands)" :key="brand.id" class="item-card">
                                <div class="item-card-media">
                                    <img :src="brand.image ? ($storageUrl + brand.image) : $placeholderImage" :alt="brand.name" />
                                </div>
                                <div class="item-card-body">
                                    <div class="item-card-title" :title="brand.name">{{ brand.name }}</div>
                                    <div class="item-card-meta">#{{ brand.id }}</div>
                                </div>
                                <div class="item-card-footer">
                                    <span v-if="brand.status == 1" class="badge bg-success">{{ __('active') }}</span>
                                    <span v-else class="badge bg-danger">{{ __('deactive') }}</span>
                                    <div class="item-card-actions">
                                        <row-actions :can-edit="mayChange(brand, 'seller_brand_update')" :can-delete="mayChange(brand, 'seller_brand_delete')"
                                            @edit="edit_record = brand" @delete="deleteRecord(brand)" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <data-table v-else :items="translatedBrands" :fields="fields" v-model:sort-by="sortBy"
                        v-model:sort-desc="sortDesc" :sort-direction="sortDirection" :busy="isLoading"
                        responsive hide-footer>

                        <template #empty>
                            <empty-state v-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearSearch">{{ __('clear_search', 'Clear search') }}</button>
                            </empty-state>
                            <empty-state v-else icon="award" compact :title="__('no_brands_yet', 'No brands yet')"
                                :text="__('no_brands_yet_text', 'Add brands so products can show and be filtered by their brand.')"
                                :action-label="isAdminPanel ? __('add_brand') : ''" @action="edit_record = true" />
                        </template>

                        <template #cell(id)="row">
                            {{ row.item.id }}
                        </template>

                        <template #cell(image)="row">
                            <img :src="row.item.image ? ($storageUrl + row.item.image) : $placeholderImage" height="50" class="brand-thumb" />
                        </template>

                        <template #cell(status)="row">
                            <span v-if="row.item.status == 1" class="badge bg-success">{{ __('active') }}</span>
                            <span v-else class="badge bg-danger">{{ __('deactive') }}</span>
                        </template>

                        <template #cell(actions)="row">
                            <!-- a seller edits and deletes only the brands it added itself (the API enforces it too) -->
                            <row-actions :can-edit="mayChange(row.item, 'seller_brand_update')" :can-delete="mayChange(row.item, 'seller_brand_delete')"
                                @edit="edit_record = row.item" @delete="deleteRecord(row.item)" />
                        </template>
                    </data-table>
                </div>
                <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                    :total-rows="totalRows" :page-options="pageOptions" />
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="edit_record" :record="edit_record" :globalColors="globalSettings" @modalClose="edit_record = null"
            @saved="onBrandSaved"></app-edit-record>
    </div>
</template>

<script>
import EditRecord from './Edit.vue';
import ViewModeMixin from '../../../mixins/ViewModeMixin';
import ExportMenu from '../../../components/ExportMenu.vue';
import { fetchAllPages, cappedNotice } from '../../../utils/fetchAllPages';
import { undoableDelete } from '../../../utils/undoDelete';
import PanelContext from '../../../mixins/PanelContext';
import Auth from '../../../Auth.js';

export default {
    // One page for the admin and seller panels (both read /api/products/brands; the API limits a seller's changes to its own rows).
    // Seller panel: no Add button and no background colours; edit / delete only on the seller's own brands.
    mixins: [ViewModeMixin, PanelContext],
    components: {
        'app-edit-record': EditRecord,
        ExportMenu,
    },
    data() {
        return {
            fields: [
                { key: 'id', label: __('id'), class: 'text-center', sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), class: 'text-center' },
                { key: 'image', label: __('image'), class: 'text-center' },
                {
                    key: 'status', label: __('status'), class: 'text-center', formatter: (value) => {
                        return value == 1 ? __('active') : __('deactive');
                    }
                },
                { key: 'actions', label: __('actions') }
            ],
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage || 10,
            pageOptions: this.$pageOptions || [5, 10, 15, 20],
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            // API returns one page (page/per_page): grid shows the array as is
            serverPagination: true,
            filterOn: ['id', 'name', 'status'],
            isLoading: true, // until the first load finishes: skeleton instead of "no records"
            brands: [],
            edit_record: null,
            currentLanguageId: null,
            activeLanguages: [],
            globalSettings: {
                brand_background_color_mode: 'global',
                brand_background_color_light_theme: '',
                brand_background_color_dark_theme: ''
            },
            isSavingGlobal: false
        }
    },

    computed: {
        translatedBrands() {
            if (!this.currentLanguageId || this.brands.length === 0) {
                return this.brands;
            }

            return this.brands.map(brand => {
                const translatedBrand = { ...brand };

                if (brand.translations && Array.isArray(brand.translations)) {
                    const translation = brand.translations.find(
                        t => Number(t.language_id) === Number(this.currentLanguageId)
                    );
                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedBrand.name = translation.name;
                    }
                }

                return translatedBrand;
            });
        },
    },
    created() {
        if (this.isAdminPanel) this.fetchGlobalColors();
        this.fetchActiveLanguages().catch(() => {}).finally(() => {
            this.getRecords();
        });
    },
    watch: {
        currentPage() {
            this.getRecords();
        },
        perPage() {
            this.getRecords();
        }
    },
    methods: {
        // Admin: every row. Seller: only rows it added itself, with the seller permission.
        mayChange(item, sellerPermission) {
            if (this.isAdminPanel) return true;
            const mine = Auth.user && Auth.user.seller ? Auth.user.seller.id : null;
            return !!mine && Number(item.seller_id) === Number(mine) && this.panelCan(null, sellerPermission);
        },
        // A new search starts on page 1 (the page watcher reloads when not on page 1).
        onSearch() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getRecords();
        },
        clearSearch() {
            this.filter = '';
            this.onSearch();
        },
        // Every brand matching the search (paged API, 100 a request).
        async exportData() {
            const { rows, capped } = await fetchAllPages(this.$apiUrl + '/products/brands', { filter: this.filter || undefined });
            if (capped) this.showMessage('warning', cappedNotice());
            const name = (b) => {
                const tr = Array.isArray(b.translations) ? b.translations.find(t => Number(t.language_id) === Number(this.currentLanguageId)) : null;
                return (tr && tr.name && tr.name.trim()) || b.name;
            };
            return {
                columns: [__('id'), __('name'), __('status')],
                rows: rows.map(b => [b.id, name(b), b.status == 1 ? __('active') : __('deactive')]),
            };
        },
        fetchGlobalColors() {
            axios.get(this.$apiUrl + '/web_settings').then((response) => {
                let settings = response.data.data.settingsObject;
                this.globalSettings.brand_background_color_mode = settings.brand_background_color_mode || 'global';
                this.globalSettings.brand_background_color_light_theme = settings.brand_background_color_light_theme || '';
                this.globalSettings.brand_background_color_dark_theme = settings.brand_background_color_dark_theme || '';
            });
        },
        saveGlobalColors() {
            this.isSavingGlobal = true;
            let formData = new FormData();
            formData.append('brand_background_color_mode', this.globalSettings.brand_background_color_mode || 'global');
            formData.append('brand_background_color_light_theme', this.globalSettings.brand_background_color_light_theme || '');
            formData.append('brand_background_color_dark_theme', this.globalSettings.brand_background_color_dark_theme || '');
            
            axios.post(this.$apiUrl + '/web_settings/save', formData).then(res => {
                if (res.data.status === 1) {
                    this.showMessage("success", __('background_colors_saved_successfully', 'Background Colors Saved Successfully.'));
                } else {
                    this.showError(res.data.message);
                }
            }).catch(error => {
                this.showError(__('something_went_wrong'));
            }).finally(() => {
                this.isSavingGlobal = false;
            });
        },

        fetchActiveLanguages() {

            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    this.activeLanguages = response.data.data || [];

                    const appLocale = window.appLocale || 'en';

                    const currentLanguage = this.activeLanguages.find(
                        lang => lang.code === appLocale
                    );

                    if (currentLanguage) {
                        this.currentLanguageId = currentLanguage.id;
                    } else {
                        const defaultLang = this.activeLanguages.find(l => l.is_default === 1);
                        if (defaultLang) {
                            this.currentLanguageId = defaultLang.id;
                        }
                    }


                });
        },

        getRecords() {

            this.isLoading = true;
            axios.get(this.$apiUrl + '/products/brands', {
                params: {
                    page: this.currentPage,
                    per_page: this.perPage,
                    filter: this.filter
                }
            }).then((response) => {
                this.isLoading = false;
                const data = response.data;
                this.brands = data.data;
                this.totalRows = data.total;

            }).catch(() => {
                this.isLoading = false;
            });
        },
        onBrandSaved(message) {
            this.showMessage('success', message);
            this.getRecords();
            this.edit_record = null;
        },
        // Hidden at once with an Undo toast; deleted on the server after a few seconds.
        deleteRecord(item) {
            undoableDelete({
                message: this.__('brand_deleted', 'Brand deleted') + (item.name ? ': ' + item.name : ''),
                hide: () => { this.brands = this.brands.filter(b => b.id !== item.id); },
                restore: () => this.getRecords(),
                commit: () => axios.post(this.$apiUrl + '/products/brands/delete', { id: item.id }),
            }).then(done => { if (done) this.getRecords(); });
        },
    }
};
</script>
