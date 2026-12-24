<template>
    <div class="stock-alerts-page">
        <page-header :title="__('stock_alerts', 'Stock Alerts')">
            <template #subtitle>
                <p class="sa-hint mb-0">{{ __('stock_alerts_hint', 'Customers who asked to be told when an item is back in stock or cheaper. Alerts go out automatically every few minutes.') }}</p>
            </template>
            <template #actions>
                <button v-if="canSend && !seller" type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-2"
                    :disabled="sending" @click="sendNow(null)">
                    <i class="far fa-paper-plane" :class="{ 'fa-spin': sending }"></i> {{ __('send_due_alerts', 'Send due alerts now') }}
                </button>
                <button v-if="!seller" type="button" class="btn btn-figma-filter d-inline-flex align-items-center gap-2" @click="openSettings">
                    <i class="bi bi-gear"></i> {{ __('settings', 'Settings') }}
                </button>
            </template>
        </page-header>

        <div v-if="loaded && !enabled.back_in_stock && !enabled.price_drop" class="sa-off mb-3" role="status">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <span>{{ __('stock_alerts_all_off', 'Stock and price alerts are switched off, so customers can not ask for them and nothing is sent.') }}</span>
            <button v-if="!seller" type="button" class="btn btn-sm btn-primary ms-auto" @click="openSettings">{{ __('turn_on', 'Turn on') }}</button>
        </div>

        <!-- Figures for the current filters (type, dates, search) -->
        <div class="row g-3 mb-3">
            <div v-for="tile in tiles" :key="tile.key" class="col-6 col-lg">
                <div class="figma-kpi-card-v2 w-100 h-100 sa-tile">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <div class="figma-stat-icon-box dash-icon-36" :class="tile.bg"><i :class="tile.icon" aria-hidden="true"></i></div>
                        <div class="d-flex flex-column text-start min-w-0">
                            <span class="figma-stat-label mb-0">{{ tile.label }}</span>
                            <h4 class="figma-stat-value mb-0">{{ tile.value }}</h4>
                            <small v-if="tile.note" class="sa-tile__note">{{ tile.note }}</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <!-- Most requested variants (waiting alerts) -->
            <div class="col-xxl-3 col-xl-4">
                <div class="figma-main-section-card h-100">
                    <div class="sa-top-card">
                        <div class="sa-card-head">
                            <h5 class="mb-0">{{ __('most_requested_products', 'Most requested products') }}</h5>
                            <button v-if="variantFilter" type="button" class="sa-clear" @click="setVariant(null)" :title="__('show_all', 'Show all')">
                                {{ __('clear', 'Clear') }} <i class="bi bi-x" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div v-if="!topProducts.length" class="text-center text-muted py-4">{{ __('no_waiting_alerts', 'Nobody is waiting for an alert') }}</div>
                        <ol v-else class="sa-top">
                            <li v-for="(p, i) in topProducts" :key="p.product_variant_id" class="sa-top__item"
                                :class="{ 'is-active': variantFilter === p.product_variant_id }">
                                <button type="button" class="sa-top__main" @click="setVariant(p.product_variant_id)"
                                    :aria-pressed="variantFilter === p.product_variant_id ? 'true' : 'false'">
                                    <span class="sa-top__rank">{{ i + 1 }}</span>
                                    <img :src="p.image_url || $placeholderImage" alt="" class="sa-thumb" @error="e => e.target.src = $placeholderImage">
                                    <span class="sa-top__text">
                                        <span class="sa-top__name">{{ p.product_name }}</span>
                                        <span class="sa-top__meta">{{ p.variant_name }} · {{ __('waiting_since', 'Waiting since') }} {{ shortDate(p.oldest_request) }}</span>
                                        <span class="sa-top__badges">
                                            <span class="sa-badge sa-badge--count">{{ p.waiting }} {{ __('waiting', 'waiting') }}</span>
                                            <span class="sa-badge" :class="p.in_stock ? 'sa-badge--ok' : 'sa-badge--off'">
                                                {{ p.in_stock ? __('in_stock', 'In stock') : __('out_of_stock', 'Out of stock') }}
                                            </span>
                                        </span>
                                    </span>
                                </button>
                                <button v-if="canSend && p.in_stock && Number(p.back_in_stock) > 0" type="button" class="figma-action-btn" :disabled="sending"
                                    :title="__('send_now', 'Send now')" :aria-label="__('send_now', 'Send now') + ' ' + p.product_name"
                                    @click="sendNow(p.product_variant_id)">
                                    <i class="far fa-paper-plane"></i>
                                </button>
                            </li>
                        </ol>
                    </div>
                </div>
            </div>

            <!-- Alerts -->
            <div class="col-xxl-9 col-xl-8">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="sa-toolbar">
                            <div class="sa-type">
                                <segmented-control v-model="type" :options="typeOptions" :label="__('alert_type', 'Alert type')" />
                            </div>
                            <div class="sa-filters">
                                <div class="sa-filter">
                                    <AppSelect v-model="status" :options="statusOptions" :allow-empty="false" />
                                </div>
                                <div class="sa-filter sa-filter--dates">
                                    <AppDateRange v-model="dateRange" :max-date="maxDate" @change="reload" />
                                </div>
                                <search-box v-model="search" :placeholder="__('search', 'Search')" container-class="sa-search" @input="reload" />
                                <button type="button" class="btn btn-figma-filter sa-refresh" @click="load" :title="__('refresh', 'Refresh')" :aria-label="__('refresh', 'Refresh')">
                                    <i class="fa fa-refresh" :class="{ 'fa-spin': isLoading }"></i>
                                </button>
                                <ExportMenu :load="exportData" filename="stock_alerts" :title="__('stock_alerts', 'Stock alerts')" :disabled="!totalRows" />
                            </div>
                        </div>

                        <bulk-action-bar v-if="canCancel" :count="selected.length" @clear="selected = []">
                            <button type="button" class="btn btn-outline-danger" @click="cancelSelected">
                                <i class="bi bi-x-circle"></i> {{ __('cancel_alerts', 'Cancel alerts') }}
                            </button>
                        </bulk-action-bar>

                        <data-table :items="alerts" :fields="fields" :busy="isLoading" no-local-sorting
                            :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions">
                            <template #empty>
                                <empty-state v-if="filtersActive" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else icon="bell" compact :title="__('no_stock_alerts', 'No alerts')"
                                    :text="__('no_stock_alerts_text', 'Customers ask to be told when an item is back in stock or cheaper; their requests show here.')"
                                    :action-label="!seller && $can('manage_stock_alerts') ? __('alert_settings', 'Alert settings') : ''" @action="openSettings" />
                            </template>
                            <template #head(select)>
                                <input type="checkbox" class="form-check-input m-0" :checked="allOnPageSelected" :disabled="!waitingOnPage.length"
                                    :aria-label="__('select_all', 'Select all')" @change="togglePage($event.target.checked)">
                            </template>
                            <template #cell(select)="row">
                                <input v-if="row.item.status === 1" type="checkbox" class="form-check-input m-0" :value="row.item.id" v-model="selected"
                                    :aria-label="__('select', 'Select') + ' ' + row.item.product_name">
                            </template>

                            <template #cell(product)="row">
                                <div class="sa-product">
                                    <img :src="row.item.image_url || $placeholderImage" alt="" class="sa-thumb" @error="e => e.target.src = $placeholderImage">
                                    <div class="min-w-0">
                                        <div class="sa-product__name">{{ row.item.product_name }}</div>
                                        <div class="sa-muted">{{ row.item.variant_name }}<template v-if="!seller && row.item.store_name"> · {{ row.item.store_name }}</template></div>
                                    </div>
                                </div>
                            </template>

                            <template #cell(customer)="row">
                                <div class="sa-product__name">{{ row.item.customer_name || __('deleted_user', 'Deleted user') }}</div>
                                <div v-if="row.item.customer_email" class="sa-muted">{{ row.item.customer_email }}</div>
                                <div v-if="row.item.customer_mobile" class="sa-muted">{{ row.item.customer_mobile }}</div>
                            </template>

                            <template #cell(type)="row">
                                <span class="sa-badge" :class="row.item.type === 'price_drop' ? 'sa-badge--price' : 'sa-badge--stock'">
                                    <i :class="row.item.type === 'price_drop' ? 'bi bi-tag' : 'bi bi-box-seam'" aria-hidden="true"></i>
                                    {{ row.item.type === 'price_drop' ? __('price_drop', 'Price drop') : __('back_in_stock', 'Back in stock') }}
                                </span>
                                <div v-if="row.item.source === 'favorite'" class="sa-muted">{{ __('from_favourites', 'From favourites') }}</div>
                            </template>

                            <template #cell(price)="row">
                                <div class="sa-cell">
                                <template v-if="row.item.type === 'price_drop' && dropPercent(row.item) > 0">
                                    <div class="sa-price-old">{{ money(row.item.price_at_request) }}</div>
                                    <div class="sa-price">{{ money(shownPrice(row.item)) }}</div>
                                    <span class="sa-drop">−{{ dropPercent(row.item) }}%</span>
                                </template>
                                <div v-else class="sa-price">{{ money(shownPrice(row.item)) }}</div>
                                </div>
                            </template>

                            <template #cell(status)="row">
                                <div class="sa-cell">
                                <span class="figma-status-pill" :class="statusClass(row.item.status)">{{ statusName(row.item.status) }}</span>
                                <div v-if="row.item.converted" class="sa-converted"><i class="bi bi-bag-check" aria-hidden="true"></i> {{ __('ordered', 'Ordered') }}</div>
                                <div class="sa-muted sa-date" :title="dateTime(row.item.created_at)">{{ __('requested', 'Requested') }} {{ shortDate(row.item.created_at) }}</div>
                                <div v-if="row.item.notified_at" class="sa-muted sa-date" :title="dateTime(row.item.notified_at)">{{ __('sent', 'Sent') }} {{ shortDate(row.item.notified_at) }}</div>
                                </div>
                            </template>

                            <template #footer-start>
                                <span class="sa-muted">{{ __('ordered_within_days', 'Ordered = bought the item within :days days of the alert').replace(':days', summary.conversion_days) }}</span>
                            </template>
                        </data-table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Settings (admin) -->
        <b-modal v-model="settingsOpen" :title="__('stock_alert_settings', 'Stock alert settings')" no-footer no-close-on-backdrop>
            <div v-if="settingsLoading" class="text-center text-muted py-4"><i class="fa fa-spinner fa-spin me-2"></i>{{ __('loading', 'Loading...') }}</div>
            <form v-else @submit.prevent="saveSettings">
                <div class="sa-set">
                    <div class="sa-set__row">
                        <label class="sa-set__label" for="sa_bis">{{ __('back_in_stock_alerts', 'Back in stock alerts') }}
                            <small>{{ __('back_in_stock_alerts_hint', 'Customers can tap "Notify me" on an out-of-stock item.') }}</small></label>
                        <div class="form-check form-switch m-0"><input id="sa_bis" v-model="form.stock_alerts_enabled" class="form-check-input" type="checkbox" role="switch"></div>
                    </div>
                    <div class="sa-set__row">
                        <label class="sa-set__label" for="sa_pd">{{ __('price_drop_alerts', 'Price drop alerts') }}
                            <small>{{ __('price_drop_alerts_hint', 'Customers can ask to be told when an item gets cheaper.') }}</small></label>
                        <div class="form-check form-switch m-0"><input id="sa_pd" v-model="form.price_drop_alerts_enabled" class="form-check-input" type="checkbox" role="switch"></div>
                    </div>
                    <div class="sa-set__row" :class="{ 'is-off': !form.price_drop_alerts_enabled }">
                        <label class="sa-set__label" for="sa_fav">{{ __('price_drop_for_favourites', 'Price drops on favourites') }}
                            <small>{{ __('price_drop_for_favourites_hint', 'Customers also hear about price drops on their favourite items, without asking.') }}</small></label>
                        <div class="form-check form-switch m-0"><input id="sa_fav" v-model="form.price_drop_for_favorites" class="form-check-input" type="checkbox" role="switch" :disabled="!form.price_drop_alerts_enabled"></div>
                    </div>
                    <div class="sa-set__row" :class="{ 'is-off': !form.price_drop_alerts_enabled }">
                        <label class="sa-set__label" for="sa_min">{{ __('price_drop_min_percent', 'Smallest price drop') }}
                            <small>{{ __('price_drop_min_percent_hint', 'Smaller drops are not announced.') }}</small></label>
                        <div class="input-group sa-set__num">
                            <input id="sa_min" v-model.number="form.price_drop_min_percent" type="number" min="1" max="90" step="0.5" class="form-control" :disabled="!form.price_drop_alerts_enabled">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                </div>

                <h6 class="sa-set__heading">{{ __('send_by', 'Send by') }}</h6>
                <div class="sa-set">
                    <div v-for="c in channelRows" :key="c.key" class="sa-set__row" :class="{ 'is-off': !available[c.avail] }">
                        <label class="sa-set__label" :for="'sa_' + c.key"><i :class="c.icon" aria-hidden="true"></i> {{ c.label }}
                            <small v-if="!available[c.avail]">{{ c.off }}</small></label>
                        <div class="form-check form-switch m-0"><input :id="'sa_' + c.key" v-model="form[c.key]" class="form-check-input" type="checkbox" role="switch" :disabled="!available[c.avail]"></div>
                    </div>
                </div>
                <p class="sa-muted mt-2 mb-0">
                    {{ __('stock_alert_templates_note', 'The messages use the Back In Stock and Price Drop templates.') }}
                    <router-link v-if="$can('manage_Notification_settings')" to="/notification-templates">{{ __('notification_templates', 'Notification Templates') }}</router-link>
                    <template v-if="$can('manage_Notification_settings') && $can('sms_templates_list')"> · </template>
                    <router-link v-if="$can('sms_templates_list')" to="/sms-templates">{{ __('sms_templates', 'SMS Templates') }}</router-link>
                </p>
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <button type="button" class="btn btn-outline-secondary" @click="settingsOpen = false">{{ __('cancel', 'Cancel') }}</button>
                    <button type="submit" class="btn btn-primary" :disabled="settingsSaving">{{ __('save', 'Save') }}</button>
                </div>
            </form>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';
import SegmentedControl from '../../components/SegmentedControl.vue';
import ExportMenu from '../../components/ExportMenu.vue';

const SETTING_SWITCHES = ['stock_alerts_enabled', 'price_drop_alerts_enabled', 'price_drop_for_favorites', 'stock_alert_push', 'stock_alert_sms', 'stock_alert_mail'];

/**
 * Stock Alerts dashboard: back-in-stock ("Notify me") and price-drop alerts.
 *   Admin  (Customers > Stock Alerts, permission manage_stock_alerts): every store, settings, send now, cancel.
 *   Seller (Stock Alerts, :seller="true"): own products only, customer contact masked, send now for an item back in stock.
 * Tiles follow the filters: waiting, sent, ordered after an alert (and the share of sent), sales from those orders,
 * items requested.
 */
export default {
    name: 'StockAlerts',
    components: { SegmentedControl, ExportMenu },
    props: {
        seller: { type: Boolean, default: false },
    },
    data() {
        return {
            loaded: false,
            isLoading: false,
            sending: false,
            requestSeq: 0,
            alerts: [],
            topProducts: [],
            summary: { waiting: 0, notified: 0, cancelled: 0, converted: 0, conversion_rate: 0, sales: 0, variants: 0, customers_waiting: 0, conversion_days: 14 },
            enabled: { back_in_stock: true, price_drop: true },
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            type: '',
            status: '1',
            search: '',
            variantFilter: null,
            dateRange: { startDate: null, endDate: null },
            maxDate: new Date(),
            selected: [],
            settingsOpen: false,
            settingsLoading: false,
            settingsSaving: false,
            form: {},
            available: { push: true, sms: false, email: false },
        };
    },
    computed: {
        base() {
            return this.$apiUrl + (this.seller ? '/seller/stock_alerts' : '/stock_alerts');
        },
        canSend() {
            return this.seller ? (!this.$sellerCan || this.$sellerCan('seller_stock_update')) : this.$can('manage_stock_alerts');
        },
        // Anything other than the default view (waiting alerts, every type, no search / dates / item)
        filtersActive() {
            return !!((this.search && this.search.trim()) || this.type || this.status !== '1' || this.variantFilter
                || (this.dateRange.startDate && this.dateRange.endDate));
        },
        canCancel() {
            return !this.seller && this.$can('manage_stock_alerts');
        },
        fields() {
            return [
                ...(this.canCancel ? [{ key: 'select', label: '', class: 'text-center' }] : []),
                { key: 'product', label: __('product', 'Product') },
                { key: 'customer', label: __('customer', 'Customer') },
                { key: 'type', label: __('alert', 'Alert') },
                { key: 'price', label: __('price', 'Price'), class: 'text-end' },
                { key: 'status', label: __('status', 'Status') },
            ];
        },
        typeOptions() {
            return [
                { value: '', label: __('all', 'All') },
                { value: 'back_in_stock', label: __('back_in_stock', 'Back in stock'), icon: 'bi bi-box-seam' },
                { value: 'price_drop', label: __('price_drop', 'Price drop'), icon: 'bi bi-tag' },
            ];
        },
        statusOptions() {
            return [
                { id: '', name: __('all_statuses', 'All statuses') },
                { id: '1', name: __('waiting', 'Waiting') },
                { id: '2', name: __('sent', 'Sent') },
                { id: '0', name: __('cancelled', 'Cancelled') },
            ];
        },
        tiles() {
            const s = this.summary;
            return [
                { key: 'waiting', label: __('waiting', 'Waiting'), value: this.num(s.waiting), icon: 'bi bi-hourglass-split', bg: 'bg-stat-orange',
                    note: this.num(s.customers_waiting) + ' ' + __('customers', 'customers') },
                { key: 'sent', label: __('alerts_sent', 'Alerts sent'), value: this.num(s.notified), icon: 'bi bi-bell', bg: 'bg-stat-blue',
                    note: this.num(s.cancelled) + ' ' + __('cancelled_lc', 'cancelled') },
                { key: 'ordered', label: __('ordered_after_alert', 'Ordered after alert'), value: this.num(s.converted), icon: 'bi bi-bag-check', bg: 'bg-stat-green',
                    note: (s.notified ? s.conversion_rate : 0) + '% ' + __('of_sent', 'of sent') },
                { key: 'sales', label: __('sales_from_alerts', 'Sales from alerts'), value: this.money(s.sales), icon: 'bi bi-cash-stack', bg: 'bg-stat-green',
                    note: __('within_days', 'Within :days days').replace(':days', s.conversion_days) },
                { key: 'items', label: __('items_requested', 'Items requested'), value: this.num(s.variants), icon: 'bi bi-box-seam', bg: 'bg-stat-blue',
                    note: __('product_variants', 'Product variants') },
            ];
        },
        channelRows() {
            return [
                { key: 'stock_alert_push', avail: 'push', icon: 'bi bi-bell', label: __('push_notification', 'Push notification'), off: '' },
                { key: 'stock_alert_sms', avail: 'sms', icon: 'bi bi-chat-dots', label: __('sms', 'SMS'), off: __('cart_reminder_sms_off', 'SMS is off (Settings > SMS Settings)') },
                { key: 'stock_alert_mail', avail: 'email', icon: 'bi bi-envelope', label: __('email', 'Email'), off: __('cart_reminder_email_off', 'Mail is not set up (Store Settings > Mail)') },
            ];
        },
        waitingOnPage() {
            return this.alerts.filter(a => a.status === 1).map(a => a.id);
        },
        allOnPageSelected() {
            return this.waitingOnPage.length > 0 && this.waitingOnPage.every(id => this.selected.includes(id));
        },
    },
    watch: {
        type() { this.reload(); },
        status() { this.reload(); },
        currentPage() { this.load(); },
        perPage() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        num(v) {
            return Number(v || 0).toLocaleString();
        },
        money(v) {
            return (this.$currency || '') + Number(v || 0).toFixed(2);
        },
        shortDate(v) {
            return window.$date(v);
        },
        dateTime(v) {
            return window.$dateTime(v);
        },
        shownPrice(a) {
            return a.status === 2 ? a.notified_price : a.current_price;
        },
        dropPercent(a) {
            const from = Number(a.price_at_request || 0);
            const to = Number(a.status === 2 ? a.notified_price : a.current_price);
            return from > 0 && to < from ? Math.round((from - to) * 1000 / from) / 10 : 0;
        },
        statusName(s) {
            return s === 1 ? __('waiting', 'Waiting') : (s === 2 ? __('sent', 'Sent') : __('cancelled', 'Cancelled'));
        },
        statusClass(s) {
            return s === 1 ? 'status-pending' : (s === 2 ? 'status-delivered' : 'status-cancelled');
        },
        reload() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.load();
        },
        setVariant(id) {
            this.variantFilter = this.variantFilter === id ? null : id;
            this.reload();
        },
        clearFilters() {
            this.search = '';
            this.type = '';
            this.status = '1';
            this.variantFilter = null;
            this.dateRange = { startDate: null, endDate: null };
            this.reload();
        },
        // The list filters (without paging), shared by the list and the export.
        filterParams() {
            const params = { status: this.status };
            if (this.type) params.type = this.type;
            if (this.variantFilter) params.product_variant_id = this.variantFilter;
            if (this.search && this.search.trim()) params.search = this.search.trim();
            if (this.dateRange.startDate && this.dateRange.endDate) {
                params.startDate = moment(this.dateRange.startDate).format('YYYY-MM-DD');
                params.endDate = moment(this.dateRange.endDate).format('YYYY-MM-DD');
            }
            return params;
        },
        // Every alert matching the filters (paged requests of 500).
        async exportData() {
            const all = [];
            const limit = 500;
            for (let offset = 0; offset < 10000; offset += limit) {
                const { data } = await axios.get(this.base, { params: { ...this.filterParams(), limit, offset } });
                const rows = (data && data.data && Array.isArray(data.data.alerts)) ? data.data.alerts : [];
                all.push(...rows);
                if (rows.length < limit || all.length >= (Number(data.total) || 0)) break;
            }
            const columns = [__('id'), __('product', 'Product'), __('variant', 'Variant'), ...(this.seller ? [] : [__('store', 'Store')]),
                __('customer', 'Customer'), ...(this.seller ? [] : [__('email', 'Email'), __('mobile', 'Mobile')]),
                __('alert', 'Alert'), __('price', 'Price'), __('status', 'Status'), __('requested', 'Requested'), __('sent', 'Sent'), __('ordered', 'Ordered')];
            const rows = all.map(r => {
                const a = { ...r, status: Number(r.status) };
                return [a.id, a.product_name, a.variant_name || '', ...(this.seller ? [] : [a.store_name || '']),
                    a.customer_name || '', ...(this.seller ? [] : [a.customer_email || '', a.customer_mobile || '']),
                    a.type === 'price_drop' ? __('price_drop', 'Price drop') : __('back_in_stock', 'Back in stock'),
                    Number(this.shownPrice(a) || 0).toFixed(2), this.statusName(a.status), this.dateTime(a.created_at),
                    a.notified_at ? this.dateTime(a.notified_at) : '', a.converted ? __('yes', 'Yes') : ''];
            });
            return { columns, rows };
        },
        load() {
            const seq = ++this.requestSeq;
            this.isLoading = true;
            const params = { limit: this.perPage, offset: (this.currentPage - 1) * this.perPage, ...this.filterParams() };
            axios.get(this.base, { params })
                .then(({ data }) => {
                    if (seq !== this.requestSeq) return;
                    const ok = data && data.status === 1 && data.data;
                    this.alerts = ok ? (data.data.alerts || []).map(a => ({ ...a, status: Number(a.status) })) : [];
                    this.topProducts = ok ? (data.data.top_products || []) : [];
                    if (ok && data.data.summary) this.summary = data.data.summary;
                    if (ok && data.data.enabled) this.enabled = data.data.enabled;
                    this.totalRows = ok ? Number(data.total || 0) : 0;
                    this.selected = this.selected.filter(id => this.waitingOnPage.includes(id));
                    if (!ok && data && data.message) this.showError(data.message);
                })
                .catch(() => {
                    if (seq !== this.requestSeq) return;
                    this.alerts = [];
                    this.totalRows = 0;
                    this.showError(__('something_went_wrong', 'Something went wrong'));
                })
                .finally(() => {
                    if (seq === this.requestSeq) {
                        this.isLoading = false;
                        this.loaded = true;
                    }
                });
        },
        sendNow(variantId) {
            this.sending = true;
            axios.post(this.base + '/send_now', variantId ? { product_variant_id: variantId } : {})
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.showMessage('success', data.message);
                        this.load();
                    } else {
                        this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong'));
                    }
                })
                .catch(() => this.showError(__('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.sending = false; });
        },
        togglePage(on) {
            const ids = this.waitingOnPage;
            this.selected = on ? [...new Set([...this.selected, ...ids])] : this.selected.filter(id => !ids.includes(id));
        },
        cancelSelected() {
            if (!this.selected.length) return;
            axios.post(this.$apiUrl + '/stock_alerts/cancel', { ids: this.selected })
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.showMessage('success', data.message);
                        this.selected = [];
                        this.load();
                    } else {
                        this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong'));
                    }
                })
                .catch(() => this.showError(__('something_went_wrong', 'Something went wrong')));
        },
        openSettings() {
            this.settingsOpen = true;
            this.settingsLoading = true;
            axios.get(this.$apiUrl + '/stock_alerts/settings')
                .then(({ data }) => {
                    const s = (data && data.data && data.data.settings) || {};
                    const form = {};
                    SETTING_SWITCHES.forEach(k => { form[k] = String(s[k]) === '1'; });
                    form.price_drop_min_percent = Number(s.price_drop_min_percent || 5);
                    this.form = form;
                    this.available = (data && data.data && data.data.available) || this.available;
                })
                .catch(() => this.showError(__('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.settingsLoading = false; });
        },
        saveSettings() {
            this.settingsSaving = true;
            const body = { price_drop_min_percent: this.form.price_drop_min_percent };
            SETTING_SWITCHES.forEach(k => { body[k] = this.form[k] ? 1 : 0; });
            axios.post(this.$apiUrl + '/stock_alerts/settings', body)
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.showMessage('success', data.message);
                        this.settingsOpen = false;
                        this.load();
                    } else {
                        this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong'));
                    }
                })
                .catch(e => this.showError((e.response && e.response.data && e.response.data.message) || __('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.settingsSaving = false; });
        },
    },
};
</script>

<style scoped>
.sa-hint { color: var(--ui-text-muted); font-size: 0.85rem; margin-top: 2px; }
.sa-muted { color: var(--ui-text-muted); font-size: 12px; }
.sa-off { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border: 1px solid var(--theme-warn-500); border-radius: var(--ui-radius-sm);
    background: color-mix(in srgb, var(--theme-warn-500) 10%, transparent); color: var(--ui-heading); }
.sa-off > i { color: var(--theme-warn-500); }
.sa-tile { padding: 16px; display: flex; align-items: center; }
.sa-tile__note { color: var(--ui-text-muted); font-size: 12px; }

.stock-alerts-page .sa-top-card { padding: 18px 18px 20px !important; }
.sa-card-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 28px; margin-bottom: 14px; }
.sa-clear { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; font-size: 12px; font-weight: 600; line-height: 1.4;
    border: 1px solid color-mix(in srgb, var(--theme-primary-500) 45%, var(--ui-border)); border-radius: 999px; color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 8%, transparent); cursor: pointer; transition: background-color .15s; }
.sa-clear:hover, .sa-clear:focus-visible { background: color-mix(in srgb, var(--theme-primary-500) 16%, transparent); }
.sa-clear i { font-size: 14px; line-height: 1; display: inline-flex; margin-inline-end: -3px; }
.sa-card-head h5 { font-size: 15px; font-weight: 600; color: var(--ui-heading); }
.sa-top { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.sa-top__item { display: flex; align-items: center; gap: 6px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius); padding: 8px 10px; background: var(--ui-surface); transition: border-color .15s, background-color .15s; }
.sa-top__item:hover { border-color: color-mix(in srgb, var(--theme-primary-500) 50%, var(--ui-border)); }
.sa-top__item.is-active { border-color: var(--theme-primary-500); background: color-mix(in srgb, var(--theme-primary-500) 8%, transparent); }
.sa-top__main { display: flex; align-items: center; gap: 10px; flex: 1 1 auto; min-width: 0; border: 0; background: transparent; padding: 0; text-align: left; color: var(--ui-text); cursor: pointer; }
.sa-top__rank { width: 22px; flex: 0 0 22px; text-align: center; font-weight: 700; color: var(--ui-text-muted); }
.sa-top__text { display: flex; flex-direction: column; min-width: 0; line-height: 1.3; }
.sa-top__name { font-weight: 600; font-size: 14px; color: var(--ui-heading); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sa-top__meta { color: var(--ui-text-muted); font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sa-top__badges { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 3px; }
.sa-thumb { width: 40px; height: 40px; flex: 0 0 40px; object-fit: cover; border-radius: var(--ui-radius-sm); border: 1px solid var(--ui-border); background: var(--ui-surface-muted); }

.sa-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px; font-weight: 600; padding: 2px 8px; border-radius: 999px;
    border: 1px solid var(--ui-border); color: var(--ui-text); background: var(--ui-surface-muted); white-space: nowrap; }
.sa-badge--count { color: var(--theme-warn-700, var(--theme-warn-500)); border-color: color-mix(in srgb, var(--theme-warn-500) 45%, transparent); background: color-mix(in srgb, var(--theme-warn-500) 12%, transparent); }
.sa-badge--ok { color: var(--theme-success-600, var(--theme-primary-500)); border-color: color-mix(in srgb, var(--theme-success-500, var(--theme-primary-500)) 45%, transparent); background: color-mix(in srgb, var(--theme-success-500, var(--theme-primary-500)) 12%, transparent); }
.sa-badge--off { color: var(--ui-text-muted); }
.sa-badge--stock { color: var(--theme-primary-500); border-color: color-mix(in srgb, var(--theme-primary-500) 45%, transparent); background: color-mix(in srgb, var(--theme-primary-500) 10%, transparent); }
.sa-badge--price { color: var(--theme-warn-700, var(--theme-warn-500)); border-color: color-mix(in srgb, var(--theme-warn-500) 45%, transparent); background: color-mix(in srgb, var(--theme-warn-500) 12%, transparent); }

.sa-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 20px; border-bottom: 1px solid var(--ui-border); }
.sa-type { flex: 0 0 auto; width: 340px; max-width: 100%; }
.sa-filters { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.sa-filter { width: 150px; }
.sa-refresh { width: 38px; height: 38px; padding: 0; display: inline-flex; align-items: center; justify-content: center; }
.sa-filter--dates { position: relative; width: 230px; }
.sa-filters :deep(.sa-search) { width: 180px; }
/* One height and one top edge for the status list, date range, search box and refresh button */
.sa-filters > * { margin: 0 !important; }
.sa-filters :deep(.export-menu .dropdown-toggle) { box-sizing: border-box; height: 38px; }
.sa-filters :deep(.app-select), .sa-filters :deep(.app-date), .sa-filters :deep(.sa-search) { margin: 0 !important; }
.sa-filters :deep(.app-select__field), .sa-filters :deep(.app-date__trigger), .sa-filters :deep(.sa-search), .sa-filters .sa-refresh { box-sizing: border-box; height: 38px !important; min-height: 38px !important; }
.sa-filters :deep(.sa-search input) { height: 100%; min-height: 0; margin: 0; }

.sa-product { display: flex; align-items: center; gap: 10px; min-width: 190px; max-width: 280px; }
.sa-product__name, .sa-product .sa-muted { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sa-price { font-weight: 600; color: var(--ui-heading); white-space: nowrap; }
.sa-price-old { color: var(--ui-text-muted); font-size: 12px; text-decoration: line-through; white-space: nowrap; }
.sa-drop { display: inline-block; margin-top: 2px; font-size: 11.5px; font-weight: 600; color: var(--theme-success-600, var(--theme-primary-500)); }
.sa-date { white-space: nowrap; margin-top: 4px; }
/* Price and status cells stack their lines; in the phone cards (value on the right) the lines sit one under the other, right-aligned, so dates never overlap */
.sa-cell { display: flex; flex-direction: column; align-items: flex-start; min-width: 0; }
.sa-product__name { font-weight: 600; color: var(--ui-heading); }
.sa-converted { margin-top: 4px; font-size: 12px; font-weight: 600; color: var(--theme-success-600, var(--theme-primary-500)); }

.sa-set { border: 1px solid var(--ui-border); border-radius: var(--ui-radius); }
.sa-set__row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 12px; border-top: 1px solid var(--ui-border); }
.sa-set__row:first-child { border-top: 0; }
.sa-set__row.is-off { opacity: .6; }
.sa-set__label { margin: 0; font-weight: 600; color: var(--ui-heading); cursor: pointer; }
.sa-set__label small { display: block; font-weight: 400; color: var(--ui-text-muted); font-size: 12px; }
.sa-set__num { width: 120px; flex: 0 0 120px; }
.sa-set__heading { margin: 16px 0 8px; font-size: 13px; font-weight: 600; color: var(--ui-text-muted); text-transform: uppercase; letter-spacing: .03em; }

@media (max-width: 767.98px) {
    .sa-cell { align-items: flex-end; text-align: right; }
    .sa-type, .sa-filter, .sa-filter--dates, .sa-filters :deep(.sa-search) { width: 100%; }
}
</style>
