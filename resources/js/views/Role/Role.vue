<template>
    <!-- Roles for every panel (one component, PanelContext):
         admin  — admin roles (GET /api/role, server paging + search); Super Admin / Seller / Delivery Boy are locked
         seller — the seller's own roles for its users (GET /api/seller/roles, owner only); each role is a set of seller
                  menu items x View / Add / Edit / Delete -->
    <div>
        <div class="page-heading">
            <page-header v-if="isSellerPanel" :title="__('seller_roles', 'Seller roles')" home-to="/seller/dashboard" spacing="mb-2" />
            <page-header v-else :title="__('role')" />

            <section class="section">
                <div v-if="isSellerPanel" class="role-help mb-3">
                    <i class="bi bi-info-circle role-help-icon" aria-hidden="true"></i>
                    <p class="mb-0">{{ __('seller_roles_help', 'A Seller role decides what your users see and do: one row per menu item, with View, Add, Edit and Delete. Without View the menu item is hidden; without Add, Edit or Delete those actions are refused.') }}</p>
                </div>

                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" type="search" :debounce="isSellerPanel ? 0 : undefined" @input="onFilterChange" />
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                    @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                                <router-link v-if="isSellerPanel" to="/seller/users" class="btn btn-figma-filter d-flex align-items-center gap-2">
                                    <i class="bi bi-people" aria-hidden="true"></i>
                                    <span>{{ __('seller_users', 'Seller users') }}</span>
                                </router-link>
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="openCreateModal()">
                                    <i class="fa fa-plus"></i>
                                    <span>{{ isSellerPanel ? __('add_seller_role', 'Add role') : __('add_new') }}</span>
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

                            <template #cell(name)="row">
                                <span class="d-inline-flex align-items-center gap-2">
                                    <span class="role-name">{{ row.item.name }}</span>
                                    <span v-if="isLocked(row.item)" class="badge bg-secondary">
                                        <i class="fa fa-lock"></i> {{ __('system') }}
                                    </span>
                                </span>
                            </template>

                            <template #cell(permissions_count)="row">
                                {{ row.item.permissions_count || 0 }}
                            </template>

                            <template #cell(users_count)="row">
                                <!-- Opens the panel's users list filtered by this role (admin: seller / delivery boy logins live on their own pages) -->
                                <router-link v-if="usersLink(row.item)" class="role-users-link" :to="usersLink(row.item)"
                                    v-b-tooltip.hover :title="__('view_users_with_this_role', 'View users with this role')">
                                    <i class="bi bi-people"></i> {{ Number(row.item.users_count || 0) }}
                                </router-link>
                                <span v-else class="text-muted">{{ Number(row.item.users_count || 0) }}</span>
                            </template>

                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getRecords()" />
                                <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                <empty-state v-else-if="isSellerPanel" icon="shield" compact
                                    :title="__('no_seller_roles_yet', 'No roles yet. Add a role, then give it to your users.')" />
                                <empty-state v-else icon="shield" compact :title="__('no_data_found', 'No data found')" />
                            </template>

                            <template #cell(actions)="row">
                                <span v-if="isLocked(row.item)" class="text-muted">&mdash;</span>
                                <row-actions v-else :center="isSellerPanel" @edit="openEditModal(row.item)" @delete="deleteRecord(row.index, row.item)"
                                    :deleting="deletingId === row.item.id" />
                            </template>
                        </data-table>
                    </div>
                </div>
            </section>
        </div>

        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>
<script>
import axios from 'axios';
import EditRecord from './Edit.vue';
import PanelContext from '../../mixins/PanelContext';


export default {
    mixins: [PanelContext],
    components: {
        'app-edit-record': EditRecord,
    },
    data: function () {
        return {
            roles: [],
            nonDeleteAbleRoles: [this.$roleSuperAdmin, this.$roleSeller, this.$roleDeliveryBoy],
            loadError: false,
            isLoading: false,
            deletingId: null,
            edit_record: null,
            create_new: null,
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
        }
    },
    computed: {
        fields() {
            if (this.isSellerPanel) {
                return [
                    { key: 'name', label: __('name') },
                    { key: 'permissions_count', label: __('permissions', 'Permissions'), class: 'text-center' },
                    { key: 'users_count', label: __('seller_users', 'Seller users'), class: 'text-center' },
                    { key: 'actions', label: __('actions'), class: 'text-center' },
                ];
            }
            return [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), sortable: true },
                { key: 'users_count', label: __('users', 'Users'), class: 'text-center' },
                { key: 'actions', label: __('actions') }
            ];
        },
        // Seller: every role is loaded, the search runs here; admin: the API pages and searches
        tableItems() {
            if (!this.isSellerPanel) return this.roles;
            const q = String(this.filter || '').trim().toLowerCase();
            if (!q) return this.roles;
            return this.roles.filter(r => String(r.name || '').toLowerCase().includes(q));
        },
        // Admin: Seller / Delivery Boy roles; their logins are not system users
        nonAdminRoleIds() {
            return (this.roles || []).filter(r => [this.$roleSeller, this.$roleDeliveryBoy].includes(r.name)).map(r => Number(r.id));
        },
    },
    created: function () {
        this.ensureEventListeners();
        this.getRecords();
    },
    beforeUnmount() {
        this.$eventBus.$off('roleSaved');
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
        // Admin: the built-in Super Admin / Seller / Delivery Boy roles can not be edited or deleted
        isLocked(item) {
            return !this.isSellerPanel && this.nonDeleteAbleRoles.includes(item.name);
        },
        usersLink(item) {
            if (this.isSellerPanel) return { name: 'SellerUsers', query: { role_id: item.id } };
            return this.nonAdminRoleIds.includes(Number(item.id)) ? null : { name: 'System Users', query: { role_id: item.id } };
        },
        // Filters start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else if (!this.isSellerPanel) {
                this.getRecords();
            }
        },
        errorText(error) {
            return (error && error.response && error.response.data && error.response.data.message)
                || this.__('could_not_load', 'Could not load the list');
        },
        getRecords() {
            this.isLoading = true;
            this.loadError = false;
            if (this.isSellerPanel) {
                // GET /api/seller/roles → [{ id, name, permissions: [names], permissions_count, users_count }]
                axios.get(this.$sellerApiUrl + '/roles').then(({ data }) => {
                    if (data && data.status === 1) {
                        this.roles = Array.isArray(data.data) ? data.data : [];
                    } else {
                        this.roles = [];
                        this.loadError = true;
                        this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong!'));
                    }
                }).catch(e => {
                    this.roles = [];
                    this.loadError = true;
                    this.showError(this.errorText(e));
                }).finally(() => { this.isLoading = false; });
                return;
            }
            axios.get(this.$apiUrl + '/role', {
                // search runs on the server (all pages); users_count = admin logins holding each role
                params: { limit: this.perPage, page: this.currentPage, search: this.filter || undefined, with_users_count: 1 }
            })
                .then((response) => {
                    this.isLoading = false
                    this.roles = response.data.data
                    this.totalRows = response.data.total;
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.roles = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError(this.errorText(error));
                });
        },
        deleteRecord(index, item) {
            if (this.isSellerPanel) return this.deleteSellerRole(item);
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
                    axios.post(this.$apiUrl + '/role/delete', { id: item.id })
                        .then((response) => {
                            let data = response.data;
                            this.isLoading = false
                            if (data.status === 1) {
                                this.getRecords();
                                this.showSuccess(data.message)
                            } else {
                                this.showError(data.message);
                            }
                        })
                        .catch(e => {
                            this.isLoading = false;
                            this.showError(this.errorText(e));
                        });
                }
            });
        },
        // Seller panel: a role given to users can not be deleted (POST /api/seller/roles/delete { id })
        deleteSellerRole(item) {
            if (item.users_count > 0) {
                this.showError(__('seller_role_in_use', 'This role is given to users. Give them another role first.'));
                return;
            }
            const text = __('seller_role_delete_confirm', 'Delete the role :name?').split(':name').join(item.name);
            this.$confirmAction(text, { confirmText: __('delete') }).then(ok => {
                if (!ok) return;
                this.deletingId = item.id;
                axios.post(this.$sellerApiUrl + '/roles/delete', { id: item.id }).then(({ data }) => {
                    if (data && data.status === 1) {
                        this.showMessage('success', data.message || __('deleted', 'Deleted'));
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
            this.$eventBus.$off('roleSaved');
            this.$eventBus.$on('roleSaved', (message) => {
                this.showMessage("success", message);
                this.getRecords();
                this.hideModal();
            });
        },
    }
};
</script>

<style scoped>
.role-help {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    color: var(--ui-text);
}

.role-help-icon {
    font-size: 20px;
    color: var(--theme-info-500);
    line-height: 1.2;
}

.role-users-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-weight: 600;
    color: var(--theme-primary-500);
    text-decoration: none;
}

.role-users-link:hover {
    text-decoration: underline;
}

.role-name {
    font-weight: 600;
    color: var(--ui-heading);
}
</style>
