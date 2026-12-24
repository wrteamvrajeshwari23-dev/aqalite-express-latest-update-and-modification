<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('seller_requests')" spacing="mb-4" />
            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <!-- Registered (incl. resubmitted) / Rejected / Blocked -->
                        <underline-tabs :model-value="tab" @update:model-value="setTab" id-prefix="seller-requests" :tabs="tabs" :label="__('seller_requests')" />
                        <!-- Modern Filter Action Bar -->
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                            </div>
                            <div class="d-flex gap-2">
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
                        <!-- Grid view -->
                        <div v-if="viewMode === 'grid'">
                            <skeleton-grid v-if="isLoading"></skeleton-grid>
                            <empty-state v-else-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                            <div v-else-if="!gridRecords.length" class="item-grid-state">
                                <i class="bi bi-inbox"></i>{{ __('no_records_to_show') }}
                            </div>
                            <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid item-grid--single-xs">
                                <div v-for="item in pagedItems(gridRecords)" :key="item.id" class="item-card">
                                    <div class="item-card-media item-card-media--avatar">
                                        <img v-if="item.logo" :src="$storageUrl + item.logo" :alt="item.store_name || item.name" />
                                        <span v-else class="item-card-avatar">{{ initial(item.name) }}</span>
                                    </div>
                                    <div class="item-card-body">
                                        <div class="item-card-title">{{ item.name }}</div>
                                        <div class="item-card-meta" v-if="item.store_name"><i class="bi bi-shop me-1"></i>{{ item.store_name }}</div>
                                        <div class="item-card-meta"><i class="bi bi-envelope me-1"></i>{{ $filters.emailMask(item.email) }}</div>
                                        <div class="item-card-meta"><i class="bi bi-telephone me-1"></i>{{ $filters.mobileMask(item.mobile) }}</div>
                                        <div class="item-card-meta" v-if="item.city && item.city.formatted_address"><i class="bi bi-geo-alt me-1"></i>{{ item.city.formatted_address }}</div>
                                        <div>
                                            <label v-if="item.status == 0" class='figma-status-pill bg-primary mb-0'>{{ __('registered') }}</label>
                                            <label v-else-if="item.status == 1" class='figma-status-pill bg-success mb-0'>{{ __('approved') }}</label>
                                            <label v-else-if="item.status == 2" class='figma-status-pill bg-warning mb-0'>{{ __('rejected', 'Rejected') }}</label>
                                            <label v-else-if="item.status == 4" class='figma-status-pill bg-danger mb-0'>{{ __('blocked', 'Blocked') }}</label>
                                            <label v-else-if="item.status == 3" class='figma-status-pill bg-danger mb-0'>{{ __('deactive') }}</label>
                                            <label v-else-if="item.status == 7" class='figma-status-pill bg-danger mb-0'>{{ __('removed') }}</label>
                                        </div>
                                        <registration-review-badges class="mt-1" type="seller" :id="item.id" :count="item.rejection_count"
                                            :resubmitted="item.status == 0 && !!item.resubmitted_at" />
                                        <div class="item-card-stats justify-content-center">
                                            <span class="item-card-chip">#{{ item.id }}</span>
                                            <span class="item-card-chip">{{ __('commission') }}: {{ item.commission }}</span>
                                            <span class="item-card-chip" v-if="item.categories_array" style="cursor: pointer;"
                                                v-b-tooltip.hover :title="item.categories_array"><i class="fa fa-info-circle"></i>{{ __('category') }}</span>
                                            <span class="item-card-chip" style="cursor: pointer;"
                                                v-b-tooltip.hover="{ html: true, title: sellerInfoHtml(item), boundary: 'window' }"><i class="fa fa-info-circle"></i>{{ __('seller_info') }}</span>
                                            <span class="item-card-chip" style="cursor: pointer;"
                                                v-b-tooltip.hover="{ html: true, title: storeInfoHtml(item), boundary: 'window' }"><i class="fa fa-info-circle"></i>{{ __('store_information') }}</span>
                                            <span class="item-card-chip" style="cursor: pointer;"
                                                v-b-tooltip.hover="{ html: true, title: otherInfoHtml(item), boundary: 'window' }"><i class="fa fa-info-circle"></i>{{ __('other_info') }}</span>
                                            <span class="item-card-chip" v-if="item.created_at"><i class="bi bi-calendar3"></i>{{ $dateTime(item.created_at) }}</span>
                                        </div>
                                    </div>
                                    <div class="item-card-footer request-card-footer" v-if="$can('seller_update')">
                                        <button v-if="tab === 'blocked'" class="btn btn-sm btn-outline-primary request-card-btn" type="button"
                                            @click="unblock(item)">
                                            <i class="bi bi-unlock"></i>{{ __('unblock', 'Unblock') }}
                                        </button>
                                        <button class="btn btn-sm btn-outline-success request-card-btn" type="button"
                                            @click="updateStatus(fullIndex(item), item.id, 1)">
                                            <i class="bi bi-check-circle"></i>{{ __('approve') }}
                                        </button>
                                        <button v-if="tab === 'registered'" class="btn btn-sm btn-outline-danger request-card-btn" type="button"
                                            @click="updateStatus(fullIndex(item), item.id, 2)">
                                            <i class="bi bi-x-circle"></i>{{ __('reject') }}
                                        </button>
                                        <button v-if="tab === 'rejected'" class="btn btn-sm btn-outline-danger request-card-btn" type="button"
                                            @click="block(item)">
                                            <i class="bi bi-slash-circle"></i>{{ __('block', 'Block') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <data-table v-else :items="translatedRecords" :fields="fields"
                            :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                            v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                            :busy="isLoading" hide-footer>

                            <template v-if="loadError" #empty>
                                <empty-state icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                            </template>

                            <template #cell(email)="row">
                                {{ $filters.emailMask(row.item.email) }}
                            </template>
                            <template #cell(mobile)="row">
                                {{ $filters.mobileMask(row.item.mobile) }}
                            </template>
                            <template #cell(seller_info)="row">
                                <small class="d-inline-flex me-2 px-2 py-1 text-muted bg-secondary bg-opacity-10 border border-secondary border-opacity-10 rounded-2 align-middle"
                                    v-b-tooltip.hover="{ html: true, title: sellerInfoHtml(row.item), boundary: 'window' }">
                                    <i class="fa fa-info-circle"></i>
                                </small>
                                {{ row.item.name }}
                            </template>
                            <template #cell(store_info)="row">
                                <small class="d-inline-flex me-2 px-2 py-1 text-muted bg-secondary bg-opacity-10 border border-secondary border-opacity-10 rounded-2 align-middle"
                                    v-b-tooltip.hover="{ html: true, title: storeInfoHtml(row.item), boundary: 'window' }">
                                    <i class="fa fa-info-circle"></i>
                                </small>
                                {{ row.item.store_name }}
                            </template>
                            <template #cell(other_info)="row">
                                <small class="d-inline-flex me-2 px-2 py-1 text-muted bg-secondary bg-opacity-10 border border-secondary border-opacity-10 rounded-2 align-middle"
                                    v-b-tooltip.hover="{ html: true, title: otherInfoHtml(row.item), boundary: 'window' }">
                                    <i class="fa fa-info-circle"></i>
                                </small>
                                {{ row.item.store_name }}
                            </template>
                            <template #cell(logo)="row">
                                <img :src="row.item.logo ? ($storageUrl + row.item.logo) : $placeholderImage" class="rounded-3 border" height="40" width="40" />
                            </template>
                            <template #cell(created_at)="row">
                                {{ $dateTime(row.item.created_at) }}
                            </template>
                            <template #cell(status)="row">
                                <label v-if="row.item.status == 0" class='figma-status-pill bg-primary mb-0'>{{ __('registered')
                                    }}</label>
                                <label v-else-if="row.item.status == 1" class='figma-status-pill bg-success mb-0'>{{ __('approved')
                                    }}</label>
                                <label v-else-if="row.item.status == 2" class='figma-status-pill bg-warning mb-0'>{{ __('rejected', 'Rejected')
                                    }}</label>
                                <label v-else-if="row.item.status == 4" class='figma-status-pill bg-danger mb-0'>{{ __('blocked', 'Blocked')
                                    }}</label>
                                <label v-else-if="row.item.status == 3" class='figma-status-pill bg-danger mb-0'>{{ __('deactive')
                                    }}</label>
                                <label v-else-if="row.item.status == 7" class='figma-status-pill bg-danger mb-0'>{{ __('removed')
                                    }}</label>
                                <div class="mt-1">
                                    <registration-review-badges type="seller" :id="row.item.id" :count="row.item.rejection_count"
                                        :resubmitted="row.item.status == 0 && !!row.item.resubmitted_at" />
                                </div>
                            </template>

                            <template #cell(require_products_approval)="row">
                                <label v-if="row.item.require_products_approval == 1" class='figma-status-pill bg-success mb-0'>{{
                                    __('yes') }}</label>
                                <label v-else-if="row.item.require_products_approval == 0"
                                    class='figma-status-pill bg-danger mb-0'>{{ __('no') }}</label>
                            </template>
                            <template #cell(actions)="row">
                                <div class="d-flex gap-2 justify-content-center" v-if="$can('seller_update')">
                                    <button v-if="tab === 'blocked'" class="figma-action-btn" type="button"
                                        @click="unblock(row.item)" v-b-tooltip.hover :title="__('unblock', 'Unblock')" :aria-label="__('unblock', 'Unblock')">
                                        <i class="bi bi-unlock fs-5"></i>
                                    </button>
                                    <button class="figma-action-btn" type="button"
                                        @click="updateStatus(row.index, row.item.id, 1)"
                                        v-b-tooltip.hover :title="__('approve')" :aria-label="__('approve')">
                                        <base-icon name="CheckCircle" width="24" height="24" />
                                    </button>
                                    <button v-if="tab === 'registered'" class="figma-action-btn figma-delete-btn" type="button"
                                        @click="updateStatus(row.index, row.item.id, 2)"
                                        v-b-tooltip.hover :title="__('reject')" :aria-label="__('reject')">
                                        <base-icon name="XCircle" width="24" height="24" />
                                    </button>
                                    <button v-if="tab === 'rejected'" class="figma-action-btn figma-delete-btn" type="button"
                                        @click="block(row.item)" v-b-tooltip.hover :title="__('block', 'Block')" :aria-label="__('block', 'Block')">
                                        <i class="bi bi-slash-circle fs-5"></i>
                                    </button>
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
import ViewModeMixin from '../../mixins/ViewModeMixin';
import RegistrationReviewBadges from '../../components/RegistrationReviewBadges.vue';
import { rejectChoiceHtml, readRejectChoice, blockRequest, unblockRequest } from '../../utils/rejectChoice';
import UnderlineTabs from '../../components/UnderlineTabs.vue';

const REQUEST_TABS = ['registered', 'rejected', 'blocked'];

export default {
    mixins: [ViewModeMixin],
    components: { RegistrationReviewBadges, UnderlineTabs },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'seller_info', label: __('seller_info'), sortable: true, sortDirection: 'desc' },
                { key: 'store_info', label: __('store_information'), class: 'text-left', sortable: true, sortDirection: 'desc' },
                { key: 'categories_array', label: __('category'), sortable: true, sortDirection: 'desc' },
                { key: 'city.formatted_address', label: __('city'), sortable: true, sortDirection: 'desc' },
                { key: 'logo', label: __('logo'), class: 'text-center', sortable: true, sortDirection: 'desc' },
                { key: 'other_info', label: __('other_info'), class: 'text-left', sortable: true, sortDirection: 'desc' },
                { key: 'commission', label: __('commission'), sortable: true, sortDirection: 'desc' },
                { key: 'created_at', label: __('date'), sortable: true, sortDirection: 'desc' },
                { key: 'status', label: __('status'), sortable: true, sortDirection: 'desc' },
                { key: 'actions', label: __('actions') }
            ],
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
            records: [],

            // 'registered' (0, incl. resubmitted) | 'rejected' (2) | 'blocked' (4); kept in the URL as ?tab=
            tab: REQUEST_TABS.includes(this.$route.query.tab) ? this.$route.query.tab : 'registered',
            tabCounts: {},
            currentLanguageId: null,
            activeLanguages: []
        }
    },
    computed: {
        tabs() {
            const c = this.tabCounts || {};
            return [
                { key: 'registered', label: this.__('registered', 'Registered'), icon: 'bi bi-hourglass-split', count: c.registered },
                { key: 'rejected', label: this.__('rejected', 'Rejected'), icon: 'bi bi-x-circle', count: c.rejected },
                { key: 'blocked', label: this.__('blocked', 'Blocked'), icon: 'bi bi-slash-circle', count: c.blocked },
            ];
        },
        translatedRecords() {
            if (!this.currentLanguageId || !Array.isArray(this.records)) {
                return this.records;
            }
            return this.records.map(seller => {
                const translatedSeller = { ...seller };
                if (seller.translations && Array.isArray(seller.translations)) {
                    const translation = seller.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );
                    if (translation) {
                        if (translation.name && translation.name.trim() !== '') {
                            translatedSeller.name = translation.name;
                        }
                        if (translation.store_name && translation.store_name.trim() !== '') {
                            translatedSeller.store_name = translation.store_name;
                        }
                    }
                }
                return translatedSeller;
            });
        },
        // Grid view: same records and order as the table (search is server side).
        gridRecords() {
            return this.gridSort(this.translatedRecords);
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },

    created: function () {
        this.category_id = this.$route.params.id;
        this.$eventBus.$on('recordSaved', (message) => {
            this.showMessage('success', message);
            this.getRecords();
        });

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
    },
    methods: {
        // Grid view: same order as the b-table (its sortBy / sortDesc are synced from the list view headers).
        fullIndex(item) {
            return (this.records || []).findIndex(r => r.id === item.id);
        },
        escapeHtml(value) {
            const div = document.createElement('div');
            div.textContent = value ?? '';
            return div.innerHTML;
        },
        kvTableHtml(title, rows) {
            const rowsHtml = rows.map(([label, value]) =>
                `<tr><th>${this.escapeHtml(label)}</th><td> : ${this.escapeHtml(value)}</td></tr>`
            ).join('');
            return `<div class="text-start"><strong>${this.escapeHtml(title)}</strong>`
                + `<table class="table table-borderless mb-0">${rowsHtml}</table></div>`;
        },
        sellerInfoHtml(item) {
            return this.kvTableHtml(__('sellr_details'), [
                [__('name'), item.name],
                [__('email'), item.email],
                [__('mobile'), item.mobile],
            ]);
        },
        storeInfoHtml(item) {
            return this.kvTableHtml(__('store_details'), [
                [__('name'), item.store_name],
                [__('description'), this.strip_tags(item.store_description)],
            ]);
        },
        otherInfoHtml(item) {
            const table = this.kvTableHtml(__('store_details'), [
                [__('tax_name'), item.tax_name],
                [__('tax_no'), item.tax_number],
                [__('pan_no'), item.pan_number],
            ]);
            const links = [];
            if (item.national_identity_card_url) {
                links.push(`<a target="_blank" href="${this.escapeHtml(item.national_identity_card_url)}" data-preview data-preview-group="seller-${item.id}" data-preview-name="${this.escapeHtml(__('national_identity_card'))}" class="badge bg-success d-inline-flex align-items-center gap-1 mt-1">${this.escapeHtml(__('national_identity_card'))}</a>`);
            }
            if (item.address_proof_url) {
                links.push(`<a target="_blank" href="${this.escapeHtml(item.address_proof_url)}" data-preview data-preview-group="seller-${item.id}" data-preview-name="${this.escapeHtml(__('address_proof'))}" class="badge bg-success d-inline-flex align-items-center gap-1 mt-1">${this.escapeHtml(__('address_proof'))}</a>`);
            }
            return table + links.join('<br>');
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
        strip_tags(input) {
            return input.replace(/<\/?[^>]+(>|$)/g, "");
        },
        // Filters / search start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getRecords();
            }
        },
        getRecords() {
            this.isLoading = true;
            this.loadError = false;
            axios.get(this.$apiUrl + '/sellers', {
                params: {
                    tab: this.tab,
                    search: this.filter,
                    limit: this.perPage,
                    page: this.currentPage
                }
            }).then((response) => {
                this.isLoading = false
                let data = response.data;
                this.records = data.data;
                this.totalRows = data.total
                this.tabCounts = data.tab_counts || {};
            }).catch((error) => {
                this.isLoading = false;
                this.records = [];
                this.totalRows = 0;
                this.loadError = true;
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
                this.getRecords();
            }
        },
        displayName(item) {
            return [item.name, item.store_name].filter(Boolean).filter((v, i, a) => a.indexOf(v) === i).join(' · ');
        },
        // Rejected tab: block (reject permanently, reason required). Blocked tab: unblock (back to Rejected).
        block(item) {
            blockRequest(this, { type: 'seller', id: item.id, name: this.displayName(item), remark: item.remark })
                .then(done => { if (done) this.getRecords(); });
        },
        unblock(item) {
            unblockRequest(this, { type: 'seller', id: item.id, name: this.displayName(item) })
                .then(done => { if (done) this.getRecords(); });
        },


        // One dialog per action, naming the seller and store: Approve asks to confirm, Reject asks for the
        // reason (required, max 500), which is stored as the seller's remark and shown to them, and whether the
        // seller may correct and resubmit (default) or is rejected permanently.
        updateStatus(index, id, selectedStatus) {
            const seller = (this.records || []).find(s => s.id === id);
            const name = seller
                ? [seller.name, seller.store_name].filter(Boolean).filter((v, i, a) => a.indexOf(v) === i).join(' · ')
                : '#' + id;
            const reject = selectedStatus === 2;
            this.$swal.fire({
                title: (reject ? this.__('reject', 'Reject') : this.__('approve', 'Approve')) + ' ' + name + '?',
                html: reject ? rejectChoiceHtml(this, this.__('rejection_reason_shown_to_seller', 'Give the reason for rejecting this seller request. The seller will see it.')) : undefined,
                text: reject ? undefined : this.__('approve_seller_text', 'The seller will be able to log in and sell from their store.'),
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
                axios.post(this.$apiUrl + '/sellers/update_status', payload).then((response) => {
                    this.isLoading = false;
                    const data = response.data;
                    if (data.status === 1) {
                        this.getRecords();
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

        deleteSeller(index, id) {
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
                    axios.post(this.$apiUrl + '/sellers/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            let data = response.data;
                            this.records.splice(index, 1)
                            this.showSuccess(data.message)
                        }).catch(error => {
                            this.isLoading = false;
                            if (!error.fvShown) this.showError(error.message || this.__('something_went_wrong'));
                        });
                }
            });
        },
    }
};
</script>

<style scoped>
/* Approve / reject buttons in the grid card footer (registration requests) */
.request-card-footer {
    gap: 8px;
}

.request-card-btn {
    flex: 1 1 0;
    min-width: 0;
    height: 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}
</style>
