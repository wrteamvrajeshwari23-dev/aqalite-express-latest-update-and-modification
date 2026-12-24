<template>
    <div>
        <!-- One page for the admin rider list and the seller's own riders (seller: /seller/my_delivery_fleet, seller
             delivery_fleet routes, add / edit in a dialog, status switch, no tabs / city filter / export / money actions). -->
        <page-header :title="isSellerPanel ? __('my_delivery_boys', 'My Delivery Boys') : __('delivery_boys')"
            :home-to="isSellerPanel ? '/seller/dashboard' : undefined" :spacing="isSellerPanel ? 'mb-2' : 'mb-4'" />
        <section class="section">
            <!-- Seller: the fleet is only theirs to manage when the admin set their delivery boys source to "own" -->
            <skeleton-list v-if="isSellerPanel && statusLoading" :rows="4" class="p-3"></skeleton-list>

            <div v-else-if="isSellerPanel && deliveryBoySource !== 'own'" class="alert alert-info d-flex align-items-start gap-2">
                <i class="fa fa-info-circle mt-1"></i>
                <div>
                {{ __('your_orders_currently_use', 'Your orders currently use') }} <strong>{{ __('admins_shared_delivery_boys', 'admin\'s shared delivery boys') }}</strong>{{ __('delivery_source_set_by_admin_note', '. This is set by the admin, not by you - contact them if you\'d like to switch to managing your own delivery boys instead.') }}
                </div>
            </div>

            <div v-else class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Approved / Inactive / Deleted delivery boys (requests: Delivery Boy Requests page); admin only -->
                    <underline-tabs v-if="isAdminPanel" :model-value="tab" @update:model-value="setTab" id-prefix="delivery-boys" :tabs="tabs" :label="__('delivery_boys')" />
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                            <search-box v-model="filter" :debounce="isSellerPanel ? 300 : undefined"
                                :placeholder="isSellerPanel ? __('search_name_mobile_email', 'Search name, mobile or e-mail') : __('search', 'Search...')" @input="onFilterChange" />
                            <div class="db-city-filter" v-if="isAdminPanel && tab !== 'deleted'">
                                <AppSelect v-model="cityId" :allow-empty="false" :aria-label="__('city')"
                                    :options="[{ id: '', name: __('all_cities', 'All cities') }, ...cities.map(c => ({ id: c.id, name: c.name }))]"
                                    :placeholder="__('all_cities', 'All cities')" @update:model-value="$nextTick(onFilterChange)" />
                            </div>
                            <button v-if="isAdminPanel && tab === 'approved'" type="button" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                :class="{ active: onDutyOnly }" :aria-pressed="onDutyOnly ? 'true' : 'false'" @click="toggleOnDuty">
                                <i class="bi bi-broadcast" aria-hidden="true"></i>
                                <span>{{ __('on_duty_now', 'On duty now') }}</span>
                            </button>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <div class="view-toggle" role="group" :aria-label="__('view')">
                                <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                            </div>
                            <export-csv-button v-if="isAdminPanel" path="/exports/delivery_boys" :params="() => ({ tab: tab === 'deleted' ? 'all' : tab, deleted: tab === 'deleted' ? 1 : 0, search: filter })" filename="delivery-boys.csv" />
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="getDeliveryBoys()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <router-link v-if="isSellerPanel" to="/seller/delivery_fleet/cash_collection" class="btn btn-figma-filter d-flex align-items-center gap-2">
                                <i class="bi bi-cash-stack" aria-hidden="true"></i>
                                <span>{{ __('cash_collection') }}</span>
                            </router-link>
                            <button v-if="isSellerPanel && canCreate" class="btn btn-figma-filter d-flex align-items-center gap-2" @click="openAddModal">
                                <i class="fa fa-plus"></i>
                                <span>{{ __('add_delivery_boy', 'Add Delivery Boy') }}</span>
                            </button>
                            <router-link to="/delivery_boys/create"
                                class="btn btn-figma-filter d-flex align-items-center gap-2"
                                v-if="isAdminPanel && canCreate && tab !== 'deleted'">
                                <i class="fa fa-plus"></i>
                                <span>{{ __('add_delivery_boy') }}</span>
                            </router-link>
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
                            <empty-state v-else icon="bicycle" :title="__('no_delivery_boys_yet', 'No delivery boys yet')"
                                :text="__('my_delivery_fleet_empty_text', 'Add your own delivery boys to deliver your orders.')"
                                :action-label="canCreate ? __('add_delivery_boy', 'Add Delivery Boy') : ''" @action="openAddModal" />
                        </template>
                        <div v-else-if="!gridDeliveryBoys.length" class="item-grid-state">
                            <template v-if="filter && translatedDeliveryBoys.length">
                                <i class="bi bi-search"></i>{{ __('no_records_matching_your_request') }}
                            </template>
                            <template v-else>
                                <i class="bi bi-inbox"></i>{{ __('no_records_to_show') }}
                            </template>
                        </div>
                        <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid item-grid--single-xs">
                            <div v-for="item in pagedItems(gridDeliveryBoys)" :key="item.id" class="item-card">
                                <div class="item-card-badges" v-if="isAdminPanel">
                                    <span v-if="item.status == 0" class='figma-status-pill status-pending'>{{ __('registered') }}</span>
                                    <span v-else-if="item.status == 1" class='figma-status-pill status-delivered'>{{ __('active') }}</span>
                                    <span v-else-if="item.status == 2" class='figma-status-pill status-pending'>{{ __('rejected', 'Rejected') }}</span>
                                    <span v-else-if="item.status == 3" class='figma-status-pill status-cancelled'>{{ __('deactive') }}</span>
                                    <span v-else-if="item.status == 4" class='figma-status-pill status-cancelled'><i class="bi bi-slash-circle" aria-hidden="true"></i> {{ __('blocked') }}</span>
                                    <span v-else-if="item.status == 7" class='figma-status-pill status-cancelled'>{{ __('removed') }}</span>
                                </div>
                                <div class="item-card-media item-card-media--avatar">
                                    <span class="item-card-avatar">{{ initial(item.name) }}</span>
                                </div>
                                <div class="item-card-body">
                                    <div class="item-card-title">{{ item.name }}</div>
                                    <div class="item-card-meta"><i class="bi bi-telephone"></i><span>{{ $filters.mobileMask(item.mobile) }}</span></div>
                                    <div class="item-card-meta" v-if="item.email"><i class="bi bi-envelope"></i><span>{{ item.email }}</span></div>
                                    <div class="item-card-meta" v-if="citiesLabel(item) || isSellerPanel"><i class="bi bi-geo-alt"></i><span>{{ citiesLabel(item) || '-' }}</span></div>
                                    <div class="item-card-stats" :class="{ 'justify-content-center': isSellerPanel }">
                                        <span class="item-card-chip">#{{ item.id }}</span>
                                        <template v-if="isAdminPanel">
                                            <span class="item-card-chip">{{ __('balance') }}: {{ $currency }}{{ $money(item.balance) }}</span>
                                            <span class="item-card-chip">{{ __('cash_received') }}: {{ $currency }}{{ $money(item.cash_received) }}</span>
                                            <span class="item-card-chip" style="cursor: pointer;"
                                                v-b-tooltip.hover="{ html: true, title: bonusDetailsHtml(item), boundary: 'window' }"><i class="fa fa-info-circle"></i>{{ bonusLabel(item) }}</span>
                                        </template>
                                        <span class="figma-status-pill" :class="item.is_online ? 'status-delivered' : 'bg-secondary'">
                                            <i class="bi bi-circle-fill db-duty-dot" aria-hidden="true"></i>{{ item.is_online ? __('on_duty', 'On Duty') : __('off_duty', 'Off Duty') }}</span>
                                    </div>
                                </div>
                                <div class="item-card-footer">
                                    <!-- Seller: active / inactive switch (asks first) -->
                                    <div v-if="isSellerPanel" class="form-check form-switch mb-0" v-b-tooltip.hover :title="__('status')">
                                        <input class="form-check-input status-switch" type="checkbox" :aria-label="__('status')"
                                            :checked="item.status === 1"
                                            @change="toggleStatus(item, $event.target.checked, $event)">
                                    </div>
                                    <div v-else class="d-flex gap-1 flex-wrap">
                                        <template v-if="tab !== 'deleted'">
                                            <button v-if="$can('cash_collection_create')" type="button" class="btn btn-sm btn-outline-primary db-cash-btn"
                                                :disabled="!(Number(item.cash_received) > 0)" @click="openCollect(item)" :title="__('collect_cash', 'Collect cash')">
                                                <i class="bi bi-cash-stack" aria-hidden="true"></i><span>{{ __('collect_cash', 'Collect cash') }}</span>
                                            </button>
                                            <button v-if="$can('fund_transfers_create')" type="button" class="btn btn-sm btn-outline-secondary db-cash-btn"
                                                :disabled="!(Number(item.balance) > 0)" @click="openPay(item)" :title="__('pay_balance', 'Pay balance')">
                                                <i class="bi bi-wallet2" aria-hidden="true"></i><span>{{ __('pay_balance', 'Pay balance') }}</span>
                                            </button>
                                        </template>
                                    </div>
                                    <div class="item-card-actions">
                                        <row-actions v-if="isSellerPanel" :can-edit="canUpdate" :can-delete="canDelete" @edit="openEditModal(item)" @delete="deleteDeliveryBoys(fullIndex(item), item.id)" />
                                        <row-actions v-else-if="tab !== 'deleted'" :view-to="{ name: 'ViewDeliveryBoy', params: { id: item.id } }"
                                            :can-view="$can('delivery_boy_list')"
                                            :edit-to="{ name: 'EditDeliveryBoy', params: { id: item.id } }"
                                            :can-edit="canUpdate" :can-delete="canDelete"
                                            @delete="deleteDeliveryBoys(fullIndex(item), item.id)" />
                                        <button v-else-if="canDelete" type="button" class="btn btn-sm btn-outline-danger text-nowrap"
                                            @click="deletePermanently(item)">
                                            <i class="bi bi-trash me-1" aria-hidden="true"></i>{{ __('delete_permanently', 'Delete permanently') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                        <data-table v-else :items="translatedDeliveryBoys" :fields="fields" hide-footer
                            :filter="filter" server-search
                            v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" no-local-sorting @sort-changed="onSortChanged"
                            :busy="isLoading">
                            <template v-if="loadError || isSellerPanel" #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getDeliveryBoys()" />
                                <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('try_other_search_or_filters', 'Try another search or filter.')"
                                    :action-label="__('clear_search', 'Clear search')" @action="clearSearch" />
                                <empty-state v-else icon="bicycle" compact :title="__('no_delivery_boys_yet', 'No delivery boys yet')"
                                    :text="__('my_delivery_fleet_empty_text', 'Add your own delivery boys to deliver your orders.')"
                                    :action-label="canCreate ? __('add_delivery_boy', 'Add Delivery Boy') : ''" @action="openAddModal" />
                            </template>


                            <template #head(balance)="row">
                                {{ __('balance') }}{{ ' (' + $currency + ')' }}
                            </template>
                            <template #head(cash_received)="row">
                                {{ __('cash_received') }} {{ '(' + $currency + ')' }}
                            </template>

                            <template #cell(mobile)="row">
                                {{ $filters.mobileMask(row.item.mobile) }}
                            </template>

                            <template #cell(bonus_percentage)="row">
                                <div>
                                    <small class="db-info-chip"
                                        v-b-tooltip.hover="{ html: true, title: bonusDetailsHtml(row.item), boundary: 'window' }">
                                        <i class="fa fa-info-circle"></i> {{ bonusLabel(row.item) }}
                                    </small>
                                </div>
                            </template>

                            <template #cell(status)="row">
                                <!-- Seller: active / inactive switch (asks first) -->
                                <div v-if="isSellerPanel" class="form-check form-switch d-flex justify-content-center">
                                    <input class="form-check-input status-switch" type="checkbox" :aria-label="__('status')"
                                        :checked="row.item.status === 1"
                                        @change="toggleStatus(row.item, $event.target.checked, $event)">
                                </div>
                                <span v-else-if="row.item.status == 0" class='figma-status-pill status-pending'>{{ __('registered') }}</span>
                                <span v-else-if="row.item.status == 1" class='figma-status-pill status-delivered'>{{ __('active') }}</span>
                                <span v-else-if="row.item.status == 2" class='figma-status-pill status-pending'>{{ __('rejected', 'Rejected') }}</span>
                                <span v-else-if="row.item.status == 3" class='figma-status-pill status-cancelled'>{{ __('deactive') }}</span>
                                <span v-else-if="row.item.status == 4" class='figma-status-pill status-cancelled'><i class="bi bi-slash-circle" aria-hidden="true"></i> {{ __('blocked') }}</span>
                                <span v-else-if="row.item.status == 7" class='figma-status-pill status-cancelled'>{{ __('removed') }}</span>
                            </template>

                            <template #cell(is_online)="row">
                                <span class="figma-status-pill text-nowrap" :class="row.item.is_online ? 'status-delivered' : 'bg-secondary'">
                                    <i class="bi bi-circle-fill db-duty-dot" aria-hidden="true"></i>{{ row.item.is_online ? __('on_duty', 'On Duty') : __('off_duty', 'Off Duty') }}</span>
                            </template>

                            <template #cell(cities_served)="row">
                                <span class="db-cities">{{ citiesLabel(row.item) || '—' }}</span>
                            </template>

                            <template #cell(actions)="row">
                                <row-actions v-if="isSellerPanel" center :can-edit="canUpdate" :can-delete="canDelete"
                                    @edit="openEditModal(row.item)" @delete="deleteDeliveryBoys(fullIndex(row.item), row.item.id)" />
                                <row-actions v-else-if="tab !== 'deleted'" :view-to="{ name: 'ViewDeliveryBoy', params: { id: row.item.id } }"
                                    :can-view="$can('delivery_boy_list')"
                                    :edit-to="{ name: 'EditDeliveryBoy', params: { id: row.item.id } }"
                                    :can-edit="canUpdate" :can-delete="canDelete"
                                    @delete="deleteDeliveryBoys(fullIndex(row.item), row.item.id)">
                                    <button v-if="$can('cash_collection_create')" type="button" class="figma-action-btn"
                                        :disabled="!(Number(row.item.cash_received) > 0)" @click="openCollect(row.item)"
                                        v-b-tooltip.hover :title="__('collect_cash', 'Collect cash')" :aria-label="__('collect_cash', 'Collect cash')">
                                        <i class="bi bi-cash-stack" aria-hidden="true"></i>
                                    </button>
                                    <button v-if="$can('fund_transfers_create')" type="button" class="figma-action-btn"
                                        :disabled="!(Number(row.item.balance) > 0)" @click="openPay(row.item)"
                                        v-b-tooltip.hover :title="__('pay_balance', 'Pay balance')" :aria-label="__('pay_balance', 'Pay balance')">
                                        <i class="bi bi-wallet2" aria-hidden="true"></i>
                                    </button>
                                </row-actions>
                                <button v-else-if="canDelete" type="button" class="btn btn-sm btn-outline-danger text-nowrap"
                                    @click="deletePermanently(row.item)">
                                    <i class="bi bi-trash me-1" aria-hidden="true"></i>{{ __('delete_permanently', 'Delete permanently') }}
                                </button>
                            </template>

                        </data-table>

                    <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                        :total-rows="totalRows" :page-options="pageOptions" />
                </div>
            </div>
        </section>

        <!-- Add / Edit (admin: the create route opens the page form) -->
        <app-edit-record v-if="isAdminPanel && (create_new || edit_record)" :record="edit_record"
            @modalClose="hideModal()"></app-edit-record>

        <!-- Seller: add / edit one of their own riders -->
        <seller-rider-dialog v-if="isSellerPanel" ref="riderDialog" :city-options="sellerCityOptions" @saved="getDeliveryBoys()" />

        <!-- Collect cash / Pay balance for one rider (row buttons; admin) -->
        <cash-collect-dialog v-if="collectRider" :rider="collectRider" :delivery-boys="[]" @modalClose="collectRider = null" />
        <pay-balance-dialog v-if="payRider" :rider="payRider" :delivery-boys="[]" @modalClose="payRider = null" />
    </div>
</template>

<script>
import { confirmDeliveryBoyDelete } from "../../utils/deliveryBoyDelete";
import EditRecord from './Edit';
import ViewModeMixin from '../../mixins/ViewModeMixin';
import UnderlineTabs from '../../components/UnderlineTabs.vue';
import CashCollectDialog from './CashCollection/Edit.vue';
import PayBalanceDialog from './FundTransfers/Edit.vue';
import SellerRiderDialog from '../../components/DeliveryFleet/SellerRiderDialog.vue';
import PanelContext from '../../mixins/PanelContext';

export default {
    mixins: [ViewModeMixin, PanelContext],
    components: {
        'app-edit-record': EditRecord,
        UnderlineTabs,
        CashCollectDialog,
        PayBalanceDialog,
        SellerRiderDialog,
    },
    data: function () {
        return {
            // Sortable columns are sorted on the server (sort_by / sort_dir), over the whole list, not just this page.
            adminFields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), sortable: true },
                { key: 'mobile', label: __('mobile'), sortable: true },
                { key: 'email', label: __('email') },
                { key: 'cities_served', label: __('cities_served', 'Cities served') },
                { key: 'bonus_percentage', label: __('bonus_details', 'Bonus') },
                { key: 'balance', label: __('balance'), sortable: true, formatter: (v) => window.$money(v) },
                { key: 'cash_received', label: __('cash_received'), sortable: true, formatter: (v) => window.$money(v) },
                { key: 'status', label: __('status'), sortable: true },
                { key: 'is_online', label: __('duty_status', 'Duty Status'), class: 'text-center' },
                { key: 'actions', label: __('actions') }
            ],
            // Seller (own riders): their list API pages by limit / offset and cannot sort or filter by city / duty.
            sellerFields: [
                { key: 'id', label: __('id') },
                { key: 'name', label: __('name') },
                { key: 'mobile', label: __('mobile') },
                { key: 'email', label: __('email') },
                { key: 'cities_served', label: __('cities', 'Cities') },
                { key: 'is_online', label: __('duty_status', 'Duty Status'), class: 'text-center' },
                { key: 'status', label: __('status'), class: 'text-center' },
                { key: 'actions', label: __('actions'), class: 'text-center' },
            ],
            // Seller: their delivery boys source ('own' | 'shared'); the list shows only for 'own'
            statusLoading: false,
            deliveryBoySource: 'shared',
            sellerCityOptions: [],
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
            cities: [],
            cityId: '',
            onDutyOnly: this.$route.query.on_duty === '1',
            collectRider: null,
            payRider: null,
            // 'approved' (status 1) | 'inactive' (3) | 'deleted' (soft-deleted); kept in the URL as ?tab=
            tab: !this.$route.path.startsWith('/seller/') && ['approved', 'inactive', 'deleted'].includes(this.$route.query.tab) ? this.$route.query.tab : 'approved',
            tabCounts: {},
            currentLanguageId: null,
            activeLanguages: []
        }
    },
    computed: {
        fields() {
            return this.isSellerPanel ? this.sellerFields : this.adminFields;
        },
        // Same permissions each panel checked before (admin delivery_boy_*, seller seller_delivery_boy_*)
        canCreate() { return this.panelCan('delivery_boy_create', 'seller_delivery_boy_create'); },
        canUpdate() { return this.panelCan('delivery_boy_update', 'seller_delivery_boy_update'); },
        canDelete() { return this.panelCan('delivery_boy_delete', 'seller_delivery_boy_delete'); },
        tabs() {
            const c = this.tabCounts || {};
            return [
                { key: 'approved', label: this.__('approved', 'Approved'), icon: 'bi bi-check2-circle', count: c.approved },
                { key: 'inactive', label: this.__('inactive', 'Inactive'), icon: 'bi bi-pause-circle', count: c.inactive },
                { key: 'deleted', label: this.__('deleted_delivery_boys', 'Deleted delivery boys'), icon: 'bi bi-trash', count: c.deleted },
            ];
        },
        translatedDeliveryBoys() {
            if (!this.currentLanguageId || !Array.isArray(this.deliveryBoys)) {
                return this.deliveryBoys;
            }

            return this.deliveryBoys.map(boy => {
                const translatedBoy = { ...boy };

                if (boy.translations && Array.isArray(boy.translations)) {
                    const translation = boy.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (translation) {
                        // translate fields safely
                        if (translation.name && translation.name.trim() !== '') {
                            translatedBoy.name = translation.name;
                        }

                        if (translation.address && translation.address.trim() !== '') {
                            translatedBoy.address = translation.address;
                        }

                        if (translation.other_payment_information && translation.other_payment_information.trim() !== '') {
                            translatedBoy.other_payment_information = translation.other_payment_information;
                        }
                    }
                }

                return translatedBoy;
            });
        },
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        // Grid view: the server already searched, filtered and sorted this page; show it as is.
        gridDeliveryBoys() {
            return this.translatedDeliveryBoys || [];
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },
    watch: {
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
    beforeUnmount() {
        this.$eventBus.$off('transactionsSaved', this.onMoneySaved);
        this.$eventBus.$off('fundTransfersSaved', this.onMoneySaved);
    },
    created: function () {
        if (this.isSellerPanel) {
            this.getSellerStatus();
            return;
        }
        // Collect cash / Pay balance saved from a row: show it and reload the balances.
        this.$eventBus.$on('transactionsSaved', this.onMoneySaved);
        this.$eventBus.$on('fundTransfersSaved', this.onMoneySaved);
        this.getCities();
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
        // Position of a card's record in this.deliveryBoys (the delete handler splices that array).
        fullIndex(item) {
            return this.deliveryBoys.findIndex(b => b.id === item.id);
        },
        escapeHtml(value) {
            const div = document.createElement('div');
            div.textContent = value ?? '';
            return div.innerHTML;
        },
        // Commission riders (bonus_type 1, the API may send it as text) earn bonus_percentage % per order.
        isCommissionRider(item) {
            return Number(item.bonus_type) === 1;
        },
        // Card / table chip: "Commission: 10%" or "Fixed/Salaried" (it used to show only the label "Bonus(%)").
        bonusLabel(item) {
            return this.isCommissionRider(item)
                ? `${__('commission', 'Commission')}: ${Number(item.bonus_percentage) || 0}%`
                : __('fixed_salaried', 'Fixed/Salaried');
        },
        bonusDetailsHtml(item) {
            const rows = [
                [__('bonus_type'), this.isCommissionRider(item) ? __('commission', 'Commission') : __('fixed_salaried', 'Fixed/Salaried')],
            ];
            if (this.isCommissionRider(item)) {
                rows.push([__('commission'), `${Number(item.bonus_percentage) || 0}%`]);
            }
            rows.push([`${__('min_amount')} (${this.$currency})`, this.$money(item.bonus_min_amount)]);
            rows.push([`${__('max_amount')} (${this.$currency})`, this.$money(item.bonus_max_amount)]);

            const rowsHtml = rows.map(([label, value]) =>
                `<tr><th>${this.escapeHtml(label)}</th><td class="text-end">${this.escapeHtml(value)}</td></tr>`
            ).join('');

            return `<div class="text-start"><strong>${this.escapeHtml(__('bonus_details'))}</strong>`
                + `<table class="table table-borderless mb-0">${rowsHtml}</table></div>`;
        },
        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (Array.isArray(response.data.data)) {
                        this.activeLanguages = response.data.data;

                        const appLocale = window.appLocale || 'en';

                        const currentLanguage = this.activeLanguages.find(
                            lang => lang.code === appLocale
                        );

                        if (currentLanguage) {
                            this.currentLanguageId = currentLanguage.id;
                        } else {
                            const defaultLang = this.activeLanguages.find(
                                lang => lang.is_default === 1
                            );
                            if (defaultLang) {
                                this.currentLanguageId = defaultLang.id;
                            }
                        }
                    }
                })
                .catch(err => {
                    console.error('Language load error:', err);
                });
        },
        // Filters / search start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getDeliveryBoys();
            }
        },
        // Every city the rider serves (main city first), from the list API's cities_served.
        // Seller rows carry city_ids instead (names from the seller's store cities).
        citiesLabel(item) {
            if (this.isSellerPanel) {
                const ids = item.city_ids || [];
                return this.sellerCityOptions.filter(c => ids.includes(c.id)).map(c => c.name).join(', ');
            }
            const list = Array.isArray(item.cities_served) ? item.cities_served : [];
            return list.length ? list.join(', ') : (item.city_name || '');
        },
        getCities() {
            axios.get(this.$apiUrl + '/cities', { params: { limit: 1000 } }).then((response) => {
                const raw = response.data && response.data.data;
                const list = (raw && raw.cities) ? raw.cities : raw;
                this.cities = Array.isArray(list) ? list : (list && typeof list === 'object' ? Object.values(list) : []);
            }).catch(() => { this.cities = []; });
        },
        toggleOnDuty() {
            this.onDutyOnly = !this.onDutyOnly;
            this.$router.replace({ query: { ...this.$route.query, on_duty: this.onDutyOnly ? '1' : undefined } }).catch(() => {});
            this.onFilterChange();
        },
        // Column sort: the API orders the whole list, so reload from page 1.
        onSortChanged(ctx) {
            this.sortBy = ctx.sortBy || '';
            this.sortDesc = !!ctx.sortDesc;
            this.onFilterChange();
        },
        riderFor(item) {
            return { id: item.id, name: item.name, mobile: item.mobile, cash_received: item.cash_received, balance: item.balance };
        },
        openCollect(item) {
            this.collectRider = this.riderFor(item);
        },
        openPay(item) {
            this.payRider = this.riderFor(item);
        },
        onMoneySaved(message) {
            this.showMessage('success', message);
            this.getDeliveryBoys();
        },
        // Seller: is the fleet theirs to manage (delivery boys source 'own')? Then load cities and the list.
        getSellerStatus() {
            this.statusLoading = true;
            axios.get(this.$apiUrl + '/seller/delivery_fleet/status').then((response) => {
                if (response.data.data) {
                    this.deliveryBoySource = response.data.data.delivery_boy_source;
                    if (this.deliveryBoySource === 'own') {
                        axios.get(this.$apiUrl + '/seller/delivery_fleet/cities').then((res) => {
                            this.sellerCityOptions = res.data.data || [];
                        }).catch(() => {});
                        this.getDeliveryBoys();
                    }
                }
                this.statusLoading = false;
            }).catch(() => {
                this.statusLoading = false;
            });
        },
        clearSearch() {
            this.filter = '';
            this.onFilterChange();
        },
        openAddModal() {
            if (this.$refs.riderDialog) this.$refs.riderDialog.open(null);
        },
        openEditModal(item) {
            if (this.$refs.riderDialog) this.$refs.riderDialog.open(item);
        },
        // Seller: one page of their own riders (limit / offset), searched on the server.
        getSellerDeliveryBoys(req) {
            const params = { limit: this.perPage, offset: (this.currentPage - 1) * this.perPage, search: this.filter || undefined };
            axios.get(this.$apiUrl + '/seller/delivery_fleet', { params }).then((response) => {
                if (req !== this.listReq) return; // a newer search / page answered first
                this.isLoading = false;
                this.deliveryBoys = response.data.data || [];
                this.totalRows = Number(response.data.total) || 0;
                // The last row of the last page was deleted: show the page before.
                if (!this.deliveryBoys.length && this.currentPage > 1 && this.totalRows > 0) {
                    this.currentPage = Math.ceil(this.totalRows / this.perPage);
                }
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
        // Seller: asks first (naming the rider); a deactivated rider gets no new orders. Cancel puts the switch back.
        toggleStatus(item, checked, event) {
            const input = event && event.target;
            const activate = !!checked;
            this.$swal.fire({
                title: (activate ? __('activate', 'Activate') : __('deactivate', 'Deactivate')) + ' ' + (item.name || ('#' + item.id)) + '?',
                text: activate ? __('activate_rider_text', 'This delivery boy can take your orders again.')
                    : __('deactivate_rider_text', 'This delivery boy will get no new orders until activated again.'),
                icon: activate ? 'question' : 'warning',
                showCancelButton: true,
                confirmButtonText: activate ? __('activate', 'Activate') : __('deactivate', 'Deactivate'),
                cancelButtonText: __('cancel', 'Cancel'),
                confirmButtonColor: activate ? 'var(--theme-primary-500)' : 'var(--theme-error-500)',
            }).then(result => {
                if (!result.isConfirmed) {
                    if (input) input.checked = item.status === 1;
                    return;
                }
                this.saveStatus(item, checked);
            });
        },
        saveStatus(item, checked) {
            // the table shows a copy (translatedDeliveryBoys): update the source row too
            const source = this.deliveryBoys.find(b => b.id === item.id) || item;
            const previousStatus = source.status;
            const next = checked ? 1 : 0;
            source.status = next;
            item.status = next;
            const formData = new FormData();
            formData.append('id', item.id);
            formData.append('status', next);

            axios.post(this.$apiUrl + '/seller/delivery_fleet/update-status', formData).then((res) => {
                if (res.data.status !== 1) {
                    source.status = previousStatus;
                    item.status = previousStatus;
                    this.showError(res.data.message);
                }
            }).catch(() => {
                source.status = previousStatus;
                item.status = previousStatus;
                this.showError(this.__('something_went_wrong'));
            });
        },
        getDeliveryBoys() {
            this.isLoading = true
            this.loadError = false
            const req = this.listReq = (this.listReq || 0) + 1;
            if (this.isSellerPanel) {
                this.getSellerDeliveryBoys(req);
                return;
            }

            axios.get(this.$apiUrl + '/delivery_boys', {
                params: {
                    deleted: this.tab === 'deleted' ? 1 : 0,
                    tab: this.tab === 'deleted' ? 'all' : this.tab,
                    search: this.filter || undefined,
                    served_city_id: this.tab !== 'deleted' && this.cityId ? this.cityId : undefined,
                    is_online: this.tab === 'approved' && this.onDutyOnly ? 1 : undefined,
                    sort_by: this.sortBy || undefined,
                    sort_dir: this.sortBy ? (this.sortDesc ? 'desc' : 'asc') : undefined,
                    limit: this.perPage,
                    page: this.currentPage
                }
            })
                .then((response) => {
                    if (req !== this.listReq) return; // a newer search / page answered first
                    this.isLoading = false
                    this.deliveryBoys = response.data.data || []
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
        // Soft delete: login released, moved to "Deleted delivery boys"; history kept.
        // Seller: their own delivery_fleet delete routes (blocked while the rider has active orders).
        deleteDeliveryBoys(index, id) {
            const boy = this.deliveryBoys[index] || {};
            const base = this.$apiUrl + (this.isSellerPanel ? '/seller/delivery_fleet' : '/delivery_boys');
            confirmDeliveryBoyDelete(this, { previewUrl: base + '/delete_preview', previewParams: { id }, deleteUrl: base + '/delete', payload: { id }, name: boy.name })
                .then(done => { if (done) this.getDeliveryBoys(); });
        },
        deletePermanently(item) {
            confirmDeliveryBoyDelete(this, { previewUrl: this.$apiUrl + '/delivery_boys/delete_preview', previewParams: { id: item.id }, deleteUrl: this.$apiUrl + '/delivery_boys/force_delete', payload: { id: item.id }, name: item.name, permanent: true })
                .then(done => { if (done) this.getDeliveryBoys(); });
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
.db-city-filter {
    min-width: 180px;
}

.db-duty-dot {
    font-size: 0.45rem;
    margin-right: 4px;
    vertical-align: middle;
}

.db-cities {
    display: inline-block;
    max-width: 220px;
    white-space: normal;
    color: var(--ui-text);
}

.db-cash-btn {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    height: 30px;
    padding: 0 8px;
    font-size: 12px;
    white-space: nowrap;
}

.status-switch {
    cursor: pointer;
}

.db-info-chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    cursor: pointer;
}
</style>
