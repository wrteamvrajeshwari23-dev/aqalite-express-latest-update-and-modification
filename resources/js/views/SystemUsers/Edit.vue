<template>
    <!-- Add / edit a staff login for every panel (PanelContext):
         admin  — system user: username, email, role, zones, password + confirm (POST /api/system_users/save|update)
         seller — the seller's own user: name, email, mobile, Seller role, password, active (POST /api/seller/users/save) -->
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" size="lg" no-close-on-backdrop no-fade static>
        <template #footer><div class="d-flex justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">{{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
            </b-button>
        </div></template>

        <!-- Seller panel -->
        <form v-if="isSellerPanel" ref="my-form" @submit.prevent="saveRecord" autocomplete="off">
            <div class="row">
                <div class="col-12 form-group mb-3">
                    <label class="form-label" for="su-name">{{ __('name') }}<span class="text-danger">*</span></label>
                    <input id="su-name" type="text" class="form-control" v-model.trim="seller_user.name" maxlength="191" required>
                </div>
                <div class="col-md-6 form-group mb-3">
                    <label class="form-label" for="su-email">{{ __('email') }}<span class="text-danger">*</span></label>
                    <input id="su-email" type="email" class="form-control" v-model.trim="seller_user.email" maxlength="191" autocomplete="off" required>
                </div>
                <div class="col-md-6 form-group mb-3">
                    <label class="form-label" for="su-mobile">{{ __('mobile') }}</label>
                    <input id="su-mobile" type="tel" class="form-control" v-model.trim="seller_user.mobile" maxlength="32">
                </div>
                <div class="col-12 form-group mb-3">
                    <label class="form-label" for="su-password">{{ __('password') }}<span v-if="!seller_user.id" class="text-danger">*</span></label>
                    <div class="input-group">
                        <input id="su-password" :type="showPassword ? 'text' : 'password'" class="form-control" v-model="seller_user.password"
                            minlength="8" maxlength="191" autocomplete="new-password" :required="!seller_user.id">
                        <button type="button" class="btn su-eye" @click="showPassword = !showPassword"
                            :aria-label="__('toggle_password', 'Toggle password')" :title="__('toggle_password', 'Toggle password')">
                            <i class="bi" :class="showPassword ? 'bi-eye-slash' : 'bi-eye'" aria-hidden="true"></i>
                        </button>
                    </div>
                    <small class="text_hint d-block mt-1">
                        {{ seller_user.id ? __('seller_user_password_keep_hint', 'Leave empty to keep the current password. At least 8 characters.') : __('at_least_8_characters', 'At least 8 characters.') }}
                    </small>
                </div>
                <div class="col-12 form-group mb-3">
                    <label class="form-label">{{ __('seller_role', 'Seller role') }}<span class="text-danger">*</span></label>
                    <AppSelect v-model="seller_user.role_id" :options="(roles || []).map(r => ({ id: r.id, name: r.name }))"
                        :placeholder="__('select_seller_role', 'Select a role')" />
                    <small v-if="!(roles || []).length" class="text_hint d-block mt-1">
                        {{ __('seller_users_no_roles_hint', 'No Seller roles yet.') }}
                        <router-link to="/seller/roles">{{ __('add_seller_role', 'Add role') }}</router-link>
                    </small>
                </div>
                <div class="col-12 form-group mb-1">
                    <div class="form-check form-switch mb-0">
                        <input id="su-status" class="form-check-input" type="checkbox" v-model="seller_user.active">
                        <label class="form-check-label" for="su-status">{{ __('active') }}</label>
                    </div>
                    <small class="text_hint d-block">{{ __('seller_user_status_hint', 'A disabled user cannot sign in and is signed out at once.') }}</small>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none" aria-hidden="true" tabindex="-1"></button>
        </form>

        <!-- Admin panel -->
        <form v-else ref="my-form" @submit.prevent="saveRecord">
            <div class="row">
                <div class="form-group col-12 col-md-6">
                    <label for='username'>{{ __('username') }} <span class="text-danger text-xs">*</span></label>
                    <input type='text' id='username' v-model="system_user.username" class='form-control' :placeholder="__('username')" required />
                </div>
                <div class="form-group col-12 col-md-6">
                    <label for='email'>{{ __('email') }} <span class="text-danger text-xs">*</span></label>
                    <input type='email' id='email' v-model="system_user.email" class='form-control' :placeholder="__('email')" required />
                </div>

                <div class="form-group col-12 col-md-6">
                    <label for='role'>{{ __('role') }} <span class="text-danger text-xs">*</span></label>
                    <AppSelect id="role" v-model="system_user.role_id" :placeholder="__('select_user_role')"
                        :options="(roles || []).filter(r => r.name !== 'Super Admin' || $mainSuperAdmin()).map(r => ({ id: r.id, name: r.name }))" />
                </div>

                <!-- Any role: pick zones to limit the login to them; none = every zone. A zone Super Admin picks from its
                     own zones only, and none = all of them. -->
                <div class="form-group col-12 col-md-6">
                    <label for='zones'>{{ __('zones') }}</label>
                    <AppSelect id="zones" v-model="system_user.zone_ids" multiple
                        :placeholder="$zoneAdmin() ? __('all_your_zones', 'All your zones') : __('all_zones')"
                        :options="(zones || []).map(z => ({ id: z.id, name: z.zone ? z.name + ' (' + z.zone + ')' : z.name }))" />
                    <small class="text_hint d-block mt-1">{{ $zoneAdmin() ? __('zone_user_hint_own', 'This user works only in the zones you pick, all from your own zones. Leave empty for all your zones.') : __('zone_user_hint', 'Pick zones to limit this user to them (sellers, delivery boys, orders and cities of those zones). Leave empty for every zone.') }}</small>
                </div>

                <div class="form-group col-12 col-md-6">
                    <label for='password'>{{ __('password') }} <span v-if="!system_user.id" class="text-danger text-xs">*</span></label>
                    <div class="input-group">
                        <input :type="showPassword ? 'text' : 'password'" id='password' v-model="system_user.password" class='form-control' :placeholder="__('password')" :required="!system_user.id ? true : false" />
                        <button type="button" v-on:click="showPassword = !showPassword" class="btn btn-outline-secondary pw-toggle">
                            <img v-if="showPassword" :src="$baseUrl + '/images/icons/show_password.svg'" class="pw-eye-icon" />
                            <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'" class="pw-eye-icon" />
                        </button>
                    </div>
                </div>
                <div class="form-group col-12 col-md-6">
                    <label for='confirm_password'>{{ __('confirm_password') }} <span v-if="!system_user.id" class="text-danger text-xs">*</span></label>
                    <div class="input-group">
                        <input :type="showConfirmPassword ? 'text' : 'password'" id='confirm_password' v-model="system_user.confirm_password" class='form-control' :placeholder="__('confirm_password')" :required="!system_user.id ? true : false" />
                        <button type="button" v-on:click="showConfirmPassword = !showConfirmPassword" class="btn btn-outline-secondary pw-toggle">
                            <img v-if="showConfirmPassword" :src="$baseUrl + '/images/icons/show_password.svg'" class="pw-eye-icon" />
                            <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'" class="pw-eye-icon" />
                        </button>
                    </div>
                </div>

                <div class="col-12" v-if="system_user.id">
                    <small class='text_hint d-block'>
                        <i class="fa fa-info-circle"></i> {{ __('note') }} : {{ __('leave_it_blank_if_you_dont_want_to_update_it') }}
                    </small>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';
import PanelContext from '../../mixins/PanelContext';

export default {
    mixins: [PanelContext],
    props: ['record', 'roles', 'zones'],
    emits: ['modalClose'],
    beforeUnmount() {
        // Clean up event listeners to prevent accumulation
        this.$eventBus.$off('systemUserSaved');
    },
    data: function () {
        const r = this.record;
        const sellerRoles = this.roles || [];
        return {
            isLoading: false,
            showPassword: false,
            showConfirmPassword: false,
            // admin
            system_user: {
                id: r ? r.id : null,
                username: r ? r.username : "",
                email: r ? r.email : "",
                role_id: r && r.role ? r.role.id : "",
                zone_ids: r && Array.isArray(r.zone_ids) ? r.zone_ids.map(Number) : [],
                password: "",
                confirm_password: "",
            },
            // seller (a new user gets the only role when there is one)
            seller_user: {
                id: r ? r.id : null,
                name: r ? (r.name || '') : '',
                email: r ? (r.email || '') : '',
                mobile: r ? (r.mobile || '') : '',
                password: '',
                role_id: r ? (r.role_id || '') : (sellerRoles.length === 1 ? sellerRoles[0].id : ''),
                active: r ? Number(r.status) === 1 : true,
            },
        };
    },
    computed: {
        modal_title: function () {
            if (this.isSellerPanel) {
                return this.seller_user.id ? __('edit_seller_user', 'Edit user') : __('add_seller_user', 'Add user');
            }
            return (this.system_user.id ? __('edit') : __('create')) + ' ' + __('system_users');
        },
    },
    methods: {
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
        errorText(e) {
            return (e && e.response && e.response.data && e.response.data.message) || (e && e.message)
                || __('something_went_wrong', 'Something went wrong!');
        },
        saved(message) {
            this.$eventBus.$emit('systemUserSaved', message);
            // Small delay so the toast is shown before the modal closes
            setTimeout(() => { this.hideModal(); }, 100);
        },
        saveRecord: function () {
            if (this.isSellerPanel) return this.saveSellerUser();
            let vm = this;
            this.isLoading = true;

            let url = this.$apiUrl + '/system_users/save';
            if (this.system_user.id) {
                url = this.$apiUrl + '/system_users/update';
            }
            axios.post(url, this.system_user).then(res => {
                let data = res.data;
                vm.isLoading = false;
                if (data.status === 1) {
                    vm.saved(data.message);
                } else {
                    vm.showMessage('error', data.message);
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
        // Seller panel: POST /api/seller/users/save { id?, name, email, mobile, role_id, status, password? }
        saveSellerUser() {
            const f = this.seller_user;
            if (!f.name || !f.email) {
                this.showError(__('name_and_email_are_required', 'Name and email are required'));
                return;
            }
            if ((!f.id || f.password) && String(f.password).length < 8) {
                this.showError(__('password_must_be_at_least_8_characters', 'The password must be at least 8 characters.'));
                return;
            }
            if (!f.role_id) {
                this.showError(__('select_seller_role', 'Select a role'));
                return;
            }
            const payload = { name: f.name, email: f.email, mobile: f.mobile || '', role_id: f.role_id, status: f.active ? 1 : 0 };
            if (f.id) payload.id = f.id;
            if (f.password) payload.password = f.password;

            this.isLoading = true;
            axios.post(this.$sellerApiUrl + '/users/save', payload).then(({ data }) => {
                if (data && data.status === 1) {
                    this.saved(data.message || __('saved', 'Saved'));
                } else {
                    this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong!'));
                }
            }).catch(e => this.showError(this.errorText(e))).finally(() => {
                this.isLoading = false;
            });
        },
    },
    mounted() {
        this.showModal();
    }
}
</script>

<style scoped>
.text_hint {
    margin-bottom: 4px;
    font-size: 12px;
    color: var(--ui-text-muted);
}

.pw-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 12px;
}

.pw-eye-icon {
    width: 18px;
    height: 18px;
    opacity: 0.7;
}

body.theme-dark .pw-eye-icon {
    filter: invert(1);
}

.su-eye {
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border-strong);
    color: var(--ui-text);
}

.su-eye:hover,
.su-eye:focus-visible {
    background: var(--ui-primary-soft);
    color: var(--theme-primary-500);
    border-color: var(--ui-border-strong);
}
</style>
