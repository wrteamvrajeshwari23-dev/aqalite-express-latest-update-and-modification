<template>
    <div>
        <div class="page-heading">
            <page-header :home-to="panelPath('/dashboard')" :title="__({ sold_out: 'sold_out_products', low_stock: 'low_stock_products', packet_products: 'packet_products', loose_products: 'loose_products' }[type] || 'sold_out_products')" />
            <section class="section">
                <div class="card figma-main-section-card">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h4 v-if="type === 'sold_out'" class="card-title mb-0">{{ __('sold_out_products_list') }}</h4>
                        <h4 v-if="type === 'low_stock'" class="card-title mb-0">{{ __('low_stock_products_list') }}</h4>
                        <h4 v-if="type === 'packet_products'" class="card-title mb-0">{{ __('packet_stock_products_list') }}
                        </h4>
                        <h4 v-if="type === 'loose_products'" class="card-title mb-0">{{ __('loose_stock_products_list') }}
                        </h4>
                        <router-link v-if="isSellerPanel || $can('product_create')" :to="panelPath('/manage_products/create')"
                            class="btn btn-figma-filter d-flex align-items-center gap-2">
                            <i class="fa fa-plus"></i>
                            <span>{{ __('add_product') }}</span>
                        </router-link>
                    </div>
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                <div class="flex-grow-1">
                                    <!-- Admin: the API searches every page. Seller: its API has no search, so this filters the loaded page. -->
                                    <search-box v-if="isAdminPanel" v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                                    <search-box v-else v-model="filter" :placeholder="__('filter_this_page', 'Filter this page')"
                                        :aria-label="__('filter_this_page', 'Filter this page')" :debounce="0" />
                                </div>
                                <AppSelect v-if="isAdminPanel" id="category" v-model="category" class="category-filter" :aria-label="__('category')" :allow-empty="false"
                                    :options="[{ id: '', name: __('all_categories') }, ...(categories || []).map(c => ({ id: c.id, name: c.name }))]"
                                    @change="onFilterChange" />
                            </div>
                            <div class="d-flex gap-2 align-items-center">
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2 btn_refresh" v-b-tooltip.hover
                                    :title="__('refresh')" @click="getProducts()">
                                    <i class="fa fa-refresh" aria-hidden="true"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                            </div>
                        </div>
                            <data-table :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions" :items="products" :fields="fields"
                                :filter="filter" :server-search="isAdminPanel" v-model:sort-by="sortBy"
                                v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :busy="isLoading">

                                <template #empty>
                                    <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                        :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getProducts()" />
                                    <empty-state v-else-if="filter || category" icon="search" compact :title="__('no_matches', 'No matches')"
                                        :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                    <empty-state v-else icon="box-seam" compact :title="__('no_data_found', 'No data found')" />
                                </template>
                                <template #cell(seller_name)="row">
                                    {{ row.item.seller_name }}
                                </template>
                                <template #cell(image)="row">
                                    <img :src="$storageUrl + row.item.image" height="44" width="44" v-if="row.item.image" />
                                </template>
                                <template #cell(actions)="row">
                                    <!-- each panel opens its own product routes (the admin ones bounce a seller back to the dashboard) -->
                                    <row-actions center :edit-to="{ name: pick({ admin: 'EditProduct', seller: 'SellerEditProduct' }), params: { id: row.item.id } }"
                                        :can-edit="isSellerPanel || $can('product_update')" :can-delete="isSellerPanel || $can('product_delete')"
                                        @delete="deleteRecord(row.index, row.item.product_variant_id)">
                                        <template #before>
                                            <router-link
                                                :to="{ name: pick({ admin: 'ViewProduct', seller: 'SellerViewProduct' }), params: { id: row.item.id } }"
                                                v-b-tooltip.hover :title="__('view')" :aria-label="__('view')"
                                                class="figma-action-btn">
                                                <base-icon name="Eye" hoverName="Type=Hover (1)" width="24" height="24" />
                                            </router-link>
                                        </template>
                                    </row-actions>
                                </template>
                            </data-table>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
<script>
import axios from "axios";
import PanelContext from "../../mixins/PanelContext";

/**
 * Sold out / low stock product lists from the dashboard, for the admin and the seller panel (PanelContext).
 *   admin   $apiUrl/products/product_info        (filter, category, type, per_page, page); category filter, server search
 *   seller  $sellerApiUrl/products/product_info  (type, category, limit, offset); its API has no search or categories,
 *           only sold_out / low_stock exist there (other types go back to the seller dashboard)
 */
export default {
    mixins: [PanelContext],
    data: function () {
        return {
            category: "",
            fields: [
                { key: 'product_variant_id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'product_id', label: __('product_id'), sortable: true, sortDirection: 'desc' },
                { key: 'seller_name', label: __('seller_name'), sortable: true },
                { key: 'name', label: __('name'), sortable: true },
                { key: 'image', label: __('image'), class: 'text-center' },
                { key: 'price', label: __('price'), sortable: true, formatter: (v) => window.$money(v) },
                { key: 'discounted_price', label: __('discounted_price'), sortable: true, formatter: (v) => window.$money(v) },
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

            isLoading: false,
            products: null,
            categories: null,
            type: null,
            loadError: false,
        }
    },
    watch: {
        currentPage() {
            this.getProducts();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getProducts();
            }
        },
    },
    created: function () {
        this.type = this.$route.params.type;
        if (this.isSellerPanel) {
            // packet_products / loose_products were removed with the packet/loose dashboard cards: the seller API no
            // longer filters on them, so a stale bookmark would show every product, mislabeled.
            if (!['sold_out', 'low_stock'].includes(this.type)) {
                this.$router.replace('/seller/dashboard');
                return;
            }
            this.getProducts();
            return;
        }
        if (!this.$can('product_list')) {
            this.showError(__('no_permission_to_view_page', 'You do not have permission to view this page.'));
            this.$router.back();
        }
        if (this.type) {
            this.getProducts();
        }

    },
    methods: {
        // Filters start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getProducts();
            }
        },
        getProducts() {
            this.isLoading = true;
            this.loadError = false;
            let param = this.isSellerPanel ? {
                "category": this.category,
                "type": this.type,
                "limit": this.perPage,
                "offset": (this.currentPage - 1) * this.perPage
            } : {
                // search runs on the server over all pages (the API's `filter` param)
                "filter": this.filter || undefined,
                "category": this.category,
                "type": this.type,
                "per_page": this.perPage,
                "page": this.currentPage
            }
            axios.get(this.panelApi + '/products/product_info', {
                params: param
            }).then((response) => {
                this.isLoading = false;
                const data = (response.data && response.data.data) || {};
                if (data.categories) this.categories = data.categories;
                this.products = data.products || [];
                this.totalRows = Number(response.data.total) || 0
            }).catch((error) => {
                this.isLoading = false;
                this.products = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            });
        },
        deleteRecord(index, id) {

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
                    axios.post(this.$apiUrl + '/products/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            let data = response.data;
                            this.products.splice(index, 1)
                            this.showSuccess(data.message)
                        }).catch((error) => {
                            this.isLoading = false;
                            this.showError((error.response && error.response.data && error.response.data.message) || __('something_went_wrong', 'Something went wrong!'));
                        });
                }
            });
        },
    }
};
</script>
<style scoped>
/* Category filter sits next to the search field in the list toolbar */
.category-filter {
    width: auto;
    min-width: 180px;
    max-width: 260px;
    height: 38px;
    font-size: 13px;
}

@media (max-width: 575.98px) {
    .category-filter {
        max-width: none;
        width: 100%;
    }
}
</style>
