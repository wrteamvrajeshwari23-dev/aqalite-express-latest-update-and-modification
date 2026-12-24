<template>
    <div class="auth" :style="{ backgroundImage: 'url('+ $panelLoginBackgroundImg + ')' }">
        <div class="login-wrapper">
            <div class="auth-section">

                <div class="auth-card">
                    <div class="auth-logo">
                        <a href="javascript:void(0)" class="d-flex align-items-center justify-content-center">
                            <img class="auth-logo-img login-logo-light" v-if="$appLogo != ''" :src="$storageUrl + $appLogo" :alt="__('logo', 'Logo')" />
                            <img class="auth-logo-img login-logo-light" v-else :src="$baseUrl + '/images/logo.png'" :alt="__('logo', 'Logo')" />
                            <img class="auth-logo-img login-logo-dark" v-if="$appDarkLogo" :src="$storageUrl + $appDarkLogo" :alt="__('logo', 'Logo')" />
                        </a>
                    </div>

                    <h4>{{ __('reset_your_password_here') }}</h4>

                    <form class="mt-4" @submit.prevent="resetPassword()">
                        <div class="form-group position-relative has-icon-left">
                            <input :type="showPassword ? 'text' : 'password'" class="form-control form-control-xl" :placeholder="__('new_password')" v-model="user.password" required>
                            <div class="form-control-icon"><i class="bi bi-key"></i></div>
                            <button type="button" v-on:click="showPassword = !showPassword" class="auth-pw-toggle">
                                <img :src="showPassword ? $baseUrl + '/images/icons/show_password.svg' : $baseUrl + '/images/icons/hide_password.svg'" :alt="__('toggle_password', 'Toggle password')" />
                            </button>
                        </div>
                        <div class="form-group position-relative has-icon-left">
                            <input :type="showPasswordConfirmation ? 'text' : 'password'" class="form-control form-control-xl" :placeholder="__('confirm_new_password')" v-model="user.password_confirmation" required>
                            <div class="form-control-icon"><i class="bi bi-key"></i></div>
                            <button type="button" v-on:click="showPasswordConfirmation = !showPasswordConfirmation" class="auth-pw-toggle">
                                <img :src="showPasswordConfirmation ? $baseUrl + '/images/icons/show_password.svg' : $baseUrl + '/images/icons/hide_password.svg'" :alt="__('toggle_password', 'Toggle password')" />
                            </button>
                        </div>
                        <button class="btn btn-primary btn-block btn-lg shadow-lg mt-5 auth-btn" :disabled="isLoading">
                            {{ __('reset_password') }}
                            <b-spinner v-if="isLoading" small :label="__('loading', 'Loading...')"></b-spinner>
                        </button>
                    </form>

                    <div class="auth-copyright">
                        <a href="javascript:void(0)" class="text-primary font-weight-normal"> @ {{ new Date().getFullYear() }} {{$appName}}. {{ __('all_right_reserved', 'All Right Reserved') }}</a>
                    </div>

                </div>
            </div>
        </div>
    </div>
</template>
<script>
import axios from 'axios';
import Auth from '../Auth.js';

export default {
    data: function () {
        return {
            isLoading: false,
            showPassword: false,
            showPasswordConfirmation: false,
            user: {
                password: '',
                password_confirmation: '',
                token: '',
            },
            loggedUser: Auth.user
        };
    },
    mounted() {
        if (this.loggedUser) {
            this.$router.push('/dashboard');
        }
    },
    methods: {

        resetPassword: function () {
            this.user.token = this.$route.query.token;
            let vm = this;
            this.isLoading = true;
            let url = this.$apiUrl + '/reset-password';
            axios.post(url, this.user).then(res => {
                vm.isLoading = false;
                let data = res.data;
                if (data.status === 1) {

                    vm.showSuccess(data.message);
                    setTimeout(()=>{
                        this.$router.push('/login');
                    },1000);

                } else {
                    vm.showError(data.message);
                }
            }).catch(error => {
                vm.isLoading = false;
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                }else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
            });
        }
    }
}
</script>
<style scoped>
.login-logo-dark {
    display: none;
}
body.theme-dark .login-logo-light {
    display: none;
}
body.theme-dark .login-logo-dark {
    display: block;
}
</style>
