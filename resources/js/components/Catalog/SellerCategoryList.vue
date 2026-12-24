<template>

    <div>

        <div class="page-heading">
            <page-header :title="__('manage_categories')" home-to="/seller/dashboard" />

            <section class="section">
                <div class="card figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" />
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <div class="view-toggle" role="group" :aria-label="__('view')">
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                                </div>
                                <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="getCategories()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Grid view (same rows as the table list view; the table has no actions column) -->
                        <div v-if="viewMode === 'grid'">
                            <skeleton-grid v-if="isLoading"></skeleton-grid>
                            <div v-else-if="!gridCategories.length" class="item-grid-state">
                                <i class="bi bi-inbox"></i>
                                <span>{{ __('no_records_to_show') }}</span>
                            </div>
                            <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid">
                                <div v-for="category in pagedItems(gridCategories)" :key="category.id" class="item-card">
                                    <div class="item-card-media">
                                        <img :src="category.image_url || $placeholderImage" :alt="category.name" />
                                    </div>
                                    <div class="item-card-body">
                                        <div class="item-card-title" :title="category.name">{{ category.name }}</div>
                                        <div v-if="category.subtitle" class="item-card-meta" :title="category.subtitle">{{ category.subtitle }}</div>
                                        <div class="item-card-stats">
                                            <span class="item-card-chip">#{{ category.id }}</span>
                                            <span class="item-card-chip" :title="commissionSourceLabel(category.id)">{{ __('commission') }}: {{ commissionRate(category.id) }}</span>
                                            <span v-if="Number(category.parent_id) > 0" class="item-card-chip" :title="__('parent_category')">
                                                <i class="bi bi-diagram-3"></i>{{ parentLabel(category) }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="item-card-footer">
                                        <span class='badge bg-success' v-if="category.status == 1">{{ __('active') }}</span>
                                        <span class='badge bg-danger' v-if="category.status == 0">{{ __('deactive') }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                            <data-table
                                v-else
                                :items="categories"
                                :fields="fields"
                                local-paging
                                hide-footer
                                :current-page="currentPage"
                                :per-page="perPage"
                                :filter="filter"
                                :filter-included-fields="filterOn"
                                v-model:sort-by="sortBy"
                                v-model:sort-desc="sortDesc"
                                :sort-direction="sortDirection"
                                :busy="isLoading">


                                <template #cell(image)="row">
                                    <img :src="row.item.image_url || $placeholderImage" height="40" class="category-thumb" />
                                </template>
                                <template #cell(commission)="row">
                                    <span :title="commissionSourceLabel(row.item.id)">{{ commissionRate(row.item.id) }}</span>
                                </template>
                                <template #cell(status)="row">
                                    <span class='badge bg-success' v-if="row.item.status == 1">{{ __('active') }}</span>
                                    <span class='badge bg-danger' v-if="row.item.status == 0">{{ __('deactive') }}</span>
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
import ViewModeMixin from '../../mixins/ViewModeMixin';

/**
 * Seller panel view of the Categories page (views/Category/ManageCategories.vue renders it on /seller/categories):
 * a read-only list of the categories this seller may sell in (GET /api/seller/seller_categories_list) with the
 * commission % it pays per category (GET /api/seller/commission_rates). No add / edit / delete for sellers.
 */
export default {
    name: 'SellerCategoryList',
    mixins: [ViewModeMixin],
    data: function() {
        return {
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc', class: 'text-center' },
                { key: 'parent_id', label: __('parent_id'), sortable: true, sortDirection: 'desc', class: 'text-center' },
                { key: 'name', label: __('name'), sortable: true, class: 'text-center' },
                { key: 'subtitle', label: __('subtitle'), sortable: true, class: 'text-center' },
                { key: 'image', label: __('image'),  class: 'text-center' },
                { key: 'commission', label: __('commission') + ' (%)', class: 'text-center' },
                { key: 'status', label: __('status'),  class: 'text-center' },
            ],
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            page: 1,

            categories: [],
            commissionRates: {},
            isLoading: false,
        }
    },
    computed: {
        // Rows left after the search (gridCategories applies the same search as the table), so the pager matches.
        totalRows() {
            return this.gridCategories.length;
        },
        pageStart() {
            if (this.totalRows === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        // Grid view rows: same client-side search (b-table :filter over all fields) and sort as the table
        gridCategories() {
            const list = Array.isArray(this.categories) ? this.categories : [];
            const query = this.filter ? String(this.filter).trim().toLowerCase() : '';
            const keys = this.filterOn && this.filterOn.length ? this.filterOn : null;
            const flatten = (val) => {
                if (val === null || val === undefined) return '';
                if (typeof val === 'object') return Object.values(val).map(flatten).join(' ');
                return String(val);
            };
            let rows = query
                ? list.filter(item => flatten(keys ? keys.map(k => item[k]) : item).toLowerCase().includes(query))
                : list.slice();
            if (this.sortBy) {
                const key = this.sortBy;
                const dir = this.sortDesc ? -1 : 1;
                rows = rows.slice().sort((a, b) => {
                    const x = a[key], y = b[key];
                    if (typeof x === 'number' && typeof y === 'number') return (x - y) * dir;
                    return String(x === null || x === undefined ? '' : x)
                        .localeCompare(String(y === null || y === undefined ? '' : y), undefined, { numeric: true }) * dir;
                });
            }
            return rows;
        },
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        }
    },
    watch: {
        // A new search starts on page 1 (otherwise a later page can be empty).
        filter() {
            this.currentPage = 1;
        },
    },
    created: function() {
        this.getCategories();
        this.getCommissionRates();
    },
    methods: {
        // Read-only: the commission % this seller pays for each category, and where it comes from.
        getCommissionRates() {
            axios.get(this.$sellerApiUrl + '/commission_rates').then((response) => {
                this.commissionRates = response.data.data || {};
            }).catch(() => {
                this.commissionRates = {}; // the commission column then shows "-"
            });
        },
        commissionRate(id) {
            const r = this.commissionRates[id];
            return r ? Number(r.rate) + '%' : '-';
        },
        commissionSourceLabel(id) {
            const r = this.commissionRates[id];
            return r ? __('commission_source_' + r.source) : '';
        },
        getCategories(){
            this.isLoading = true
            axios.get(this.$sellerApiUrl + '/seller_categories_list', {
                params: {
                    _t: Date.now()
                }
            })
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.categories = Array.isArray(data.data) ? data.data : [];
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.categories = [];
                    this.showError(error.response && error.response.data && error.response.data.message
                        ? error.response.data.message : __('something_went_wrong'));
                });
        },

        // Grid card: parent category name when it is in the loaded list, otherwise its id
        parentLabel(category) {
            const list = Array.isArray(this.categories) ? this.categories : [];
            const parent = list.find(c => Number(c.id) === Number(category.parent_id));
            return parent ? parent.name : '#' + category.parent_id;
        },
    }
};
</script>

<style scoped>
.category-thumb {
    width: 40px;
    height: 40px;
    object-fit: contain;
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
}
</style>
