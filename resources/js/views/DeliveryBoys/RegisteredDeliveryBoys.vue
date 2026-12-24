<template>
    <div>
        <!-- One page for the admin's rider registrations and a seller's requests to join their fleet (seller:
             /seller/delivery_boy_requests, seller delivery_fleet routes, Pending / Accepted / Rejected, Accept / Reject). -->
        <page-header :title="isSellerPanel ? __('dlivery_boy_requests', 'Delivery Boy Requests') : __('new_registered_delivery_boys')"
            :home-to="isSellerPanel ? '/seller/dashboard' : undefined" :spacing="isSellerPanel ? 'mb-2' : 'mb-4'" />
        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Registered (incl. resubmitted) / Rejected / Blocked -->
                    <underline-tabs :model-value="tab" @update:model-value="setTab" id-prefix="delivery-boy-requests" :tabs="tabs"
                        :label="isSellerPanel ? __('dlivery_boy_requests', 'Delivery Boy Requests') : __('new_registered_delivery_boys')" />
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" :debounce="isSellerPanel ? 300 : undefined"
                                :placeholder="isSellerPanel ? __('search_name_mobile_email', 'Search name, mobile or e-mail') : __('search', 'Search...')" @input="onFilterChange" />
                        </div>
                        <div class="d-flex gap-2">
                            <div class="view-toggle" role="group" :aria-label="__('view')">
                                <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                            </div>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="getDeliveryBoys()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                        </div>
                    </div>
                    <!-- Grid view -->
                    <div v-if="viewMode === 'grid'">
                        <skeleton-grid v-if="isLoading"></skeleton-grid>
                        <empty-state v-else-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                            :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getDeliveryBoys()" />
                        <template v-else-if="!gridDeliveryBoys.length && isSellerPanel">
                            <empty-state v-if="filter" icon="search" :title="__('no_matches', 'No matches')"
                                :text="__('try_other_search_or_filters', 'Try another search or filter.')"
                                :action-label="__('clear_search', 'Clear search')" @action="clearSearch" />
                            <empty-state v-else icon="person-plus" :title="sellerEmptyTitle"
                                :text="__('delivery_boy_requests_empty_text', 'Delivery boys who register for your store appear here for you to accept or reject.')" />
                        </template>
                        <div v-else-if="!gridDeliveryBoys.length" class="item-grid-state">
                            <template v-if="filter">
                                <i class="bi bi-search"></i>{{ __('no_records_matching_your_request') }}
                            </template>
                            <template v-else>
                                <i class="bi bi-inbox"></i>{{ __('no_records_to_show') }}
                            </template>
                        </div>
                        <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid item-grid--single-xs">
                            <div v-for="item in pagedItems(gridDeliveryBoys)" :key="item.id" class="item-card">
                                <div class="item-card-media item-card-media--avatar">
                                    <span class="item-card-avatar">{{ initial(item.name) }}</span>
                                </div>
                                <div class="item-card-body">
                                    <div class="item-card-title">{{ item.name }}</div>
                                    <div class="item-card-meta"><i class="bi bi-telephone me-1"></i>{{ item.mobile }}</div>
                                    <div class="item-card-meta" v-if="item.email"><i class="bi bi-envelope me-1"></i>{{ item.email }}</div>
                                    <div class="item-card-meta" v-if="citiesLabel(item)"><i class="bi bi-geo-alt me-1"></i>{{ citiesLabel(item) }}</div>
                                    <div v-if="isSellerPanel">
                                        <span class="figma-status-pill" :class="sellerStatusClass(item)">{{ sellerStatusLabel(item) }}</span>
                                    </div>
                                    <div v-else>
                                        <span v-if="item.status == 0" class="badge bg-primary">{{ __('registered') }}</span>
                                        <span v-else-if="item.status == 1" class="badge bg-success">{{ __('active') }}</span>
                                        <span v-else-if="item.status == 2" class="badge bg-warning">{{ __('rejected', 'Rejected') }}</span>
                                        <span v-else-if="item.status == 4" class="badge bg-danger">{{ __('blocked', 'Blocked') }}</span>
                                        <span v-else-if="item.status == 3" class="badge bg-danger">{{ __('deactive') }}</span>
                                    </div>
                                    <registration-review-badges v-if="isAdminPanel" class="mt-1" type="delivery_boy" :id="item.id" :count="item.rejection_count"
                                        :resubmitted="item.status == 0 && !!item.resubmitted_at" />
                                    <!-- Documents: thumbnails open the file preview (tap works on touch screens too) -->
                                    <div v-if="isAdminPanel" class="db-docs justify-content-center mt-2">
                                        <template v-for="d in documentsOf(item)" :key="d.key">
                                            <div v-if="d.url" class="db-doc">
                                                <receipt-thumb :url="d.url" :name="d.label" :size="44" />
                                                <span class="db-doc-label">{{ d.short }}</span>
                                            </div>
                                        </template>
                                        <span v-if="!documentsOf(item).some(d => d.url)" class="db-doc-none">{{ __('no_documents_found') }}</span>
                                        <router-link v-if="$can('delivery_boy_list')" :to="{ name: 'ViewDeliveryBoy', params: { id: item.id } }" class="db-review-link">
                                            <i class="bi bi-eye" aria-hidden="true"></i>{{ __('review', 'Review') }}</router-link>
                                    </div>
                                    <div class="item-card-stats justify-content-center">
                                        <span class="item-card-chip">#{{ item.id }}</span>
                                        <span v-if="isAdminPanel" class="item-card-chip cursor-pointer"
                                            v-b-tooltip.hover="{ html: true, title: bonusDetailsHtml(item), boundary: 'window' }">
                                            <i class="fa fa-info-circle"></i>{{ __('bonus') }} {{ item.bonus_percentage }}</span>
                                        <span class="item-card-chip" v-if="item.dob">{{ __('dob') }}: {{ $date(item.dob) }}</span>
                                        <span class="item-card-chip" v-if="item.created_at"><i class="bi bi-calendar3"></i>{{ $dateTime(item.created_at) }}</span>
                                    </div>
                                </div>
                                <!-- Seller: Accept (primary) / Reject while the request is pending -->
                                <div class="item-card-footer request-card-footer" v-if="isSellerPanel && canRespond(item)">
                                    <button class="btn btn-sm btn-primary db-row-btn request-card-btn" type="button"
                                        :disabled="busyId === item.id" @click="respond(item, 'accept')">
                                        <i class="bi bi-check-circle"></i>{{ __('accept', 'Accept') }}
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger db-row-btn request-card-btn" type="button"
                                        :disabled="busyId === item.id" @click="respond(item, 'reject')">
                                        <i class="bi bi-x-circle"></i>{{ __('reject', 'Reject') }}
                                    </button>
                                </div>
                                <div class="item-card-footer request-card-footer" v-else-if="isAdminPanel && $can('delivery_boy_update')">
                                    <button v-if="tab === 'blocked'" class="btn btn-sm btn-outline-primary db-row-btn request-card-btn" type="button"
                                        @click="unblock(item)">
                                        <i class="bi bi-unlock"></i>{{ __('unblock', 'Unblock') }}
                                    </button>
                                    <button class="btn btn-sm btn-primary db-row-btn request-card-btn" type="button"
                                        @click="updateStatus(fullIndex(item), item.id, 1)">
                                        <i class="bi bi-check-circle"></i>{{ __('approve', 'Approve') }}
                                    </button>
                                    <button v-if="tab === 'registered'" class="btn btn-sm btn-outline-danger db-row-btn request-card-btn" type="button"
                                        @click="updateStatus(fullIndex(item), item.id, 2)">
                                        <i class="bi bi-x-circle"></i>{{ __('reject', 'Reject') }}
                                    </button>
                                    <button v-if="tab === 'rejected'" class="btn btn-sm btn-outline-danger db-row-btn request-card-btn" type="button"
                                        @click="block(item)">
                                        <i class="bi bi-slash-circle"></i>{{ __('block', 'Block') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <data-table v-else :items="translatedDeliveryBoys" :fields="fields"
                        :filter="filter" server-search
                        v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" no-local-sorting @sort-changed="onSortChanged"
                        :busy="isLoading" hide-footer>
                            <template v-if="loadError || isSellerPanel" #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getDeliveryBoys()" />
                                <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('try_other_search_or_filters', 'Try another search or filter.')"
                                    :action-label="__('clear_search', 'Clear search')" @action="clearSearch" />
                                <empty-state v-else icon="person-plus" compact :title="sellerEmptyTitle"
                                    :text="__('delivery_boy_requests_empty_text', 'Delivery boys who register for your store appear here for you to accept or reject.')" />
                            </template>



                            <template #cell(bonus_percentage)="row">
                                <div class="d-flex justify-content-center">
                                    <small class="db-info-chip cursor-pointer"
                                        v-b-tooltip.hover="{ html: true, title: bonusDetailsHtml(row.item), boundary: 'window' }">
                                        <i class="fa fa-info-circle me-1"></i> {{ row.item.bonus_percentage }}
                                    </small>
                                </div>
                            </template>

                            <template #cell(documents)="row">
                                <div class="db-docs justify-content-center">
                                    <template v-for="d in documentsOf(row.item)" :key="d.key">
                                        <div v-if="d.url" class="db-doc">
                                            <receipt-thumb :url="d.url" :name="d.label" :size="36" />
                                            <span class="db-doc-label">{{ d.short }}</span>
                                        </div>
                                    </template>
                                    <span v-if="!documentsOf(row.item).some(d => d.url)" class="db-doc-none">{{ __('no_documents_found') }}</span>
                                    <router-link v-if="$can('delivery_boy_list')" :to="{ name: 'ViewDeliveryBoy', params: { id: row.item.id } }" class="db-review-link">
                                        <i class="bi bi-eye" aria-hidden="true"></i>{{ __('review', 'Review') }}</router-link>
                                </div>
                            </template>

                            <template #cell(dob)="row">{{ row.item.dob ? $date(row.item.dob) : '—' }}</template>
                            <template #cell(created_at)="row"><span class="text-nowrap">{{ $dateTime(row.item.created_at) }}</span></template>
                            <template #cell(city_name)="row">
                                {{ citiesLabel(row.item) || '—' }}
                            </template>

                            <template #cell(status)="row">
                                <span v-if="isSellerPanel" class="figma-status-pill" :class="sellerStatusClass(row.item)">{{ sellerStatusLabel(row.item) }}</span>
                                <span v-else-if="row.item.status == 0"
                                    class="badge bg-primary">{{
                                    __('registered') }}</span>
                                <span v-else-if="row.item.status == 1"
                                    class="badge bg-success">{{
                                    __('active') }}</span>
                                <span v-else-if="row.item.status == 2"
                                    class="badge bg-warning">{{
                                    __('rejected', 'Rejected') }}</span>
                                <span v-else-if="row.item.status == 4" class="badge bg-danger">{{ __('blocked', 'Blocked') }}</span>
                                <span v-else-if="row.item.status == 3"
                                    class="badge bg-danger">{{
                                    __('deactive') }}</span>
                                <div class="mt-1" v-if="isAdminPanel">
                                    <registration-review-badges type="delivery_boy" :id="row.item.id" :count="row.item.rejection_count"
                                        :resubmitted="row.item.status == 0 && !!row.item.resubmitted_at" />
                                </div>
                            </template>

                            <template #cell(actions)="row">
                                <template v-if="isSellerPanel">
                                    <div v-if="canRespond(row.item)" class="d-flex justify-content-center gap-2">
                                        <button class="btn btn-sm btn-primary db-row-btn d-inline-flex align-items-center gap-1" :disabled="busyId === row.item.id"
                                            @click="respond(row.item, 'accept')"><i class="fa fa-check"></i> {{ __('accept', 'Accept') }}</button>
                                        <button class="btn btn-sm btn-outline-danger db-row-btn d-inline-flex align-items-center gap-1" :disabled="busyId === row.item.id"
                                            @click="respond(row.item, 'reject')"><i class="fa fa-times"></i> {{ __('reject', 'Reject') }}</button>
                                    </div>
                                    <span v-else class="text-muted">-</span>
                                </template>
                                <div class="d-flex flex-wrap gap-2 justify-content-center" v-else-if="$can('delivery_boy_update')">
                                    <button v-if="tab === 'blocked'" class="btn btn-sm btn-outline-primary db-row-btn" @click="unblock(row.item)">
                                        {{ __('unblock', 'Unblock') }}
                                    </button>
                                    <button class="btn btn-sm btn-primary db-row-btn"
                                        @click="updateStatus(row.index, row.item.id, 1)">
                                        {{ __('approve', 'Approve') }}
                                    </button>
                                    <button v-if="tab === 'registered'" class="btn btn-sm btn-outline-danger db-row-btn"
                                        @click="updateStatus(row.index, row.item.id, 2)">
                                        {{ __('reject', 'Reject') }}
                                    </button>
                                    <button v-if="tab === 'rejected'" class="btn btn-sm btn-outline-danger db-row-btn" @click="block(row.item)">
                                        {{ __('block', 'Block') }}
                                    </button>
                                </div>
                            </template>
                    </data-table>

                    <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                        :total-rows="totalRows" :page-options="pageOptions" />
                </div>
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="isAdminPanel && (create_new || edit_record)" :record="edit_record"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>

<script>
import { confirmDeliveryBoyDelete } from "../../utils/deliveryBoyDelete";
import EditRecord from './Edit';
import ViewModeMixin from '../../mixins/ViewModeMixin';
import RegistrationReviewBadges from '../../components/RegistrationReviewBadges.vue';
import { rejectChoiceHtml, readRejectChoice, blockRequest, unblockRequest } from '../../utils/rejectChoice';
import UnderlineTabs from '../../components/UnderlineTabs.vue';
import ReceiptThumb from '../../components/ReceiptThumb.vue';
import PanelContext from '../../mixins/PanelContext';

const REQUEST_TABS = ['registered', 'rejected', 'blocked'];
// Seller requests: the status their requests API filters by (0 pending, 1 accepted, 2 rejected)
const SELLER_TAB_STATUS = { registered: '0', accepted: '1', rejected: '2' };

export default {
    mixins: [ViewModeMixin, PanelContext],
    components: {
        'app-edit-record': EditRecord,
        RegistrationReviewBadges,
        UnderlineTabs,
        ReceiptThumb,
    },
    data: function () {
        return {
            // Sortable columns are sorted on the server (sort_by / sort_dir), over every page.
            adminFields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), sortable: true },
                { key: 'mobile', label: __('mobile'), sortable: true },
                { key: 'email', label: __('email') },
                { key: 'bonus_percentage', label: __('bonus') },
                { key: 'documents', label: __('documents'), class: 'text-center' },
                { key: 'dob', label: __('dob') },
                { key: 'city_name', label: __('city') },
                { key: 'status', label: __('status') },
                { key: 'created_at', label: __('date'), sortable: true },
                { key: 'actions', label: __('actions'), class: 'text-center' }
            ],
            // Seller: their requests API returns no documents / bonus and cannot sort (limit / offset paging).
            sellerFields: [
                { key: 'id', label: __('id') },
                { key: 'name', label: __('name') },
                { key: 'mobile', label: __('mobile') },
                { key: 'email', label: __('email') },
                { key: 'city_name', label: __('city') },
                { key: 'status', label: __('status') },
                { key: 'created_at', label: __('date') },
                { key: 'actions', label: __('actions'), class: 'text-center' },
            ],
            busyId: null,
            totalRows: 1,
            // the fetch loads one page from the API (limit/page), so the grid shows the array as is
            serverPagination: true,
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
            loadError: false,
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            create_new: null,
            edit_record: null,

            categories: null,
            products: null,

            deliveryBoys: [],
            // 'registered' (0, incl. resubmitted) | 'rejected' (2) | 'blocked' (4); kept in the URL as ?tab=
            // Seller: 'registered' (pending) | 'accepted' | 'rejected'
            tab: (this.$route.path.startsWith('/seller/') ? Object.keys(SELLER_TAB_STATUS) : REQUEST_TABS).includes(this.$route.query.tab) ? this.$route.query.tab : 'registered',
            tabCounts: {},
            currentLanguageId: null,
            activeLanguages: []
        }
    },
    computed: {
        fields() {
            return this.isSellerPanel ? this.sellerFields : this.adminFields;
        },
        sellerEmptyTitle() {
            return this.tab === 'registered' ? this.__('no_pending_delivery_boy_requests', 'No pending requests') : this.__('no_records_to_show');
        },
        tabs() {
            const c = this.tabCounts || {};
            if (this.isSellerPanel) {
                // the seller requests API sends no counts
                return [
                    { key: 'registered', label: this.__('pending', 'Pending'), icon: 'bi bi-hourglass-split' },
                    { key: 'accepted', label: this.__('accepted', 'Accepted'), icon: 'bi bi-check2-circle' },
                    { key: 'rejected', label: this.__('rejected', 'Rejected'), icon: 'bi bi-x-circle' },
                ];
            }
            return [
                { key: 'registered', label: this.__('registered', 'Registered'), icon: 'bi bi-hourglass-split', count: c.registered },
                { key: 'rejected', label: this.__('rejected', 'Rejected'), icon: 'bi bi-x-circle', count: c.rejected },
                { key: 'blocked', label: this.__('blocked', 'Blocked'), icon: 'bi bi-slash-circle', count: c.blocked },
            ];
        },
        // Grid view: the server already searched and sorted this page; show it as is.
        gridDeliveryBoys() {
            return this.translatedDeliveryBoys || [];
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        translatedDeliveryBoys() {
            if (!this.currentLanguageId || !Array.isArray(this.deliveryBoys)) {
                return this.deliveryBoys;
            }

            return this.deliveryBoys.map(deliveryBoy => {
                const translated = { ...deliveryBoy };

                if (Array.isArray(deliveryBoy.translations)) {
                    const tr = deliveryBoy.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (tr) {
                        // Use translation if it exists and has value
                        if (tr.name?.trim()) {
                            translated.name = tr.name;
                        }
                    }
                }

                // Fallback: If no translation found or translation name is empty, use main table name
                if (!translated.name || !translated.name.trim()) {
                    translated.name = deliveryBoy.name || '';
                }

                return translated;
            });
        }
    },
    watch: {
        $route(to, from) {
            this.showCreateModal();
        },
        currentPage() {
            this.getDeliveryBoys();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getDeliveryBoys();
            }
        },
    },
    created: function () {
        if (this.isSellerPanel) {
            this.getDeliveryBoys();
            return;
        }
        this.showCreateModal();
        this.$eventBus.$on('deliveryBoysSaved', (message) => {
            this.showMessage("success", message);
            this.getDeliveryBoys();
            this.create_new = null;
        });
        this.fetchActiveLanguages().then(() => {
            this.getDeliveryBoys();
        });
    },
    methods: {
        // Grid view: same client-side search the b-table :filter applies (any field contains the text).
        // Grid view: same order as the b-table (its sortBy / sortDesc are synced from the list view headers).
        fullIndex(item) {
            return (this.deliveryBoys || []).findIndex(b => b.id === item.id);
        },
        escapeHtml(value) {
            const div = document.createElement('div');
            div.textContent = value ?? '';
            return div.innerHTML;
        },
        bonusDetailsHtml(item) {
            const rows = [
                [__('bonus_type'), item.bonus_type === 1 ? __('commission', 'Commission') : __('fixed_salaried', 'Fixed/Salaried')],
            ];
            if (item.bonus_type === 1) {
                rows.push([__('commission'), `${item.bonus_percentage}%`]);
            }
            rows.push([__('min_amount'), `${this.$currency}${item.bonus_min_amount}`]);
            rows.push([__('max_amount'), `${this.$currency}${item.bonus_max_amount}`]);

            const rowsHtml = rows.map(([label, value]) =>
                `<tr><th class="ps-0">${this.escapeHtml(label)}</th><td class="text-end pe-0">${this.escapeHtml(value)}</td></tr>`
            ).join('');

            return `<div class="text-start"><strong>${this.escapeHtml(__('bonus_details'))}</strong>`
                + `<table class="table table-sm table-borderless mb-0">${rowsHtml}</table></div>`;
        },
        citiesLabel(item) {
            const list = Array.isArray(item.cities_served) ? item.cities_served : [];
            return list.length ? list.join(', ') : (item.city_name || (item.city && item.city.name) || '');
        },
        // ID proof (national ID card) and driving licence as sent by the API (signed links; empty when missing).
        documentsOf(item) {
            return [
                { key: 'id', label: __('national_identity_card', 'National Identity Card'), short: __('id_proof', 'ID proof'), url: item.national_identity_card_url || '' },
                { key: 'dl', label: __('driving_license', 'Driving License'), short: __('driving_license_short', 'Licence'), url: item.driving_license_url || '' },
            ];
        },
        // Column sort: the API orders the whole list, so reload from page 1.
        onSortChanged(ctx) {
            this.sortBy = ctx.sortBy || '';
            this.sortDesc = !!ctx.sortDesc;
            this.onFilterChange();
        },
        async fetchActiveLanguages() {
            try {
                const res = await axios.get(this.$apiUrl + '/active_languages');

                if (res.data.status === 1 && Array.isArray(res.data.data)) {
                    this.activeLanguages = res.data.data;

                    const appLocale = window.appLocale || 'en';

                    const currentLang = this.activeLanguages.find(
                        l => l.code === appLocale
                    );

                    if (currentLang) {
                        this.currentLanguageId = currentLang.id;
                    } else {
                        const def = this.activeLanguages.find(l => l.is_default === 1);
                        if (def) this.currentLanguageId = def.id;
                    }
                }
            } catch (e) {
                console.error('Language load failed', e);
            }
        },
        // Filters / search start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getDeliveryBoys();
            }
        },
        // One page from the API, searched and sorted there (the search used to filter only the loaded page).
        clearSearch() {
            this.filter = '';
            this.onFilterChange();
        },
        sellerStatusLabel(item) {
            if (Number(item.status) === 1) return this.__('accepted', 'Accepted');
            if (Number(item.status) === 2) return this.__('rejected', 'Rejected');
            return this.__('pending', 'Pending');
        },
        sellerStatusClass(item) {
            if (Number(item.status) === 1) return 'status-delivered';
            if (Number(item.status) === 2) return 'status-cancelled';
            return 'status-pending';
        },
        // Seller: only a pending request can be answered, with the permission the requests page checked.
        canRespond(item) {
            return Number(item.status) === 0 && this.panelCan(null, 'seller_delivery_request_update');
        },
        // Seller: one page of requests to join their fleet (limit / offset), by status, searched on the server.
        getSellerRequests(req) {
            axios.get(this.$apiUrl + '/seller/delivery_fleet/requests', {
                params: {
                    status: SELLER_TAB_STATUS[this.tab] || '0',
                    search: this.filter || undefined,
                    limit: this.perPage,
                    offset: (this.currentPage - 1) * this.perPage,
                }
            }).then((response) => {
                if (req !== this.listReq) return; // a newer search / page answered first
                this.isLoading = false;
                this.deliveryBoys = response.data.data || [];
                this.totalRows = Number(response.data.total) || 0;
            }).catch((error) => {
                if (req !== this.listReq) return;
                this.isLoading = false;
                this.deliveryBoys = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            });
        },
        // Seller: accept (primary) or reject a request to join their fleet; a rejected rider may correct and resubmit.
        respond(item, action) {
            const accept = action === 'accept';
            this.$swal.fire({
                title: (accept ? this.__('accept', 'Accept') : this.__('reject', 'Reject')) + ' ' + (item.name || ('#' + item.id)) + '?',
                text: accept ? this.__('accept_delivery_boy_into_fleet', 'Accept this delivery boy into your fleet?') : this.__('reject_delivery_boy_request', 'Reject this delivery boy request?'),
                confirmButtonText: accept ? this.__('accept', 'Accept') : this.__('reject', 'Reject'),
                cancelButtonText: this.__('cancel', 'Cancel'),
                icon: accept ? 'question' : 'warning',
                showCancelButton: true,
                // Accepting is not destructive: primary; rejecting stays red.
                confirmButtonColor: accept ? 'var(--theme-primary-500)' : 'var(--theme-error-500)',
            }).then((result) => {
                if (!result.isConfirmed) return;
                this.busyId = item.id;
                axios.post(this.$apiUrl + '/seller/delivery_fleet/respond-request', { id: item.id, action: action }).then((res) => {
                    this.busyId = null;
                    if (res.data.status === 1) {
                        this.showMessage('success', res.data.message);
                        this.getDeliveryBoys();
                    } else {
                        this.showError(res.data.message);
                    }
                }).catch(() => {
                    this.busyId = null;
                    this.showError(this.__('something_went_wrong'));
                });
            });
        },
        getDeliveryBoys() {
            this.isLoading = true
            this.loadError = false
            const req = this.listReq = (this.listReq || 0) + 1;
            if (this.isSellerPanel) {
                this.getSellerRequests(req);
                return;
            }
            axios.get(this.$apiUrl + '/delivery_boys', {
                params: {
                    tab: this.tab,
                    search: this.filter || undefined,
                    sort_by: this.sortBy || undefined,
                    sort_dir: this.sortBy ? (this.sortDesc ? 'desc' : 'asc') : undefined,
                    limit: this.perPage,
                    page: this.currentPage
                }
            })
                .then((response) => {
                    if (req !== this.listReq) return; // a newer search / page answered first
                    this.isLoading = false
                    this.deliveryBoys = response.data.data || [];
                    this.totalRows = response.data.total
                    this.tabCounts = response.data.tab_counts || {};
                })
                .catch((error) => {
                    if (req !== this.listReq) return;
                    this.isLoading = false
                    this.deliveryBoys = []
                    this.totalRows = 0
                    this.loadError = true
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
        setTab(tab) {
            if (this.tab === tab) return;
            this.tab = tab;
            this.$router.replace({ query: { ...this.$route.query, tab } }).catch(() => {});
            if (this.currentPage !== 1) {
                this.currentPage = 1; // the page watcher reloads
            } else {
                this.getDeliveryBoys();
            }
        },
        // Rejected tab: block (reject permanently, reason required). Blocked tab: unblock (back to Rejected).
        block(item) {
            blockRequest(this, { type: 'delivery_boy', id: item.id, name: item.name, remark: item.remark })
                .then(done => { if (done) this.getDeliveryBoys(); });
        },
        unblock(item) {
            unblockRequest(this, { type: 'delivery_boy', id: item.id, name: item.name })
                .then(done => { if (done) this.getDeliveryBoys(); });
        },
        // One dialog per action, naming the rider: Approve asks to confirm, Reject asks for the reason (required) and
        // whether the rider may correct and resubmit (default) or is rejected permanently.
        updateStatus(index, id, selectedStatus) {
            const rider = (this.deliveryBoys || []).find(d => d.id === id);
            const name = rider && rider.name ? rider.name : '#' + id;
            const reject = selectedStatus === 2;
            this.$swal.fire({
                title: (reject ? this.__('reject', 'Reject') : this.__('approve', 'Approve')) + ' ' + name + '?',
                html: reject ? rejectChoiceHtml(this, this.__('rejection_reason_shown_to_rider', 'Give the reason for rejecting this registration.')) : undefined,
                text: reject ? undefined : this.__('approve_delivery_boy_text', 'The delivery boy will be able to log in and take orders.'),
                input: reject ? 'textarea' : undefined,
                inputPlaceholder: this.__('reason_for_rejection', 'Reason for rejection'),
                inputAttributes: { 'aria-label': this.__('reason_for_rejection', 'Reason for rejection'), maxlength: 500 },
                confirmButtonText: reject ? this.__('reject', 'Reject') : this.__('approve', 'Approve'),
                cancelButtonText: this.__('cancel', 'Cancel'),
                icon: reject ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonColor: reject ? 'var(--theme-error-500)' : 'var(--theme-primary-500)',
                inputValidator: reject ? (value) => {
                    const v = (value || '').trim();
                    if (v === '') return this.__('reason_for_rejection_is_required', 'The reason for rejection is required.');
                    if (v.length > 500) return this.__('reason_may_not_be_longer_than_500', 'The reason may not be longer than 500 characters.');
                } : undefined,
                preConfirm: reject ? (value) => ({ reason: value, canResubmit: readRejectChoice(this) }) : undefined,
            }).then(result => {
                if (!result.isConfirmed) return;
                this.isLoading = true;
                const payload = { id: id, status: selectedStatus, remark: '' };
                if (reject) {
                    payload.remark = String((result.value && result.value.reason) || '').trim();
                    payload.can_resubmit = result.value && result.value.canResubmit === false ? 0 : 1;
                }
                axios.post(this.$apiUrl + '/delivery_boys/update-status', payload).then((response) => {
                    this.isLoading = false;
                    const data = response.data;
                    if (data.status === 1) {
                        this.getDeliveryBoys();
                        this.showMessage('success', data.message);
                    } else {
                        this.showError(data.message);
                    }
                }).catch(error => {
                    this.isLoading = false;
                    if (!error.fvShown) this.showError(error.message || this.__('something_went_wrong'));
                });
            });
        },



        deleteDeliveryBoys(index, id) {
            const boy = (this.deliveryBoys || [])[index] || {};
            confirmDeliveryBoyDelete(this, { previewUrl: this.$apiUrl + '/delivery_boys/delete_preview', previewParams: { id }, deleteUrl: this.$apiUrl + '/delivery_boys/delete', payload: { id }, name: boy.name })
                .then(done => { if (done) this.getDeliveryBoys(); });
        },        showCreateModal() {
            let create = this.$route.params.create;
            if (create) {
                this.create_new = true;
            }
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
            this.$router.push({ path: '/delivery_boys' });
        },
    }
};
</script>

<style scoped>
.db-row-btn {
    height: 32px;
    padding: 0 12px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.cursor-pointer {
    cursor: pointer;
}

/* Approve / reject buttons in the grid card footer */
.request-card-footer {
    gap: 8px;
}

.request-card-footer .request-card-btn {
    flex: 1 1 0;
    min-width: 0;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 6px !important;
    line-height: 1 !important;
    white-space: nowrap;
}

.request-card-footer .request-card-btn i {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin: 0 !important;
    line-height: 1 !important;
    font-size: 14px;
    vertical-align: middle;
}

.db-info-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    height: 28px;
    padding: 0 8px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 12px;
}

.db-docs {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.db-doc {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
}

.db-doc-label {
    font-size: 11px;
    color: var(--ui-text-muted);
}

.db-doc-none {
    font-size: 12px;
    font-style: italic;
    color: var(--ui-text-muted);
}

.db-review-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    font-weight: 600;
    color: var(--theme-primary-500);
}

.db-review-link:hover {
    text-decoration: underline;
}
</style>
