<template>
    <!-- Staff logins for every panel (one component, PanelContext):
         admin  — system users (GET /api/system_users, server paging + search + role filter); zones, last sign-in, active
         seller — the seller's own users (GET /api/seller/users, owner only); they sign in on the normal seller login and
                  see only what their Seller role allows. No zones here. -->
    <div>
        <div class="page-heading">
            <page-header v-if="isSellerPanel" :title="__('seller_users', 'Seller users')" home-to="/seller/dashboard" spacing="mb-2" />
            <page-header v-else :title="__('system_users')" />

            <section class="section">
                <div v-if="isSellerPanel" class="su-help mb-3">
                    <i class="bi bi-info-circle su-help-icon" aria-hidden="true"></i>
                    <p class="mb-0">{{ __('seller_users_help', 'Seller users sign in on the normal seller login (seller panel and seller app) with their email and password. They see only the menus and actions their Seller role allows.') }}</p>
                </div>

                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" type="search" :debounce="isSellerPanel ? 0 : undefined"
                                    :placeholder="__('search_name_or_email', 'Search name or email...')" @input="onFilterChange" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap flex-md-nowrap flex-shrink-0 ms-auto">
                                <AppSelect v-model="roleId" class="sys-role-filter" :aria-label="__('role')" :allow-empty="false" :searchable="false"
                                    :options="[{ id: '', name: __('all_roles', 'All roles') }, ...roles.map(r => ({ id: r.id, name: r.name }))]"
                                    @change="onRoleChange" />
                                <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                    @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                                <router-link v-if="isSellerPanel" to="/seller/roles" class="btn btn-figma-filter d-flex align-items-center gap-2">
                                    <i class="bi bi-shield-lock" aria-hidden="true"></i>
                                    <span>{{ __('seller_roles', 'Seller roles') }}</span>
                                </router-link>
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="openCreateModal()" v-if="canAdd">
                                    <i class="fa fa-plus"></i>
                                    <span>{{ isSellerPanel ? __('add_seller_user', 'Add user') : __('add_new') }}</span>
                                </button>
                            </div>
                        </div>

                        <data-table :items="tableItems" :fields="fields"
                            :filter="isSellerPanel ? null : filter" :server-search="!isSellerPanel" :local-paging="isSellerPanel"
                            v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                            :busy="isLoading" :total-rows="isSellerPanel ? tableItems.length : totalRows" v-model:current-page="currentPage"
                            v-model:per-page="perPage" :page-options="pageOptions">
                            <template #head()="data">
                                <span class="figma-th">{{ data.label }}</span>
                            </template>

                            <!-- admin -->
                            <template #cell(username)="row">
                                <span class="sys-user-name">{{ row.item.username }}</span>
                            </template>

                            <!-- seller -->
                            <template #cell(name)="row">
                                <div class="sys-user-name">{{ row.item.name }}</div>
                                <span v-if="row.item.open_register_id" class="figma-status-pill bg-info mt-1">
                                    <i class="bi bi-cash" aria-hidden="true"></i>{{ __('register_open', 'Register open') }}
                                </span>
                            </template>

                            <template #cell(email)="row">
                                <span v-if="isSellerPanel">{{ row.item.email }}</span>
                                <span v-else class="text-muted">{{ $filters.emailMask(row.item.email) }}</span>
                            </template>

                            <template #cell(mobile)="row">
                                {{ row.item.mobile || '-' }}
                            </template>

                            <template #cell(role)="row">
                                <span class="badge" :class="row.item.role && row.item.role.name === 'Super Admin' ? 'bg-primary' : 'bg-secondary'">
                                    {{ row.item.role ? row.item.role.name : '' }}
                                </span>
                            </template>

                            <template #cell(role_name)="row">
                                {{ row.item.role_name || '-' }}
                            </template>

                            <template #cell(zones)="row">
                                <!-- The zones a login works in (any role); a login without zones works everywhere. -->
                                <div class="zone-chips mt-0">
                                    <template v-if="zoneNames(row.item).length">
                                        <span v-for="z in zoneNames(row.item)" :key="z" class="zone-chip">
                                            <i class="fas fa-map-marker-alt"></i> {{ z }}
                                        </span>
                                    </template>
                                    <span v-else class="zone-chip zone-chip--all">{{ __('all_zones') }}</span>
                                </div>
                            </template>

                            <template #cell(last_sign_in_at)="row">
                                <span v-if="row.item.last_sign_in_at || row.item.login_at" class="text-nowrap">{{ $dateTime(row.item.last_sign_in_at || row.item.login_at) }}</span>
                                <span v-else class="text-muted">{{ __('never', 'Never') }}</span>
                            </template>

                            <template #cell(status)="row">
                                <span class="badge" :class="Number(row.item.status) === 1 ? 'bg-success' : (isSellerPanel ? 'bg-danger' : 'bg-secondary')">
                                    {{ Number(row.item.status) === 1 ? __('active') : (isSellerPanel ? __('disabled', 'Disabled') : __('inactive', 'Inactive')) }}
                                </span>
                            </template>

                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                                <empty-state v-else-if="filter || roleId" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                </empty-state>
                                <empty-state v-else-if="isSellerPanel" icon="people" compact
                                    :title="__('no_seller_users_yet', 'No users yet. Add a Seller role first, then add a user with that role.')" />
                                <empty-state v-else icon="people" compact :title="__('no_data_found', 'No data found')" />
                            </template>

                            <template #cell(actions)="row">
                                <div class="d-flex gap-2" :class="{ 'justify-content-center': isSellerPanel }">
                                    <row-actions v-if="canManage(row.item)" @edit="openEditModal(row.item)"
                                        @delete="deleteRecord(row.item)" :deleting="deletingId === row.item.id" />
                                    <template v-else>
                                        <span class="text-muted small">
                                            <i class="fa fa-shield-alt"></i> {{ __('protected') }}
                                        </span>
                                    </template>
                                </div>
                            </template>

                        </data-table>
                    </div>
                </div>
            </section>
        </div>
        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record" :roles="roles" :zones="zones"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>
<script>
import axios from 'axios';
import EditRecord from './Edit';
import Auth from '../../Auth.js';
import PanelContext from '../../mixins/PanelContext';

export default {
    mixins: [PanelContext],
    components: {
        'app-edit-record': EditRecord,
    },
    data: function () {
        return {
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,

            isLoading: false,
            deletingId: null,

            create_new: null,
            edit_record: null,
            system_users: [],
            roles: [],
            zones: [],
            // ?role_id= from the Roles page "Users" count
            roleId: this.$route && this.$route.query.role_id ? Number(this.$route.query.role_id) : '',
            loadError: false,
        }
    },
    computed: {
        fields() {
            if (this.isSellerPanel) {
                return [
                    { key: 'name', label: __('name') },
                    { key: 'email', label: __('email') },
                    { key: 'mobile', label: __('mobile') },
                    { key: 'role_name', label: __('seller_role', 'Seller role') },
                    { key: 'status', label: __('status') },
                    { key: 'last_sign_in_at', label: __('last_sign_in', 'Last sign-in') },
                    { key: 'actions', label: __('actions'), class: 'text-center' },
                ];
            }
            return [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'username', label: __('username'), sortable: true },
                { key: 'email', label: __('email'), sortable: true },
                { key: 'role', label: __('role') },
                { key: 'zones', label: __('zones') },
                { key: 'last_sign_in_at', label: __('last_sign_in', 'Last sign-in') },
                { key: 'status', label: __('active', 'Active') },
                { key: 'actions', label: __('actions') }
            ];
        },
        // Seller: every user is loaded, search and role filter run here; admin: the API pages, searches and filters
        tableItems() {
            if (!this.isSellerPanel) return this.system_users;
            const q = String(this.filter || '').trim().toLowerCase();
            return this.system_users.filter(r => (!this.roleId || Number(r.role_id) === Number(this.roleId))
                && (!q || [r.name, r.email, r.mobile, r.role_name].some(v => String(v || '').toLowerCase().includes(q))));
        },
        // Admin: only a Super Admin adds system users (route is Super Admin only too); seller: the owner (route is owner only)
        canAdd() {
            return this.isSellerPanel || this.$role('Super Admin');
        },
    },
    created: function () {
        this.ensureEventListeners();
        this.getRecords();
        if (this.isSellerPanel) this.getSellerRoles();
    },
    beforeUnmount() {
        // Clean up event listeners to prevent accumulation
        this.$eventBus.$off('systemUserSaved');
    },
    watch: {
        currentPage() {
            if (!this.isSellerPanel) this.getRecords();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else if (!this.isSellerPanel) {
                this.getRecords();
            }
        },
    },
    methods: {
        // Zone names of a login limited to zones (admins.zone_ids).
        zoneNames(item) {
            const ids = Array.isArray(item.zone_ids) ? item.zone_ids.map(Number) : [];
            return this.zones.filter(z => ids.includes(Number(z.id))).map(z => z.name);
        },
        // Admin: the main admin (id 1) and your own login are never edited or deleted here; other Super Admins are
        // (zone Super Admins included). Seller: the owner manages every one of its users.
        canManage(item) {
            if (this.isSellerPanel) return true;
            return Number(item.id) !== 1 && Number(item.id) !== Number(Auth.user && Auth.user.id);
        },
        // Filters start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else if (!this.isSellerPanel) {
                this.getRecords();
            }
        },
        onRoleChange() {
            const query = { ...this.$route.query };
            if (this.roleId) query.role_id = String(this.roleId); else delete query.role_id;
            this.$router.replace({ query }).catch(() => {});
            this.onFilterChange();
        },
        clearFilters() {
            this.filter = '';
            this.roleId = '';
            this.onRoleChange();
        },
        errorText(error) {
            return (error && error.response && error.response.data && error.response.data.message)
                || this.__('could_not_load', 'Could not load the list');
        },
        getRecords() {
            this.isLoading = true;
            this.loadError = false;
            if (this.isSellerPanel) {
                // GET /api/seller/users → [{ id, name, email, mobile, role_id, role_name, status, login_at, open_register_id }]
                axios.get(this.$sellerApiUrl + '/users').then(({ data }) => {
                    if (data && data.status === 1) {
                        this.system_users = Array.isArray(data.data) ? data.data : [];
                    } else {
                        this.system_users = [];
                        this.loadError = true;
                        this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong!'));
                    }
                }).catch(e => {
                    this.system_users = [];
                    this.loadError = true;
                    this.showError(this.errorText(e));
                }).finally(() => { this.isLoading = false; });
                return;
            }
            axios.get(this.$apiUrl + '/system_users', {
                params: { limit: this.perPage, page: this.currentPage, search: this.filter || undefined, role_id: this.roleId || undefined }
            })
                .then((response) => {
                    this.system_users = response.data.data.records;
                    this.roles = response.data.data.roles;
                    this.zones = response.data.data.zones || [];
                    this.totalRows = response.data.total;
                    this.isLoading = false;
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.system_users = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError(this.errorText(error));
                });
        },
        // Seller panel: the seller's own roles (role filter + the user dialog)
        getSellerRoles() {
            axios.get(this.$sellerApiUrl + '/roles').then(({ data }) => {
                if (data && data.status === 1 && Array.isArray(data.data)) this.roles = data.data;
            }).catch(() => { /* the role list stays empty; saving then explains */ });
        },
        deleteRecord(item) {
            if (this.isSellerPanel) return this.deleteSellerUser(item);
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
                    axios.post(this.$apiUrl + '/system_users/delete', { id: item.id })
                        .then((response) => {
                            this.isLoading = false;
                            this.system_users = this.system_users.filter(u => u.id !== item.id);
                            this.showMessage("success", response.data.message);
                        })
                        .catch(e => {
                            this.isLoading = false;
                            this.showError(this.errorText(e));
                        });
                }
            });
        },
        // Seller panel: POST /api/seller/users/delete { id }. A user with POS history is disabled instead (data.deleted === false).
        deleteSellerUser(item) {
            const text = __('seller_user_delete_confirm', 'Delete :name? A user who already sold, returned or opened a register is disabled instead, so the history stays.')
                .split(':name').join(item.name);
            this.$confirmAction(text, { confirmText: __('delete') }).then(ok => {
                if (!ok) return;
                this.deletingId = item.id;
                axios.post(this.$sellerApiUrl + '/users/delete', { id: item.id }).then(({ data }) => {
                    if (data && data.status === 1) {
                        if (data.data && data.data.deleted === false) {
                            this.showWarning(data.message || __('seller_user_disabled_kept', 'This user has POS activity, so it was disabled instead of deleted.'));
                        } else {
                            this.showMessage('success', data.message || __('deleted', 'Deleted'));
                        }
                        this.getRecords();
                    } else {
                        this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong!'));
                    }
                }).catch(e => this.showError(this.errorText(e))).finally(() => {
                    this.deletingId = null;
                });
            });
        },
        hideModal() {
            this.create_new = false
            this.edit_record = null
        },
        openCreateModal() {
            this.create_new = true
            this.edit_record = null
            this.ensureEventListeners();
        },
        openEditModal(record) {
            this.edit_record = record
            this.create_new = false
            this.ensureEventListeners();
        },
        ensureEventListeners() {
            this.$eventBus.$off('systemUserSaved');
            this.$eventBus.$on('systemUserSaved', (message) => {
                this.showMessage("success", message);
                this.getRecords();
                this.hideModal();
            });
        },
    }
};
</script>

<style scoped>
.su-help {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    color: var(--ui-text);
}

.su-help-icon {
    font-size: 20px;
    color: var(--theme-info-500);
    line-height: 1.2;
}

.sys-user-name {
    font-weight: 600;
    color: var(--ui-heading);
}

.zone-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 4px; }
.zone-chip {
    display: inline-flex; align-items: center; gap: 4px; padding: 1px 8px; border-radius: 999px; font-size: 11px;
    background: var(--ui-surface-muted); color: var(--ui-text-muted); border: 1px solid var(--ui-border);
}
.zone-chip i { font-size: 10px; }
.sys-role-filter { min-width: 170px; max-width: 240px; flex: 0 0 auto; }
.zone-chip--all { color: var(--ui-text); }
</style>
