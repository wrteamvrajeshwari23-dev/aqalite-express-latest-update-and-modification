<template>
    <div class="stock-page">
        <div class="page-heading">
            <page-header :title="__('stock_management')" spacing="mb-2" />

            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 figma-action-bar-row p-3">
                            <div class="flex-grow-1" style="min-width: 250px;">
                                <search-box v-model="filter" @input="applyFilters()" />
                            </div>
                            <div class="stock-actions d-flex gap-2 flex-shrink-0 align-items-center">
                                <AppSelect v-model="stockStatus" :options="stockStatusOptions" :allow-empty="false"
                                    class="stock-status-select" @change="onStockStatusChange" />
                                <!-- Every row of the current search / stock filter (all pages), not just this page -->
                                <export-menu :load="loadExport" filename="stock" :title="__('stock_management')"
                                    :disabled="isLoading || totalRows === 0" />
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2 flex-shrink-0 text-nowrap" @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                            </div>
                        </div>

                        <data-table :key="tableKey" :items="groupedProducts" :fields="fields"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :busy="isLoading" primary-key="product_variant_id" table-class="stock-table"
                                :total-rows="totalRows" v-model:current-page="currentPage"
                                v-model:per-page="perPage" :page-options="pageOptions">

                                <!-- Nothing at all: first steps. Search / stock filter found nothing: say so and offer to clear. -->
                                <template #empty>
                                    <empty-state v-if="hasListFilters" compact icon="search" :title="__('no_match', 'No match')"
                                        :text="__('no_records_matching_your_request')" :action-label="__('clear_filters', 'Clear filters')" action-icon="x"
                                        @action="clearListFilters" />
                                    <empty-state v-else icon="box-seam" :title="__('no_products_yet', 'No products yet')"
                                        :text="__('no_products_yet_hint', 'Add your first product, or upload many at once from a file.')">
                                        <router-link v-if="canAddProduct" :to="isSellerPanel ? '/seller/manage_products/create' : '/manage_products/create'" class="btn btn-primary btn-sm">
                                            <i class="bi bi-plus"></i> {{ __('add_product') }}
                                        </router-link>
                                        <router-link v-if="canBulkUpload" :to="isSellerPanel ? '/seller/bulk_upload' : '/bulk_upload'" class="btn btn-sm stock-empty-secondary">
                                            <i class="bi bi-upload"></i> {{ __('bulk_upload') }}
                                        </router-link>
                                    </empty-state>
                                </template>

                                <!-- ID column -->
                                <template #cell(product_variant_id)="row">

                                    {{ row.item.product_variant_id }}

                                </template>

                                <!-- Product Name column with rowspan -->
                                <template #cell(name)="row">
                                    <router-link v-if="productEditPath(row.item)" :to="productEditPath(row.item)" class="stock-name-link">
                                        {{ getTranslatedProductName(row.item) }}
                                    </router-link>
                                    <template v-else>{{ getTranslatedProductName(row.item) }}</template>
                                    <span v-if="row.item.variant_label" class="stock-variant">{{ row.item.variant_label }}</span>
                                </template>

                                <!-- Seller column: admin panel only (see fields) -->
                                <template #cell(seller_name)="row">
                                    {{ row.item.seller_name || '-' }}
                                </template>

                                <template #cell(image_url)="row">
                                    <img :src="row.item.image_url" :alt="__('image', 'Image')" class="stock-thumb"
                                        @click="openLightbox(row.item.image_url)" />
                                </template>


                                <!-- Price / discounted price: click to edit in place (loose products: on the product page) -->
                                <template #cell(price)="row">
                                    <inline-edit-cell :value="row.item.price" type="money" :prefix="$currency"
                                        :format="moneyText" :label="__('price', 'Price')"
                                        :editable="canEditPrice && !isLoose(row.item)"
                                        :save="(v) => saveInline(row.item, 'price', v)" />
                                </template>

                                <template #cell(discounted_price)="row">
                                    <inline-edit-cell :value="row.item.discounted_price" type="money" :prefix="$currency"
                                        :format="moneyText" :label="__('discounted_price', 'Discounted Price')"
                                        :editable="canEditPrice && !isLoose(row.item)"
                                        :save="(v) => saveInline(row.item, 'discounted_price', v)" />
                                </template>

                                <!-- Stock column -->
                                <template #cell(stock)="row">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <inline-edit-cell :value="row.item.stock" type="int" :label="__('stock')"
                                            :editable="canEditStock"
                                            :save="(v) => saveInline(row.item, 'stock', v)" />
                                        <span v-if="isLowStock(row.item)" class="stock-low-badge">{{ __('low_stock', 'Low stock') }}</span>
                                    </div>
                                </template>

                                <!-- Low stock limit of the variant (empty = the store default) -->
                                <template #cell(low_stock_limit)="row">
                                    <inline-edit-cell :value="row.item.low_stock_limit" type="int" allow-empty
                                        :placeholder="defaultLimitText(row.item)" :label="__('low_stock_limit', 'Low stock limit')"
                                        :editable="canEditStock"
                                        :save="(v) => saveInline(row.item, 'low_stock_limit', v)" />
                                </template>

                                <!-- Status column -->
                                <template #cell(pv_status)="row">

                                    <span v-if="row.item.pv_status == 1" class="badge bg-success">{{ __('available') }}</span>
                                    <span v-else class="badge bg-danger">{{ __('sold_out') }}</span>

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
import InlineEditCell from "../../components/InlineEditCell.vue";
import ExportMenu from "../../components/ExportMenu.vue";


export default {
    components: { InlineEditCell, ExportMenu },
    data() {
        const sellerPanel = String(this.$route.path || '').startsWith('/seller');
        return {
            fields: [
                // Not sortable: the API returns one page (newest first), sorting here only reordered that page.
                { key: 'product_variant_id', label: __('id'), class: 'text-center' },
                { key: 'image_url', label: __('image'), class: 'text-center' },
                { key: 'name', label: __('name'), class: 'text-center' },
                // The seller panel only lists its own products: no seller column there.
                ...(sellerPanel ? [] : [{ key: 'seller_name', label: __('seller', 'Seller'), class: 'text-center' }]),
                { key: 'price', label: __('price', 'Price'), class: 'text-center' },
                { key: 'discounted_price', label: __('discounted_price', 'Discounted Price'), class: 'text-center' },
                { key: 'stock', label: __('stock'), class: 'text-center' },
                { key: 'low_stock_limit', label: __('low_stock_limit', 'Low stock limit'), class: 'text-center' },
                { key: 'pv_status', label: __('status'), class: 'text-center' }
            ],
            // ?stock_status=low (the low stock alert notification links here) / out / all
            stockStatus: ['low', 'out'].includes(String(this.$route.query.stock_status || '')) ? String(this.$route.query.stock_status) : 'all',
            stockStatusOptions: [
                { id: 'all', name: __('all_stock', 'All stock') },
                { id: 'low', name: __('low_stock', 'Low stock') },
                { id: 'out', name: __('out_of_stock', 'Out of stock') },
            ],
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage || 10,
            pageOptions: this.$pageOptions || [5, 10, 15, 20],
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: ['name'],
            isLoading: true, // until the first load finishes: skeleton instead of "no records"
            products: [],
            groupedProducts: [],
            tableKey: 0,
            currentLanguageId: null,
            activeLanguages: []
        }
    },
    computed: {
        isSellerPanel() {
            return String(this.$route.path || '').startsWith('/seller');
        },
        // The server checks again (stock: stock_management / seller_stock_update; prices: product_update).
        canEditStock() {
            return this.isSellerPanel ? this.$sellerCan(['seller_stock_update', 'product_update']) : true;
        },
        canEditPrice() {
            return this.isSellerPanel ? this.$sellerCan('product_update') : true;
        },
        // Search or the stock filter is on (an empty list then means "no match", not "no products yet").
        hasListFilters() {
            return !!(this.filter || this.stockStatus !== 'all');
        },
        canAddProduct() {
            return this.isSellerPanel ? this.$sellerCan('product_create') : this.$can('product_create');
        },
        canBulkUpload() {
            return this.isSellerPanel ? this.$sellerCan('manage_product_bulk_upload') : this.$can('manage_product_bulk_upload');
        },
        pageStart() {
            if (this.totalRows === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },
    created() {
        // Kept so beforeUnmount removes exactly this listener (no duplicate reloads after revisiting the page).
        this._recordSavedHandler = (message) => {
            this.showMessage('success', message);
            this.getRecords();
        };
        this.$eventBus.$on('recordSaved', this._recordSavedHandler);
        // Load languages first so we know currentLanguageId before mapping translations
        this.fetchActiveLanguages().then(() => {
            this.getRecords();
        }).catch(() => {
            this.getRecords();
        });
    },
    beforeUnmount() {
        this.$eventBus.$off('recordSaved', this._recordSavedHandler);
    },
    watch: {
        // Opened again from a notification while already on this page
        '$route.query.stock_status'(v) {
            const next = ['low', 'out'].includes(String(v || '')) ? String(v) : 'all';
            if (next !== this.stockStatus) {
                this.stockStatus = next;
                this.applyFilters();
            }
        },
        currentPage() {
            this.getRecords();
        },
        perPage() {
            // a larger page size can leave the current page past the end - go back to page 1
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        }
    },
    methods: {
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
        // Get translated product name with fallback logic (guards so rendering never throws)
        getTranslatedProductName(product) {
            if (!product) return '';
            if (!this.currentLanguageId || !product.translations) {
                return product.name != null ? String(product.name) : '';
            }

            // Get default language ID for fallback
            const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
            const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

            if (Array.isArray(product.translations)) {
                // First try to find translation for current language
                let translation = product.translations.find(
                    t => t.language_id === this.currentLanguageId
                );

                // If not found, try default language
                if (!translation && defaultLanguageId) {
                    translation = product.translations.find(
                        t => t.language_id === defaultLanguageId
                    );
                }

                // Use translation name if available and not empty
                if (translation && translation.name && translation.name.trim() !== '') {
                    return translation.name;
                }
            }

            return product.name != null ? String(product.name) : '';
        },
        // Get translated variant (measurement + unit) with fallback logic (guards so rendering never throws)
        getTranslatedVariant(product) {
            const measurement = (product && product.measurement != null) ? String(product.measurement) : '';
            if (!product) {
                return measurement;
            }

            // Determine unit
            let translatedUnit = null;
            if (this.currentLanguageId) {
                const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
                const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

                if (product.unit_translations && Array.isArray(product.unit_translations)) {
                    let unitTranslation = product.unit_translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (!unitTranslation && defaultLanguageId) {
                        unitTranslation = product.unit_translations.find(
                            t => t.language_id === defaultLanguageId
                        );
                    }

                    if (unitTranslation && unitTranslation.short_code && unitTranslation.short_code.trim() !== '') {
                        translatedUnit = unitTranslation.short_code;
                    }
                }
            }

            const unit = translatedUnit || product.short_code || '';

            if (measurement && unit) {
                // If it's a comma-separated list (e.g. for loose products), append unit to each item
                if (measurement.includes(',')) {
                    return measurement
                        .split(',')
                        .map(item => {
                            const trimmed = item.trim();
                            if (trimmed && !trimmed.endsWith(unit)) {
                                return `${trimmed} ${unit}`;
                            }
                            return trimmed;
                        })
                        .join(', ');
                } else if (!measurement.endsWith(unit)) {
                    return `${measurement} ${unit}`;
                }
            }

            return measurement;
        },
        // Search changed: start again on page 1 (the currentPage watcher loads it).
        applyFilters() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        },
        openLightbox(image) {
            this.$preview(image); // the panel's one preview (utils/imagePreview.js)
        },
        getRecords() {
            this.isLoading = true;
            axios.get(this.$apiUrl + '/products/get_product_variants', {
                params: {
                    page: this.currentPage,
                    per_page: this.perPage,
                    filter: this.filter,
                    stock_status: this.stockStatus !== 'all' ? this.stockStatus : undefined
                }
            }).then((response) => {
                this.isLoading = false;
                const res = response.data;
                const ok = (res.status === 1 || res.status === '1') && res.data != null;
                if (ok) {
                    const raw = res.data;
                    const list = Array.isArray(raw) ? raw : (raw && typeof raw === 'object' ? Object.values(raw) : []);
                    this.groupedProducts = list.slice();
                    this.totalRows = typeof res.total === 'number' ? res.total : (res.total ? parseInt(res.total, 10) : 0);
                    this.tableKey += 1;
                } else {
                    this.groupedProducts = [];
                    this.totalRows = 0;
                }
            }).catch((err) => {
                this.isLoading = false;
                this.groupedProducts = [];
                this.totalRows = 0;
                this.showMessage('error', err.response && err.response.data && err.response.data.message ? err.response.data.message : __('something_went_wrong'));
            });
        },
        clearListFilters() {
            this.filter = null;
            this.stockStatus = 'all';
            this.onStockStatusChange();
        },
        // Export: every row of the current search + stock filter, fetched page by page (the API gives at most 1000 a call).
        async loadExport(format) {
            const raw = format === 'xlsx';
            const rows = [];
            const perPage = 500;
            for (let page = 1; page <= 200; page++) {
                const { data: res } = await axios.get(this.$apiUrl + '/products/get_product_variants', {
                    params: {
                        page, per_page: perPage, filter: this.filter,
                        stock_status: this.stockStatus !== 'all' ? this.stockStatus : undefined,
                    },
                });
                if (!res || !(res.status === 1 || res.status === '1')) {
                    if (page === 1) throw new Error((res && res.message) || __('something_went_wrong'));
                    break;
                }
                const list = Array.isArray(res.data) ? res.data : (res.data && typeof res.data === 'object' ? Object.values(res.data) : []);
                rows.push(...list);
                const total = parseInt(res.total, 10) || 0;
                if (list.length < perPage || rows.length >= total) break;
            }
            const money = v => (v === null || v === undefined || v === '' ? '' : (raw ? Number(v) : this.moneyText(v)));
            const columns = [__('id'), __('name'), __('variant', 'Variant')]
                .concat(this.isSellerPanel ? [] : [__('seller', 'Seller')])
                .concat([__('price', 'Price'), __('discounted_price', 'Discounted Price'), __('stock'),
                    __('low_stock_limit', 'Low stock limit'), __('low_stock', 'Low stock'), __('status')]);
            return {
                columns,
                rows: rows.map(item => [item.product_variant_id, this.getTranslatedProductName(item), item.variant_label || '']
                    .concat(this.isSellerPanel ? [] : [item.seller_name || ''])
                    .concat([
                        money(item.price), money(item.discounted_price),
                        raw ? Number(item.stock || 0) : item.stock,
                        this.limitOf(item),
                        this.isLowStock(item) ? __('yes', 'Yes') : __('no', 'No'),
                        item.pv_status == 1 ? __('available') : __('sold_out'),
                    ])),
            };
        },
        onStockStatusChange() {
            const query = { ...this.$route.query };
            if (this.stockStatus && this.stockStatus !== 'all') query.stock_status = this.stockStatus; else delete query.stock_status;
            this.$router.replace({ query }).catch(() => {});
            this.applyFilters();
        },
        // Edit page of the row's product in this panel (null when it cannot be opened from here).
        productEditPath(item) {
            if (!item || !item.product_id) return null;
            if (this.isSellerPanel) {
                return this.$sellerCan('product_update') ? '/seller/manage_products/edit/' + item.product_id : null;
            }
            return '/manage_products/edit/' + item.product_id;
        },
        isLoose(item) {
            return String(item.type || '').toLowerCase() === 'loose';
        },
        limitOf(item) {
            const own = item.low_stock_limit;
            return own === null || own === undefined || own === '' ? Number(item.low_stock_default || 0) : Number(own);
        },
        isLowStock(item) {
            // Sold out rows already carry the "Sold Out" status badge.
            return Number(item.stock) > 0 && Number(item.stock) <= this.limitOf(item);
        },
        defaultLimitText(item) {
            return __('default_value', 'Default') + ' (' + Number(item.low_stock_default || 0) + ')';
        },
        moneyText(v) {
            return this.$money ? this.$money(v) : v;
        },
        // Inline edit of one value; resolves when saved (the cell keeps its old value when this rejects).
        saveInline(item, field, value) {
            const base = this.isSellerPanel ? this.$sellerApiUrl : this.$apiUrl;
            return axios.post(base + '/stock/inline_update', {
                variant_id: item.product_variant_id,
                field,
                value: value === null ? '' : value
            }).then((response) => {
                const res = response.data || {};
                if (res.status !== 1) {
                    return Promise.reject(res.message || __('update_failed'));
                }
                const d = res.data || {};
                if (this.isLoose(item) && field === 'stock') {
                    this.getRecords(); // loose variants share one stock: reload the grouped row
                } else {
                    item[field] = d[field] !== undefined ? d[field] : value;
                    if (d.pv_status !== undefined) item.pv_status = d.pv_status;
                }
                this.showMessage('success', res.message || __('updated_successfully', 'Updated successfully'));
            });
        }
    }
};
</script>

<style scoped>
.stock-page :deep(.stock-thumb) {
    width: 40px;
    height: 40px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    cursor: pointer;
}

/* Variant (e.g. "250 g") under the product name, so variants of one product can be told apart */
.stock-page :deep(.stock-variant) {
    display: block;
    font-size: 12px;
    color: var(--ui-text-muted);
}

/* "Low stock" tag next to the stock value */
.stock-page :deep(.stock-low-badge) {
    display: inline-block;
    padding: 1px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
    color: var(--theme-warn-500);
    background: color-mix(in srgb, var(--theme-warn-500) 12%, transparent);
    border: 1px solid color-mix(in srgb, var(--theme-warn-500) 35%, transparent);
}

.stock-page :deep(.stock-name-link) {
    color: var(--theme-primary-500);
    font-weight: 500;
    text-decoration: none;
}
.stock-page :deep(.stock-name-link:hover),
.stock-page :deep(.stock-name-link:focus-visible) {
    text-decoration: underline;
}

.stock-empty-secondary {
    background: var(--ui-surface);
    color: var(--ui-text);
    border: 1px solid var(--ui-border-strong);
}
.stock-empty-secondary:hover,
.stock-empty-secondary:focus-visible { background: var(--ui-surface-muted); color: var(--ui-heading); }

.stock-page :deep(.stock-status-select) {
    min-width: 170px;
}
/* Phones: the stock filter takes its own row; Export and Refresh share the row below (they overlapped on one line) */
@media (max-width: 575.98px) {
    .stock-actions { flex-wrap: wrap; width: 100%; }
    .stock-page :deep(.stock-status-select) { flex: 1 1 100%; min-width: 0; }
}
</style>
