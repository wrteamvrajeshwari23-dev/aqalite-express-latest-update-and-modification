<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('taxes')" :home-to="panelPath('/dashboard')" />

            <section class="section">
                <div class="card figma-main-section-card">
                    <div class="card-body p-0">

                        <!-- Modern Filter Action Bar -->
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <!-- admin: the API searches title / code over all pages; seller: the whole list is loaded and filtered here -->
                                <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="isAdminPanel && onFilterChange()" />
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                    @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh', 'Refresh') }}</span>
                                </button>
                                <!-- seller: read-only list (tax categories are managed by the admin) -->
                                <button v-if="isAdminPanel" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="edit_record = true">
                                    <i class="fa fa-plus"></i>
                                    <span>{{ __('add_tax') }}</span>
                                </button>
                            </div>
                        </div>
                        <data-table :items="translatedTaxes" :fields="visibleFields" :busy="isLoading" :total-rows="totalRows"
                            v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions"
                            :local-paging="!isAdminPanel" :filter="filter" :server-search="isAdminPanel" v-model:sort-by="sortBy"
                            v-model:sort-desc="sortDesc" :sort-direction="sortDirection">

                            <template #cell(id)="row">
                                {{ row.item.id }}
                            </template>

                            <template #cell(image)="row">
                                <p v-if="row.item.image === ''">{{ __('no_image', 'No Image') }}</p>
                                <img :src="$storageUrl + row.item.image" height="50" v-else />
                            </template>

                            <template #cell(status)="row">
                                <span v-if="row.item.status == 1" class="badge bg-success">{{ __('active') }}</span>
                                <span v-else class="badge bg-danger">{{ __('deactive') }}</span>
                            </template>

                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                                <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                <empty-state v-else icon="receipt" compact :title="__('no_data_found', 'No data found')" />
                            </template>

                            <template #cell(actions)="row">
                                <row-actions @edit="edit_record = row.item" @delete="deleteRecord(row.index, row.item.id)" />
                            </template>
                        </data-table>
                    </div>
                </div>

            </section>
        </div>

        <!-- Add / Edit -->
        <app-edit-record v-if="isAdminPanel && edit_record" :record="edit_record" @modalClose="edit_record = null"></app-edit-record>
    </div>

</template>
<script>
import EditRecord from './Edit.vue';
import PanelContext from '../../../mixins/PanelContext';

/**
 * Taxes, for the admin and the seller panel (PanelContext).
 *   admin   add / edit / delete; $apiUrl/products/taxes paged on the server (limit, offset, search)
 *   seller  read-only: $apiUrl/products/taxes without params (the whole list), paged and filtered in the table.
 *           The old seller page had no actions column either; seller tax edits stay out until a seller form exists.
 */
export default {
    mixins: [PanelContext],
    components: {
        'app-edit-record': EditRecord,
    },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), class: 'text-center', sortable: true, sortDirection: 'desc' },
                { key: 'title', label: __('title'), class: 'text-center' },
                { key: 'percentage', label: __('percentage'), class: 'text-center' },
                { key: 'status', label: __('status'), class: 'text-center' },
                { key: 'actions', label: __('actions') }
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

            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,

            taxes: [],
            isLoading: false,
            loadError: false,
            create_new: null,
            edit_record: null,
            settingModalShow: false,
            currentLanguageId: null,
            activeLanguages: []

        }
    },
    computed: {
        visibleFields() {
            return this.isAdminPanel ? this.fields : this.fields.filter(f => f.key !== 'actions');
        },
        translatedTaxes() {
            if (!this.currentLanguageId || this.taxes.length === 0) {
                return this.taxes;
            }

            return this.taxes.map(tax => {
                const translatedTax = { ...tax };

                if (tax.translations && Array.isArray(tax.translations)) {
                    const translation = tax.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (translation && translation.title && translation.title.trim() !== '') {
                        translatedTax.title = translation.title;
                    }
                }

                return translatedTax;
            });
        },
    },
    watch: {
        // seller: the whole list is loaded once and paged in the table
        currentPage() {
            if (this.isAdminPanel) this.getRecords();
        },
        perPage() {
            if (!this.isAdminPanel) return;
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        },
    },
    created: function () {
        this._recordSavedHandler = (message) => {
            this.showMessage('success', message);
            this.getRecords();
        };
        this.$eventBus.$on('recordSaved', this._recordSavedHandler);

        if (!this.isAdminPanel) {
            this.getRecords();
            return;
        }
        this.fetchActiveLanguages().then(() => {
            this.getRecords();
        });
    },
    beforeUnmount: function () {
        this.$eventBus.$off('recordSaved', this._recordSavedHandler);
    },
    methods: {
        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data && Array.isArray(response.data.data)) {
                        this.activeLanguages = response.data.data;

                        const appLocale = window.appLocale || 'en';

                        // Find language ID for current app_locale code
                        const currentLanguage = this.activeLanguages.find(
                            lang => lang.code === appLocale
                        );

                        if (currentLanguage) {
                            this.currentLanguageId = currentLanguage.id;
                        } else {
                            const defaultLanguage = this.activeLanguages.find(
                                lang => lang.is_default === 1
                            );
                            if (defaultLanguage) {
                                this.currentLanguageId = defaultLanguage.id;
                            }
                        }
                    }
                })
                .catch(error => {
                    console.error('Error loading languages:', error);
                });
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
            axios.get(this.$apiUrl + '/products/taxes', {
                params: this.isAdminPanel ? {
                    limit: this.perPage,
                    offset: (this.currentPage - 1) * this.perPage,
                    // the API searches title / code over all pages
                    search: this.filter || undefined,
                } : {}
            })
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.taxes = data.data;
                    this.totalRows = data.total
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.taxes = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
        // Fill a translated message (with :count) or fall back to English when the key is missing.
        usageMsg(key, fallback, count) {
            const t = __(key);
            return (t && t !== key ? t : fallback).replace(':count', count);
        },
        // One dialog only: an item in use cannot be deleted, so say why instead of asking first.
        cannotDelete(html) {
            this.$swal.fire({ title: __('cannot_delete', 'Cannot delete'), html, icon: 'warning',
                confirmButtonText: __('ok', 'OK'), confirmButtonColor: 'var(--theme-error-500)' });
        },
        deleteRecord(index, id) {
            const tax = this.taxes[index] || {};
            if ((tax.products_count || 0) > 0) {
                return this.cannotDelete(this.usageMsg('tax_category_used_by_products_cannot_be_deleted', 'This tax category is used by :count product(s) and cannot be deleted. Move those products to another tax category first.', tax.products_count));
            }
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('you_want_be_able_to_revert_this'),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {

                if (result.value) {
                    this.isLoading = true
                    let postData = {
                        id: id
                    }
                    axios.post(this.$apiUrl + '/products/taxes/delete', postData)
                        .then((response) => {
                            const data = response.data;
                            if (data.status !== 1) { this.showError(data.message); return; }
                            this.taxes.splice(index, 1);
                            this.showMessage('success', data.message);
                        })
                        .catch(() => this.showError(__('something_went_wrong')))
                        .finally(() => { this.isLoading = false; });
                }
            });
        },
    }
};
</script>
