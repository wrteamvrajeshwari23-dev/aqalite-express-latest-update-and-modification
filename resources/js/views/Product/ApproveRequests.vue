<template>
    <div class="approve-page">
        <div class="page-heading">
            <page-header :title="__('approve_requests')" :home-to="isSellerRoute ? '/seller/dashboard' : '/dashboard'" />

            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">

                        <!-- Modern Filter Action Bar -->
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row p-3">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" :placeholder="__('search', 'Search...')" @update:model-value="applyFilters()" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                    <base-icon name="Funnel" width="16" height="16" useCurrentColor />
                                    <span>{{ __('filters', 'Filters') }}</span>
                                    <i class="bi ms-1" :class="showFilters ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                </button>

                                <b-dropdown variant="figma-columns" no-caret
                                    toggle-class="btn-figma-columns d-flex align-items-center gap-2" v-b-tooltip.hover
                                    :title="__('columns')">
                                    <template #button-content>
                                        <i class="fa fa-th-list"></i>
                                        <span>{{ __('columns') }}</span>
                                    </template>
                                    <b-dropdown-form class="p-2"
                                        style="min-width: 200px; max-height: 300px; overflow-y: auto;">
                                        <div v-for="field in fields.filter(field => field.key !== 'select')" :key="field.key"
                                            class="form-check mb-2">
                                            <input type="checkbox" :id="'col-' + field.key"
                                                v-model="field.visible" class="form-check-input">
                                            <label class="form-check-label ms-2" :for="'col-' + field.key">{{
                                                field.label }}</label>
                                        </div>
                                    </b-dropdown-form>
                                </b-dropdown>

<label v-if="canApprove && viewMode === 'grid'"
                                    class="btn btn-figma-filter d-flex align-items-center gap-2 mb-0">
                                    <input type="checkbox" class="form-check-input m-0" :checked="allPageSelected"
                                        @change="togglePageSelection($event.target.checked)">
                                    <span>{{ __('select_all') }}</span>
                                </label>

                                <div class="view-toggle" role="group" :aria-label="__('view')">
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                                </div>

                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh', 'Refresh') }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Expandable Filter Section -->
                        <b-collapse v-model="showFilters">
                            <div class="figma-filter-section">
                                <div class="row g-4">
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('categories') }}</label>
                                            <AppSelect v-model="category" @change="applyFilters()" :allow-empty="false"
                                                :options="[{ id: '', name: __('all_categories') }, ...(translatedCategories || []).map(c => ({ id: c.id, name: c.name }))]" />
                                        </div>
                                    </div>
                                    <div class="col-md-4" v-if="$roleSeller != login_user.role.name">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('sellers') }}</label>
                                            <AppSelect v-model="seller" :options="[{ id: '', name: __('all_sellers') }, ...(translatedSellers || []).map(x => ({ id: x.id, name: x.name }))]"
                                                :allow-empty="false" :placeholder="__('all_sellers')" @update:model-value="$nextTick(applyFilters)" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </b-collapse>

                        <bulk-action-bar v-if="canApprove" :count="selectedItems.length" @clear="selectedItems = []">
                            <button type="button" class="btn btn-primary" :disabled="approvalBusy" @click="setApproval(selectedItems, 1)">
                                <i class="bi bi-check2-circle"></i> {{ __('approve', 'Approve') }}
                            </button>
                            <button type="button" class="btn btn-outline-danger" :disabled="approvalBusy" @click="setApproval(selectedItems, 2)">
                                <i class="bi bi-x-circle"></i> {{ __('reject', 'Reject') }}
                            </button>
                            <b-spinner v-if="approvalBusy" small class="align-self-center"></b-spinner>
                        </bulk-action-bar>

                        <div v-if="viewMode === 'grid'">
                            <skeleton-grid v-if="isLoading"></skeleton-grid>
                            <div v-else-if="gridProducts.length === 0" class="item-grid-state">
                                <i class="fa" :class="filter ? 'fa-search' : 'fa-inbox'"></i>
                                {{ filter ? __('no_records_matching_your_request') : __('no_records_to_show') }}
                            </div>
                            <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid">
                                <div v-for="item in gridProducts" :key="item.product_variant_id" class="item-card"
                                    :class="{ 'is-selected': selectedItems.includes(item.product_id) }">
                                    <label v-if="canApprove" class="item-card-select mb-0">
                                        <input type="checkbox" v-model="selectedItems" :value="item.product_id" :aria-label="item.name">
                                    </label>
                                    <div class="item-card-media">
                                        <img :src="item.image ? ($storageUrl + item.image) : $placeholderImage" :alt="item.name"
                                            class="approve-card-img" @click="openLightbox(item.image ? ($storageUrl + item.image) : $placeholderImage)" />
                                        <div class="item-card-badges">
                                            <span class="badge" :class="approvalBadge(item).cls">{{ approvalBadge(item).label }}</span>
                                        </div>
                                    </div>
                                    <div class="item-card-body">
                                        <div class="item-card-title" :title="item.name">{{ item.name }}</div>
                                        <div class="item-card-meta" v-if="$roleSeller != login_user.role.name && item.seller_name"
                                            :title="item.seller_name">
                                            <i class="bi bi-shop"></i> {{ item.seller_name }}
                                        </div>
                                        <div class="item-card-meta">
                                            {{ __('id') }}: #{{ item.product_variant_id }} &middot; {{ __('product_id') }}: #{{ item.product_id }}
                                        </div>
                                        <div class="item-card-price">
                                            <template v-if="hasDiscount(item)">
                                                <span>{{ $currency }}{{ $money(item.discounted_price) }}</span>
                                                <del>{{ $currency }}{{ $money(item.price) }}</del>
                                            </template>
                                            <span v-else>{{ $currency }}{{ $money(item.price) }}</span>
                                        </div>
                                        <div class="item-card-stats">
                                            <span class="item-card-chip" v-if="item.variant_label" :title="__('measurement')">
                                                <i class="bi bi-rulers"></i>{{ item.variant_label }}
                                            </span>
                                            <span class="item-card-chip" :title="__('stock')">
                                                <i class="bi bi-box-seam"></i>
                                                <span v-if="item.is_unlimited_stock">{{ __('unlimited') }}</span>
                                                <template v-else>{{ item.stock }}</template>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="item-card-footer">
                                        <a class="btn btn-sm approve-toggle" @click="updateStatusProduct(productIndex(item), item.id)"
                                            v-if="$can('product_update')" v-b-tooltip.hover :title="__('availability')">
                                            <span class="primary-toggal" v-if="item.status == 1"><i
                                                    class="fa fa-toggle-on fa-2x"></i></span>
                                            <span class="text-danger" v-else><i class="fa fa-toggle-off fa-2x"></i></span>
                                        </a>
                                        <div class="item-card-actions">

                                                <row-actions :view-to="{ name: $roleSeller == login_user.role.name ? 'SellerViewProduct' : 'ViewProduct', params: { id: item.id } }"
                                                    :edit-to="{ name: $roleSeller == login_user.role.name ? 'SellerEditProduct' : 'EditProduct', params: { id: item.id } }"
                                                    :can-edit="$can('product_update')" :can-delete="$can('product_delete')"
                                                    @delete="deleteRecord(productIndex(item), item.product_id || item.id)">
                                                    <template #before v-if="canApprove">
                                                        <button type="button" class="figma-action-btn approve-btn-ok" :disabled="approvalBusy"
                                                            v-b-tooltip.hover :title="__('approve', 'Approve')" @click="setApproval([item.product_id], 1)">
                                                            <i class="bi bi-check2-circle"></i>
                                                        </button>
                                                        <button type="button" class="figma-action-btn approve-btn-no" :disabled="approvalBusy"
                                                            v-b-tooltip.hover :title="__('reject', 'Reject')" @click="setApproval([item.product_id], 2)">
                                                            <i class="bi bi-x-circle"></i>
                                                        </button>
                                                    </template>
                                                </row-actions>
                                            </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                            <data-table v-else :items="translatedProducts" :fields="visibleFields" :filter="filter" :filter-included-fields="filterOn"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :busy="isLoading" table-class="approve-table" hide-footer>

                                <template #head(select)>
                                    <input type="checkbox" class="form-check-input" :checked="allPageSelected"
                                        :aria-label="__('select_all')" @change="togglePageSelection($event.target.checked)">
                                </template>
                                <template #cell(select)="row">
                                    <input type="checkbox" class="form-check-input" v-model="selectedItems" :value="row.item.product_id"
                                        :aria-label="row.item.name">
                                </template>


                                <template #cell(seller_name)="row">
                                    {{ row.item.seller_name }}
                                </template>
                                <template #cell(image)="row">
                                    <img :src="row.item.image ? ($storageUrl + row.item.image) : $placeholderImage"
                                        @click="openLightbox(row.item.image ? ($storageUrl + row.item.image) : $placeholderImage)" :alt="__('image', 'Image')"
                                        class="approve-thumb" />
                                </template>
                                <template #cell(variant_label)="row">
                                    {{ row.item.variant_label || '-' }}
                                </template>

                                <template #cell(stock)="row">

                                    <span v-if="row.item.is_unlimited_stock">{{ __('unlimited') }}</span>
                                    <template v-else>
                                        {{ row.item.stock }}
                                    </template>

                                </template>

                                <template #cell(availability)="row">
                                    <a class="btn btn-sm approve-toggle" @click="updateStatusProduct(productIndex(row.item), row.item.id)"
                                        v-if="$can('product_update')">
                                        <span class="primary-toggal" v-if="row.item.status == 1"><i
                                                class="fa fa-toggle-on fa-2x"></i></span>
                                        <span class="text-danger" v-else><i class="fa fa-toggle-off fa-2x"></i></span>
                                    </a>
                                </template>

                                <!-- Status = approval status (availability has its own toggle column) -->
                                <template #cell(status)="row">
                                    <span class="badge" :class="approvalBadge(row.item).cls">{{ approvalBadge(row.item).label }}</span>
                                </template>


                                <template #cell(indicator)="row">
                                    <span class='badge bg-info' v-if="row.item.indicator == 0">{{ __('none') }}</span>
                                    <span class='badge bg-success' v-if="row.item.indicator == 1">{{ __('veg') }}</span>
                                    <span class='badge bg-danger' v-if="row.item.indicator == 2">{{ __('non_veg')
                                        }}</span>
                                </template>
                                <template #cell(return_status)="row">
                                    <span class='badge bg-danger' v-if="row.item.return_status == 0">{{
                                        __('not_allowed') }}</span>
                                    <span class='badge bg-success' v-if="row.item.return_status == 1">{{ __('allowed')
                                        }}</span>
                                </template>
                                <template #cell(cancelable_status)="row">
                                    <span class='badge bg-danger' v-if="row.item.cancelable_status === 0">{{
                                        __('not_allowed') }}</span>
                                    <span class='badge bg-success' v-if="row.item.cancelable_status == 1">{{
                                        __('allowed') }}</span>
                                </template>

                                <template #cell(till_status)="row">
                                    <span class='badge bg-danger' v-if="row.item.till_status == '0'">{{
                                        __('not_applicable') }}</span>
                                    <span class='badge bg-success' v-if="row.item.till_status == '2'">{{
                                        row.item.till_status_name }}</span>
                                    <span class='badge bg-success' v-if="row.item.till_status == '3'">{{
                                        row.item.till_status_name }}</span>
                                    <span class='badge bg-success' v-if="row.item.till_status == '4'">{{
                                        row.item.till_status_name }}</span>
                                    <span class='badge bg-success' v-if="row.item.till_status == '6'">{{
                                        row.item.till_status_name }}</span>
                                </template>

                                <template #cell(actions)="row">
                                    <div class="d-flex gap-1 approve-row-actions">

                                        <row-actions :view-to="{ name: $roleSeller == login_user.role.name ? 'SellerViewProduct' : 'ViewProduct', params: { id: row.item.id } }"
                                            :edit-to="{ name: $roleSeller == login_user.role.name ? 'SellerEditProduct' : 'EditProduct', params: { id: row.item.id } }"
                                            :can-edit="$can('product_update')" :can-delete="$can('product_delete')"
                                            @delete="deleteRecord(productIndex(row.item), row.item.id)">
                                            <template #before v-if="canApprove">
                                                <button type="button" class="figma-action-btn approve-btn-ok" :disabled="approvalBusy"
                                                    v-b-tooltip.hover :title="__('approve', 'Approve')" @click="setApproval([row.item.product_id], 1)">
                                                    <i class="bi bi-check2-circle"></i>
                                                </button>
                                                <button type="button" class="figma-action-btn approve-btn-no" :disabled="approvalBusy"
                                                    v-b-tooltip.hover :title="__('reject', 'Reject')" @click="setApproval([row.item.product_id], 2)">
                                                    <i class="bi bi-x-circle"></i>
                                                </button>
                                            </template>
                                        </row-actions>
                                    </div>
                                </template>
                            </data-table>
                    </div>
                    <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                        :total-rows="totalRows" :page-options="pageOptions" />
                </div>
            </section>
        </div>
    </div>
</template>
<script>
import axios from "axios";
import Auth from '../../Auth.js';
import ViewModeMixin from '../../mixins/ViewModeMixin';
export default {
    mixins: [ViewModeMixin],
    data: function () {
        return {
            login_user: Auth.user,

            fields: [
                { key: 'select', label: '', visible: true, class: 'text-center' },
                { key: 'product_variant_id', label: __('id'), visible: true, sortable: true, sortDirection: 'desc' },
                { key: 'product_id', label: __('product_id'), visible: true, sortable: true, sortDirection: 'desc' },
                { key: 'tax_id', label: __('tax_id'), visible: false, sortable: true, class: 'text-center' },
                { key: 'seller_name', label: __('seller_name'), visible: true, class: 'text-center', sortable: true },
                { key: 'name', label: __('name'), visible: true, sortable: true, class: 'text-center' },
                { key: 'image', label: __('image'), visible: true, class: 'text-center' },
                { key: 'price', label: __('price') + '(' + this.$currency + ')', visible: true, class: 'text-center', sortable: true, formatter: (v) => window.$money(v) },
                { key: 'discounted_price', label: __('discounted_price') + '(' + this.$currency + ')', /*label: 'D.Price',*/ visible: true, class: 'text-center', sortable: true, formatter: (v) => window.$money(v) },
                { key: 'variant_label', label: __('measurement'), visible: true, class: 'text-center', sortable: true },
                { key: 'stock', label: __('stock'), visible: true, class: 'text-center', sortable: true },
                { key: 'availability', label: __('availability'), visible: true, class: 'text-center', sortable: true },
                { key: 'status', label: __('status'), visible: true, class: 'text-center' },
                { key: 'indicator', label: __('indicator'), visible: false, class: 'text-center', sortable: true },
                { key: 'return_status', label: __('return'), visible: false, class: 'text-center', sortable: true },
                { key: 'cancelable_status', label: __('cancellation'), visible: false, class: 'text-center', sortable: true },
                { key: 'till_status', label: __('till_status'), visible: false, class: 'text-center', sortable: true },
                { key: 'actions', label: __('actions'), visible: true }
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
            categories: [],
            sellers: [],
            products: [],

            category: "",
            seller: (Auth.user && Auth.user.role && Auth.user.role.name === "Seller" && Auth.user.seller !== null) ? Auth.user.seller.id : "",
            is_approved: "",

            selectedItems: [], // product ids (approval is per product; rows are variants)
            approvalBusy: false,
            isLoading: false,

            activeImageIndex: 0,
            // Language handling for translations
            currentLanguageId: null,
            activeLanguages: [],
            showFilters: false,
            // The API returns one page at a time (grid view shows the array as is)
            serverPagination: true,
        }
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
    computed: {
        visibleFields() {
            return this.fields.filter(field => field.visible && (field.key !== 'select' || this.canApprove))
        },
        // Approve / reject: admin panel only (a seller cannot approve its own products), same permission as the
        // availability toggle (products/approval needs product_update on the server).
        canApprove() {
            return !this.isSellerRoute && this.$roleSeller != this.login_user.role.name && this.$can('product_update');
        },
        pageProductIds() {
            return [...new Set((this.products || []).map(p => p.product_id))];
        },
        allPageSelected() {
            return this.pageProductIds.length > 0 && this.pageProductIds.every(id => this.selectedItems.includes(id));
        },
        // Grid view cards: same records, search and order as the b-table
        gridProducts() {
            return this.pagedItems(this.gridFilterSort(this.translatedProducts));
        },
        isSellerRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/seller/');
        },
        // Computed property to translate products with seller names and product names
        translatedProducts: function () {
            if (!this.currentLanguageId || this.products.length === 0) {
                return this.products;
            }

            // Get translated sellers for lookup
            const sellersMap = {};
            if (this.translatedSellers && this.translatedSellers.length > 0) {
                this.translatedSellers.forEach(seller => {
                    sellersMap[seller.id] = seller.name;
                });
            }

            return this.products.map(product => {
                const translatedProduct = { ...product };

                // Translate product name
                if (product.translations && Array.isArray(product.translations)) {
                    const translation = product.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedProduct.name = translation.name;
                    }
                }

                // Translate seller name
                if (product.seller_id && sellersMap[product.seller_id]) {
                    translatedProduct.seller_name = sellersMap[product.seller_id];
                }

                return translatedProduct;
            });
        },
        // Computed property to translate categories for dropdown
        translatedCategories: function () {
            if (!this.currentLanguageId || this.categories.length === 0) {
                return this.categories;
            }

            // Get default language ID for fallback
            const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
            const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

            return this.categories.map(category => {
                const translatedCategory = { ...category };
                let translatedName = category.name; // Fallback to main table name

                if (category.translations && Array.isArray(category.translations)) {
                    // First try to find translation for current language
                    let translation = category.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    // If not found, try default language
                    if (!translation && defaultLanguageId) {
                        translation = category.translations.find(
                            t => t.language_id === defaultLanguageId
                        );
                    }

                    // Use translation name if available and not empty
                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedName = translation.name;
                    }
                }

                translatedCategory.name = translatedName;
                return translatedCategory;
            });
        },
        // Computed property to translate sellers for dropdown
        translatedSellers: function () {
            if (!this.currentLanguageId || this.sellers.length === 0) {
                return this.sellers;
            }

            // Get default language ID for fallback
            const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
            const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

            return this.sellers.map(seller => {
                const translatedSeller = { ...seller };
                let translatedName = seller.name; // Fallback to main table name

                if (seller.translations && Array.isArray(seller.translations)) {
                    // First try to find translation for current language
                    let translation = seller.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    // If not found, try default language
                    if (!translation && defaultLanguageId) {
                        translation = seller.translations.find(
                            t => t.language_id === defaultLanguageId
                        );
                    }

                    // Use translation name if available and not empty
                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedName = translation.name;
                    }
                }

                translatedSeller.name = translatedName;
                return translatedSeller;
            });
        },
    },

    mounted() {

    },
    created: function () {
        if (this.$roleSeller === this.login_user.role.name) {
            this.fields.forEach((field, index) => {
                if (field.key === 'seller_name') {

                    this.fields.splice(index, 1);
                }
            });
        }
        // Load languages first so we know currentLanguageId before mapping translations
        this.fetchActiveLanguages().then(() => {
            this.getRecords();
        }).catch(() => {
            this.getRecords();
        });
    },
    methods: {
        // Search or a filter changed: start again on page 1 (the currentPage watcher loads it).
        applyFilters() {
            this.selectedItems = [];
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        },
        togglePageSelection(checked) {
            const ids = this.pageProductIds;
            this.selectedItems = checked
                ? [...new Set([...this.selectedItems, ...ids])]
                : this.selectedItems.filter(id => !ids.includes(id));
        },
        approvalBadge(item) {
            const v = Number(item.is_approved);
            if (v === 1) return { cls: 'bg-success', label: __('approved', 'Approved') };
            if (v === 2) return { cls: 'bg-danger', label: __('rejected', 'Rejected') };
            return { cls: 'bg-warning', label: __('pending', 'Pending') };
        },
        // Approve (1) or reject (2) products. Approved products become visible to customers; rejected ones stay
        // hidden and leave this list (Manage Products > Status: Rejected still shows them).
        setApproval(productIds, value) {
            const ids = [...new Set(productIds)].filter(Boolean);
            if (!ids.length) return;
            const t = (k, f) => { const v = __(k); return v && v !== k ? v : f; };
            const text = value === 1
                ? t('approve_products_confirm', 'Approve :count product(s)? They become visible to customers.')
                : t('reject_products_confirm', 'Reject :count product(s)? They stay hidden from customers and leave this list.');
            this.$swal.fire({
                title: t('are_you_sure', 'Are you sure?'),
                text: text.replace(':count', ids.length),
                icon: 'warning', showCancelButton: true,
                confirmButtonText: value === 1 ? t('approve', 'Approve') : t('reject', 'Reject'),
                cancelButtonText: t('cancel', 'Cancel'),
                confirmButtonColor: value === 1 ? 'var(--theme-primary-500)' : 'var(--theme-error-500)',
                                // Reject: the reason is required; the seller gets it as a panel notification.
                ...(value === 2 ? {
                    input: 'textarea',
                    inputLabel: t('reject_reason', 'Reason for rejection (sent to the seller)'),
                    inputPlaceholder: t('reject_reason_placeholder', 'e.g. Images are blurry, please upload clear photos'),
                    inputAttributes: { maxlength: '500', 'aria-label': t('reject_reason', 'Reason for rejection (sent to the seller)') },
                    inputValidator: (v) => (!v || !String(v).trim()) ? t('reject_reason_required', 'Please enter a reason for the rejection') : undefined,
                } : {}),
            }).then(result => {
                if (!result.value) return;
                this.approvalBusy = true;
                const payload = { ids, is_approved: value };
                if (value === 2) payload.remark = String(result.value).trim();
                axios.post(this.$apiUrl + '/products/approval', payload)
                    .then(({ data }) => {
                        const d = (data && data.data) || {};
                        const lines = (d.errors || []).slice(0, 8).map(e => '#' + e.id + ': ' + String(e.message).replace(/</g, '&lt;'));
                        if (lines.length || data.status !== 1) {
                            this.$swal.fire({ icon: d.done ? 'warning' : 'error', title: data.message || '',
                                html: lines.length ? '<div style="text-align:start;font-size:13px">' + lines.join('<br>') + '</div>' : '' });
                        } else {
                            this.showMessage('success', data.message);
                        }
                        this.selectedItems = this.selectedItems.filter(id => !ids.includes(id));
                        this.getRecords();
                    })
                    .catch(() => this.showError(__('something_went_wrong')))
                    .finally(() => { this.approvalBusy = false; });
            });
        },
        // Grid view: same client-side search (b-table :filter over all fields) and sort as the list view.
        productIndex(item) {
            return this.products.findIndex(product => product.product_variant_id === item.product_variant_id);
        },
        hasDiscount(item) {
            const price = parseFloat(item.price);
            const discounted = parseFloat(item.discounted_price);
            return !isNaN(discounted) && discounted > 0 && (isNaN(price) || discounted < price);
        },
        // Fetch active languages and set current language ID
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
        openLightbox(image) {
            this.$preview(image); // the panel's one preview (utils/imagePreview.js)
        },
        getRecords() {
            this.isLoading = true
            let param = {
                "category": this.category,
                "seller": this.seller,
                "is_approved": 0,
                page: this.currentPage,
                per_page: this.perPage,
                filter: this.filter
            }
            axios.get(this.$apiUrl + '/products', {
                params: param
            }).then((response) => {
                this.isLoading = false;
                this.categories = response.data.data.categories;
                this.sellers = response.data.data.sellers;
                this.products = response.data.data.products;
                this.totalRows = response.data.total
            });
        },

        updateStatusProduct(index, id) {
            this.$swal.fire({
                title: __('are_you_sure', 'Are you Sure?'),
                text: __('you_want_to_change_status', 'You want to change status.'),
                confirmButtonText: __('yes_sure', 'Yes, Sure'),
                cancelButtonText: __('cancel', 'Cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-primary-500)',
                            }).then(result => {

                if (result.value) {
                    this.isLoading = true
                    let postData = {
                        id: id
                    }
                    axios.post(this.$apiUrl + '/products/change', postData)
                        .then((response) => {
                            this.isLoading = false
                            this.getRecords();
                            this.showMessage("success", response.data.message);
                        });
                }
            });
        },
        // Delete-product confirm: says exactly what goes (the server deletes all of it after "Yes").
        productDeleteWarning(count) {
            const t = (k, f) => { const v = __(k); return v && v !== k ? v : f; };
            const what = count > 1
                ? t('delete_products_warning', 'The :count selected products will be deleted permanently, with all their variants and every product and variant image.').replace(':count', count)
                : t('delete_product_warning', 'This product will be deleted permanently, with all its variants and every product and variant image.');
            return '<p class="mb-2">' + what + '</p><p class="mb-0 small">' + t('delete_product_files_note', 'Images are removed from this server and from external storage. Past orders keep their details. This cannot be undone.') + '</p>';
        },
        deleteRecord(index, productId) {
            this.$swal.fire({
                title: (__('delete_product_title') !== 'delete_product_title' ? __('delete_product_title') : 'Delete this product?'),
                html: this.productDeleteWarning(1),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                if (!result.value) return;
                this.isLoading = true;
                axios.post(this.$apiUrl + '/products/delete', { product_id: productId })
                    .then((response) => {
                        const data = response.data;
                        if (data.status !== 1) { this.showError(data.message); return; }
                        this.getRecords();
                        this.showMessage("success", data.message);
                    })
                    .catch(() => this.showError(__('something_went_wrong')))
                    .finally(() => { this.isLoading = false; });
            });
        },
    }
};
</script>

<style scoped>
.approve-page :deep(.approve-thumb) {
    width: 40px;
    height: 40px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    cursor: pointer;
}

/* !important: legacy global .figma-action-btn forces 40px with !important */
.approve-page :deep(.approve-row-actions .figma-action-btn) {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px;
    padding: 0 !important;
    font-size: 14px;
}

.approve-page :deep(.approve-row-actions) {
    flex-wrap: nowrap;
}

.approve-page :deep(.approve-table td:last-child) {
    white-space: nowrap;
}

/* Approve / reject row buttons: status colours on the shared action button (#main: the global
   "#main .figma-action-btn" colour rule uses an id) */
#main .approve-page :deep(.figma-action-btn.approve-btn-ok),
#main .approve-page :deep(.figma-action-btn.approve-btn-ok i) {
    color: var(--theme-success-500) !important;
}

#main .approve-page :deep(.figma-action-btn.approve-btn-no),
#main .approve-page :deep(.figma-action-btn.approve-btn-no i) {
    color: var(--theme-error-500) !important;
}

#main .approve-page :deep(.figma-action-btn.approve-btn-ok:hover) {
    border-color: var(--theme-success-500) !important;
    background: color-mix(in srgb, var(--theme-success-500) 12%, transparent) !important;
}

#main .approve-page :deep(.figma-action-btn.approve-btn-no:hover) {
    border-color: var(--theme-error-500) !important;
    background: color-mix(in srgb, var(--theme-error-500) 12%, transparent) !important;
}

/* Grid card: five buttons (approve, reject, view, edit, delete) wrap instead of overflowing the card */
.approve-page .item-card-actions :deep(> .d-flex) {
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 6px !important;
}

.approve-page .item-card-actions {
    margin-left: auto;
    flex: 1 1 0;
    min-width: 0;
}

.approve-page .approve-card-img {
    cursor: zoom-in;
}

.approve-page :deep(.approve-toggle) {
    padding: 0;
    border: 0;
    line-height: 1;
}

.approve-page :deep(.approve-toggle .fa-2x) {
    font-size: 24px;
}

.approve-page :deep(.approve-toggle .primary-toggal) {
    color: var(--theme-primary-500);
}

@media (max-width: 767.98px) {
    .approve-page :deep(.approve-row-actions) {
        flex-wrap: wrap;
    }

    .approve-page :deep(.approve-table td:last-child) {
        white-space: normal;
    }
}
</style>
