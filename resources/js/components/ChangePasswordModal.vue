<template>
    <!-- Own password (seller panel: sellers and seller users). POST seller/change_password; other sessions are signed out. -->
    <b-modal id="change-password-modal" ref="modal" :title="__('change_password', 'Change password')" no-close-on-backdrop
        @hidden="reset">
        <template #footer>
            <div class="d-flex justify-content-end gap-2 w-100">
                <b-button variant="light" @click="$refs.modal.hide()">{{ __('cancel') }}</b-button>
                <b-button variant="primary" :disabled="isSaving" @click="save">
                    {{ __('save') }}
                    <b-spinner v-if="isSaving" small></b-spinner>
                </b-button>
            </div>
        </template>

        <form @submit.prevent="save" autocomplete="off">
            <div class="form-group mb-3">
                <label class="form-label" for="cp-current">{{ __('current_password', 'Current password') }}<span class="text-danger">*</span></label>
                <input id="cp-current" :type="showPassword ? 'text' : 'password'" class="form-control" v-model="form.current_password"
                    maxlength="191" autocomplete="current-password" required>
            </div>
            <div class="form-group mb-3">
                <label class="form-label" for="cp-new">{{ __('new_password', 'New password') }}<span class="text-danger">*</span></label>
                <div class="input-group">
                    <input id="cp-new" :type="showPassword ? 'text' : 'password'" class="form-control" v-model="form.password"
                        minlength="8" maxlength="191" autocomplete="new-password" required>
                    <button type="button" class="btn cp-eye" @click="showPassword = !showPassword"
                        :aria-label="__('toggle_password', 'Toggle password')" :title="__('toggle_password', 'Toggle password')">
                        <i class="bi" :class="showPassword ? 'bi-eye-slash' : 'bi-eye'" aria-hidden="true"></i>
                    </button>
                </div>
                <small class="cp-muted">{{ __('at_least_8_characters', 'At least 8 characters.') }}</small>
            </div>
            <div class="form-group mb-1">
                <label class="form-label" for="cp-confirm">{{ __('confirm_password', 'Confirm password') }}<span class="text-danger">*</span></label>
                <input id="cp-confirm" :type="showPassword ? 'text' : 'password'" class="form-control" v-model="form.password_confirmation"
                    minlength="8" maxlength="191" autocomplete="new-password" required>
                <small class="cp-muted">{{ __('change_password_sessions_hint', 'You stay signed in here; your other sessions are signed out.') }}</small>
            </div>
            <button type="submit" class="d-none" aria-hidden="true" tabindex="-1"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';

export default {
    name: 'ChangePasswordModal',
    data() {
        return { isSaving: false, showPassword: false, form: this.emptyForm() };
    },
    methods: {
        emptyForm() {
            return { current_password: '', password: '', password_confirmation: '' };
        },
        show() {
            this.reset();
            this.$refs.modal.show();
        },
        reset() {
            this.form = this.emptyForm();
            this.showPassword = false;
        },
        save() {
            const f = this.form;
            if (!f.current_password || !f.password) {
                this.showError(__('fill_all_password_fields', 'Fill in all the password fields.'));
                return;
            }
            if (String(f.password).length < 8) {
                this.showError(__('password_must_be_at_least_8_characters', 'The password must be at least 8 characters.'));
                return;
            }
            if (f.password !== f.password_confirmation) {
                this.showError(__('passwords_do_not_match', 'The passwords do not match.'));
                return;
            }
            this.isSaving = true;
            axios.post(this.$sellerApiUrl + '/change_password', f).then(({ data }) => {
                if (data && data.status === 1) {
                    this.showMessage('success', data.message || __('password_changed_successfully', 'Password changed.'));
                    this.$refs.modal.hide();
                } else {
                    this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong!'));
                }
            }).catch(e => {
                this.showError((e.response && e.response.data && e.response.data.message) || e.message);
            }).finally(() => {
                this.isSaving = false;
            });
        },
    },
};
</script>

<style scoped>
.cp-muted {
    color: var(--ui-text-muted);
}

.cp-eye {
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border-strong);
    color: var(--ui-text);
}

.cp-eye:hover,
.cp-eye:focus-visible {
    background: var(--ui-primary-soft);
    color: var(--theme-primary-500);
    border-color: var(--ui-border-strong);
}
</style>
