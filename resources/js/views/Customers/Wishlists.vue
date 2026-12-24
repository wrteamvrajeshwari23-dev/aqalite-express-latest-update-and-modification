<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('wishlists_list')" />
            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                <search-box v-model="filter" @input="onSearch" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="getWishlists()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                            </div>
                        </div>
                            <data-table :items="wishlists" :fields="fields" :busy="isLoading"
                                :filter="filter" server-search v-model:sort-by="sortBy"
                                v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage"
                                :page-options="pageOptions">


                                <template #empty>
                                    <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                        :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getWishlists()" />
                                    <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                        :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                    <empty-state v-else icon="heart" compact :title="__('no_data_found', 'No data found')" />
                                </template>
                                <template #cell(customers)="row">
                                    <span v-if="!row.item.customers || !row.item.customers.length" class="text-muted">-</span>
                                    <span v-else :title="row.item.customers.join(', ')">
                                        {{ row.item.customers.slice(0, 2).join(', ') }}
                                        <span v-if="row.item.customers.length > 2" class="text-muted">
                                            +{{ row.item.customers.length - 2 }} {{ __('more', 'more') }}
                                        </span>
                                    </span>
                                </template>
                                <template #cell(created_at)="row">
                                    <span class="text-nowrap">{{ $dateTime(row.item.created_at) }}</span>
                                </template>
                                <template #cell(actions)="row">
                                    <div class="d-flex gap-2">
                                        <router-link :to="'manage_products/view/' + row.item.product_id"
                                            class="figma-action-btn" v-b-tooltip.hover :title="__('view')">
                                            <base-icon name="Eye" hoverName="Type=Hover (1)" width="24" height="24" />
                                        </router-link>
                                    </div>
                                </template>

                            </data-table>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
<script>
export default {
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'product_name', label: __('product'), sortable: true },
                { key: 'total_qty', label: __('quantity'), sortable: true },
                { key: 'seller_name', label: __('seller'), sortable: true },
                { key: 'customers', label: __('customers', 'Customers') },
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

            isLoading: false,
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            wishlists: [],
            loadError: false,
        }
    },
    computed: {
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
            this.getWishlists();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getWishlists();
            }
        },
    },
    created: function () {
        this.getWishlists();
    },
    methods: {
        // ADMIN-154/160: search runs on the server over all pages; a new search starts at page 1
        onSearch() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getWishlists();
        },
        getWishlists() {
            this.isLoading = true;
            this.loadError = false;
            const search = (this.filter || '').toString().trim() || undefined;
            axios.get(this.$apiUrl + '/wishlists', { params: { limit: this.perPage, page: this.currentPage, search } })
                .then((response) => {
                    this.isLoading = false
                    this.wishlists = response.data.data;
                    this.totalRows = response.data.total
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.wishlists = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
    }
};
</script>
