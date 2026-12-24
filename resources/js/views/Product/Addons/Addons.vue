<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('addons', 'Addons')" :home-to="panelPath('/dashboard')" />

            <section class="section">
                <div class="card figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" :placeholder="__('search', 'Search...')" />
                            </div>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <!-- Seller filter (admin): all, admin-created (global), or one seller -->
                                <div v-if="isAdminPanel" class="addon-seller-filter">
                                    <AppSelect v-model="sellerFilter" :options="sellerFilterOptions" label-key="name" track-by="id"
                                        :allow-empty="false" :searchable="sellerFilterOptions.length > 6"
                                        :placeholder="tr('filter_by_seller', 'Filter by seller')" />
                                </div>
                                <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                    @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh', 'Refresh') }}</span>
                                </button>
                                <!-- Admin panel: no "Add" (sellers create add-ons from their own panel; admins can view and delete) -->
                                <button v-if="isSellerPanel && panelCan(null, 'seller_addon_create')" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="edit_record = true">
                                    <i class="fa fa-plus"></i>
                                    <span>{{ __('add_addon_group', 'Add Addon Group') }}</span>
                                </button>
                            </div>
                        </div>

                        <data-table :items="translatedGroups" :fields="fields" :busy="isLoading"
                                :total-rows="totalRows" v-model:current-page="currentPage"
                                v-model:per-page="perPage" :page-options="pageOptions">

                                <!-- Same as Attributes: show where the group is used (it cannot be deleted while in use) -->
                                <template #cell(name)="row">
                                    <div>{{ row.item.name }}</div>
                                    <small v-if="(row.item.products_count || 0) > 0" class="text-muted d-block">
                                        <i class="fa fa-link"></i>
                                        {{ __('used_in', 'Used in') }} {{ row.item.products_count }}
                                        {{ row.item.products_count == 1 ? __('product', 'product') : __('products', 'products') }}
                                    </small>
                                    <small v-if="row.item.in_orders" class="text-muted d-block">
                                        <i class="fa fa-receipt"></i> {{ __('in_carts_or_orders', 'In carts or orders') }}
                                    </small>
                                </template>
                                <template #cell(selection_type)="row">
                                    <span class="badge bg-info text-capitalize">{{ row.item.selection_type }}</span>
                                </template>

                                <template #cell(options_count)="row">
                                    {{ row.item.options_count }}
                                </template>

                                <template #cell(owner)="row">
                                    <span v-if="row.item.is_mine" class="badge bg-secondary">{{ __('mine', 'Mine') }}</span>
                                    <div v-else-if="row.item.seller_id">
                                        <div>{{ row.item.seller ? row.item.seller.name : __('seller', 'Seller') }}</div>
                                        <small class="text-muted">{{ __('id') }} - {{ row.item.seller_id }}</small>
                                    </div>
                                    <span v-else class="badge bg-primary">{{ __('global', 'Global') }}</span>
                                </template>

                                <template #cell(status)="row">
                                    <span v-if="row.item.status == 1" class="badge bg-success">{{ __('active') }}</span>
                                    <span v-else class="badge bg-danger">{{ __('deactive') }}</span>
                                </template>

                                <template #cell(actions)="row">
                                    <!-- Admins can delete but not edit add-ons (the API refuses admin edits) -->
                                    <row-actions v-if="isAdminPanel" center @delete="deleteRecord(row.index, row.item.id)" />
                                    <!-- Seller: edit / delete its own groups; global (admin) groups are read-only -->
                                    <row-actions v-else-if="row.item.seller_id" center :can-edit="panelCan(null, 'seller_addon_update')"
                                        :can-delete="panelCan(null, 'seller_addon_delete')" @edit="edit_record = row.item"
                                        @delete="deleteRecord(row.index, row.item.id)" />
                                    <span v-else class="text-muted small">{{ __('managed_by_admin', 'Managed by admin') }}</span>
                                </template>
                        </data-table>
                    </div>
                </div>
            </section>
        </div>

        <app-edit-record v-if="edit_record" :record="edit_record === true ? null : edit_record"
            @modalClose="edit_record = null"></app-edit-record>
    </div>
</template>
<script>
import EditRecord from './Edit.vue';
import PanelContext from '../../../mixins/PanelContext';

// One page for the admin and seller panels. Admin: /api/products/addons, seller filter, delete only.
// Seller: /api/seller/addons (the app API, unchanged), add / edit / delete of its own groups.
export default {
    mixins: [PanelContext],
    components: {
        'app-edit-record': EditRecord,
    },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), class: 'text-center' },
                { key: 'name', label: __('name'), class: 'text-center' },
                { key: 'selection_type', label: __('selection_type', 'Selection Type'), class: 'text-center' },
                { key: 'options_count', label: __('options', 'Options'), class: 'text-center' },
                { key: 'owner', label: __('owner', 'Owner'), class: 'text-center' },
                { key: 'status', label: __('status'), class: 'text-center' },
                { key: 'actions', label: __('actions'), class: 'text-center', tdClass: 'text-nowrap' },
            ],
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            filter: null,
            groups: [],
            isLoading: false,
            edit_record: null,
            // Seller filter: '' = all sellers, 'global' = admin-created, or a seller id
            sellerFilter: '',
            addonSellers: [],
            currentLanguageId: null,
            activeLanguages: [],
        };
    },
    computed: {
        // Same pattern as Category's translatedCategories / Attributes' translatedAttributes -
        // swap in the currently-selected admin language's translation, falling back to the
        // base (default-language) name when no translation exists for it.
        sellerFilterOptions() {
            return [
                { id: '', name: this.tr('all_sellers', 'All sellers') },
                { id: 'global', name: this.tr('global_addons', 'Global (admin)') },
                ...this.addonSellers,
            ];
        },
        translatedGroups: function () {
            const list = Array.isArray(this.groups) ? this.groups : [];
            if (!this.currentLanguageId || list.length === 0) {
                return list;
            }

            return list.map(group => {
                const translatedGroup = { ...group };

                if (group.translations && Array.isArray(group.translations)) {
                    const translation = group.translations.find(
                        t => Number(t.language_id) === Number(this.currentLanguageId)
                    );
                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedGroup.name = translation.name;
                    }
                }

                return translatedGroup;
            });
        },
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
        filter() {
            this.currentPage = 1;
            this.getRecords();
        },
        sellerFilter() {
            this.currentPage = 1;
            this.getRecords();
        },
    },
    created: function () {
        this._recordSavedHandler = (message) => {
            this.showMessage('success', message);
            this.getRecords();
        };
        this.$eventBus.$on('recordSaved', this._recordSavedHandler);
        if (this.isAdminPanel) this.getAddonSellers();
        this.fetchActiveLanguages().then(() => {
            this.getRecords();
        });
    },
    beforeUnmount: function () {
        this.$eventBus.$off('recordSaved', this._recordSavedHandler);
    },
    methods: {
        apiBase() {
            return this.$apiUrl + (this.isSellerPanel ? '/seller/addons' : '/products/addons');
        },
        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data && Array.isArray(response.data.data)) {
                        this.activeLanguages = response.data.data;

                        const appLocale = window.appLocale || 'en';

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
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        // Sellers that own add-on groups, for the seller filter
        getAddonSellers() {
            axios.get(this.$apiUrl + '/products/addons', { params: { owners: 1 } })
                .then(res => { this.addonSellers = (res.data && res.data.data) || []; })
                .catch(() => { this.addonSellers = []; });
        },
        getRecords() {
            this.isLoading = true;
            const params = {
                page: this.currentPage,
                per_page: this.perPage,
                filter: this.filter || '',
            };
            if (this.isAdminPanel && this.sellerFilter !== '' && this.sellerFilter !== null) {
                params.seller_id = this.sellerFilter;
            }
            axios.get(this.apiBase(), { params }).then((response) => {
                this.isLoading = false;
                let data = response.data;
                this.groups = data.data;
                this.totalRows = data.total;
            }).catch(() => { this.isLoading = false; });
        },
        // Fill a translated message (with :count) or fall back to English when the key is missing.
        usageMsg(key, fallback, count) {
            const t = __(key);
            return (t && t !== key ? t : fallback).replace(':count', count);
        },
        // A group in use cannot be deleted: say why in the first (and only) dialog.
        deleteRecord(index, id) {
            const group = this.groups[index] || {};
            const reason = (group.products_count || 0) > 0
                ? this.usageMsg('addon_group_in_use_cannot_be_deleted',
                    'This add-on group is used by :count product(s) and cannot be deleted. Remove it from those products first.', group.products_count)
                : (group.in_orders ? this.usageMsg('addon_group_in_orders_cannot_be_deleted',
                    'This add-on group cannot be deleted because its options are in customer carts or past orders.', 0) : '');
            if (reason) {
                this.$swal.fire({
                    title: __('cannot_delete', 'Cannot delete'),
                    html: reason,
                    icon: 'warning',
                    confirmButtonText: __('ok', 'OK'),
                    confirmButtonColor: 'var(--theme-error-500)',
                });
                return;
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
                    this.isLoading = true;
                    axios.post(this.apiBase() + '/delete', { id: id })
                        .then((response) => {
                            // A group in use (on products, or in carts / orders) is refused: keep the row, say why.
                            if (response.data.status !== 1) {
                                this.showError(response.data.message);
                                return;
                            }
                            this.groups.splice(index, 1);
                            this.showMessage('success', response.data.message);
                        })
                        .catch(() => this.showError(this.__('something_went_wrong')))
                        .finally(() => { this.isLoading = false; });
                }
            });
        },
    }
};
</script>

<style scoped>
/* Seller filter beside Refresh */
.addon-seller-filter { min-width: 220px; }
</style>
