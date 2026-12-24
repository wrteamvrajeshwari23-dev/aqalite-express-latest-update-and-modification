<template>
    <div class="auth" :style="{ backgroundImage: 'url(' + $panelLoginBackgroundImg + ')' }">
        <div class="login-wrapper">
            <div class="detail-card">
                <div class="auth-logo">
                    <a href="javascript:void(0)" class="d-flex align-items-center justify-content-center">
                        <img class="auth-logo-img login-logo-light" v-if="$appLogo != ''" :src="$storageUrl + $appLogo" :alt="__('logo', 'Logo')" />
                        <img class="auth-logo-img login-logo-light" v-else :src="$baseUrl + '/images/logo.png'" :alt="__('logo', 'Logo')" />
                        <img class="auth-logo-img login-logo-dark" v-if="$appDarkLogo" :src="$storageUrl + $appDarkLogo" :alt="__('logo', 'Logo')" />
                    </a>
                </div>
                <!-- Back to login + where you are (replaces the small centred breadcrumb) -->
                <div class="register-topbar" v-if="!isDetails">
                    <router-link :to="{ name: 'seller_login' }" class="register-back">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i>
                        <span>{{ __('back_to_login') }}</span>
                    </router-link>
                    <nav :aria-label="__('breadcrumb', 'Breadcrumb')">
                        <ol class="register-trail">
                            <li><router-link :to="{ name: 'seller_login' }">{{ __('login') }}</router-link></li>
                            <li aria-hidden="true"><i class="fas fa-chevron-right"></i></li>
                            <li aria-current="page">{{ __('seller_complete_profile') }}</li>
                        </ol>
                    </nav>
                </div>
                <h4>{{ __('seller_complete_profile') }}</h4>
                <p class="auth-subtitle text-primary">{{ __('please_complete_the_form_to_complete_your_registration') }}</p>
                <!-- Details / resubmission (signed in): "Your request needs changes" + latest reason + logout -->
                <resubmission-notice v-if="isDetails" :review="review" @logout="logout" />
                <!-- Registration closed until the admin adds cities and categories -->
                <div class="register-blocked" v-if="registrationBlocked" role="alert">
                    <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                    <div>
                        <strong>{{ tr('seller_registration_closed', 'Seller registration is not open yet') }}</strong>
                        <p v-for="reason in blockedReasons" :key="reason">{{ reason }}</p>
                        <div class="register-contact" v-if="$supportEmail || $supportNumber">
                            <span v-if="$supportEmail"><i class="far fa-envelope" aria-hidden="true"></i> {{ $supportEmail }}</span>
                            <span v-if="$supportNumber"><i class="fas fa-phone-alt" aria-hidden="true"></i> {{ $supportNumber }}</span>
                        </div>
                    </div>
                </div>
                <div class="register-draft" v-if="draftRestored && !isDetails" role="status">
                    <span><i class="fas fa-history" aria-hidden="true"></i>{{ tr('register_draft_restored', 'We restored what you entered in the last 5 minutes. Passwords and files are not saved.') }}</span>
                    <button type="button" @click="discardDraft">{{ tr('clear_form', 'Clear form') }}</button>
                </div>
                <form ref="my-form" @submit.prevent="sellerRegister" novalidate>
                    <div class="row">
                        <div class="content">
                            <div class="card-body">

                                <div class="register-section">
                                <h6 class="register-section-title">{{ __('seller_information') }}</h6>
                                <div class="row g-4">
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('name') }} <i class="text-danger">*</i></label>
                                            <input type="text" class="form-control py-2" v-model="name"
                                                :placeholder="__('enter_name')">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('email') }} <i class="text-danger">*</i></label>
                                            <input type="email" class="form-control py-2" v-model="email"
                                                :placeholder="__('email')">
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('mobile') }} <i class="text-danger">*</i></label>
                                            <input type="text" class="form-control py-2" v-model="mobile"
                                                :placeholder="__('mobile')" inputmode="numeric"
                                                @input="validateMobileNumber">
                                            <span v-if="mobilevalidationError" class="error small text-danger">{{ mobilevalidationError
                                                }}</span>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('password') }} <i v-if="!id" class="text-danger">*</i></label>
                                            <small v-if="isDetails" class="text-muted d-block mb-1">{{ __('leave_empty_to_keep_current_password', 'Leave empty to keep your current password.') }}</small>
                                            <div class="input-group">
                                                <input :type="showPassword ? 'text' : 'password'" class="form-control py-2"
                                                    v-model="password" :placeholder="__('password')">
                                                <button type="button" v-on:click="showPassword = !showPassword"
                                                    class="btn btn-outline-secondary pw-toggle-btn">
                                                    <img v-if="showPassword" :src="$baseUrl + '/images/icons/show_password.svg'" :alt="__('toggle_password')" />
                                                    <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'" :alt="__('toggle_password')" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('confirm_password') }} <i v-if="!id" class="text-danger">*</i></label>
                                            <div class="input-group">
                                                <input :type="showConfirmPassword ? 'text' : 'password'"
                                                    class="form-control py-2" v-model="confirm_password"
                                                    :placeholder="__('confirm_password')">
                                                <button type="button"
                                                    v-on:click="showConfirmPassword = !showConfirmPassword"
                                                    class="btn btn-outline-secondary pw-toggle-btn">
                                                    <img v-if="showConfirmPassword" :src="$baseUrl + '/images/icons/show_password.svg'" :alt="__('toggle_password')" />
                                                    <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'" :alt="__('toggle_password')" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6" v-if="isDetails">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('current_password') }}</label>
                                            <small class="text-muted d-block mb-1">{{ __('current_password_needed_to_change_email_or_password', 'Needed only to change your email or password.') }}</small>
                                            <input type="password" class="form-control py-2" v-model="current_password"
                                                autocomplete="current-password" :placeholder="__('current_password')">
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('select_module') }} <i class="text-danger">*</i></label>
                                            <AppSelect v-model="module_id" :options="modules || []" :placeholder="__('select_module')" />
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="form-label" id="register_category_access_label">{{ tr('category_access', 'Category access') }}</label>
                                            <segmented-control v-model="category_access" labelledby="register_category_access_label"
                                                :options="categoryAccessOptions" @change="categoryAccessTouched = true" />
                                            <small class="text-muted d-block mt-1">{{ category_access === 'all'
                                                ? tr('category_access_all_note', 'Gets every category of the module, including new ones.')
                                                : tr('category_access_selected_note', 'Only the categories chosen here, with all their sub-categories.') }}</small>
                                        </div>
                                    </div>

                                    <!-- The list is shown (and required) only for "Selected categories" -->
                                    <div class="col-md-6 categories-field" v-if="category_access !== 'all'">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('categories') }} <i class="text-danger">*</i></label>
                                            <AppSelect v-model="categories_ids" multiple :placeholder="__('select_categories')"
                                                :options="categories_options" label-key="text" />
                                        </div>
                                    </div>
                                </div>
                                </div>
                                <div class="register-section">
                                <h6 class="register-section-title">{{ __('store_information') }}</h6>
                                <div class="row g-4">
                                    <div class="col-md-4">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('store_name') }} <i class="text-danger">*</i></label>
                                            <input type="text" class="form-control py-2" v-model="store_name" required
                                                :placeholder="__('store_name')">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group mb-0">
                                            <label class="form-label" for="city_name">{{ __('select_or_search_city') }} <i
                                                    class="text-danger">*</i></label>
                                            <AppSelect id="city_name" v-model="city_id" multiple :options="cities || []"
                                                :placeholder="__('select_cities')">
                                                <template #option="{ option }">{{ option.formatted_address || option.name }}</template>
                                            </AppSelect>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-4 mt-2">
                                    <div class="col-md-8">
                                        <div class="form-group mb-0">
                                            <label class="form-label d-block">{{ __('who_delivers_my_orders', 'Who Delivers My Orders?') }}</label>
                                            <p class="text-muted small mb-2">
                                                {{ __('delivery_source_admin_only_choose_carefully', 'This can only be changed later by an admin, not by you - choose carefully.') }}
                                            </p>
                                            <segmented-control v-model="delivery_boy_source"
                                                :label="__('who_delivers_my_orders', 'Who Delivers My Orders?')"
                                                :options="[
                                                    { value: 'shared', label: __('admins_delivery_boys', 'Admin\'s Delivery Boys'), icon: 'bi bi-people' },
                                                    { value: 'own', label: __('my_own_delivery_boys', 'My Own Delivery Boys'), icon: 'bi bi-person-badge' },
                                                ]" />
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-4 mt-2">
                                    <div class="col-md-4">
                                        <div class="form-group mb-0">
                                            <label class="form-label" for="logo">{{ __('logo') }} <i v-if="!existingLogo" class="text-danger">*</i></label>
                                            <small v-if="existingLogo" class="text-muted d-block mb-1">{{ __('upload_to_replace_current_file', 'Upload a file only to replace the current one.') }}</small>
                                            <file-drop-zone id="logo" accept="image/*" @change="handleFileStoreLogo" />
                                            <div class="row mt-2" v-if="store_logo_url">
                                                <div class="col-auto">
                                                    <img class="file-preview-thumb" :src="store_logo_url" :title="__('store_logo', 'Store Logo')"
                                                        :alt="__('store_logo', 'Store Logo')" />
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ __('store_description') }} : <i class="text-danger">*</i></label>
                                            <rich-editor :placeholder="__('store_description')" v-model="store_description" />
                                        </div>
                                    </div>
                                </div>

                                </div>

                                <!-- Custom Fields -->
                                <div class="register-section" v-if="customFields.length">
                                <h6 class="register-section-title">{{ __('custom_fields') }}</h6>
                                <div class="row g-4">
                                    <div class="col-md-6" v-for="field in translatedCustomFields" :key="field.id">
                                        <div class="form-group mb-0">
                                            <label class="form-label">{{ field.name }}
                                                <i v-if="field.is_required && !(field.type === 'file' && customFieldFileUrls[field.id])" class="text-danger">*</i></label>
                                            <!-- Details: the file already sent; uploading again replaces it -->
                                            <a v-if="field.type === 'file' && customFieldFileUrls[field.id]" :href="customFieldFileUrls[field.id]" target="_blank" rel="noopener"
                                                class="register-current-file" data-preview :data-preview-name="field.name">
                                                <i class="bi bi-file-earmark-text" aria-hidden="true"></i> {{ __('current_file', 'Current file') }}
                                            </a>

                                            <textarea v-if="field.type === 'textarea'" class="form-control py-2"
                                                v-model="customFieldValues[field.id]" :placeholder="field.name"></textarea>

                                            <AppSelect v-else-if="field.type === 'dropdown'" v-model="customFieldValues[field.id]"
                                                :options="field.options || []" :placeholder="__('select', 'Select')" />

                                            <file-drop-zone v-else-if="field.type === 'file'" compact accept=""
                                                @change="handleCustomFieldFile($event, field.id)" />

                                            <custom-field-date v-else-if="field.type === 'date'" v-model="customFieldValues[field.id]"
                                                :placeholder="field.name"></custom-field-date>
                                            <input v-else :type="field.type === 'number' ? 'number' : 'text'"
                                                class="form-control py-2" v-model="customFieldValues[field.id]"
                                                :placeholder="field.name">
                                        </div>
                                    </div>
                                </div>
                                </div>
                            </div>
                        </div>
                        <div class="register-actions">
                            <button class="btn btn-primary btn-lg" :disabled="isLoading || registrationBlocked">
                                {{ isResubmission ? __('resubmit', 'Resubmit') : __('complete') }}
                                <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                            </button>
                        </div>
                    </div>
                </form>
                <div class="auth-copyright">
                    <a href="javascript:void(0)" class="text-primary font-weight-normal"> {{ $copyrightDetails }}</a>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
import axios from 'axios';
import Auth from '../../Auth.js';
import RegisterDraftCache from '../../mixins/RegisterDraftCache.js';
import SegmentedControl from '../../components/SegmentedControl.vue';
import ResubmissionNotice from '../../components/ResubmissionNotice.vue';

/**
 * Seller registration form, used by two pages so they can never drift apart:
 *  - mode "register" (/seller/register, POST api/seller/register)
 *  - mode "details"  (/seller/details via SellerDetails.vue, POST api/seller/details): the signed-in seller's own form,
 *    pre-filled from GET api/seller/registration_details. Password optional, current files kept unless replaced;
 *    a rejected request is sent again ("Resubmit"). Server rules: AdminAuthController::sellerRegister / saveSellerDetails.
 */
export default {
    mixins: [RegisterDraftCache],
    components: {
        SegmentedControl,
        ResubmissionNotice,
        },
    props: {
        mode: { type: String, default: 'register' }, // 'register' | 'details'
    },
    delimiters: ['${', '}'], // Avoid Twig conflicts
    data: function () {
        return {
            // localStorage key for the 5-minute draft (RegisterDraftCache)
            draftKey: 'emarket.register.seller',
            // 'loading' | 'ready' | 'none' - registration is also blocked while no cities exist
            citiesStatus: 'loading',
            // 'idle' (no module picked) | 'loading' | 'ready' | 'none' - blocked while the module has no categories
            categoriesStatus: 'idle',
            isLoading: false,
            name: "",
            username: "",
            email: "",
            mobile: "",
            password: "",
            current_password: "",
            showPassword: false,
            confirm_password: "",
            showConfirmPassword: false,
            store_name: "",

            categories_ids: [],
            // 'all' = every category of the module (new ones included), 'selected' = categories_ids + sub-categories.
            // Starts with the admin's default (Settings > Seller Setting).
            category_access: 'selected',
            categoryAccessTouched: false,

            store_description: "",

            status: 0,
            store_logo: "",
            store_logo_url: "",
            categories: [],


            id: null,
            record: null,
            id_card: "",
            proof: "",

            mobilevalidationError: null,
            cities: [],
            city_id: [],

            delivery_boy_source: 'shared',

            modules: [],
            module_id: "",

            customFields: [],
            customFieldValues: {},
            customFieldFiles: {},
            currentLanguageId: null,
            activeLanguages: [],

            // Details mode: review state ({status, remark, ...}), current logo and custom field files
            review: null,
            existingLogo: '',
            customFieldFileUrls: {},
        };
    },
    created: function () {
        this.getModules();
        this.getDefaultCategoryAccess();
        this.getCities();
        this.fetchActiveLanguages();
        const fieldsReady = Promise.resolve(this.getCustomFields()).catch(() => { });
        if (this.isDetails) {
            // Pre-fill after the custom fields exist (loading them resets their values).
            fieldsReady.finally(() => this.loadRegistrationDetails());
        } else {
            // Restore the 5-minute draft once custom fields exist (they reset their values on load).
            fieldsReady.finally(() => this.startDraftCache());
        }
    },
    mounted() {
        let user_theme = localStorage.getItem("user-theme");
        if (user_theme === 'theme-dark' || user_theme === 'theme-light') { document.body.classList.remove('theme-light', 'theme-dark'); document.body.classList.add(user_theme); }

    },
    computed: {
        isDetails() {
            return this.mode === 'details';
        },
        isResubmission() {
            return this.isDetails && !!this.review && Number(this.review.status) === 2;
        },
        categoryAccessOptions() {
            return [
                { value: 'all', label: this.tr('all_categories', 'All categories'), icon: 'bi bi-grid-3x3-gap' },
                { value: 'selected', label: this.tr('selected_categories', 'Selected categories'), icon: 'bi bi-ui-checks-grid' },
            ];
        },
        // Every reason registration is closed (no categories or cities yet).
        blockedReasons() {
            const reasons = [];
            if (this.categoriesStatus === 'none') {
                reasons.push(this.tr('seller_registration_no_categories', 'No categories have been added for this module yet, so you cannot choose what you sell. Please ask the admin to add categories; you can register after that.'));
            }
            if (this.citiesStatus === 'none') {
                reasons.push(this.tr('seller_registration_no_cities', 'No cities have been added yet, so you cannot choose your store city. Please ask the admin to add cities; you can register after that.'));
            }
            return reasons;
        },
        registrationBlocked() {
            return this.blockedReasons.length > 0;
        },
        registrationBlockedMessage() {
            return this.blockedReasons.join(' ');
        },
        categories_options: function () {
            var temp = [];
            this.categories.forEach(category => {
                //Only Main Categories
                if (category.parent_id == 0) {
                    temp.push({ id: category.id, text: category.name })
                }
            });
            return temp;
        },

        // Custom fields shown to the end user in the current app locale, falling back to the
        // default-language name/options when no translation exists for it.
        translatedCustomFields: function () {
            const list = Array.isArray(this.customFields) ? this.customFields : [];

            if (!this.currentLanguageId || list.length === 0) {
                return list;
            }

            return list.map(field => {
                const translatedField = { ...field };

                if (Array.isArray(field.translations)) {
                    const translation = field.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedField.name = translation.name;
                    }
                    if (translation && Array.isArray(translation.options) && translation.options.length > 0) {
                        translatedField.options = translation.options;
                    }
                }

                return translatedField;
            });
        },

    },
    watch: {
        module_id: function (newVal) {
            if (newVal) {
                this.getCategories(newVal);
            }
        }
    },
    methods: {
        logout() {
            Auth.logout();
        },
        // Details mode: fill the form with what the seller sent before.
        loadRegistrationDetails() {
            return axios.get(this.$sellerApiUrl + '/registration_details').then((response) => {
                const data = response.data || {};
                if (data.status !== 1 || !data.data) return;
                const s = data.data;
                this.review = s.review || null;
                this.id = s.id;
                this.name = s.name || this.name;
                this.email = s.email || (Auth.user && Auth.user.email) || '';
                this.mobile = s.mobile || '';
                this.store_name = s.store_name || '';
                this.store_description = s.store_description || '';
                this.module_id = s.module_id ? Number(s.module_id) : '';
                // sellers.city_id is a comma-separated list of the cities the seller serves
                this.city_id = s.city_id ? String(s.city_id).split(',').map(v => Number(v)).filter(v => v > 0) : [];
                this.delivery_boy_source = s.delivery_boy_source === 'own' ? 'own' : 'shared';
                this.category_access = s.category_access === 'all' ? 'all' : 'selected';
                this.categoryAccessTouched = true;
                this.categories_ids = String(s.categories || '').split(',').map(v => parseInt(v, 10)).filter(v => !isNaN(v));
                this.existingLogo = s.logo_url || '';
                this.store_logo_url = s.logo_url || '';
                const values = s.custom_field_values || {};
                const filled = Object.assign({}, this.customFieldValues);
                this.customFields.forEach(field => {
                    if (field.type !== 'file' && values[field.id] !== undefined && values[field.id] !== null) {
                        filled[field.id] = values[field.id];
                    }
                });
                this.customFieldValues = filled;
                this.customFieldFileUrls = s.custom_field_file_urls || {};
            }).catch(() => { });
        },
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        // ---- 5-minute draft (RegisterDraftCache): every field except passwords and files ----
        draftValues() {
            return {
                name: this.name, username: this.username, email: this.email, mobile: this.mobile,
                store_name: this.store_name, categories_ids: this.categories_ids,
                category_access: this.categoryAccessTouched ? this.category_access : undefined,
                store_description: this.store_description,
                city_id: this.city_id, module_id: this.module_id, delivery_boy_source: this.delivery_boy_source,
                customFieldValues: this.customFieldValues,
            };
        },
        applyDraft(values) {
            ['name', 'username', 'email', 'mobile', 'store_name', 'categories_ids', 'store_description',
                'city_id', 'module_id', 'delivery_boy_source'].forEach(key => {
                if (values[key] !== undefined) this[key] = values[key];
            });
            // A draft saved when the city was a single value.
            if (!Array.isArray(this.city_id)) this.city_id = this.city_id ? [Number(this.city_id)] : [];
            if (values.category_access === 'all' || values.category_access === 'selected') {
                this.category_access = values.category_access;
                this.categoryAccessTouched = true;
            }
            if (values.customFieldValues && typeof values.customFieldValues === 'object') {
                this.customFieldValues = Object.assign({}, this.customFieldValues, values.customFieldValues);
            }
        },
        discardDraft() {
            this.clearDraft();
            window.location.reload();
        },
        getDefaultCategoryAccess() {
            axios.get(this.$apiUrl + '/seller/default_category_access')
                .then(({ data }) => {
                    const v = data && data.data && data.data.category_access;
                    if (!this.categoryAccessTouched && (v === 'all' || v === 'selected')) this.category_access = v;
                }).catch(() => { });
        },
        getModules() {
            axios.get(this.$apiUrl + '/modules')
                .then((response) => {
                    let data = response.data;
                    this.modules = data.data;
                });
        },
        getCategories(moduleId = null) {
            let headers = {};
            if (moduleId) {
                headers['X-Module-Id'] = moduleId;
            }
            this.categoriesStatus = 'loading';
            axios.get(this.$sellerApiUrl + '/categories', { headers })
                .then((response) => {
                    let data = response.data;
                    this.categories = Array.isArray(data.data) ? data.data : [];
                    // Sellers choose main categories only (see categories_options)
                    this.categoriesStatus = this.categories_options.length ? 'ready' : 'none';
                })
                .catch(() => {
                    this.categories = [];
                    this.categoriesStatus = 'idle';
                });
        },
        validateMobileNumber() {
            const mobileNumber = this.mobile;
            if (!/^\d{1,16}$/.test(mobileNumber)) {
                this.mobilevalidationError = __('mobile_number_must_be_maximum_16_digits_numbers');
                this.mobile = null;
            } else {
                this.mobilevalidationError = null;
            }
        },

        handleFileStoreLogo(file) {
            if (!file) return;
            this.store_logo = file;
            this.store_logo_url = URL.createObjectURL(file);
        },

        getCities() {
            axios.get(this.$sellerApiUrl + '/cities')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    const raw = data.data;
                    this.cities = (raw && raw.cities) ? raw.cities : (Array.isArray(raw) ? raw : []);
                    this.citiesStatus = this.cities.length ? 'ready' : 'none';
                })
                .catch(() => {
                    this.isLoading = false;
                    this.cities = [];
                });
        },
        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data && Array.isArray(response.data.data)) {
                        this.activeLanguages = response.data.data;

                        const appLocale = window.appLocale || 'en';

                        const currentLanguage = this.activeLanguages.find(
                            lang => lang.code === appLocale
                        );

                        if (currentLanguage) {
                            this.currentLanguageId = currentLanguage.id;
                        } else {
                            const defaultLanguage = this.activeLanguages.find(
                                lang => lang.is_default === 1
                            );
                            if (defaultLanguage) {
                                this.currentLanguageId = defaultLanguage.id;
                            }
                        }
                    }
                })
                .catch(error => {
                    console.error('Error loading languages:', error);
                });
        },
        getCustomFields() {
            return axios.get(this.$apiUrl + '/custom_fields/list', { params: { module: 'seller', active_only: 1 } })
                .then((response) => {
                    this.customFields = response.data.data || [];
                    const values = {};
                    this.customFields.forEach(field => {
                        values[field.id] = field.type === 'dropdown' ? '' : '';
                    });
                    this.customFieldValues = values;
                })
                .catch(() => {
                    this.customFields = [];
                });
        },
        handleCustomFieldFile(file, fieldId) {
            this.customFieldFiles[fieldId] = file || null;
        },
        validateCustomFields() {
            for (const field of this.customFields) {
                if (!field.is_required) continue;
                if (field.type === 'file') {
                    if (!this.customFieldFiles[field.id] && !this.customFieldFileUrls[field.id]) {
                        this.showError(field.name + ' ' + (__('is_required', 'is required')));
                        return false;
                    }
                } else {
                    const value = this.customFieldValues[field.id];
                    if (value === undefined || value === null || String(value).trim() === '') {
                        this.showError(field.name + ' ' + (__('is_required', 'is required')));
                        return false;
                    }
                }
            }
            return true;
        },

        sellerRegister: function () {
            if (this.registrationBlocked) {
                this.showError(this.registrationBlockedMessage);
                return;
            }
            if (this.isLoading) {
                return;
            }

            if (!this.validateCustomFields()) {
                return;
            }
            // Module and city were required native fields; the pickers have no native "required".
            if (!this.module_id) {
                this.showError(__('select_module'));
                return;
            }
            if (!Array.isArray(this.city_id) || !this.city_id.length) {
                this.showError(__('select_or_search_city'));
                return;
            }

            let vm = this;
            this.isLoading = true;

            let formData = new FormData();

            formData.append('username', this.username);
            formData.append('name', this.name);
            formData.append('email', this.email);
            formData.append('mobile', this.mobile);
            // Details: changing the email or password needs the current password.
            if (this.isDetails && this.current_password) formData.append('current_password', this.current_password);
            // Details: the password changes only when filled in.
            if (!this.isDetails || this.password) {
                formData.append('password', this.password);
                formData.append('confirm_password', this.confirm_password);
            }
            formData.append('store_name', this.store_name);
            formData.append('category_access', this.category_access);
            if (this.category_access !== 'all') formData.append('categories_ids', this.categories_ids);
            formData.append('store_description', this.store_description);
            if (!this.isDetails || this.store_logo) formData.append('store_logo', this.store_logo);
            formData.append('city_id', (Array.isArray(this.city_id) ? this.city_id : [this.city_id]).join(','));
            formData.append('module_id', this.module_id);
            formData.append('delivery_boy_source', this.delivery_boy_source);

            if (this.customFields.length) {
                const textValues = {};
                this.customFields.forEach(field => {
                    if (field.type !== 'file') {
                        textValues[field.id] = this.customFieldValues[field.id] || '';
                    }
                });
                formData.append('custom_field_values', JSON.stringify(textValues));

                this.customFields.forEach(field => {
                    if (field.type === 'file' && this.customFieldFiles[field.id]) {
                        formData.append('custom_field_file_' + field.id, this.customFieldFiles[field.id]);
                    }
                });
            }

            let url = this.isDetails ? this.$sellerApiUrl + '/details' : this.$apiUrl + '/seller/register';
            axios.post(url, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            }).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.clearDraft();
                    setTimeout(
                        function () {
                            vm.$swal.close();
                            if (vm.isDetails) {
                                Auth.logout(); // sent for review: sign out (goes to /seller/login)
                                return;
                            }
                            vm.$router.push({ path: '/seller/login' })
                        }, 2000);

                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isLoading = false;
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        }
    }
}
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

<style scoped>

/* Registration closed (no commission / no cities) */
.auth .register-blocked {
    display: flex; gap: 12px; align-items: flex-start; margin: 0 0 18px; padding: 14px 16px; border-radius: 10px;
    background: rgba(220, 53, 69, .1); border: 1px solid rgba(220, 53, 69, .35); color: var(--ui-heading, inherit); text-align: start;
}
.auth .register-blocked > i { color: #dc3545; margin-top: 3px; }
.auth .register-blocked strong { display: block; margin-bottom: 2px; }
.auth .register-blocked p { margin: 0; font-size: 13.5px; color: var(--ui-text, inherit); }
.auth .register-blocked .register-contact { margin-top: 6px; font-size: 13px; }
.auth .register-blocked .register-contact span { margin-right: 14px; white-space: nowrap; }
/* Restored draft (localStorage, 5 minutes) */
.auth .register-draft {
    display: flex; gap: 10px; align-items: center; justify-content: space-between; flex-wrap: wrap; margin: 0 0 16px; padding: 10px 14px;
    border-radius: 10px; background: var(--ui-primary-soft, rgba(245, 158, 11, .12)); font-size: 13.5px; text-align: start;
}
.auth .register-draft i { color: var(--theme-primary-500, #f59e0b); margin-right: 6px; }
.auth .register-draft button {
    border: 1px solid var(--ui-border-strong, rgba(148,163,184,.45)); background: transparent; color: inherit;
    border-radius: 999px; padding: 3px 12px; font-size: 12.5px; font-weight: 600; cursor: pointer;
}
.auth .register-current-file {
    display: inline-flex; align-items: center; gap: 6px; margin: 0 0 6px; padding: 3px 10px; font-size: 12.5px; font-weight: 600;
    border: 1px solid var(--ui-border-strong); border-radius: var(--ui-radius-sm); color: var(--ui-heading); background: var(--ui-surface-muted);
    text-decoration: none;
}
.auth .register-current-file:hover { border-color: var(--theme-primary-500); color: var(--theme-primary-500); }
.auth .register-draft button:hover { border-color: var(--theme-primary-500, #f59e0b); color: var(--theme-primary-500, #f59e0b); }
@import "../../../../node_modules/vue-multiselect/dist/vue-multiselect.min.css";

/* Registration card: wide auth card with grouped form sections */
.auth {
    overflow-y: auto !important;
}

.auth .login-wrapper {
    justify-content: center;
    align-items: flex-start;
    padding: 32px 20px;
    height: auto !important;
    min-height: 100% !important;
    overflow: visible !important;
}

.auth .register-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin: -4px 0 18px;
    padding-bottom: 14px;
    border-bottom: 1px solid var(--ui-border, rgba(148, 163, 184, .25));
}
/* Clear "back" button to the login page */
.auth .register-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 14px;
    border: 1px solid var(--ui-border-strong, rgba(148, 163, 184, .45));
    border-radius: 999px;
    color: var(--ui-heading, inherit);
    font-size: 13.5px;
    font-weight: 600;
    line-height: 1.2;
    text-decoration: none;
    background: var(--ui-surface, transparent);
    transition: border-color .15s ease, color .15s ease, background-color .15s ease;
}
.auth .register-back:hover,
.auth .register-back:focus-visible {
    border-color: var(--theme-primary-500, #f59e0b);
    color: var(--theme-primary-500, #f59e0b);
    background: var(--ui-primary-soft, transparent);
    text-decoration: none;
}
.auth .register-back i { font-size: 12px; transition: transform .15s ease; }
.auth .register-back:hover i { transform: translateX(-2px); }
/* Where you are: Login > this page */
.auth .register-trail {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    padding: 0;
    list-style: none;
    font-size: 13px;
    color: var(--ui-text-muted, #8a8f98);
}
.auth .register-trail a { color: var(--theme-primary-500, #f59e0b); font-weight: 600; text-decoration: none; }
.auth .register-trail a:hover { text-decoration: underline; }
.auth .register-trail i { font-size: 10px; opacity: .7; }
.auth .register-trail [aria-current] { color: var(--ui-heading, inherit); font-weight: 600; }
@media (max-width: 575.98px) {
    .auth .register-trail { display: none; }
}

/* Sections flow with the page; no nested scroll box (overrides common.css + dark-mode .content) */
.auth .content {
    max-height: none !important;
    overflow: visible !important;
    padding: 0 !important;
    margin: 0 !important; /* common.css gives .content a 10px margin that shifts the sections off-centre */
    border: 0 !important;
    background: transparent !important;
}

.auth .content > .card-body {
    padding: 0;
}

.auth form > .row {
    margin-left: 0;
    margin-right: 0;
}

.auth form > .row > .content {
    width: 100%;
    padding: 0 !important;
}

@media (max-width: 575.98px) {
    .auth .login-wrapper {
        padding: 16px;
    }

    .auth .detail-card {
        padding: 24px 16px 16px;
        border-radius: 16px;
        min-width: 0;
    }

    .register-section {
        padding: 16px;
    }

    .register-actions .btn {
        width: 100%;
    }
}
</style>