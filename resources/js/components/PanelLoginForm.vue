<template>
    <div class="auth" :style="{ backgroundImage: 'url(' + $panelLoginBackgroundImg + ')' }">
        <div class="login-wrapper">
            <div class="auth-section">
                <div class="auth-card">
                    <div class="auth-logo">
                        <span class="d-flex align-items-center justify-content-center">
                            <img class="auth-logo-img login-logo-light" v-if="$appLogo != ''" :src="$storageUrl + $appLogo"
                                :alt="__('logo', 'Logo')" />
                            <img class="auth-logo-img login-logo-light" v-else :src="$baseUrl + '/images/logo.png'"
                                :alt="__('logo', 'Logo')" />
                            <img class="auth-logo-img login-logo-dark" v-if="$appDarkLogo" :src="$storageUrl + $appDarkLogo"
                                :alt="__('logo', 'Logo')" />
                        </span>
                    </div>
                    <login-panel-tabs />
                    <h4>{{ __('welcome_back') }}</h4>
                    <p class="auth-subtitle text-primary">{{ subtitle }}</p>
                    <form @submit.prevent="loginCheck()">
                        <div class="form-group position-relative has-icon-left mb-4">
                            <!-- visible text stays the placeholder; the label is for screen readers -->
                            <label :for="uid + '-email'" class="visually-hidden">{{ __('email_address') }}</label>
                            <input :id="uid + '-email'" type="email" name="email" autocomplete="username email"
                                class="form-control form-control-xl" :placeholder="__('email_address')" required
                                v-model="user.email">
                            <div class="form-control-icon" aria-hidden="true">
                                <i class="bi bi-envelope"></i>
                            </div>
                        </div>
                        <div class="form-group position-relative has-icon-left">
                            <label :for="uid + '-password'" class="visually-hidden">{{ __('password') }}</label>
                            <input :id="uid + '-password'" :type="showPassword ? 'text' : 'password'" name="password"
                                autocomplete="current-password" class="form-control form-control-xl"
                                :placeholder="__('password')" required v-model="user.password">
                            <div class="form-control-icon" aria-hidden="true">
                                <i class="bi bi-key"></i>
                            </div>
                            <button type="button" @click="showPassword = !showPassword" class="auth-pw-toggle"
                                :aria-pressed="showPassword ? 'true' : 'false'"
                                :aria-label="showPassword ? __('hide_password', 'Hide password') : __('show_password', 'Show password')">
                                <img :src="showPassword ? $baseUrl + '/images/icons/show_password.svg' : $baseUrl + '/images/icons/hide_password.svg'" alt="" />
                            </button>
                        </div>
                        <div class="auth-forgot text-end">
                            <router-link class="font-bold" to="/forgot-password"><span>{{ __('forgot_password') }}</span></router-link>
                        </div>

                        <button type="submit" class="btn btn-primary btn-block btn-lg shadow-lg mt-5 auth-btn" :disabled="isLoading">
                            {{ __('login') }}
                            <b-spinner v-if="isLoading" small :label="__('loading', 'Loading...')"></b-spinner>
                            <span v-else class="bi bi-arrow-right" aria-hidden="true"></span>
                        </button>

                        <p v-if="registerTo" class="auth-register-line">
                            {{ __('dont_have_an_account', "Don't have an account?") }}
                            <router-link :to="registerTo" class="auth-register-link">{{ __('register') }}</router-link>
                        </p>
                    </form>
                    <div class="auth-copyright">
                        <!-- copyright text comes from the admin's own settings (may hold a link) -->
                        <span v-html="copyrightDetails"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
/**
 * Shared sign-in form of the three panel login pages (admin, seller, delivery boy).
 *
 * Props:
 *   subtitle      text under "Welcome back"
 *   type          login type sent to POST /login (1 admin, 3 seller, 4 delivery boy)
 *   demoEmail     e-mail prefilled in demo mode (password 123456)
 *   homePath      where a successful login goes when no page was remembered (afterLoginPath)
 *   registerTo    route of the panel's registration page ('' = no register line)
 *   resubmitPath  seller / delivery boy: registration form for a rejected request that may be corrected ('' = none)
 *
 * Someone already signed in to this panel is sent to their own dashboard instead of seeing the form.
 */
import LoginPanelTabs from './LoginPanelTabs.vue';
import axios from 'axios';
import Auth from '../Auth.js';
import { afterLoginPath } from '../IntendedUrl.js';

let seq = 0;

export default {
    name: 'PanelLoginForm',
    components: { LoginPanelTabs },
    props: {
        subtitle: { type: String, default: '' },
        type: { type: Number, required: true },
        demoEmail: { type: String, default: '' },
        homePath: { type: String, required: true },
        registerTo: { type: String, default: '' },
        resubmitPath: { type: String, default: '' },
    },
    data() {
        const demo = this.$isDemo === 1 || this.$isDemo === '1';
        return {
            uid: 'login-' + (++seq),
            isLoading: false,
            user: {
                email: demo ? this.demoEmail : '',
                password: demo ? '123456' : '',
                type: this.type,
            },
            showPassword: false,
            copyrightDetails: window.copyrightDetails,
        };
    },
    mounted() {
        if (Auth.user) {
            // role 3 = seller, 4 = delivery boy, else admin: the router then picks the dashboard / details page.
            const roleId = Number(Auth.user.role_id);
            const home = roleId === 3 ? '/seller' : (roleId === 4 ? '/delivery_boy' : '/dashboard');
            this.$router.replace(home).catch(() => { });
        }
        const userTheme = localStorage.getItem('user-theme');
        if (userTheme === 'theme-dark' || userTheme === 'theme-light') {
            document.body.classList.remove('theme-light', 'theme-dark');
            document.body.classList.add(userTheme);
        }
    },
    methods: {
        loginCheck() {
            this.isLoading = true;
            axios.post(this.$apiUrl + '/login', this.user).then(res => {
                this.isLoading = false;
                const data = res.data;
                if (data.status === 1) {
                    Auth.login(data.data.access_token, data.data.user);
                    this.$router.push(afterLoginPath(data.data.user, this.homePath));
                } else if (this.resubmitPath && data.data && data.data.resubmit_mode && data.data.user) {
                    // Rejected, but may correct and resubmit: signed in to the registration form only.
                    Auth.login(null, data.data.user);
                    this.$router.push(this.resubmitPath);
                } else {
                    this.showError(data.message);
                }
            }).catch(error => {
                this.isLoading = false;
                if (error.response && error.response.data && error.response.data.message) {
                    this.showError(error.response.data.message);
                } else if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        },
    },
};
</script>

<style>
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
