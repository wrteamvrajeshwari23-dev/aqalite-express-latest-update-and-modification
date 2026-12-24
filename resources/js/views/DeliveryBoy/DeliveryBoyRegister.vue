<template>
    <div class="auth" :style="{ backgroundImage: 'url(' + $panelLoginBackgroundImg + ')' }">
        <div class="login-wrapper">
            <div class="detail-card">
                <div class="auth-logo">
                    <a href="javascript:void(0)" class="d-flex align-items-center justify-content-center">
                        <img class="auth-logo-img login-logo-light" v-if="$appLogo != ''" :src="$storageUrl + $appLogo" :alt="__('logo')" />
                        <img class="auth-logo-img login-logo-light" v-else :src="$baseUrl + '/images/logo.png'" :alt="__('logo')" />
                        <img class="auth-logo-img login-logo-dark" v-if="$appDarkLogo" :src="$storageUrl + $appDarkLogo" :alt="__('logo')" />
                    </a>
                </div>
                <!-- Back to login + where you are (replaces the small centred breadcrumb) -->
                <div class="register-topbar" v-if="!isDetails">
                    <router-link :to="{ name: 'delivery_boy_login' }" class="register-back">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i>
                        <span>{{ __('back_to_login') }}</span>
                    </router-link>
                    <nav :aria-label="__('breadcrumb')">
                        <ol class="register-trail">
                            <li><router-link :to="{ name: 'delivery_boy_login' }">{{ __('login') }}</router-link></li>
                            <li aria-hidden="true"><i class="fas fa-chevron-right"></i></li>
                            <li aria-current="page">{{ __('delivery_boy_complete_profile') }}</li>
                        </ol>
                    </nav>
                </div>
                <h4>{{ __('delivery_boy_complete_profile') }}</h4>
                <p class="auth-subtitle text-primary">{{ __('please_complete_the_form_to_complete_your_registration') }}</p>
                <!-- Details / resubmission (signed in): "Your request needs changes" + latest reason + logout -->
                <resubmission-notice v-if="isDetails" :review="review" @logout="logout" />
                <!-- Registration closed until the admin adds at least one city -->
                <div class="register-blocked" v-if="citiesStatus === 'none'" role="alert">
                    <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                    <div>
                        <strong>{{ tr('delivery_boy_registration_closed', 'Delivery boy registration is not open yet') }}</strong>
                        <p>{{ tr('delivery_boy_registration_no_cities', 'No cities have been added yet, so you cannot choose where you deliver. Please ask the admin to add cities; you can register after that.') }}</p>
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
                <form ref="my-form" @submit.prevent="saveRecord" novalidate>
                    <div class="content">
                        <div class="register-section">
                        <h6 class="register-section-title">{{ __('delivery_boy_information') }}</h6>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="name">{{ __('name') }} <span class="text-danger text-xs">*</span></label>
                                    <input type="text" name="name" id="name" v-model="deliveryBoys.name"
                                        class="form-control" :placeholder="__('enter_name')">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="dob">{{ __('dob') }} <span class="text-danger text-xs">*</span></label>
                                    <AppDatePicker id="dob" name="dob" v-model="deliveryBoys.dob" required :max="todayDate"
                                        :placeholder="__('dob')" @change="validateDateOfBirth" />
                                    <span v-if="dobvalidationError" class="error">{{ dobvalidationError }}</span>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group mobile">
                                    <label for="mobile">{{ __('mobile') }} <span class="text-danger text-xs">*</span></label>
                                    <input type="number" name="mobile" id="mobile" v-model="deliveryBoys.mobile"
                                        class="form-control" :placeholder="__('mobile')"
                                        @input="validateMobileNumber">
                                    <span v-if="mobilevalidationError" class="error">{{ mobilevalidationError }}</span>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="email">{{ __('email') }} <span class="text-danger text-xs">*</span></label>
                                    <input type="email" name="email" id="email" v-model="deliveryBoys.email"
                                        class="form-control" :placeholder="__('email')">
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="password">{{ __('password') }} <span v-if="!isDetails" class="text-danger text-xs">*</span></label>
                                    <small v-if="isDetails" class="text-muted d-block mb-1">{{ __('leave_empty_to_keep_current_password', 'Leave empty to keep your current password.') }}</small>
                                    <div class="input-group">
                                        <input :type="showPassword ? 'text' : 'password'" name="password" id="password"
                                            v-model="deliveryBoys.password" class="form-control"
                                            :placeholder="__('password')">
                                        <button type="button" v-on:click="showPassword = !showPassword"
                                            class="btn btn-outline-secondary pw-toggle-btn">
                                            <img v-if="showPassword" :src="$baseUrl + '/images/icons/show_password.svg'" :alt="__('toggle_password')" />
                                            <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'" :alt="__('toggle_password')" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4" v-if="isDetails">
                                <div class="form-group">
                                    <label for="current_password">{{ __('current_password') }}</label>
                                    <small class="text-muted d-block mb-1">{{ __('current_password_needed_to_change_email_or_password', 'Needed only to change your email or password.') }}</small>
                                    <input type="password" name="current_password" id="current_password"
                                        v-model="deliveryBoys.current_password" class="form-control"
                                        autocomplete="current-password" :placeholder="__('current_password')">
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="confirm_password">{{ __('confirm_password') }} <span v-if="!isDetails"
                                            class="text-danger text-xs">*</span></label>
                                    <div class="input-group">
                                        <input :type="showConfirmPassword ? 'text' : 'password'" name="confirm_password"
                                            id="confirm_password" v-model="deliveryBoys.confirm_password"
                                            class="form-control" :placeholder="__('confirm_password')">
                                        <button type="button" v-on:click="showConfirmPassword = !showConfirmPassword"
                                            class="btn btn-outline-secondary pw-toggle-btn">
                                            <img v-if="showConfirmPassword"
                                                :src="$baseUrl + '/images/icons/show_password.svg'" :alt="__('toggle_password')" />
                                            <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'" :alt="__('toggle_password')" />
                                        </button>
                                    </div>
                                </div>
                            </div>


                            <div class="col-md-6 form-group">
                                <label for="city_name">{{ __('select_or_search_city') }} <span
                                        class="text-danger text-xs">*</span></label>
                                <!-- AppSelect works with ids; the page keeps the chosen city objects (draft + seller look-up use them). -->
                                <AppSelect id="city_name" multiple :options="cities || []"
                                    :model-value="city.map(c => c.id)"
                                    @update:model-value="ids => city = ids.map(id => (cities || []).find(c => String(c.id) === String(id))).filter(Boolean)"
                                    @change="setCityId" :placeholder="__('select_and_search_city')">
                                    <template #option="{ option }">{{ option.formatted_address || option.name }}</template>
                                </AppSelect>
                            </div>

                            <div class="col-md-3" v-if="allowSellerOwnDrivers">
                                <div class="form-group">
                                    <label for="register_to">{{ __('register_to', 'Register To') }} <span
                                            class="text-danger text-xs">*</span></label>
                                    <AppSelect id="register_to" v-model="deliveryBoys.register_to" @change="onRegisterToChange" :allow-empty="false"
                                        :options="[{ id: 'admin', name: __('admin', 'Admin') }, { id: 'seller', name: __('seller', 'Seller') }]" />
                                </div>
                            </div>
                            <div v-if="deliveryBoys.register_to === 'seller'" class="col-md-6 form-group">
                                <label for="seller_name">{{ __('select_seller', 'Select Seller') }} <span class="text-danger text-xs">*</span></label>
                                <AppSelect id="seller_name" :options="sellers || []" :disabled="!deliveryBoys.city_id"
                                    :model-value="seller ? seller.id : ''"
                                    @update:model-value="id => { seller = (sellers || []).find(x => String(x.id) === String(id)) || null; setSellerId(); }"
                                    :placeholder="deliveryBoys.city_id ? __('select_and_search_seller', 'Select and Search Seller') : __('select_city_first', 'Select city first')" />
                            </div>

                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="bonus_type">{{ __('bonus_type') }} <span
                                            class="text-danger text-xs">*</span></label>
                                    <AppSelect id="bonus_type" v-model="deliveryBoys.bonus_type" @change="changeBonusType" :placeholder="__('select')"
                                        :options="[{ id: '1', name: __('commission') }, { id: '0', name: __('salaried') }]" />
                                </div>
                            </div>
                            <div v-if="deliveryBoys.bonus_type == 1" class="col-md-3">
                                <div class="form-group">
                                    <label for="bonus_percentage">{{ __('bonus_percentage') }} <span
                                            class="text-danger text-xs">*</span></label>
                                    <input type="number" min="0.1" max="100" step="0.1" @input="validateCommission"
                                        name="bonus_percentage" id="bonus_percentage"
                                        v-model="deliveryBoys.bonus_percentage" class="form-control"
                                        :placeholder="__('bonus_percentage')">
                                    <span v-if="bonusValidationMessage" class="error">{{ bonusValidationMessage
                                        }}</span>
                                </div>
                            </div>

                        </div>
                        </div>

                        <!-- Custom Fields -->
                        <div class="register-section" v-if="customFields.length">
                        <h6 class="register-section-title">{{ __('custom_fields') }}</h6>
                        <div class="row">
                                <div class="col-md-4" v-for="field in translatedCustomFields" :key="field.id">
                                    <div class="form-group">
                                        <label>{{ field.name }}
                                            <span v-if="field.is_required && !(field.type === 'file' && customFieldFileUrls[field.id])" class="text-danger text-xs">*</span></label>
                                        <!-- Details: the file already sent; uploading again replaces it -->
                                        <a v-if="field.type === 'file' && customFieldFileUrls[field.id]" :href="customFieldFileUrls[field.id]" target="_blank" rel="noopener"
                                            class="register-current-file" data-preview :data-preview-name="field.name">
                                            <i class="bi bi-file-earmark-text" aria-hidden="true"></i> {{ __('current_file', 'Current file') }}
                                        </a>

                                        <textarea v-if="field.type === 'textarea'" class="form-control"
                                            v-model="customFieldValues[field.id]" :placeholder="field.name"></textarea>

                                        <AppSelect v-else-if="field.type === 'dropdown'" v-model="customFieldValues[field.id]"
                                            :options="field.options || []" :placeholder="__('select', 'Select')" />

                                        <file-drop-zone v-else-if="field.type === 'file'" compact accept=""
                                            @change="handleCustomFieldFile($event, field.id)" />

                                        <custom-field-date v-else-if="field.type === 'date'" v-model="customFieldValues[field.id]"
                                            :placeholder="field.name"></custom-field-date>
                                        <input v-else :type="field.type === 'number' ? 'number' : 'text'"
                                            class="form-control" v-model="customFieldValues[field.id]"
                                            :placeholder="field.name">
                                    </div>
                                </div>
                        </div>
                        </div>
                    </div>
                    <div class="register-actions">
                        <button class="btn btn-primary btn-lg" :disabled="isLoading || registrationBlocked">
                            {{ isResubmission ? __('resubmit', 'Resubmit') : __('complete') }}
                            <b-spinner v-if="isLoading" small :label="__('spinning')"></b-spinner>
                        </button>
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
import RegisterDraftCache from '../../mixins/RegisterDraftCache.js';
import Auth from '../../Auth.js';
import Select2 from "vue3-select2-component";
import ResubmissionNotice from '../../components/ResubmissionNotice.vue';

/**
 * Delivery boy registration form, used by two pages so they can never drift apart:
 *  - mode "register" (/delivery_boy/register, POST api/delivery_boy/register)
 *  - mode "details"  (/delivery_boy/details via DeliveryBoyDetails.vue, POST api/delivery_boy/details): the signed-in
 *    rider's own form, pre-filled from GET api/delivery_boy/registration_details. Password optional, current files kept
 *    unless replaced; a rejected request is sent again ("Resubmit"). Server rules: AdminAuthController::deliveryBoyRegister
 *    / saveDeliveryBoyDetails.
 */
export default {
    mixins: [RegisterDraftCache],
    components: {
        Select2,
        ResubmissionNotice,
        },
    props: {
        mode: { type: String, default: 'register' }, // 'register' | 'details'
    },
    data: function () {
        return {
            // localStorage key for the 5-minute draft (RegisterDraftCache)
            draftKey: 'emarket.register.delivery_boy',
            // 'loading' | 'ready' | 'none' - registration is blocked while no cities exist
            citiesStatus: 'loading',
            isLoading: false,

            city: [],
            cities: [],
            seller: null,
            sellers: [],
            // Admin's global "Allow Sellers' Own Drivers" switch - Register To stays hidden
            // (always Admin) unless it is on.
            allowSellerOwnDrivers: false,
            deliveryBoys: {
                register_to: "admin",
                seller_id: "",

                mobile: "",
                dob: "",

                bonus_percentage: "",
                city_id: "",
                password: "",
                current_password: "",
                confirm_password: "",
            },
            mobilevalidationError: null,
            dobvalidationError: null,
            account_numbervalidationError: null,
            showPassword: false,
            showConfirmPassword: false,
            bonusValidationMessage: null,

            customFields: [],
            customFieldValues: {},
            customFieldFiles: {},
            currentLanguageId: null,
            activeLanguages: [],

            // Details mode: review state ({status, remark, ...}) and the custom field files already sent
            review: null,
            customFieldFileUrls: {},
        };
    },
    created: function () {
        const citiesReady = Promise.resolve(this.getCities()).catch(() => { });
        this.getAllowSellerOwnDrivers();
        this.fetchActiveLanguages();
        const fieldsReady = Promise.resolve(this.getCustomFields()).catch(() => { });
        if (this.isDetails) {
            // Pre-fill once the cities and custom fields exist (loading custom fields resets their values).
            Promise.all([citiesReady, fieldsReady]).finally(() => this.loadRegistrationDetails());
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
        // Latest allowed date of birth (local date, YYYY-MM-DD).
        todayDate() {
            const d = new Date();
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        },
        registrationBlocked() {
            return this.citiesStatus === 'none';
        },
        registrationBlockedMessage() {
            return this.tr('delivery_boy_registration_no_cities', 'No cities have been added yet, so you cannot choose where you deliver. Please ask the admin to add cities; you can register after that.');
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
    methods: {
        logout() {
            Auth.logout();
        },
        // Details mode: fill the form with what the rider sent before.
        loadRegistrationDetails() {
            return axios.get(this.$deliveryBoyApiUrl + '/registration_details').then((response) => {
                const data = response.data || {};
                if (data.status !== 1 || !data.data) return;
                const d = data.data;
                this.review = d.review || null;
                const ids = (Array.isArray(d.city_ids) && d.city_ids.length ? d.city_ids : [d.city_id]).map(String);
                this.city = ids.map(id => (this.cities || []).find(c => String(c.id) === id)).filter(Boolean);
                Object.assign(this.deliveryBoys, {
                    name: d.name || '',
                    email: d.email || (Auth.user && Auth.user.email) || '',
                    mobile: d.mobile || '',
                    dob: d.dob ? String(d.dob).slice(0, 10) : '',
                    city_id: this.city.length ? this.city[0].id : (d.city_id ? Number(d.city_id) : ''),
                    register_to: d.register_to === 'seller' ? 'seller' : 'admin',
                    seller_id: d.seller_id || '',
                    bonus_type: d.bonus_type !== undefined && d.bonus_type !== null ? String(d.bonus_type) : '',
                    bonus_percentage: d.bonus_percentage || '',
                });
                if (d.seller_id && this.city.length) {
                    axios.get(this.$apiUrl + '/delivery_boy/sellers', { params: { city_ids: this.city.map(c => c.id) } }).then((res) => {
                        this.sellers = res.data.data || [];
                        this.seller = this.sellers.find(x => String(x.id) === String(d.seller_id)) || null;
                    }).catch(() => { });
                }
                const values = d.custom_field_values || {};
                const filled = Object.assign({}, this.customFieldValues);
                this.customFields.forEach(field => {
                    if (field.type !== 'file' && values[field.id] !== undefined && values[field.id] !== null) {
                        filled[field.id] = values[field.id];
                    }
                });
                this.customFieldValues = filled;
                this.customFieldFileUrls = d.custom_field_file_urls || {};
            }).catch(() => { });
        },
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        // ---- 5-minute draft (RegisterDraftCache): every field except passwords and files ----
        draftValues() {
            const { password, confirm_password, current_password, ...fields } = this.deliveryBoys;
            return { deliveryBoys: fields, city: this.city, seller: this.seller, customFieldValues: this.customFieldValues };
        },
        applyDraft(values) {
            if (values.deliveryBoys && typeof values.deliveryBoys === 'object') {
                const { password, confirm_password, current_password, ...fields } = values.deliveryBoys;
                Object.assign(this.deliveryBoys, fields);
            }
            if (values.city !== undefined) this.city = values.city;
            if (values.seller !== undefined) this.seller = values.seller;
            if (values.customFieldValues && typeof values.customFieldValues === 'object') {
                this.customFieldValues = Object.assign({}, this.customFieldValues, values.customFieldValues);
            }
        },
        discardDraft() {
            this.clearDraft();
            window.location.reload();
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

        validateDateOfBirth() {
            const selectedDate = new Date(this.deliveryBoys.dob);
            const currentDate = new Date();
            if (selectedDate > currentDate) {
                this.dobvalidationError = __('date_of_birth_cannot_be_in_the_future', 'Date of Birth cannot be in the future.');
                this.deliveryBoys.dob = "";
            } else {
                this.dobvalidationError = "";
            }
        },
        validateMobileNumber() {
            const mobileRegex = /^[0-9]{1,16}$/; // Regular expression for numeric values with a maximum of 16 digits

            if (!mobileRegex.test(this.deliveryBoys.mobile)) {
                this.mobilevalidationError = __('mobile_number_must_be_numeric_and_should_not_exceed_16_digits', 'Mobile Number must be numeric and should not exceed 16 digits.');
                this.deliveryBoys.mobile = null;
            } else {
                this.mobilevalidationError = null;
            }
        },
        validateAccountNumber() {
            if (this.deliveryBoys.bank_account_number < 1) {
                this.account_numbervalidationError = __('account_number_must_be_numeric_value', 'Account Number must be numeric value.');
                this.deliveryBoys.bank_account_number = null;
            } else {
                this.account_numbervalidationError = null;
            }
        },
        changeBonusType() {
            if (this.deliveryBoys.bonus_type == 0) {
                this.deliveryBoys.bonus_percentage = 0;
                this.deliveryBoys.bonus_min_amount = 0;
                this.deliveryBoys.bonus_max_amount = 0;
            } else {
                this.deliveryBoys.bonus_percentage = this.record ? this.record.bonus_percentage : "";
                this.deliveryBoys.bonus_min_amount = this.record ? this.record.bonus_min_amount : "";
                this.deliveryBoys.bonus_max_amount = this.record ? this.record.bonus_max_amount : "";
            }
        },
        validateCommission() {
            if (this.deliveryBoys.bonus_percentage < 1 || this.deliveryBoys.bonus_percentage > 100) {
                this.bonusValidationMessage = this.__('percentage_must_be_between_1_and_100');
                this.deliveryBoys.bonus_percentage = "";
            } else {
                this.bonusValidationMessage = null;
            }
        },
        getCities() {
            return axios.get(this.$sellerApiUrl + '/cities')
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
        getAllowSellerOwnDrivers() {
            axios.get(this.$apiUrl + '/delivery_boy/sellers')
                .then((response) => {
                    this.allowSellerOwnDrivers = response.data.allow_seller_own_drivers === true;
                    if (!this.allowSellerOwnDrivers) {
                        this.deliveryBoys.register_to = 'admin';
                        this.deliveryBoys.seller_id = "";
                    }
                })
                .catch(() => {
                    this.allowSellerOwnDrivers = false;
                });
        },
        getSellers() {
            axios.get(this.$apiUrl + '/delivery_boy/sellers', { params: { city_ids: this.city.map(c => c.id) } })
                .then((response) => {
                    this.sellers = response.data.data || [];
                })
                .catch(() => {
                    this.sellers = [];
                });
        },
        onRegisterToChange() {
            if (this.deliveryBoys.register_to !== 'seller') {
                this.seller = null;
                this.deliveryBoys.seller_id = "";
            }
        },
        setSellerId() {
            this.deliveryBoys.seller_id = this.seller ? this.seller.id : "";
        },
        setCityId() {
            // first city kept as the primary one; the full list goes out as city_ids[]
            this.deliveryBoys.city_id = this.city.length ? this.city[0].id : "";
            // sellers depend on the cities: reset the pick and reload the list.
            this.seller = null;
            this.deliveryBoys.seller_id = "";
            this.sellers = [];
            if (this.deliveryBoys.city_id) {
                this.getSellers();
            }
        },
        getCustomFields() {
            return axios.get(this.$apiUrl + '/custom_fields/list', { params: { module: 'delivery_boy', active_only: 1 } })
                .then((response) => {
                    this.customFields = response.data.data || [];
                    const values = {};
                    this.customFields.forEach(field => {
                        values[field.id] = '';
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
        saveRecord: function () {
            if (this.registrationBlocked) {
                this.showError(this.registrationBlockedMessage);
                return;
            }
            if (!this.validateCustomFields()) {
                return;
            }

            let vm = this;
            if (!this.city.length) {
                this.showError(__('select_or_search_city'));
                return;
            }
            if (this.deliveryBoys.register_to === 'seller' && !this.deliveryBoys.seller_id) {
                this.showError(__('please_select_seller', 'Please select a seller'));
                return;
            }

            this.isLoading = true;
            let formObject = this.deliveryBoys;
            let formData = new FormData();
            for (let key in formObject) {
                // Details: the password changes only when filled in.
                if (this.isDetails && (key === 'password' || key === 'confirm_password') && !formObject.password) continue;
                formData.append(key, formObject[key]);
            }
            this.city.forEach(c => formData.append('city_ids[]', c.id));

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

            let url = this.$deliveryBoyApiUrl + (this.isDetails ? '/details' : '/register');
            axios.post(url, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            }).then(res => {
                this.isLoading = false;
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.clearDraft();
                    setTimeout(
                        function () {
                            vm.$swal.close();
                            if (vm.isDetails) {
                                Auth.logout(); // sent for review: sign out (goes to /delivery_boy/login)
                                return;
                            }
                            vm.$router.push({ path: '/delivery_boy/login' })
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
.auth .register-current-file {
    display: inline-flex; align-items: center; gap: 6px; margin: 0 0 6px; padding: 3px 10px; font-size: 12.5px; font-weight: 600;
    border: 1px solid var(--ui-border-strong); border-radius: var(--ui-radius-sm); color: var(--ui-heading); background: var(--ui-surface-muted);
    text-decoration: none;
}
.auth .register-current-file:hover { border-color: var(--theme-primary-500); color: var(--theme-primary-500); }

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
    margin: 0 !important; /* common.css gives .content a 10px margin; keeps sections aligned with the actions row */
    border: 0 !important;
    background: transparent !important;
}

.auth .content > .card-body {
    padding: 0;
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
