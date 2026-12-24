<template>
    <div class="carts-page">
        <div class="page-heading">
            <page-header :title="__('abandoned_carts', 'Abandoned Carts')" :home-to="panelPath('/dashboard')" />

            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <!-- Store + dates on the left; search and refresh on the right -->
                        <div class="carts-toolbar figma-action-bar-row p-3">
                            <div v-if="isAdminPanel" class="carts-filters">
                                <div class="carts-filter">
                                    <AppSelect v-model="sellerId" :options="sellerOptions" :allow-empty="false"
                                        :placeholder="__('all_sellers', 'All Sellers')" />
                                </div>
                                <div class="carts-filter carts-filter--dates modern-datepicker-container">
                                    <AppDateRange v-model="dateRange" :max-date="maxDate" @change="reload" />
                                </div>
                            </div>
                            <div class="carts-actions">
                                <search-box v-model="search" :placeholder="__('search_customer_or_product', 'Search customer or product')"
                                    container-class="carts-search" @input="reload" />
                                <button type="button" class="btn btn-figma-filter carts-refresh" @click="refresh"
                                    :title="__('refresh', 'Refresh')" :aria-label="__('refresh', 'Refresh')">
                                    <i class="fa fa-refresh" :class="{ 'fa-spin': isLoading }"></i>
                                </button>
                                <ExportMenu v-if="isAdminPanel" :load="exportData" filename="abandoned_carts" :title="__('abandoned_carts', 'Abandoned Carts')" :disabled="!totalRows" />
                                <button v-if="canRemind" type="button" class="btn btn-primary d-inline-flex align-items-center gap-2"
                                    :disabled="!totalRows" @click="openReminder(true)">
                                    <i class="far fa-paper-plane"></i> {{ __('send_to_all', 'Send to all') }}
                                </button>
                            </div>
                        </div>

                        <bulk-action-bar v-if="canRemind" :count="selected.length" @clear="selected = []">
                            <button type="button" class="btn btn-outline-primary" @click="openReminder(false)">
                                <i class="far fa-paper-plane"></i> {{ __('send_cart_reminder', 'Send reminder') }}
                            </button>
                        </bulk-action-bar>

                        <data-table :items="carts" :fields="fields" :busy="isLoading"
                            :no-local-sorting="isAdminPanel" :sort-by="sortBy" :sort-desc="sortDesc" @sort-changed="onSortChanged"
                            :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage"
                            :page-options="pageOptions">

                            <template #empty>
                                <empty-state v-if="filtersActive" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else icon="cart" compact :title="__('no_abandoned_carts', 'No abandoned carts')"
                                    :text="__('no_abandoned_carts_text', 'Carts that customers fill but do not check out show here, so you can remind them.')" />
                            </template>

                            <template #head(select)>
                                <input type="checkbox" class="form-check-input m-0" :checked="allOnPageSelected"
                                    :aria-label="__('select_all', 'Select all')" @change="togglePage($event.target.checked)">
                            </template>
                            <template #cell(select)="row">
                                <input type="checkbox" class="form-check-input m-0" :value="row.item.id" v-model="selected"
                                    :aria-label="__('select', 'Select') + ' ' + (row.item.customer_name || row.item.user_name || '')" @click.stop>
                            </template>

                            <template #cell(customer_name)="row">
                                <div class="cart-customer">
                                    <div class="cart-customer__name">{{ row.item.customer_name || __('deleted_user', 'Deleted user') }}</div>
                                    <div v-if="row.item.customer_email" class="cart-customer__meta">{{ row.item.customer_email }}</div>
                                    <div v-if="row.item.customer_phone" class="cart-customer__meta">{{ row.item.customer_phone }}</div>
                                </div>
                            </template>

                            <template #cell(store_name)="row">{{ row.item.store_name || '-' }}</template>

                            <template #cell(items)="row">
                                <span class="cart-count">{{ row.item.items }}</span>
                                <span class="cart-count__qty">({{ __('qty', 'Qty') }} {{ row.item.quantity }})</span>
                                <div v-if="row.item.saved_items" class="cart-count__saved">
                                    + {{ row.item.saved_items }} {{ __('saved_for_later', 'Saved for later') }}
                                </div>
                            </template>

                            <template #cell(cart_value)="row">
                                <span class="cart-value">{{ money(row.item.cart_value) }}</span>
                            </template>

                            <template #cell(last_updated)="row">
                                <span class="cart-date">{{ row.item.last_updated }}</span>
                            </template>

                            <!-- Seller panel: one row per cart line (the seller app API's shape) -->
                            <template #cell(created_at)="row">
                                <span class="cart-date">{{ $dateTime(row.item.created_at) }}</span>
                            </template>

                            <template #cell(actions)="row">
                                <row-actions v-if="isSellerPanel" center :can-delete="panelCan(null, 'seller_cart_delete')"
                                    @delete="deleteCart(row.item.id)" />
                                <button v-else type="button" class="figma-action-btn" @click="openItems(row.item)"
                                    :title="__('view_items', 'View items')" :aria-label="__('view_items', 'View items')">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </template>

                            <template v-if="isAdminPanel" #footer-start>
                                <span class="carts-summary">
                                    {{ __('carts', 'Carts') }} <strong>{{ summary.carts }}</strong>,
                                    {{ __('items', 'Items') }} <strong>{{ summary.items }}</strong>,
                                    {{ __('cart_value', 'Cart value') }} <strong>{{ money(summary.value) }}</strong>
                                </span>
                            </template>
                        </data-table>
                    </div>
                </div>
            </section>
        </div>

        <!-- Items in one customer's cart at one store -->
        <b-modal v-if="isAdminPanel" v-model="itemsOpen" size="lg" :title="itemsTitle" no-footer>
            <div v-if="itemsLoading" class="text-center text-muted py-4">
                <i class="fa fa-spinner fa-spin me-2"></i>{{ __('loading', 'Loading...') }}
            </div>
            <div v-else-if="!items.length" class="text-center text-muted py-4">{{ __('no_records_to_show', 'There are no records to show') }}</div>
            <template v-else>
            <ul v-if="cartItems.length" class="cart-items">
                <li v-for="it in cartItems" :key="it.id" class="cart-item">
                    <img v-if="it.image_url && !brokenImages[it.id]" :src="it.image_url" alt="" class="cart-item__img"
                        @error="brokenImages[it.id] = true">
                    <img v-else :src="$placeholderImage" alt="" class="cart-item__img"
                        @error="e => { if (!e.target.dataset.fallback) { e.target.dataset.fallback = 1; e.target.src = $baseUrl + '/images/placeholder.png'; } }">
                    <div class="cart-item__body">
                        <div class="cart-item__name">{{ it.product_name }}</div>
                        <div class="cart-item__meta">
                            <span v-if="it.variant">{{ it.variant }} · </span>{{ money(it.unit_price) }} × {{ it.qty }}
                            <span v-if="it.saved_for_later" class="cart-item__saved">{{ __('saved_for_later', 'Saved for later') }}</span>
                        </div>
                        <div class="cart-item__date">{{ it.updated_at }}</div>
                    </div>
                    <div class="cart-item__total">{{ money(it.line_total) }}</div>
                </li>
            </ul>
            <div v-else class="text-center text-muted py-3">{{ __('no_records_to_show', 'There are no records to show') }}</div>
            <div v-if="cartItems.length" class="cart-items__total">
                <span>{{ __('total', 'Total') }}</span>
                <strong>{{ money(itemsTotal) }}</strong>
            </div>
            <!-- ADMIN-62: saved-for-later items are not part of the cart: listed apart, not in the total -->
            <template v-if="savedItems.length">
                <div class="cart-items__heading">
                    {{ __('saved_for_later', 'Saved for later') }} ({{ savedItems.length }})
                    <span class="cart-items__hint">{{ __('not_in_cart_total', 'Not in the cart total') }}</span>
                </div>
                <ul class="cart-items cart-items--saved">
                    <li v-for="it in savedItems" :key="it.id" class="cart-item">
                        <img :src="it.image_url && !brokenImages[it.id] ? it.image_url : $placeholderImage" alt="" class="cart-item__img"
                            @error="brokenImages[it.id] = true">
                        <div class="cart-item__body">
                            <div class="cart-item__name">{{ it.product_name }}</div>
                            <div class="cart-item__meta">
                                <span v-if="it.variant">{{ it.variant }} · </span>{{ money(it.unit_price) }} × {{ it.qty }}
                                <span class="cart-item__saved">{{ __('saved_for_later', 'Saved for later') }}</span>
                            </div>
                            <div class="cart-item__date">{{ it.updated_at }}</div>
                        </div>
                        <div class="cart-item__total cart-item__total--muted">{{ money(it.line_total) }}</div>
                    </li>
                </ul>
            </template>
            </template>
        </b-modal>

        <cart-reminder-modal v-if="isAdminPanel" v-model="reminderOpen" :ids="selected" :all="reminderAll" :params="filterParams" is-admin
            channels-url="/abandoned_carts/reminder_channels" send-url="/abandoned_carts/remind" @sent="onReminderSent" />
        <cart-reminder-modal v-else v-model="reminderOpen" :ids="selected" :all="reminderAll"
            :all-text="__('cart_reminder_to_all_seller', 'Every customer with your products in the cart')"
            channels-url="/seller/carts/reminder_channels" send-url="/seller/carts/remind" @sent="onReminderSent" />
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';
import ExportMenu from '../../components/ExportMenu.vue';
import PanelContext from '../../mixins/PanelContext';

/**
 * Admin Abandoned Carts: every customer's cart in the current module, one row per customer and
 * store, filterable by store, last-activity dates and search (customer or product). The eye opens
 * the items in that cart. Reminders: sent automatically by the scheduled cart notification, and by hand with
 * "Send reminder" (selected rows) or "Send to all" (every row of the current filters), on push / SMS / e-mail.
 *
 * Seller panel (/seller/carts): the same page on the seller app API (GET /api/seller/carts, limit / offset / search;
 * DELETE /api/seller/carts/{id}; reminders via /seller/carts/remind): one row per cart line of the seller's own
 * products, delete per row (seller_cart_delete), reminders with seller_cart_list. No store / date filter, export,
 * items dialog or summary there.
 */
export default {
    name: 'AbandonedCarts',
    mixins: [PanelContext],
    components: { ExportMenu },
        data() {
        return {
            carts: [],
            summary: { carts: 0, items: 0, value: 0 },
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: 'last_updated',
            sortDesc: true,
            search: '',
            sellerId: '',
            sellers: [],
            dateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            isLoading: false,
            requestSeq: 0,
            itemsOpen: false,
            itemsLoading: false,
            items: [],
            itemsFor: null,
            brokenImages: {},
            selected: [],
            reminderOpen: false,
            reminderAll: false,
        };
    },
    computed: {
        fields() {
            if (this.isSellerPanel) {
                return [
                    ...(this.canRemind ? [{ key: 'select', label: '', class: 'text-center' }] : []),
                    { key: 'id', label: __('id'), sortable: true },
                    { key: 'user_name', label: __('user'), sortable: true },
                    { key: 'product_name', label: __('product'), sortable: true },
                    { key: 'variant_name', label: __('variant'), sortable: true },
                    { key: 'qty', label: __('quantity'), sortable: true },
                    { key: 'created_at', label: __('added_on'), sortable: true },
                    { key: 'actions', label: __('actions'), class: 'text-center' },
                ];
            }
            return [
                ...(this.canRemind ? [{ key: 'select', label: '', class: 'text-center' }] : []),
                { key: 'customer_name', label: __('customer', 'Customer'), sortable: true },
                { key: 'store_name', label: __('store', 'Store'), sortable: true },
                { key: 'items', label: __('items', 'Items'), class: 'text-center', sortable: true },
                { key: 'cart_value', label: __('cart_value', 'Cart value'), class: 'text-end', sortable: true },
                { key: 'last_updated', label: __('last_activity', 'Last activity'), class: 'text-center', sortable: true },
                { key: 'actions', label: __('action', 'Action'), class: 'text-center' },
            ];
        },
        canRemind() {
            return this.panelCan('send_notification', 'seller_cart_list');
        },
        allOnPageSelected() {
            return this.carts.length > 0 && this.carts.every(r => this.selected.includes(r.id));
        },
        // The list filters, sent with "Send to all" so it reaches exactly the rows the list shows.
        filterParams() {
            const p = {};
            if (this.sellerId) p.seller_id = this.sellerId;
            if (this.search && this.search.trim()) p.search = this.search.trim();
            if (this.dateRange.startDate && this.dateRange.endDate) {
                p.startDate = moment(this.dateRange.startDate).format('YYYY-MM-DD');
                p.endDate = moment(this.dateRange.endDate).format('YYYY-MM-DD');
            }
            return p;
        },
        filtersActive() {
            return Object.keys(this.filterParams).length > 0;
        },
        sellerOptions() {
            return [{ id: '', name: __('all_sellers', 'All Sellers') }, ...this.sellers];
        },
        itemsTitle() {
            if (!this.itemsFor) return __('cart_items', 'Cart items');
            return (this.itemsFor.customer_name || __('deleted_user', 'Deleted user')) + ' · ' + (this.itemsFor.store_name || '');
        },
        cartItems() {
            return this.items.filter(it => !it.saved_for_later);
        },
        savedItems() {
            return this.items.filter(it => it.saved_for_later);
        },
        itemsTotal() {
            return this.cartItems.reduce((sum, it) => sum + Number(it.line_total || 0), 0);
        },
    },
    watch: {
        sellerId() { this.reload(); },
        currentPage() { this.getCarts(); },
        perPage() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getCarts();
        },
    },
    created() {
        if (this.isSellerPanel) this.sortBy = 'id'; // seller rows sort on the loaded page, newest first
        if (this.isAdminPanel) this.getSellers();
        this.getCarts();
    },
    methods: {
        money(v) {
            const n = Number(v || 0);
            return (this.$currency || '') + ' ' + n.toFixed(2);
        },
        // Filters and search start again from page 1 (the page watcher reloads when not on 1).
        reload() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getCarts();
        },
        clearFilters() {
            this.search = '';
            this.dateRange = { startDate: null, endDate: null };
            if (this.sellerId) this.sellerId = ''; // the watcher reloads
            else this.reload();
        },
        // Every cart matching the filters, in the list's order (paged requests of 100).
        async exportData() {
            const all = [];
            const limit = 100;
            for (let offset = 0; offset < 10000; offset += limit) {
                const params = { ...this.filterParams, limit, offset, sort_by: this.sortBy, sort_dir: this.sortDesc ? 'desc' : 'asc' };
                const { data } = await axios.get(this.$apiUrl + '/abandoned_carts', { params });
                if (!data || data.status !== 1) throw new Error((data && data.message) || __('something_went_wrong', 'Something went wrong'));
                const rows = (data.data && Array.isArray(data.data.carts)) ? data.data.carts : [];
                all.push(...rows);
                if (rows.length < limit || all.length >= (Number(data.total) || 0)) break;
            }
            return {
                columns: [__('customer', 'Customer'), __('email', 'Email'), __('mobile', 'Mobile'), __('store', 'Store'), __('items', 'Items'),
                    __('qty', 'Qty'), __('saved_for_later', 'Saved for later'), __('cart_value', 'Cart value'), __('last_activity', 'Last activity')],
                rows: all.map(r => [r.customer_name || __('deleted_user', 'Deleted user'), r.customer_email || '', r.customer_phone || '',
                    r.store_name || '', r.items, r.quantity, r.saved_items || 0, Number(r.cart_value || 0).toFixed(2), r.last_updated]),
            };
        },
        refresh() {
            if (this.isAdminPanel) this.getSellers();
            this.getCarts();
        },
        onSortChanged(ctx) {
            if (this.isSellerPanel) { // sorted on the loaded page by the table
                this.sortBy = ctx.sortBy || 'id';
                this.sortDesc = ctx.sortBy ? !!ctx.sortDesc : true;
                return;
            }
            this.sortBy = ctx.sortBy || 'last_updated';
            this.sortDesc = ctx.sortBy ? !!ctx.sortDesc : true;
            this.getCarts();
        },
        getSellers() {
            axios.get(this.$apiUrl + '/abandoned_carts/sellers')
                .then(({ data }) => { this.sellers = data && data.status === 1 ? (data.data || []) : []; })
                .catch(() => { this.sellers = []; });
        },
        getCarts() {
            if (this.isSellerPanel) return this.getSellerCarts();
            const seq = ++this.requestSeq;
            this.isLoading = true;
            const params = {
                limit: this.perPage,
                offset: (this.currentPage - 1) * this.perPage,
                sort_by: this.sortBy,
                sort_dir: this.sortDesc ? 'desc' : 'asc',
            };
            Object.assign(params, this.filterParams);
            axios.get(this.$apiUrl + '/abandoned_carts', { params })
                .then(({ data }) => {
                    if (seq !== this.requestSeq) return; // a newer request is on its way
                    const ok = data && data.status === 1 && data.data;
                    this.carts = ok ? (data.data.carts || []) : [];
                    this.summary = ok ? (data.data.summary || { carts: 0, items: 0, value: 0 }) : { carts: 0, items: 0, value: 0 };
                    this.totalRows = ok ? Number(data.total || 0) : 0;
                    if (!ok && data && data.message) this.showError(data.message);
                })
                .catch(() => {
                    if (seq !== this.requestSeq) return;
                    this.carts = [];
                    this.totalRows = 0;
                    this.showError(__('something_went_wrong', 'Something went wrong'));
                })
                .finally(() => {
                    if (seq === this.requestSeq) this.isLoading = false;
                });
        },
        // Seller app API: { data: [cart lines], total }.
        getSellerCarts() {
            const seq = ++this.requestSeq;
            this.isLoading = true;
            const params = { limit: this.perPage, offset: (this.currentPage - 1) * this.perPage };
            if (this.search && this.search.trim()) params.search = this.search.trim();
            axios.get(this.$apiUrl + '/seller/carts', { params })
                .then(({ data }) => {
                    if (seq !== this.requestSeq) return;
                    this.carts = Array.isArray(data && data.data) ? data.data : [];
                    this.totalRows = Number((data && data.total) || 0);
                })
                .catch(() => {
                    if (seq !== this.requestSeq) return;
                    this.carts = [];
                    this.totalRows = 0;
                    this.showError(__('something_went_wrong', 'Something went wrong'));
                })
                .finally(() => {
                    if (seq === this.requestSeq) this.isLoading = false;
                });
        },
        deleteCart(id) {
            this.$swal.fire({
                title: __('are_you_sure', 'Are you Sure?'),
                text: __('you_want_be_able_to_revert_this', 'You won\'t be able to revert this'),
                confirmButtonText: __('yes_sure', 'Yes, Sure'),
                cancelButtonText: __('cancel', 'Cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
            }).then(result => {
                if (!result.value) return;
                this.isLoading = true;
                axios.delete(this.$apiUrl + '/seller/carts/' + id)
                    .then(({ data }) => {
                        if (data.status) {
                            this.showMessage('success', data.message);
                            this.selected = this.selected.filter(s => s !== id);
                            this.getCarts(); // clears the busy state when done
                        } else {
                            this.isLoading = false;
                            this.showError(data.message);
                        }
                    })
                    .catch(() => {
                        this.isLoading = false;
                        this.showError(__('something_went_wrong', 'Something went wrong'));
                    });
            });
        },
        togglePage(on) {
            const ids = this.carts.map(r => r.id);
            this.selected = on ? [...new Set([...this.selected, ...ids])] : this.selected.filter(id => !ids.includes(id));
        },
        openReminder(all) {
            this.reminderAll = all;
            this.reminderOpen = true;
        },
        onReminderSent() {
            if (!this.reminderAll) this.selected = [];
        },
        openItems(row) {
            this.itemsFor = row;
            this.items = [];
            this.itemsOpen = true;
            this.itemsLoading = true;
            axios.get(this.$apiUrl + '/abandoned_carts/items', { params: { user_id: row.user_id, seller_id: row.seller_id } })
                .then(({ data }) => { this.items = data && data.status === 1 ? (data.data || []) : []; })
                .catch(() => { this.items = []; })
                .finally(() => { this.itemsLoading = false; });
        },
    },
};
</script>

<style scoped>
.carts-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.carts-filters,
.carts-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

/* search, refresh and "Send to all" stay on one row (the row moves under the filters when narrow) */
.carts-actions {
    flex-wrap: nowrap;
    white-space: nowrap;
}

.carts-filter {
    width: 210px;
}

.carts-filter--dates {
    position: relative;
    width: 240px;
}

.carts-page :deep(.carts-search) {
    width: 220px;
}

.carts-refresh {
    width: 38px;
    height: 38px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.cart-customer {
    line-height: 1.3;
    min-width: 180px;
}

.cart-customer__name {
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-text);
}

.cart-customer__meta {
    font-size: 11.5px;
    color: var(--ui-text-muted);
    word-break: break-all;
}

.cart-count {
    font-weight: 600;
}

.cart-count__qty {
    margin-inline-start: 4px;
    font-size: 12px;
    color: var(--ui-text-muted);
}

.cart-value {
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.cart-date {
    white-space: nowrap;
    font-size: 13px;
}

.carts-summary {
    font-size: 12.5px;
    color: var(--ui-text-muted);
}

.carts-summary strong {
    color: var(--ui-text);
    font-weight: 600;
}

.cart-items {
    list-style: none;
    margin: 0;
    padding: 0;
}

.cart-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--ui-border);
}

.cart-item__img {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
}

.cart-item__img--empty {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--ui-text-muted);
}

.cart-item__body {
    flex: 1;
    min-width: 0;
}

.cart-item__name {
    font-weight: 600;
    font-size: 13.5px;
    color: var(--ui-text);
}

.cart-item__meta,
.cart-item__date {
    font-size: 12px;
    color: var(--ui-text-muted);
}

.cart-item__saved {
    margin-inline-start: 6px;
    padding: 0 6px;
    border-radius: 999px;
    border: 1px solid var(--ui-border);
    font-size: 11px;
}

.cart-count__saved,
.cart-items__hint {
    font-size: 11px;
    color: var(--ui-text-muted);
}

.cart-items__heading {
    margin-top: 16px;
    padding-top: 12px;
    border-top: 1px solid var(--ui-border);
    font-weight: 600;
    color: var(--ui-heading);
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.cart-item__total--muted {
    color: var(--ui-text-muted);
    font-weight: 400;
}

.cart-item__total {
    font-weight: 600;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.cart-items__total {
    display: flex;
    justify-content: space-between;
    padding-top: 12px;
    font-size: 14px;
}

@media (max-width: 767.98px) {
    .carts-filters,
    .carts-actions,
    .carts-filter,
    .carts-filter--dates {
        width: 100%;
    }

    .carts-page :deep(.carts-search) {
        flex: 1 1 auto;
        width: auto;
    }
}
</style>
