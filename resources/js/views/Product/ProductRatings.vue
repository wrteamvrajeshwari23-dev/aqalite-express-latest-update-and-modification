<template>
    <div class="ratings-page">
        <div class="page-heading">
            <page-header :title="__('product_ratings')" />

            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <!-- Filters left; search and refresh right -->
                        <div class="ratings-toolbar figma-action-bar-row p-3">
                            <div class="ratings-filters">
                                <div class="ratings-filter">
                                    <AppSelect v-model="categoryId" :options="categoryOptions" :allow-empty="false"
                                        :placeholder="__('all_categories')" />
                                </div>
                                <div class="ratings-filter">
                                    <AppSelect v-model="brandId" :options="brandOptions" :allow-empty="false"
                                        :placeholder="__('all_brands')" />
                                </div>
                                <div class="ratings-filter">
                                    <AppSelect v-model="productId" :options="productOptions" :allow-empty="false"
                                        :placeholder="__('all_products')" />
                                </div>
                            </div>
                            <div class="ratings-actions">
                                <search-box v-model="search" :debounce="400" :placeholder="__('search')"
                                    container-class="ratings-search" @input="reload" />
                                <button type="button" class="btn btn-figma-filter ratings-refresh" @click="refresh"
                                    v-b-tooltip.hover :title="__('refresh')" :aria-label="__('refresh')">
                                    <i class="fa fa-refresh" :class="{ 'fa-spin': isLoading }"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Star / photo quick filter (sent to the API as rate / with_images) -->
                        <div class="ratings-chips-row">
                            <status-filter-chips v-model="starFilter" :label="__('filter_by_rating', 'Filter by rating')"
                                :options="starChipOptions" @change="reload" />
                        </div>

                        <data-table :items="ratings" :fields="visibleFields" :busy="isLoading"
                            no-local-sorting :sort-by="sortBy" :sort-desc="sortDesc" @sort-changed="onSortChanged"
                            :empty-text="__('no_records_to_show')"
                            :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage"
                            :page-options="pageOptions">

                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                                <empty-state v-else icon="star" compact :title="__('no_records_to_show')" />
                            </template>

                            <template #cell(product)="row">
                                <div v-if="row.item.product" class="rating-product">
                                    <img v-if="row.item.product.image_url && !brokenImages[row.item.product.id]"
                                        :src="row.item.product.image_url" alt="" class="rating-product__img"
                                        loading="lazy" @error="brokenImages[row.item.product.id] = true">
                                    <!-- No image (or it failed to load): the store's placeholder image (Store Settings) -->
                                    <img v-else :src="$placeholderImage" alt="" class="rating-product__img" loading="lazy"
                                        @error="e => { if (!e.target.dataset.fallback) { e.target.dataset.fallback = 1; e.target.src = $baseUrl + '/images/placeholder.png'; } }">
                                    <span class="rating-product__name">{{ row.item.product.name }}</span>
                                </div>
                                <span v-else class="text-muted">-</span>
                            </template>

                            <template #cell(user)="row">
                                <div class="rating-user">
                                    <img :src="(row.item.user && row.item.user.profile) || defaultAvatar" alt=""
                                        class="rating-user__avatar" loading="lazy" @error="onAvatarError">
                                    <div class="rating-user__info">
                                        <div class="rating-user__name">
                                            {{ row.item.user ? row.item.user.name : __('deleted_user') }}
                                            <span v-if="row.item.user && row.item.user.deleted"
                                                class="rating-user__deleted">({{ __('deleted_user') }})</span>
                                        </div>
                                        <div v-if="row.item.user && row.item.user.email" class="rating-user__meta">
                                            {{ row.item.user.email }}
                                        </div>
                                        <div v-if="row.item.user && row.item.user.mobile" class="rating-user__meta">
                                            {{ [row.item.user.country_code, row.item.user.mobile].filter(Boolean).join(' ') }}
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <template #cell(rate)="row">
                                <span class="rating-stars" :title="row.item.rate + ' / 5'" :aria-label="row.item.rate + ' / 5'">
                                    <i v-for="n in 5" :key="n" class="fa fa-star"
                                        :class="n <= row.item.rate ? 'is-on' : 'is-off'"></i>
                                </span>
                            </template>

                            <template #cell(review)="row">
                                <span v-if="Number(row.item.status) === 0" class="badge bg-secondary rating-hidden-badge">
                                    <i class="bi bi-eye-slash"></i> {{ __('hidden', 'Hidden') }}
                                </span>
                                <div v-if="row.item.review" class="review-cell-text">{{ row.item.review }}</div>
                                <span v-else class="text-muted">-</span>
                            </template>

                            <template #cell(actions)="row">
                                <div class="d-inline-flex gap-1">
                                    <button type="button" class="figma-action-btn" :disabled="busyId === row.item.id"
                                        v-b-tooltip.hover :title="Number(row.item.status) === 0 ? __('show_rating', 'Show to customers') : __('hide_rating', 'Hide from customers')"
                                        :aria-label="Number(row.item.status) === 0 ? __('show_rating', 'Show to customers') : __('hide_rating', 'Hide from customers')"
                                        @click="toggleHidden(row.item)">
                                        <i class="bi" :class="Number(row.item.status) === 0 ? 'bi-eye' : 'bi-eye-slash'"></i>
                                    </button>
                                    <button type="button" class="figma-action-btn rating-delete-btn" :disabled="busyId === row.item.id"
                                        v-b-tooltip.hover :title="__('delete')" :aria-label="__('delete')" @click="deleteRating(row.item)">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </template>

                            <template #cell(images)="row">
                                <div v-if="row.item.images && row.item.images.length" class="rating-thumbs">
                                    <a v-for="(image, index) in row.item.images" :key="image.id || index"
                                        class="rating-thumb-link" @click="openLightbox(row.item.images, index)">
                                        <img class="rating-thumb" :src="image.image_url" alt="">
                                    </a>
                                </div>
                                <span v-else class="text-muted">-</span>
                            </template>

                            <template #cell(date)="row">
                                <span class="rating-date">{{ $dateTime(row.item.date) }}</span>
                            </template>

                            <template #footer-start>
                                <span class="ratings-summary">
                                    {{ __('total_ratings') }} <strong>{{ totalRows }}</strong>,
                                    {{ __('average_rating') }} <strong>{{ averageRating.toFixed(2) }}</strong>
                                </span>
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
import StatusFilterChips from "../../components/Orders/StatusFilterChips.vue";

/**
 * Admin product ratings: every rating of the current module, filterable by category, brand and
 * product, searchable (user, review, product) and sortable by id, product, rating and date.
 * The footer shows the total and average rating of the filtered set.
 * /product_ratings/view/:id opens it with that product already selected.
 */
export default {
    components: { StatusFilterChips },
    props: {
        id: { type: [String, Number], default: undefined },
    },
    data() {
        return {
            fields: [
                { key: 'id', label: __('id'), class: 'text-center', sortable: true },
                { key: 'product', label: __('product'), sortable: true },
                { key: 'user', label: __('user') },
                { key: 'rate', label: __('product_ratings'), class: 'text-center', sortable: true },
                { key: 'review', label: __('reviews') },
                { key: 'images', label: __('image'), class: 'text-center' },
                { key: 'date', label: __('date'), class: 'text-center', sortable: true },
            ],
            ratings: [],
            totalRows: 0,
            averageRating: 0,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: 'id',
            sortDesc: false,
            search: '',
            categoryId: '',
            brandId: '',
            productId: this.id !== undefined ? Number(this.id) : '',
            filterOptions: { categories: [], brands: [], products: [] },
            isLoading: false,
            requestSeq: 0,
            brokenImages: {}, // product id -> true when its image failed to load
            defaultAvatar: '/images/user_default_profile.png',
            starFilter: '', // '' all, '5'..'1' stars, 'photos' with photos
            loadError: false,
            busyId: null,
        };
    },
    computed: {
        // Hide / delete: admin panel only (the seller panel opens this page read-only)
        canModerate() {
            return this.$route.name !== 'SellerProductRatings' && !this.$role(this.$roleSeller) && !this.$role(this.$roleDeliveryBoy)
                && (this.$role(this.$roleSuperAdmin) || this.$can('product_ratings'));
        },
        visibleFields() {
            return this.canModerate ? [...this.fields, { key: 'actions', label: __('actions'), class: 'text-center' }] : this.fields;
        },
        starChipOptions() {
            const star = (n) => ({ value: String(n), label: n + ' ★' });
            return [
                { value: '', label: this.__('all', 'All') },
                star(5), star(4), star(3), star(2), star(1),
                { value: 'photos', label: this.__('with_photos', 'With photos') },
            ];
        },
        categoryOptions() {
            return [{ id: '', name: __('all_categories') }, ...this.filterOptions.categories];
        },
        brandOptions() {
            return [{ id: '', name: __('all_brands') }, ...this.filterOptions.brands];
        },
        // Products narrow down to the chosen category / brand.
        productOptions() {
            const list = this.filterOptions.products.filter(p =>
                (!this.categoryId || p.category_id === this.categoryId) && (!this.brandId || p.brand_id === this.brandId));
            return [{ id: '', name: __('all_products') }, ...list];
        },
    },
    watch: {
        categoryId() { this.dropHiddenProduct(); this.reload(); },
        brandId() { this.dropHiddenProduct(); this.reload(); },
        productId() { this.reload(); },
        currentPage() { this.getRecords(); },
        perPage() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getRecords();
        },
    },
    created() {
        this.getFilterOptions();
        this.getRecords();
    },
    methods: {
        lang() {
            return window.appLocale || 'en';
        },
        getFilterOptions() {
            axios.get(this.$apiUrl + '/products/ratings', { params: { options: 1, lang: this.lang() } })
                .then(({ data }) => {
                    if (data && data.status === 1 && data.data) {
                        this.filterOptions = {
                            categories: data.data.categories || [],
                            brands: data.data.brands || [],
                            products: data.data.products || [],
                        };
                    }
                })
                .catch(() => {});
        },
        // A product picked earlier that the new category / brand hides is cleared.
        dropHiddenProduct() {
            if (this.productId && !this.productOptions.some(p => p.id === this.productId)) {
                this.productId = '';
            }
        },
        // Filters and search start again from page 1 (the page watcher reloads when not on 1).
        reload() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getRecords();
        },
        refresh() {
            this.getFilterOptions();
            this.getRecords();
        },
        onSortChanged(ctx) {
            this.sortBy = ctx.sortBy || 'id';
            this.sortDesc = ctx.sortBy ? !!ctx.sortDesc : false;
            this.getRecords();
        },
        getRecords() {
            const seq = ++this.requestSeq;
            this.isLoading = true;
            const params = {
                lang: this.lang(),
                limit: this.perPage,
                offset: (this.currentPage - 1) * this.perPage,
                sort: this.sortBy,
                order: this.sortDesc ? 'desc' : 'asc',
            };
            if (this.categoryId) params.category_id = this.categoryId;
            if (this.brandId) params.brand_id = this.brandId;
            if (this.productId) params.product_id = this.productId;
            if (this.search && this.search.trim()) params.search = this.search.trim();
            if (this.starFilter === 'photos') params.with_images = 1;
            else if (this.starFilter) params.rate = Number(this.starFilter);
            this.loadError = false;

            axios.get(this.$apiUrl + '/products/ratings', { params })
                .then(({ data }) => {
                    if (seq !== this.requestSeq) return; // a newer request is on its way
                    const ok = data && data.status === 1 && data.data;
                    this.ratings = ok ? (data.data.rating_list || []) : [];
                    this.averageRating = ok ? Number(data.data.average_rating || 0) : 0;
                    this.totalRows = ok ? Number(data.total || 0) : 0;
                })
                .catch(() => {
                    if (seq !== this.requestSeq) return;
                    this.loadError = true;
                    this.ratings = [];
                    this.averageRating = 0;
                    this.totalRows = 0;
                })
                .finally(() => {
                    if (seq === this.requestSeq) this.isLoading = false;
                });
        },
        // Hidden ratings stay in the admin list; customers no longer see them on the product (the author still does).
        toggleHidden(item) {
            const hide = Number(item.status) !== 0;
            const run = () => {
                this.busyId = item.id;
                axios.post(this.$apiUrl + '/products/ratings/visibility', { id: item.id, hidden: hide ? 1 : 0 })
                    .then(({ data }) => {
                        if (data && data.status === 1) {
                            item.status = hide ? 0 : 1;
                            this.showMessage('success', data.message);
                        } else {
                            this.showError((data && data.message) || __('something_went_wrong'));
                        }
                    })
                    .catch((e) => this.showError((e.response && e.response.data && e.response.data.message) || __('something_went_wrong')))
                    .finally(() => { this.busyId = null; });
            };
            if (!hide) return run();
            this.$swal.fire({
                title: __('hide_this_rating', 'Hide this rating?'),
                text: __('hide_rating_text', 'Customers no longer see it on the product page (its author still does). You can show it again later.'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: __('hide', 'Hide'),
                cancelButtonText: __('cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
            }).then(r => { if (r.isConfirmed) run(); });
        },
        deleteRating(item) {
            this.$swal.fire({
                title: __('delete_this_rating', 'Delete this rating?'),
                text: __('delete_rating_text', 'The rating, its review and photos are deleted permanently.'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                confirmButtonColor: 'var(--theme-error-500)',
            }).then(r => {
                if (!r.isConfirmed) return;
                this.busyId = item.id;
                axios.post(this.$apiUrl + '/products/ratings/delete', { id: item.id })
                    .then(({ data }) => {
                        if (data && data.status === 1) {
                            this.showMessage('success', data.message);
                            if (this.ratings.length === 1 && this.currentPage > 1) this.currentPage--;
                            else this.getRecords();
                            this.getFilterOptions();
                        } else {
                            this.showError((data && data.message) || __('something_went_wrong'));
                        }
                    })
                    .catch((e) => this.showError((e.response && e.response.data && e.response.data.message) || __('something_went_wrong')))
                    .finally(() => { this.busyId = null; });
            });
        },
        openLightbox(images, index) {
            this.$preview(images.map(i => i.image_url), index); // gallery in the panel's one preview
        },
        onAvatarError(e) {
            if (!e.target.src.endsWith(this.defaultAvatar)) e.target.src = this.defaultAvatar;
        },
    },
};
</script>
<style scoped>
.ratings-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.ratings-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

/* Search and Refresh always share one row: the search box shrinks, the button keeps its size. */
.ratings-actions {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    gap: 8px;
}
.ratings-actions > .ratings-search { flex: 1 1 220px; min-width: 0; }
.ratings-actions > .ratings-refresh { flex: 0 0 38px; }

.ratings-filter {
    width: 190px;
}

.ratings-search {
    width: 220px;
}

.ratings-refresh {
    width: 38px;
    height: 38px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.rating-product {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 180px;
}

.rating-product__img {
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-2, var(--ui-border));
}

.rating-product__img--empty {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--ui-text-muted);
    font-size: 14px;
}

.rating-product__name {
    font-size: 13px;
    color: var(--ui-text);
    line-height: 1.35;
    white-space: normal;
}

.rating-user {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 200px;
    text-align: start;
}

.rating-user__avatar {
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border-radius: 50%;
    object-fit: cover;
    border: 1px solid var(--ui-border);
}

.rating-user__info {
    min-width: 0;
    line-height: 1.3;
}

.rating-user__name {
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-text);
}

.rating-user__deleted {
    font-weight: 400;
    color: var(--ui-text-muted);
}

.rating-user__meta {
    font-size: 11.5px;
    color: var(--ui-text-muted);
    word-break: break-all;
}

.rating-stars {
    display: inline-flex;
    gap: 2px;
    font-size: 14px;
    white-space: nowrap;
}

.rating-stars .is-on {
    color: var(--theme-warn-500);
}

.ratings-chips-row {
    padding: 12px 16px;
    border-bottom: 1px solid var(--ui-border);
}

.rating-hidden-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-bottom: 4px;
}

.rating-delete-btn:hover {
    color: var(--theme-error-500);
}

.rating-stars .is-off {
    color: var(--ui-border-strong);
}

.review-cell-text {
    white-space: normal;
    word-break: break-word;
    min-width: 180px;
    max-width: 320px;
    font-size: 13px;
}

.rating-thumbs {
    display: inline-flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 4px;
}

.rating-thumb-link {
    cursor: pointer;
}

.rating-thumb {
    width: 36px;
    height: 36px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
}

.rating-date {
    white-space: nowrap;
    font-size: 13px;
}

.ratings-summary {
    font-size: 12.5px;
    color: var(--ui-text-muted);
}

.ratings-summary strong {
    color: var(--ui-text);
    font-weight: 600;
}

@media (max-width: 767.98px) {
    .ratings-filters,
    .ratings-actions,
    .ratings-filter,
    .ratings-search {
        width: 100%;
    }

    .ratings-search {
        flex: 1 1 auto;
        width: auto !important; /* the phone toolbar rule makes searches 100% wide: keep the button beside it */
    }
}
</style>
