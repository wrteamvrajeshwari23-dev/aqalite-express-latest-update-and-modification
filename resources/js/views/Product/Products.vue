<template>
    <div class="products-page">
        <div class="page-heading">
            <page-header :title="__('manage_products')" :home-to="isSellerRoute ? '/seller/dashboard' : '/dashboard'"
                spacing="mb-2" />

            <section class="section">
                <div class="figma-main-section-card products-list-card">
                    <div class="card-body p-0">
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-3 figma-action-bar-row p-3">
                            <div class="flex-grow-1" style="min-width: 250px;">
                                <search-box v-model="filter" @input="applyFilters()" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap flex-shrink-0">
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    :class="{ 'active': showFilters }" @click="showFilters = !showFilters">
                                    <base-icon name="Funnel" width="16" height="16" useCurrentColor />
                                    <span>{{ __('filters') }}</span>
                                    <i class="bi ms-1" :class="showFilters ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                </button>

                                <button v-if="$can('product_delete')" class="btn btn-figma-filter d-flex align-items-center gap-2 products-bulk-delete"
                                    @click="multipleDelete" :disabled="selectedItems.length === 0">
                                    <i class="bi bi-trash"></i>
                                    <span>{{ __('bulk_delete') }}</span>
                                </button>

                                <label v-if="viewMode === 'grid'"
                                    class="btn btn-figma-filter d-flex align-items-center gap-2 mb-0 products-select-all">
                                    <input type="checkbox" v-model="all_select" @click="allSelectCheckBox"
                                        class="form-check-input m-0">
                                    <span>{{ __('select_all') }}</span>
                                </label>

                                <div class="view-toggle" role="group" :aria-label="__('view')">
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                                </div>

                                <!-- Seller panel: its own export (seller/products/export, own products only) -->
                                <export-csv-button :path="isSellerRoute ? '/seller/products/export' : '/exports/products'"
                                    :params="() => (isSellerRoute ? { category, is_approved, filter } : { category, seller, is_approved, filter })" filename="products.csv" />

                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                                <!-- shared picker: hidden columns are remembered per login (localStorage + server) -->
                                <column-picker v-if="viewMode === 'list'" :fields="fields"
                                    :storage-key="isSellerRoute ? 'seller_products' : 'products'" />
                                <template v-if="$roleSeller == login_user.role.name">
                                    <router-link v-if="$sellerCan('product_create')" to="/seller/manage_products/create"
                                        class="btn btn-figma-filter d-flex align-items-center gap-2">
                                        <i class="fa fa-plus"></i>
                                        <span>{{ __('add_product') }}</span>
                                    </router-link>
                                </template>
                                <template v-else>
                                    <router-link v-if="$can('product_create')" to="/manage_products/create"
                                        class="btn btn-figma-filter d-flex align-items-center gap-2">
                                        <i class="fa fa-plus"></i>
                                        <span>{{ __('add_product') }}</span>
                                    </router-link>
                                </template>
                            </div>
                        </div>

                        <b-collapse v-model="showFilters">
                            <div class="figma-filter-section">
                                <div class="row g-4">
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('category') }}</label>
                                            <AppSelect v-model="category" @change="applyFilters()" :allow-empty="false"
                                                :options="[{ id: '', name: __('all_categories') }, ...(translatedCategories || []).map(c => ({ id: c.id, name: c.name }))]" />
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="figma-filter-group">
                                            <label class="figma-filter-label">{{ __('status') }}</label>
                                            <AppSelect v-model="is_approved" @change="applyFilters()" :allow-empty="false"
                                                :options="[{ id: '', name: __('all_statuses') }, { id: '1', name: __('approved') }, { id: '0', name: __('pending_review', 'Pending review') }, { id: '2', name: __('rejected', 'Rejected') }]" />
                                        </div>
                                    </div>
                                    <template v-if="$roleSeller != login_user.role.name">
                                        <div class="col-md-4">
                                            <div class="figma-filter-group">
                                                <label class="figma-filter-label">{{ __('seller') }}</label>
                                                <AppSelect v-model="seller" :options="[{ id: '', name: __('all_sellers') }, ...(translatedSellers || []).map(x => ({ id: x.id, name: x.name }))]"
                                                    :allow-empty="false" :placeholder="__('all_sellers')" @update:model-value="$nextTick(applyFilters)" />
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </b-collapse>

                        <bulk-action-bar :count="selectedProductIds.length" @clear="selectedItems = []; all_select = false">
                            <button type="button" class="btn btn-primary" :disabled="bulkBusy" @click="bulkProductStatus(1)">
                                <i class="bi bi-eye"></i> {{ __('set_active', 'Set active') }}
                            </button>
                            <button type="button" class="btn btn-outline-secondary" :disabled="bulkBusy" @click="bulkProductStatus(0)">
                                <i class="bi bi-eye-slash"></i> {{ __('set_inactive', 'Set inactive') }}
                            </button>
                            <b-spinner v-if="bulkBusy" small class="align-self-center"></b-spinner>
                        </bulk-action-bar>

                        <div v-if="viewMode === 'grid'">
                            <skeleton-grid v-if="isLoading"></skeleton-grid>
                            <div v-else-if="gridProducts.length === 0">
                                <empty-state v-if="hasListFilters" icon="search" :title="__('no_match', 'No match')"
                                    :text="__('no_records_matching_your_request')" :action-label="__('clear_filters', 'Clear filters')" action-icon="x"
                                    @action="clearListFilters" />
                                <empty-state v-else icon="box-seam" :title="__('no_products_yet', 'No products yet')"
                                    :text="__('no_products_yet_hint', 'Add your first product, or upload many at once from a file.')">
                                    <router-link v-if="canAddProduct" :to="isSellerRoute ? '/seller/manage_products/create' : '/manage_products/create'" class="btn btn-primary btn-sm">
                                        <i class="bi bi-plus"></i> {{ __('add_product') }}
                                    </router-link>
                                    <router-link v-if="canBulkUpload" :to="isSellerRoute ? '/seller/bulk_upload' : '/bulk_upload'" class="btn btn-sm products-empty-secondary">
                                        <i class="bi bi-upload"></i> {{ __('bulk_upload') }}
                                    </router-link>
                                </empty-state>
                            </div>
                            <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid">
                                <div v-for="item in gridProducts" :key="item.product_variant_id" class="item-card"
                                    :class="{ 'is-selected': selectedItems.includes(item.product_variant_id) }">
                                    <label class="item-card-select mb-0">
                                        <input type="checkbox" v-model="selectedItems" @change="selectCheckBox"
                                            :value="item.product_variant_id" :aria-label="item.name">
                                    </label>
                                    <div class="item-card-media">
                                        <img :src="item.image ? ($storageUrl + item.image) : $placeholderImage" :alt="item.name"
                                            class="products-card-img" @click="openLightbox(item.image ? ($storageUrl + item.image) : $placeholderImage)" />
                                        <div class="item-card-badges">
                                            <span class="badge bg-success" v-if="item.is_approved == 1">{{ __('approved') }}</span>
                                            <span class="badge bg-danger" v-else-if="item.is_approved == 2">{{ __('rejected', 'Rejected') }}</span>
                                            <span class="badge bg-warning" v-else>{{ __('pending_review', 'Pending review') }}</span>
                                        </div>
                                    </div>
                                    <div class="item-card-body">
                                        <div class="item-card-title" :title="item.name">{{ item.name }}</div>
                                        <div class="item-card-meta" v-if="$roleSeller != login_user.role.name && item.seller_name"
                                            :title="item.seller_name">
                                            <i class="bi bi-shop"></i> {{ item.seller_name }}
                                        </div>
                                        <div class="item-card-meta">
                                            {{ __('product_id') }}: #{{ item.product_id }}
                                        </div>
                                        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                            <div class="item-card-price">
                                                <span v-if="priceRange(item)">{{ priceRange(item) }}</span>
                                                <template v-else-if="hasDiscount(item)">
                                                    <span>{{ $currency }}{{ $money(item.discounted_price) }}</span>
                                                    <del>{{ $currency }}{{ $money(item.price) }}</del>
                                                </template>
                                                <span v-else>{{ $currency }}{{ $money(item.price) }}</span>
                                            </div>
                                            <button type="button" class="products-variants-link" @click="variantsOf = item">
                                                {{ variantCountText(item) }}
                                            </button>
                                        </div>
                                        <div class="item-card-stats" v-if="item.return_status == 1 || item.cancelable_status == 1">
                                            <span class="item-card-chip" v-if="item.return_status == 1">
                                                <i class="bi bi-arrow-counterclockwise"></i>{{ __('return') }}
                                            </span>
                                            <span class="item-card-chip" v-if="item.cancelable_status == 1">
                                                <i class="bi bi-x-circle"></i>{{ __('cancellation') }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="item-card-footer">
                                        <div class="item-card-actions">

                                                <template v-if="$roleSeller == login_user.role.name">
                                                    <router-link
                                                        :to="{ name: 'SellerViewProduct', params: { id: item.id } }"
                                                        class="figma-action-btn" v-b-tooltip.hover :title="__('view')">
                                                        <i class="bi bi-eye"></i>
                                                    </router-link>
                                                    <router-link
                                                        :to="{ name: 'SellerEditProduct', params: { id: item.id } }"
                                                        class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                                        :title="__('edit')">
                                                        <i class="bi bi-pencil"></i>
                                                    </router-link>
                                                    <router-link
                                                        :to="{ name: 'SellerProductRatings', params: { id: item.id } }"
                                                        class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                                        :title="__('view_ratings')">
                                                        <i class="bi bi-star"></i>
                                                    </router-link>
                                                    <router-link
                                                        :to="{ name: 'SellerCloneProduct', params: { id: item.id, clone: true } }"
                                                        class="figma-action-btn" v-if="$can('product_update') && $sellerCan('product_create')" v-b-tooltip.hover
                                                        :title="__('clone_product')">
                                                        <i class="bi bi-files"></i>
                                                    </router-link>
                                                </template>
                                                <template v-else>
                                                    <router-link
                                                        :to="{ name: 'ViewProduct', params: { id: item.id } }"
                                                        class="figma-action-btn" v-b-tooltip.hover :title="__('view')">
                                                        <i class="bi bi-eye"></i>
                                                    </router-link>
                                                    <router-link
                                                        :to="{ name: 'EditProduct', params: { id: item.id } }"
                                                        class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                                        :title="__('edit')">
                                                        <i class="bi bi-pencil"></i>
                                                    </router-link>
                                                    <router-link
                                                        :to="{ name: 'ProductRatings', params: { id: item.id } }"
                                                        class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                                        :title="__('view_ratings')">
                                                        <i class="bi bi-star"></i>
                                                    </router-link>
                                                    <router-link
                                                        :to="{ name: 'CloneProduct', params: { id: item.id, clone: true } }"
                                                        class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                                        :title="__('clone_product')">
                                                        <i class="bi bi-files"></i>
                                                    </router-link>
                                                </template>

                                                <button class="figma-action-btn figma-delete-btn"
                                                    @click="deleteRecord(productIndex(item), item.product_id || item.id)"
                                                    v-if="$can('product_delete')" v-b-tooltip.hover :title="__('delete')">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <data-table v-else table-class="products-table" :items="translatedProducts" :fields="visibleFields" :filter="filter"
                            :filter-included-fields="filterOn" v-model:sort-by="sortBy" v-model:sort-desc="sortDesc"
                            :sort-direction="sortDirection" :busy="isLoading" hide-footer>

                            <!-- Nothing at all: first steps. Search / filter found nothing: say so and offer to clear. -->
                            <template #empty>
                                <empty-state v-if="hasListFilters" compact icon="search" :title="__('no_match', 'No match')"
                                    :text="__('no_records_matching_your_request')" :action-label="__('clear_filters', 'Clear filters')" action-icon="x"
                                    @action="clearListFilters" />
                                <empty-state v-else icon="box-seam" :title="__('no_products_yet', 'No products yet')"
                                    :text="__('no_products_yet_hint', 'Add your first product, or upload many at once from a file.')">
                                    <router-link v-if="canAddProduct" :to="isSellerRoute ? '/seller/manage_products/create' : '/manage_products/create'" class="btn btn-primary btn-sm">
                                        <i class="bi bi-plus"></i> {{ __('add_product') }}
                                    </router-link>
                                    <router-link v-if="canBulkUpload" :to="isSellerRoute ? '/seller/bulk_upload' : '/bulk_upload'" class="btn btn-sm products-empty-secondary">
                                        <i class="bi bi-upload"></i> {{ __('bulk_upload') }}
                                    </router-link>
                                </empty-state>
                            </template>

                            <template #head(select)="row">
                                <input type="checkbox" v-model="all_select" @click="allSelectCheckBox"
                                    class="form-check-input">
                            </template>
                            <template #cell(select)="row">
                                <input type="checkbox" v-model="selectedItems" @change="selectCheckBox"
                                    :value="row.item.product_variant_id" class="form-check-input">
                            </template>

                            <template #cell(variants)="row">
                                <button type="button" class="products-variants-link" @click="variantsOf = row.item">
                                    {{ variantCountText(row.item) }}
                                </button>
                            </template>
                            <template #cell(price)="row">
                                {{ priceRange(row.item) || $money(row.item.price) }}
                            </template>
                            <template #cell(discounted_price)="row">
                                {{ (row.item.variants || []).length > 1 ? '—' : $money(row.item.discounted_price) }}
                            </template>

                            <template #cell(seller_name)="row">
                                {{ row.item.seller_name }}
                            </template>

                            <template #cell(image)="row">
                                <img :src="row.item.image ? ($storageUrl + row.item.image) : $placeholderImage"
                                    @click="openLightbox(row.item.image ? ($storageUrl + row.item.image) : $placeholderImage)" :alt="__('image', 'Image')"
                                    class="product-thumb" />
                            </template>

                            <template #cell(is_approved)="row">
                                <span class='badge bg-success' v-if="row.item.is_approved == 1">{{ __('approved')
                                }}</span>
                                <span class='badge bg-danger' v-else-if="row.item.is_approved == 2">{{ __('rejected', 'Rejected') }}</span>
                                <span class='badge bg-warning' v-else>{{ __('pending_review', 'Pending review') }}</span>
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

                            <template #cell(actions)="row">
                                <div class="d-flex gap-1 product-row-actions">

                                    <template v-if="$roleSeller == login_user.role.name">
                                        <router-link
                                            :to="{ name: 'SellerViewProduct', params: { id: row.item.id } }"
                                            class="figma-action-btn" v-b-tooltip.hover :title="__('view')">
                                            <i class="bi bi-eye"></i>
                                        </router-link>
                                        <router-link
                                            :to="{ name: 'SellerEditProduct', params: { id: row.item.id } }"
                                            class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                            :title="__('edit')">
                                            <i class="bi bi-pencil"></i>
                                        </router-link>
                                        <router-link
                                            :to="{ name: 'SellerProductRatings', params: { id: row.item.id } }"
                                            class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                            :title="__('view_ratings')">
                                            <i class="bi bi-star"></i>
                                        </router-link>
                                        <router-link
                                            :to="{ name: 'SellerCloneProduct', params: { id: row.item.id, clone: true } }"
                                            class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                            :title="__('clone_product')">
                                            <i class="bi bi-files"></i>
                                        </router-link>
                                    </template>
                                    <template v-else>
                                        <router-link
                                            :to="{ name: 'ViewProduct', params: { id: row.item.id } }"
                                            class="figma-action-btn" v-b-tooltip.hover :title="__('view')">
                                            <i class="bi bi-eye"></i>
                                        </router-link>
                                        <router-link
                                            :to="{ name: 'EditProduct', params: { id: row.item.id } }"
                                            class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                            :title="__('edit')">
                                            <i class="bi bi-pencil"></i>
                                        </router-link>
                                        <router-link
                                            :to="{ name: 'ProductRatings', params: { id: row.item.id } }"
                                            class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                            :title="__('view_ratings')">
                                            <i class="bi bi-star"></i>
                                        </router-link>
                                        <router-link
                                            :to="{ name: 'CloneProduct', params: { id: row.item.id, clone: true } }"
                                            class="figma-action-btn" v-if="$can('product_update')" v-b-tooltip.hover
                                            :title="__('clone_product')">
                                            <i class="bi bi-files"></i>
                                        </router-link>
                                    </template>

                                    <button class="figma-action-btn figma-delete-btn"
                                        @click="deleteRecord(productIndex(row.item), row.item.id)"
                                        v-if="$can('product_delete')" v-b-tooltip.hover :title="__('delete')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </template>

                        </data-table>
                        <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                            :total-rows="totalRows" :page-options="pageOptions" />
                    </div>
                </div>

            </section>
        </div>

        <!-- All variants of one product -->
        <b-modal :model-value="!!variantsOf" @hidden="variantsOf = null" size="xl" centered no-footer no-fade scrollable
            :title="variantsOf ? __('variants') + ' — ' + variantsOf.name : ''">
            <div v-if="variantsOf" class="variant-grid">
                <div v-for="v in variantsOf.variants" :key="v.product_variant_id" class="variant-tile">
                    <img :src="v.image ? ($storageUrl + v.image) : $placeholderImage" :alt="v.label || variantsOf.name" class="variant-tile__img">
                    <div class="variant-tile__info">
                        <div class="variant-tile__name" :title="variantsOf.name">{{ variantsOf.name }}</div>
                        <span v-if="v.label" class="variant-tile__label"><bdi>{{ v.label }}</bdi></span>
                        <div class="variant-tile__id">{{ __('id') }}: #{{ v.product_variant_id }}</div>
                        <div class="variant-tile__bottom">
                            <span class="variant-tile__price">
                                {{ $currency }}{{ $money(hasDiscount(v) ? v.discounted_price : v.price) }}
                                <del v-if="hasDiscount(v)">{{ $currency }}{{ $money(v.price) }}</del>
                            </span>
                            <span class="variant-tile__stock" :class="{ 'is-out': isSoldOut(v) }">{{ stockText(v) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </b-modal>
    </div>
</template>
<script>
import axios from "axios";
import Auth from '../../Auth.js';
import ViewModeMixin from '../../mixins/ViewModeMixin';
export default {
    mixins: [ViewModeMixin],
    data: function () {
        // Search, filters and page live in the route query (?q=&category=&seller=&status=&page=&per_page=), so
        // coming back from a product (or reloading) shows the same list.
        const q = this.$route.query || {};
        const str = (v) => (v === undefined || v === null ? '' : String(v));
        const isSeller = !!(Auth.user && Auth.user.role && Auth.user.role.name === "Seller" && Auth.user.seller !== null);
        const startPage = parseInt(q.page, 10) > 0 ? parseInt(q.page, 10) : 1;
        const startPerPage = parseInt(q.per_page, 10) > 0 ? parseInt(q.per_page, 10) : this.$perPage;
        const startCategory = str(q.category);
        const startStatus = ['0', '1', '2'].includes(str(q.status)) ? str(q.status) : '';
        const startSeller = isSeller ? '' : str(q.seller);
        return {
            login_user: Auth.user,

            // No sortable columns: the API returns one page (ordered newest first, no sort parameter), so sorting
            // in the browser only reordered the visible page.
            fields: [
                { key: 'select', label: '', class: 'text-center' },
                { key: 'product_id', label: __('product_id'), class: 'text-center' },
                { key: 'tax_id', label: __('tax_id'), hidden: true, class: 'text-center' },
                { key: 'seller_name', label: __('seller_name'), class: 'text-center' },
                { key: 'name', label: __('name'), class: 'text-center' },
                { key: 'image', label: __('image'), class: 'text-center' },
                { key: 'variants', label: __('variants'), class: 'text-center' },
                { key: 'price', label: __('price') + '(' + this.$currency + ')', class: 'text-center', formatter: (v) => window.$money(v) },
                { key: 'discounted_price', label: __('discounted_price') + '(' + this.$currency + ')', class: 'text-center', formatter: (v) => window.$money(v) },
                { key: 'is_approved', label: __('is_approved'), class: 'text-center' },
                { key: 'return_status', label: __('return'), hidden: true, class: 'text-center' },
                { key: 'cancelable_status', label: __('cancellation'), hidden: true, class: 'text-center' },
                { key: 'actions', label: __('actions') }
            ],
            totalRows: 1,
            currentPage: startPage,
            perPage: startPerPage,
            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: str(q.q) || null,
            filterOn: [],
            categories: [],
            sellers: [],
            products: [],

            category: startCategory,
            seller: isSeller ? Auth.user.seller.id : startSeller,
            is_approved: startStatus,

            selectedItems: [],
            variantsOf: null, // product whose variants popup is open
            variantProduct: {}, // product_variant_id -> product_id, for bulk status
            bulkBusy: false,
            select: '',
            all_select: false,
            isLoading: true, // until the first load finishes: skeleton instead of "no records"
            showFilters: !!(startCategory || startStatus || startSeller), // restored filters stay visible

            currentLanguageId: null,
            activeLanguages: [],
            // The API returns one page at a time (grid view shows the array as is)
            serverPagination: true,
        }
    },
    computed: {
        // Selected rows are variants; bulk status works on their products.
        selectedProductIds() {
            return [...new Set(this.selectedItems.map(v => this.variantProduct[v]).filter(Boolean))];
        },
        pageStart() {
            if (this.totalRows === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
        visibleFields() {
            return this.fields.filter(field => !field.hidden)
        },
        // Grid view cards: same records, search and order as the b-table
        gridProducts() {
            return this.pagedItems(this.gridFilterSort(this.translatedProducts));
        },
        // Search or any filter is on (an empty list then means "no match", not "no products yet").
        hasListFilters() {
            return !!(this.filter || (this.category !== '' && this.category !== null) || (this.is_approved !== '' && this.is_approved !== null)
                || (!this.isSellerRoute && this.seller !== '' && this.seller !== null));
        },
        canAddProduct() {
            return this.isSellerRoute ? this.$sellerCan('product_create') : this.$can('product_create');
        },
        canBulkUpload() {
            return this.isSellerRoute ? this.$sellerCan('manage_product_bulk_upload') : this.$can('manage_product_bulk_upload');
        },
        isSellerRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/seller/');
        },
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
        if (!this.$can('product_list')) {
            this.showError(__('no_permission_to_view_page', 'You do not have permission to view this page.'));
            this.$router.back();
        }
        if (this.$roleSeller === this.login_user.role.name) {
            this.fields.forEach((field, index) => {
                if (field.key === 'seller_name') {
                    this.fields.splice(index, 1);
                }
            });
        }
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
        category() {
            this.resetSelection();
        },
        seller() {
            this.resetSelection();
        },
        is_approved() {
            this.resetSelection();
        },
        filter() {
            this.resetSelection();
        },
    },
    methods: {
        // Grid view: same client-side search (b-table :filter over all fields) and sort as the list view.
        productIndex(item) {
            return this.products.findIndex(product => product.product_variant_id === item.product_variant_id);
        },
        variantCountText(item) {
            const count = (item.variants || []).length || 1;
            return count + ' ' + (count > 1 ? this.__('variants', 'Variants') : this.__('variant', 'Variant'));
        },
        // "₹10 – ₹30" when the variants are priced differently, else '' (the single price is shown as usual).
        priceRange(item) {
            const prices = (item.variants || []).map(v => Number(this.hasDiscount(v) ? v.discounted_price : v.price));
            if (prices.length < 2) return '';
            const low = Math.min(...prices);
            const high = Math.max(...prices);
            return low === high ? '' : this.$currency + this.$money(low) + ' – ' + this.$currency + this.$money(high);
        },
        isSoldOut(variant) {
            if (Number(variant.status) === 0) return true;
            return Number(this.variantsOf && this.variantsOf.is_unlimited_stock) !== 1 && Number(variant.stock) <= 0;
        },
        stockText(variant) {
            if (this.isSoldOut(variant)) return this.__('sold_out', 'Sold Out');
            if (Number(this.variantsOf && this.variantsOf.is_unlimited_stock) === 1) return this.__('unlimited', 'Unlimited');
            return Number(variant.stock) + ' ' + this.__('in_stock', 'In stock');
        },
        hasDiscount(item) {
            const price = parseFloat(item.price);
            const discounted = parseFloat(item.discounted_price);
            return !isNaN(discounted) && discounted > 0 && (isNaN(price) || discounted < price);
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
        openLightbox(image) {
            this.$preview(image); // the panel's one preview (utils/imagePreview.js)
        },
        // Set every selected product active (1) or inactive (0), through the same status change as one product.
        bulkProductStatus(status) {
            const ids = this.selectedProductIds;
            const label = status ? this.__('set_active', 'Set active') : this.__('set_inactive', 'Set inactive');
            this.$swal.fire({
                title: this.__('are_you_sure', 'Are you sure?'),
                text: label + ': ' + ids.length + ' ' + this.__('products', 'products'),
                icon: 'warning', showCancelButton: true,
                confirmButtonText: this.__('yes_sure', 'Yes, sure'), cancelButtonText: this.__('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',             }).then(result => {
                if (!result.value) return;
                this.bulkBusy = true;
                // Seller panel: seller/products/bulk_status changes only the seller's own products.
                const url = this.isSellerRoute ? this.$sellerApiUrl + '/products/bulk_status' : this.$apiUrl + '/bulk/products/status';
                axios.post(url, { ids, status })
                    .then(({ data }) => {
                        const d = (data && data.data) || {};
                        const lines = (d.errors || []).slice(0, 8).map(e => '#' + e.id + ': ' + String(e.message).replace(/</g, '&lt;'));
                        this.$swal.fire({ icon: d.done ? (d.skipped ? 'warning' : 'success') : 'error', title: data.message || '',
                            html: lines.length ? '<div style="text-align:start;font-size:13px">' + lines.join('<br>') + '</div>' : '' });
                        this.selectedItems = [];
                        this.all_select = false;
                        this.getRecords();
                    })
                    .catch(() => this.showError(this.__('something_went_wrong')))
                    .finally(() => { this.bulkBusy = false; });
            });
        },
        clearListFilters() {
            this.filter = null;
            this.category = '';
            this.is_approved = '';
            if (!this.isSellerRoute) this.seller = '';
            this.applyFilters();
        },
        // Search or a filter changed: start again on page 1 (the currentPage watcher loads it).
        applyFilters() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        },
        // Mirror search / filters / page into the URL (replace: no extra history entries).
        syncQuery() {
            const query = {};
            if (this.filter) query.q = String(this.filter);
            if (this.category !== '' && this.category !== null) query.category = String(this.category);
            if (!this.isSellerRoute && this.seller !== '' && this.seller !== null) query.seller = String(this.seller);
            if (this.is_approved !== '' && this.is_approved !== null) query.status = String(this.is_approved);
            if (this.currentPage > 1) query.page = String(this.currentPage);
            if (this.perPage && this.perPage !== this.$perPage) query.per_page = String(this.perPage);
            const cur = this.$route.query || {};
            const same = Object.keys(query).length === Object.keys(cur).length
                && Object.keys(query).every(k => String(cur[k]) === query[k]);
            if (!same) this.$router.replace({ query }).catch(() => {});
        },
        getRecords() {
            this.isLoading = true
            this.syncQuery();
            let param = {
                "category": this.category,
                "seller": this.seller,
                "is_approved": this.is_approved,
                page: this.currentPage,
                per_page: this.perPage,
                filter: this.filter,
                group: 'product' // one row per product, its variants inside
            }
            axios.get(this.$apiUrl + '/products', {
                params: param
            }).then((response) => {
                this.isLoading = false;
                this.categories = response.data.data.categories;
                this.sellers = response.data.data.sellers;
                this.products = response.data.data.products;
                (this.products || []).forEach(p => { this.variantProduct[p.product_variant_id] = p.product_id; });
                this.totalRows = response.data.total
                // Page changed: re-derive "Select All" from the new page's rows
                this.selectCheckBox();

            }).catch((error) => {
                this.isLoading = false;
                this.showError(error.response && error.response.data && error.response.data.message
                    ? error.response.data.message : __('something_went_wrong'));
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
        // Deletes the whole product (all variants and images), so every row of it leaves the list.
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
                        if (data.status === 1) {
                            this.selectedItems = [];
                            this.getRecords();
                            this.showMessage("success", data.message);
                        } else {
                            this.showMessage("error", data.message);
                        }
                    })
                    .catch(() => this.showError(__('something_went_wrong')))
                    .finally(() => { this.isLoading = false; });
            });
        },
        allSelectCheckBox() {
            if (this.all_select === false) {
                this.all_select = true;
                // Get all products from current page (considering filters)
                this.products.forEach(product => {
                    // Only add if not already selected to avoid duplicates
                    if (!this.selectedItems.includes(product.product_variant_id)) {
                        this.selectedItems.push(product.product_variant_id);
                    }
                });
            } else {
                this.all_select = false;
                // Remove only the products from current page from selected items
                const currentPageProductIds = this.products.map(product => product.product_variant_id);
                this.selectedItems = this.selectedItems.filter(id => !currentPageProductIds.includes(id));
            }
        },
        selectCheckBox() {
            let uniqueSelectedItems = [...new Set(this.selectedItems)];
            // Get current page product IDs
            const currentPageProductIds = this.products.map(product => product.product_variant_id);
            // Check if all current page products are selected
            const allCurrentPageSelected = currentPageProductIds.every(id => uniqueSelectedItems.includes(id));
            this.all_select = allCurrentPageSelected && currentPageProductIds.length > 0;
        },
        resetSelection() {
            // Reset selection when filters change
            this.selectedItems = [];
            this.all_select = false;
        },
        multipleDelete() {
            let uniqueSelectedItems = [...new Set(this.selectedItems)];
            if (uniqueSelectedItems.length !== 0) {
                // Selected rows are variants: count the products behind them (all of each product is deleted).
                const productCount = new Set(this.products.filter(p => uniqueSelectedItems.includes(p.product_variant_id)).map(p => p.product_id || p.id)).size || uniqueSelectedItems.length;
                this.$swal.fire({
                title: (__('delete_products_title') !== 'delete_products_title' ? __('delete_products_title') : 'Delete selected products?'),
                html: this.productDeleteWarning(productCount),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                    if (result.value) {
                        let ids = uniqueSelectedItems.toString();
                        this.isLoading = true
                        let postData = {
                            ids: ids
                        }
                        axios.post(this.$apiUrl + '/products/multiple_delete', postData)
                            .then((response) => {
                                this.isLoading = false
                                let data = response.data;
                                this.getRecords();
                                this.selectedItems = [];
                                this.all_select = false;
                                this.showMessage("success", data.message);

                            });
                    }
                });
            } else {
                this.showWarning(__('select_at_least_one_record', 'Select at least one record!'));
            }
        }
    }
};
</script>

<style scoped>
/* Empty list: secondary action next to "Add product" */
.products-empty-secondary {
    background: var(--ui-surface);
    color: var(--ui-text);
    border: 1px solid var(--ui-border-strong);
}
.products-empty-secondary:hover,
.products-empty-secondary:focus-visible { background: var(--ui-surface-muted); color: var(--ui-heading); }
/* "3 Variants" link on a product card / row */
.products-variants-link {
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--ui-text-muted);
    font-size: 13px;
    font-weight: 600;
    text-decoration: underline dotted;
    text-underline-offset: 3px;
    white-space: nowrap;
}
.products-variants-link:hover,
.products-variants-link:focus-visible { color: var(--theme-primary-600); }

/* Variants popup */
.variant-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 12px;
}
.variant-tile {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    padding: 12px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    background: var(--ui-surface);
}
.variant-tile__img {
    flex: none;
    width: 60px;
    height: 60px;
    object-fit: contain;
    border-radius: var(--ui-radius-sm);
}
.variant-tile__info { flex: 1; min-width: 0; font-size: 12px; }
.variant-tile__name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 14px;
    font-weight: 700;
    color: var(--ui-heading);
}
.variant-tile__label {
    display: inline-block;
    margin-top: 4px;
    padding: 1px 8px;
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
    color: var(--ui-text);
    font-weight: 600;
}
.variant-tile__id { margin-top: 4px; color: var(--ui-text-muted); }
.variant-tile__bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-top: 6px;
}
.variant-tile__price { font-size: 14px; font-weight: 700; color: var(--theme-primary-600); }
.variant-tile__price del { margin-inline-start: 4px; font-size: 12px; font-weight: 400; color: var(--ui-text-muted); }
.variant-tile__stock { font-weight: 700; color: var(--theme-success-600); white-space: nowrap; }
.variant-tile__stock.is-out { color: var(--theme-error-600); }

/* Thumbnail: 40px rounded square */
.products-page :deep(.product-thumb) {
    width: 40px;
    height: 40px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    cursor: pointer;
}

/* Checkbox column stays narrow */
.products-page :deep(.products-table thead th:first-child),
.products-page :deep(.products-table tbody td:first-child) {
    width: 44px;
    padding-left: 16px !important;
    padding-right: 8px !important;
}

.products-page :deep(.products-table .form-check-input) {
    position: static;
    margin: 0;
    width: 16px;
    height: 16px;
}

/* Row actions: compact 32px icon buttons. !important needed: the legacy global
   .figma-action-btn rule (custom-egrocer.scss) forces 40px with !important. */
.products-page :deep(.product-row-actions) {
    flex-wrap: nowrap;
}

.products-page :deep(.product-row-actions .figma-action-btn) {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px;
    padding: 0 !important;
    font-size: 14px;
    line-height: 1;
}

.products-page :deep(.products-table td:last-child),
.products-page :deep(.products-table th:last-child) {
    white-space: nowrap;
}

.products-page .products-bulk-delete:not(:disabled) {
    color: var(--theme-error-600) !important;
    border-color: color-mix(in srgb, var(--theme-error-500) 40%, transparent) !important;
}

.products-page .products-bulk-delete:not(:disabled) i {
    color: var(--theme-error-600) !important;
}

.products-page .item-card-actions {
    margin-left: auto;
}

.products-page .products-card-img {
    cursor: zoom-in;
}

.products-page .products-select-all {
    cursor: pointer;
    user-select: none;
}

.products-page .products-select-all .form-check-input {
    position: static !important;
    opacity: 1 !important;
    clip: auto !important;
    pointer-events: auto !important;
    width: 16px !important;
    height: 16px !important;
    margin: 0 !important;
    cursor: pointer !important;
    flex-shrink: 0 !important;
}

.products-page .products-bulk-delete:disabled {
    opacity: 0.55;
}

/* Phones: stacked rows, actions left-aligned and wrapping */
@media (max-width: 767.98px) {
    .products-page :deep(.products-table tbody td:first-child) {
        width: auto;
    }

    .products-page :deep(.product-row-actions) {
        flex-wrap: wrap;
    }

    .products-page :deep(.products-table td:last-child) {
        white-space: normal;
    }
}
</style>
