<template>
    <!-- Add / edit a role with its permissions, for every panel: admin roles (permission ids by category) and the seller's
         own roles (menu item x View / Add / Edit / Delete). The permission editor is components/Staff/PermissionTree.vue. -->
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" size="xl" scrollable no-close-on-backdrop
        no-fade static>
        <template #footer><div class="d-flex align-items-center justify-content-between flex-wrap gap-2 w-100">
            <span class="text-muted small">{{ selectedCount }} {{ __('selected') }}</span>
            <div class="d-flex gap-2 ms-auto">
                <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
                <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading || matrixLoading">{{ __('save') }}
                    <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                </b-button>
            </div>
        </div></template>

        <template #header="{ close }">
            <h5 v-if="id" class="modal-title">{{ modal_title }} & {{ __('permission_access') }} : <strong> {{ printName
                    }} </strong>
            </h5>
            <h5 v-else class="modal-title">{{ modal_title }}</h5>
            <button type="button" :aria-label="__('close', 'Close')" class="close" @click="close()">×</button>
        </template>

        <form ref="my-form" @submit.prevent="saveRecord" class="role-form" autocomplete="off">
            <div class="row">
                <div class="col-12 col-md-6">
                    <div class="form-group">
                        <label class="form-label" for="role-name">{{ isSellerPanel ? __('role_name', 'Role name') : __('title') }} <span class="text-danger">*</span></label>
                        <input id="role-name" type="text" class="form-control" required v-model.trim="name"
                            :maxlength="isSellerPanel ? 100 : null"
                            :placeholder="isSellerPanel ? __('seller_role_name_example', 'For example: Cashier') : __('title')">
                    </div>
                </div>
            </div>

            <permission-tree v-model="selected" :groups="groups" :loading="matrixLoading"
                :operations="isSellerPanel ? operations : []" :link-view="isSellerPanel" />

            <small v-if="isSellerPanel" class="role-muted d-block mt-3">{{ __('seller_roles_view_hint', 'Add, Edit and Delete usually also need View, so the page can be opened.') }}</small>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';
import PanelContext from '../../mixins/PanelContext';
import PermissionTree from '../../components/Staff/PermissionTree.vue';

export default {
    mixins: [PanelContext],
    components: { PermissionTree },
    props: ['record'],
    emits: ['modalClose'],
    data: function () {
        return {
            isLoading: false,
            matrixLoading: false,
            printName: this.record ? this.record.name : null,
            id: this.record ? this.record.id : null,
            name: this.record ? this.record.name : '',
            // admin: [{ name, permissions: [{ id, name }] }] from role/permissions | role/edit/{id}
            categories: [],
            // seller: [{ group, label, label_key, items: [{ key, label, label_key, operations: { view: name, ... } }] }]
            matrix: [],
            // admin: permission ids; seller: permission names
            selected: [],
            operations: [
                { key: 'view', label: __('view', 'View') },
                { key: 'add', label: __('add', 'Add') },
                { key: 'edit', label: __('edit', 'Edit') },
                { key: 'delete', label: __('delete', 'Delete') },
            ],
        };
    },
    computed: {
        modal_title: function () {
            if (this.isSellerPanel) {
                return this.id ? __('edit_seller_role', 'Edit role') : __('add_seller_role', 'Add role');
            }
            return (this.id ? __('edit') : __('add')) + ' ' + __('role');
        },
        // The panel's permission list in PermissionTree's shape
        groups() {
            if (this.isSellerPanel) {
                return this.matrix.map(g => ({
                    key: g.group,
                    label: __(g.label_key, g.label),
                    items: (g.items || []).map(i => ({ key: i.key, label: __(i.label_key, i.label), values: { ...(i.operations || {}) } })),
                }));
            }
            return this.categories.map((c, index) => ({
                key: 'c' + index,
                label: this.formattedName(c.name),
                search: c.name,
                items: (c.permissions || []).map(p => ({
                    key: String(p.id), label: this.formattedName(p.name), search: p.name, values: { on: Number(p.id) },
                })),
            }));
        },
        allValues() {
            const out = [];
            this.groups.forEach(g => g.items.forEach(i => Object.values(i.values).forEach(v => out.push(v))));
            return Array.from(new Set(out));
        },
        // Only permissions of the current list count (a seller role may hold names no longer offered)
        selectedCount() {
            return this.isSellerPanel ? this.selected.filter(n => this.allValues.includes(n)).length : this.selected.length;
        },
    },
    created: function () {
        if (this.isSellerPanel) {
            this.selected = this.record && Array.isArray(this.record.permissions) ? this.record.permissions.slice() : [];
        }
        this.getRecords();
    },
    beforeUnmount() {
        // Clean up event listeners to prevent accumulation
        this.$eventBus.$off('roleSaved');
    },
    methods: {
        errorText(e) {
            return (e && e.response && e.response.data && e.response.data.message) || (e && e.message)
                || this.__('could_not_load', 'Could not load the list');
        },
        getRecords() {
            this.matrixLoading = true;
            if (this.isSellerPanel) {
                axios.get(this.$sellerApiUrl + '/roles/permissions').then(({ data }) => {
                    if (data && data.status === 1 && Array.isArray(data.data)) this.matrix = data.data;
                }).catch(e => this.showError(this.errorText(e))).finally(() => { this.matrixLoading = false; });
                return;
            }
            let url = this.$apiUrl + '/role/permissions';
            if (this.id) {
                url = this.$apiUrl + '/role/edit/' + this.record.id;
            }
            axios.get(url)
                .then((response) => {
                    let data = response.data;
                    this.categories = data.data.categories;
                    if (this.id) {
                        this.selected = (data.data.user_permissions || []).map(Number);
                    }
                })
                .catch((error) => this.showError(this.errorText(error)))
                .finally(() => { this.matrixLoading = false; });
        },
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
        saved(message) {
            this.$eventBus.$emit('roleSaved', message);
            // Small delay so the toast is shown before the modal closes
            setTimeout(() => { this.hideModal(); }, 100);
        },
        saveRecord: function () {
            if (this.isSellerPanel) return this.saveSellerRole();
            let vm = this;
            this.isLoading = true;

            let formData = new FormData();
            if (this.id) {
                formData.append('id', this.id);
            }
            formData.append('name', this.name);
            this.selected.forEach(id => formData.append('permissions[]', id));

            let url = this.$apiUrl + '/role/save';
            if (this.id) {
                url = this.$apiUrl + '/role/update';
            }

            axios.post(url, formData).then(res => {
                let data = res.data;
                this.isLoading = false;
                if (data.status === 1) {
                    this.saved(data.message);
                } else {
                    vm.showError(data.message);
                }
            }).catch(error => {
                vm.isLoading = false;
                if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        },
        // Seller panel: POST /api/seller/roles/save { id?, name, permissions: [names] }
        saveSellerRole() {
            if (!this.name) {
                this.showError(__('role_name_is_required', 'The role name is required'));
                return;
            }
            const permissions = this.selected.filter(n => this.allValues.includes(n));
            if (!permissions.length) {
                this.showError(__('seller_role_select_permission', 'Select at least one permission'));
                return;
            }
            const payload = { name: this.name, permissions };
            if (this.id) payload.id = this.id;
            this.isLoading = true;
            axios.post(this.$sellerApiUrl + '/roles/save', payload).then(({ data }) => {
                if (data && data.status === 1) {
                    this.saved(data.message || __('saved', 'Saved'));
                } else {
                    this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong!'));
                }
            }).catch(e => this.showError(this.errorText(e))).finally(() => {
                this.isLoading = false;
            });
        },

        formattedName: function (name) {
            var newName = String(name).replace(/_/g, ' ');
            newName = newName.toLowerCase().replace(/(?<= )[^\s]|^./g, a => a.toUpperCase());
            // Try to get a translation using the original key (snake_case)
            const translated = __(name);
            if (translated && translated !== name) {
                return translated;
            }
            // Also try a title-case version of the formatted name
            const translatedFormatted = __(newName);
            if (translatedFormatted && translatedFormatted !== newName) {
                return translatedFormatted;
            }
            return newName;
        }
    },
    mounted() {
        this.showModal();
    }
}
</script>

<style scoped>
.role-form {
    padding: 4px;
}

.role-muted {
    color: var(--ui-text-muted);
}
</style>
