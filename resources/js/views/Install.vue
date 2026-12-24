<template>
    <!-- The page never scrolls: the card is sized to the viewport, only its middle (step content)
         scrolls when it has to, so the Back / Next buttons are always on screen. -->
    <div class="install-page" :style="{ backgroundImage: 'url('+ $baseUrl + '/images/panel_login_background_img.jpg' + ')' }">
        <div class="install-card">
            <header class="install-head">
                <div class="install-head-text">
                    <p class="install-eyebrow">{{ __('emarket_setup', 'eMarket setup') }}</p>
                    <h1 class="install-title">{{ stepTitles[activeStep] }}</h1>
                </div>
                <span class="install-count">{{ __('step_x_of_y', 'Step :current of :total').replace(':current', activeStep + 1).replace(':total', stepTitles.length) }}</span>
            </header>

            <form-wizard @on-complete="onComplete"
                         @on-loading="setLoading"
                         @on-validate="handleValidation"
                         @on-error="handleErrorMessage"
                         @on-change="onStepChange"
                         shape="circle"
                         step-size="xs"
                         color="var(--theme-primary-500)"
                         error-color="var(--theme-error-500)"
                         :back-button-text="__('back', 'Back')"
                         :next-button-text="__('next', 'Next')"
                         :finish-button-text="__('go_to_login', 'Go to Login')"
                         title=""
                         subtitle="">

                <!--Welcome-->
                <tab-content :title="__('Welcome', 'Welcome')">
                    <div class="install-welcome">
                        <p class="install-emoji">🙌</p>
                        <p class="install-lead">{{ __('install_thank_you_for_choosing', 'Thank you for choosing the eMarket script from WRTeam.') }}</p>
                        <p class="install-muted">{{ __('install_wizard_intro', 'This quick setup wizard will configure your new website. It takes about 3-5 minutes.') }}</p>

                        <ul class="install-checklist">
                            <li><i class="fa fa-fw fa-key"></i><span>{{ __('your_envato_purchase_code', 'Your Envato purchase code') }}</span></li>
                            <li><i class="fa fa-fw fa-database"></i><span>{{ __('mysql_database_name_username_password', 'MySQL database name, username and password') }}</span></li>
                            <li><i class="fa fa-fw fa-user-shield"></i><span>{{ __('email_password_for_admin_account', 'An email and password for the admin account') }}</span></li>
                        </ul>
                    </div>
                </tab-content>

                <!-- Requirements-->
                <tab-content :title="__('requirements', 'Requirements')" :before-change="validateAsync">
                    <div class="install-summary" :class="requirementsLoaded ? (requirementsOk ? 'is-ok' : 'is-bad') : ''">
                        <i class="fa fa-fw" :class="requirementsLoaded ? (requirementsOk ? 'fa-check-circle' : 'fa-exclamation-circle') : 'fa-spinner fa-spin'"></i>
                        <span v-if="!requirementsLoaded">{{ __('checking_your_server', 'Checking your server…') }}</span>
                        <span v-else-if="requirementsOk">{{ __('server_meets_all_requirements', 'Your server meets all requirements.') }}</span>
                        <span v-else>{{ __('some_requirements_missing', 'Some requirements are missing. Fix the items marked in red, then try again.') }}</span>
                    </div>

                    <h6 class="install-section-title">{{ __('php_and_extensions', 'PHP & extensions') }}</h6>
                    <div class="install-status-grid">
                        <div v-for="item in requirementItems" :key="item.label" class="install-status" :class="{ 'is-bad': !item.ok }">
                            <span class="install-status-label">{{ item.label }}</span>
                            <span class="install-status-value">
                                <small v-if="item.value">{{ item.value }}</small>
                                <i class="fa fa-fw" :class="item.ok ? 'fa-check-circle' : 'fa-times-circle'"></i>
                            </span>
                        </div>
                    </div>

                    <h6 class="install-section-title">{{ __('permissions', 'Permissions') }}</h6>
                    <div class="install-status-grid">
                        <div v-for="item in permissionItems" :key="item.label" class="install-status" :class="{ 'is-bad': !item.ok }">
                            <span class="install-status-label">{{ item.label }}</span>
                            <span class="install-status-value">
                                <small v-if="item.value">{{ item.value }}</small>
                                <i class="fa fa-fw" :class="item.ok ? 'fa-check-circle' : 'fa-times-circle'"></i>
                            </span>
                        </div>
                    </div>
                </tab-content>

                <tab-content :title="__('purchase_code', 'Purchase Code')" :before-change="purchaseCode">
                    <div class="install-narrow">
                        <p class="install-muted">{{ __('install_purchase_code_help', 'Enter your purchase code to register this website. The database is set up in the next step.') }}</p>
                        <div class="form-group mb-2">
                            <label class="form-label" for="purchase_code">{{ __('purchase_code', 'Purchase Code') }}<span class="text-danger text-xs">*</span></label>
                            <input type="text" v-model="purchase_code" id="purchase_code" class="form-control" :placeholder="__('example_purchase_code', 'e.g. 1a2b3c4d-1234-5678-9abc-1a2b3c4d5e6f')" autocomplete="off" />
                        </div>
                        <a class="install-help" href="https://help.market.envato.com/hc/en-us/articles/202822600-Where-Is-My-Purchase-Code" target="_blank" rel="noopener">
                            <i class="fa fa-fw fa-question-circle"></i>{{ __('where_find_purchase_code', 'Where do I find my purchase code?') }}
                        </a>
                    </div>
                </tab-content>

                <tab-content :title="__('database', 'Database')" :before-change="onCreateDatabase">
                    <form class="install-form" @submit.prevent>
                        <p class="install-muted">{{ __('install_database_help', 'Enter your database connection details. If you are not sure about these, contact your host.') }}</p>

                        <div class="install-grid">
                            <div class="install-field">
                                <label class="form-label" for="database_host">{{ __('database_host', 'Database Host') }}<span class="text-danger text-xs">*</span></label>
                                <input type="text" :placeholder="__('database_host', 'Database Host')" v-model="database.database_host" id="database_host" class="form-control" required />
                            </div>
                            <div class="install-field">
                                <label class="form-label" for="database_port">{{ __('database_port', 'Database Port') }}<span class="text-danger text-xs">*</span></label>
                                <input type="text" inputmode="numeric" :placeholder="__('database_port', 'Database Port')" v-model="database.database_port" id="database_port" class="form-control" required />
                            </div>
                            <div class="install-field">
                                <label class="form-label" for="database_name">{{ __('database_name', 'Database Name') }}<span class="text-danger text-xs">*</span></label>
                                <input type="text" :placeholder="__('database_name', 'Database Name')" v-model="database.database_name" id="database_name" class="form-control" required />
                            </div>
                            <div class="install-field">
                                <label class="form-label" for="database_username">{{ __('database_username', 'Database Username') }}<span class="text-danger text-xs">*</span></label>
                                <input type="text" :placeholder="__('database_username', 'Database Username')" v-model="database.database_username" id="database_username" class="form-control" required />
                            </div>
                            <div class="install-field install-field-full">
                                <label class="form-label" for="database_password">{{ __('database_password', 'Database Password') }}</label>
                                <input type="password" :placeholder="__('database_password', 'Database Password')" v-model="database.database_password" id="database_password" class="form-control" autocomplete="off" />
                            </div>
                        </div>

                        <h6 class="install-section-title">{{ __('admin_account', 'Admin account') }}</h6>
                        <div class="install-grid install-grid-admin">
                            <div class="install-field">
                                <label class="form-label" for="admin_email">{{ __('admin_email', 'Admin Email') }}<span class="text-danger text-xs">*</span></label>
                                <input type="email" :placeholder="__('admin_email', 'Admin Email')" v-model="database.admin_email" id="admin_email" class="form-control" required />
                            </div>
                            <div class="install-field">
                                <label class="form-label" for="admin_password">{{ __('admin_password', 'Admin Password') }}<span class="text-danger text-xs">*</span></label>
                                <div class="input-group">
                                    <input :type="showAdminPassword ? 'text' : 'password'" :placeholder="__('min_6_characters', 'Min. 6 characters')" v-model="database.admin_password" name="admin_password" id="admin_password" class="form-control" required autocomplete="new-password">
                                    <button type="button" v-on:click="showAdminPassword = !showAdminPassword" class="btn btn-outline-secondary pw-toggle-btn" :aria-label="showAdminPassword ? __('hide_password', 'Hide password') : __('show_password', 'Show password')">
                                        <img v-if="showAdminPassword" :src="$baseUrl + '/images/icons/show_password.svg'" alt="" />
                                        <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'" alt="" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </tab-content>

                <tab-content :title="__('finish', 'Finish')" :before-change="finish">
                    <div class="install-finish">
                        <i class="fa fa-check-circle text-success install-finish-icon"></i>
                        <h2 class="install-finish-title">{{ __('congratulations', 'Congratulations!') }}</h2>
                        <p>{{ __('install_website_ready', 'Your website is ready. Log in to your admin dashboard to change settings and replace the default content.') }}</p>
                        <p>{{ __('install_happy_with_script', 'If you are happy with this script, please') }} <a href="https://codecanyon.net/item/egrocer-online-grocery-store-ecommerce-marketplace-flutter-full-app-with-admin-panel/reviews/41423150" target="_blank" rel="noopener">{{ __('leave_5_star_rating', 'leave a 5-star rating') }}</a>.</p>
                        <small class="install-muted">{{ __('install_link_removed', 'For security reasons, the install link is removed automatically.') }}</small>
                    </div>
                </tab-content>

                <div class="loader" v-if="loadingWizard"></div>
                <div v-if="errorMsg" class="install-error" role="alert">
                    <i class="fa fa-fw fa-exclamation-circle"></i><span>{{ errorMsg }}</span>
                </div>
            </form-wizard>
        </div>
    </div>
</template>
<script>
import axios from 'axios';
import {FormWizard, TabContent} from 'vue3-form-wizard'
import 'vue3-form-wizard/dist/vue3-form-wizard.css'

export default {
    components: {
        FormWizard,
        TabContent
    },
    data: function () {
        return {
            loadingWizard: false,
            errorMsg: null,
            count: 0,
            activeStep: 0,
            stepTitles: [__('Welcome', 'Welcome'), __('server_requirements', 'Server requirements'), __('purchase_code', 'Purchase code'), __('database_and_admin', 'Database & admin'), __('all_done', 'All done')],

            phpSupportInfo: [],
            requirements: [],
            permissions: [],

            database:{
                database_host:'127.0.0.1',
                database_port:3306,
                database_name:'',
                database_username:'root',
                database_password:'',
                admin_email:'',
                admin_password:'',
            },
            showAdminPassword: false,
            purchase_code:''
        };
    },
    computed: {
        requirementsLoaded() {
            return !!(this.phpSupportInfo && this.phpSupportInfo['current']);
        },
        requirementItems() {
            if (!this.requirementsLoaded) return [];
            const items = [{
                label: 'PHP >= ' + this.phpSupportInfo['minimum'],
                value: this.phpSupportInfo['current'],
                ok: !!this.phpSupportInfo['supported'],
            }];
            const groups = (this.requirements && this.requirements['requirements']) || {};
            Object.keys(groups).forEach(type => {
                Object.keys(groups[type]).forEach(extension => {
                    items.push({ label: extension, value: '', ok: !!groups[type][extension] });
                });
            });
            return items;
        },
        permissionItems() {
            const list = (this.permissions && this.permissions['permissions']) || [];
            return list.map(p => p['folder'] === '.env'
                ? { label: '.env', value: p['permission'] ? __('writable', 'writable') : __('not_writable', 'not writable'), ok: !!p['permission'] }
                : { label: p['folder'], value: p['permission'], ok: !!p['isSet'] });
        },
        requirementsOk() {
            return this.requirementsLoaded
                && this.requirementItems.every(i => i.ok)
                && this.permissionItems.every(i => i.ok);
        },
    },
    mounted() {
        if (this.loggedUser) {
            this.$router.push('/dashboard');
        }
    },
    created: function () {
        this.getRequirements();
    },
    methods: {
        getRequirements: function () {
            let vm = this;
            axios.get(this.$apiUrl + '/install/requirements').then((response) => {
                this.isLoading = false
                var data = response.data.data;

                this.phpSupportInfo = data.phpSupportInfo;
                this.requirements = data.requirements;
                this.permissions = data.permissions;

            }).catch(error => {
                vm.isLoading = false;
                if (error?.request?.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        },
        onComplete: function () {

        },
        onStepChange: function (prevIndex, nextIndex) {
            this.activeStep = nextIndex;
            this.errorMsg = null;
        },
        setLoading: function (value) {
            this.loadingWizard = value
        },
        handleValidation: function (isValid, tabIndex) {
        },
        handleErrorMessage: function (errorMsg) {
            this.errorMsg = errorMsg
        },
        validateAsync: function () {
            return new Promise((resolve, reject) => {
                if(this.requirements['errors']===true || !this.phpSupportInfo['supported'] || this.permissions['errors']===true || this.permissions['permissions'][0]['permission'] === false){
                    this.count++
                    reject(__('install_check_requirements_error', 'Please Check the requirements and Try again after fixing it.'))
                } else {
                    this.count = 0
                    resolve(true)
                }
            });
        },

        onCreateDatabase: function () {

            return new Promise((resolve, reject) => {
                axios.post(this.$apiUrl + '/install/database', this.database).then((response) => {
                    var data = response.data;
                    if(data.status){
                        this.count = 0
                        resolve(true)
                    }else{
                        this.count++
                        reject(data.message);
                    }
                }).catch(error => {
                    this.count++
                    reject(error.toString())
                });

            });


        },

        purchaseCode: function () {

            return new Promise((resolve, reject) => {
                // Domain comes from the browser: the current URL up to the /install route (keeps any sub-folder).
                let domain = window.location.origin + window.location.pathname.replace(/\/install\/?$/, '');
                let data = { 'purchase_code':this.purchase_code, 'domain':domain};
                axios.post(this.$apiUrl + '/install/purchase_code',data).then((response) => {
                    var data = response.data;
                    if(data.status){
                        this.count = 0
                        resolve(true)
                    }else{
                        this.count++
                        reject(data.message);
                    }
                }).catch(error => {
                    this.count++
                    reject(error.toString())
                });

            });


        },

        finish: function () {
            // Full page load straight to the login page. The old code reloaded the current URL
            // (/install): by now the app counts as installed, so the router sends /install to /404.
            window.location.href = this.$baseUrl + '/login';
        },
    }
}
</script>

<!-- Not scoped: vue3-form-wizard renders its own elements (nav, tab body, footer), which scoped styles
     cannot reach. Everything is namespaced under .install-page. -->
<style>
/* ---------- Page & card: fit the viewport, never scroll the page ---------- */
.install-page {
    --install-gap: 24px;
    height: 100vh;
    height: 100dvh;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    padding: var(--install-gap) 8%;
    background-size: cover;
    background-position: center;
    background-color: var(--ui-surface-muted);
}

.install-card {
    width: 100%;
    max-width: 680px;
    height: calc(100vh - 2 * var(--install-gap));
    height: calc(100dvh - 2 * var(--install-gap));
    max-height: 720px;
    display: flex;
    flex-direction: column;
    padding: 22px 28px 0;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: 20px;
    box-shadow: 0 24px 60px color-mix(in srgb, var(--theme-neutral-950) 14%, transparent);
    overflow: hidden;
}

/* ---------- Header ---------- */
.install-head {
    flex: none;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}

.install-eyebrow {
    margin: 0 0 2px;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--theme-primary-500);
}

.install-title {
    margin: 0;
    font-size: 22px;
    font-weight: 700;
    line-height: 1.25;
    color: var(--ui-heading, var(--ui-text));
}

.install-count {
    flex: none;
    margin-top: 2px;
    padding: 4px 10px;
    font-size: 12px;
    font-weight: 600;
    color: var(--ui-text-muted);
    background: var(--ui-surface-muted);
    border-radius: 999px;
    white-space: nowrap;
}

/* ---------- Wizard skeleton: nav (fixed) / body (scrolls) / footer (fixed) ---------- */
.install-page .vue-form-wizard {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
    padding-bottom: 0;
}

.install-page .vue-form-wizard .wizard-navigation {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
}

.install-page .vue-form-wizard .wizard-navigation .wizard-progress-with-circle {
    flex: none;
    top: 16px;
    height: 3px;
    margin: 0 10%;
    background: var(--ui-border);
    border-radius: 3px;
}

.install-page .vue-form-wizard .wizard-nav-pills {
    flex: none;
    flex-wrap: nowrap;
}

.install-page .vue-form-wizard .wizard-nav-pills > li,
.install-page .vue-form-wizard .wizard-nav-pills > li > a {
    flex: 1 1 0;
    min-width: 0;
}

.install-page .vue-form-wizard .wizard-icon-circle {
    width: 32px !important;
    height: 32px !important;
    border-width: 2px;
    font-size: 13px !important;
}

.install-page .vue-form-wizard .wizard-nav-pills > li.active > a .wizard-icon {
    font-size: 13px !important;
}

.install-page .vue-form-wizard .wizard-icon {
    font-style: normal;
    font-weight: 700;
}

.install-page .vue-form-wizard .stepTitle {
    display: block;
    margin-top: 6px;
    font-size: 12px;
    font-weight: 500;
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
    color: var(--ui-text-muted);
}

.install-page .vue-form-wizard .stepTitle.active {
    color: var(--ui-text);
    font-weight: 600;
}

.install-page .vue-form-wizard .wizard-icon-circle:not(.checked) {
    background-color: var(--ui-surface-muted) !important;
}

.install-page .vue-form-wizard .wizard-icon-circle:not(.checked) .wizard-icon {
    color: var(--ui-text-muted) !important;
}

.install-page .vue-form-wizard .wizard-tab-content {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 18px 4px 12px;
    margin: 0 -4px;
}

.install-page .vue-form-wizard .wizard-card-footer {
    flex: none;
    padding: 14px 0 18px;
    border-top: 1px solid var(--ui-border);
    background: var(--ui-surface);
}

.install-page .vue-form-wizard .wizard-card-footer .wizard-footer-right {
    margin-left: auto;
    justify-content: flex-end;
}

.install-page .vue-form-wizard .wizard-btn {
    min-width: 120px;
    height: 42px;
    padding: 0 20px;
    border-radius: 10px;
    font-size: 14px;
}

/* ---------- Shared step content ---------- */
.install-muted {
    color: var(--ui-text-muted);
    font-size: 14px;
    margin-bottom: 14px;
}

.install-section-title {
    margin: 16px 0 8px;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--ui-text-muted);
}

.install-page .form-label {
    margin-bottom: 4px;
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-text);
}

.install-page .form-control {
    height: 42px;
    min-height: 42px;
    font-size: 14px;
    border-radius: 10px;
    background: var(--ui-surface);
}

.install-page .input-group > .form-control {
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}

.install-page .pw-toggle-btn {
    height: 42px;
    border-top-right-radius: 10px;
    border-bottom-right-radius: 10px;
    border-color: var(--ui-border);
}

.install-error {
    position: sticky;
    bottom: 0;
    display: flex;
    align-items: flex-start;
    gap: 6px;
    margin-top: 14px;
    padding: 10px 12px;
    font-size: 13px;
    font-weight: 600;
    color: var(--theme-error-500);
    background: color-mix(in srgb, var(--theme-error-500) 10%, var(--ui-surface));
    border: 1px solid color-mix(in srgb, var(--theme-error-500) 30%, transparent);
    border-radius: 10px;
}

.install-error i {
    margin-top: 2px;
}

/* ---------- Welcome ---------- */
.install-welcome {
    text-align: center;
    max-width: 460px;
    margin: 0 auto;
}

.install-emoji {
    font-size: 40px;
    line-height: 1;
    margin: 4px 0 12px;
}

.install-lead {
    font-size: 16px;
    font-weight: 600;
    color: var(--ui-text);
    margin-bottom: 6px;
}

.install-checklist {
    list-style: none;
    padding: 0;
    margin: 0;
    text-align: left;
    border: 1px solid var(--ui-border);
    border-radius: 12px;
    overflow: hidden;
}

.install-checklist li {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    font-size: 14px;
    color: var(--ui-text);
}

.install-checklist li + li {
    border-top: 1px solid var(--ui-border);
}

.install-checklist i {
    color: var(--theme-primary-500);
}

/* ---------- Requirements ---------- */
.install-summary {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 12px;
    font-size: 14px;
    font-weight: 600;
    border-radius: 10px;
    color: var(--ui-text-muted);
    background: var(--ui-surface-muted);
}

.install-summary.is-ok {
    color: var(--theme-success-600, #198754);
    background: color-mix(in srgb, var(--theme-success-500, #198754) 10%, var(--ui-surface));
}

.install-summary.is-bad {
    color: var(--theme-error-500);
    background: color-mix(in srgb, var(--theme-error-500) 10%, var(--ui-surface));
}

.install-status-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}

.install-status {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    min-width: 0;
    padding: 8px 10px;
    font-size: 13px;
    color: var(--ui-text);
    border: 1px solid var(--ui-border);
    border-radius: 10px;
}

.install-status-label {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.install-status-value {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: var(--theme-success-500, #198754);
}

.install-status-value small {
    color: var(--ui-text-muted);
    font-weight: 600;
}

.install-status.is-bad {
    color: var(--theme-error-500);
    border-color: color-mix(in srgb, var(--theme-error-500) 40%, transparent);
    background: color-mix(in srgb, var(--theme-error-500) 6%, var(--ui-surface));
}

.install-status.is-bad .install-status-value {
    color: var(--theme-error-500);
}

/* ---------- Purchase code ---------- */
.install-narrow {
    max-width: 480px;
    margin: 12px auto 0;
}

.install-help {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 13px;
    color: var(--theme-primary-500);
}

/* ---------- Database ---------- */
.install-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 14px;
}

.install-field-full {
    grid-column: 1 / -1;
}

.install-form .install-muted {
    margin-bottom: 12px;
}

/* ---------- Finish ---------- */
.install-finish {
    text-align: center;
    max-width: 480px;
    margin: 0 auto;
}

.install-finish-icon {
    font-size: 56px;
    margin: 4px 0 10px;
}

.install-finish-title {
    font-size: 24px;
    font-weight: 700;
    color: var(--theme-success-600, #198754);
    margin-bottom: 8px;
}

.install-finish p {
    font-size: 14px;
    color: var(--ui-text);
}

.install-finish a {
    color: var(--theme-primary-500);
    font-weight: 600;
}

/* ---------- Dark theme ---------- */
body.theme-dark .install-card {
    background: var(--theme-neutral-800);
    border-color: var(--theme-neutral-700);
}

body.theme-dark .install-page .vue-form-wizard .wizard-card-footer {
    background: var(--theme-neutral-800);
}

/* ---------- Responsive ---------- */
@media (max-width: 991.98px) {
    .install-page {
        justify-content: center;
        padding: var(--install-gap) 24px;
    }
}

/* Short laptop screens: tighter vertical rhythm */
@media (max-height: 720px) {
    .install-page { --install-gap: 16px; }
    .install-card { padding-top: 16px; }
    .install-head { margin-bottom: 10px; }
    .install-title { font-size: 20px; }
    .install-page .vue-form-wizard .wizard-tab-content { padding-top: 14px; }
    .install-section-title { margin-top: 12px; }
    .install-page .form-control,
    .install-page .pw-toggle-btn { height: 40px; min-height: 40px; }
    .install-page .vue-form-wizard .wizard-card-footer { padding: 12px 0 14px; }
    .install-page .vue-form-wizard .wizard-btn { height: 40px; }
}

@media (max-width: 767.98px) {
    .install-status-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

/* Phones: full-screen card, numbers only in the stepper (the header names the step) */
@media (max-width: 575.98px) {
    .install-page {
        padding: 0;
        --install-gap: 0px;
    }

    .install-card {
        max-width: none;
        max-height: none;
        border: 0;
        border-radius: 0;
        box-shadow: none;
        padding: 16px 16px 0;
    }

    .install-title { font-size: 19px; }

    .install-page .vue-form-wizard .stepTitle { display: none; }

    .install-page .vue-form-wizard .wizard-tab-content { padding-top: 14px; }

    /* Host + port share a row; everything else is full width */
    .install-grid { grid-template-columns: minmax(0, 1fr) 110px; gap: 10px; }
    .install-grid > .install-field:nth-child(n+3),
    .install-grid-admin > .install-field { grid-column: 1 / -1; }

    .install-page .vue-form-wizard .wizard-card-footer {
        flex-direction: row;
        padding: 12px 0 calc(12px + env(safe-area-inset-bottom));
    }

    .install-page .vue-form-wizard .wizard-card-footer .wizard-footer-left,
    .install-page .vue-form-wizard .wizard-card-footer .wizard-footer-right {
        flex: 1;
    }

    .install-page .vue-form-wizard .wizard-card-footer .wizard-footer-left:empty {
        flex: 0;
    }

    /* Buttons are wrapped in a <span role="button"> by the library: stretch it too */
    .install-page .vue-form-wizard .wizard-card-footer .wizard-footer-left > span,
    .install-page .vue-form-wizard .wizard-card-footer .wizard-footer-right > span {
        flex: 1;
        display: flex;
    }

    .install-page .vue-form-wizard .wizard-btn {
        width: 100%;
        min-width: 0;
    }

    .install-page .vue-form-wizard .wizard-card-footer button.wizard-btn { margin-top: 0 !important; }
}
</style>
