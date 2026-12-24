<template>
    <div>
        <!-- Page title + breadcrumb: the rider's own profile, or the admin create / edit form -->
        <page-header v-if="$roleDeliveryBoy === login_user.role.name" :title="__('my_profile')" home-to="/delivery_boy/dashboard" spacing="mb-3" />
        <page-header v-else :title="(id ? __('edit') : __('create')) + ' ' + __('delivery_boy')"
            :crumbs="[{ label: __('manage_delivery_boy'), to: '/delivery_boys' }]" spacing="mb-3" />
            <div class="row">
                <div class="col-12 col-md-12 order-md-1 order-last">
                        <form ref="my-form" @submit.prevent="saveRecord" @input="ucTouched = true" @change="ucTouched = true">
                    <div class="card db-form-card">
                        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2" v-if="this.$roleDeliveryBoy !== this.login_user.role.name">
                            <h4 class="db-section-title mb-0">{{ __('delivery_boy') }}</h4>
                            <span>
                                <router-link to="/delivery_boys" class="btn btn-sm btn-outline-secondary" v-b-tooltip.hover
                                    :title="__('view_delivery_boys', 'View Delivery Boys')"><i class="fa fa-list me-1"></i>{{ __('view_delivery_boys') }}</router-link>
                            </span>
                        </div>

                            <div class="card-body">

                                <!-- Language Tabs for Translatable Fields -->
                                <b-tabs v-model:index="activeLanguageTab" v-if="languages.length > 0"
                                    :key="'lang-tabs-' + languagesKey" content-class="mt-3">
                                    <!-- Default Language Tab (All main form fields) -->
                                    <b-tab v-for="(lang, index) in languages.filter(lang => lang.is_default)" :key="'lang-tab-' + lang.id" lazy>
                                        <template #title>
                                            <span :class="{ 'text-primary': lang.is_default }">
                                                {{ lang.name }}
                                            </span>
                                        </template>

                                        <!-- Translate buttons -->
                                        <div class="mb-3 d-flex flex-wrap gap-2" v-if="lang.is_default && languages.length > 1">
                                            <b-button size="sm" variant="outline-primary"
                                                @click="translateEmpty(lang)" v-b-tooltip.hover
                                                :title="__('only_empty_fields_will_be_translated_existing_content_will_not_be_changed')"
                                                :disabled="loadingEmpty">
                                                <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>

                                            <b-button size="sm" variant="outline-danger"
                                                @click="translateOverwrite(lang)" v-b-tooltip.hover
                                                :title="__('all_fields_will_be_translated_and_existing_content_will_be_overwritten')"
                                                :disabled="loadingOverwrite">
                                                <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite')
                                                }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>

                                            <div v-if="translateSuccessMessage"
                                                class="text-success w-100 small font-weight-bold">
                                                {{ translateSuccessMessage }}
                                            </div>
                                        </div>
                                        <!-- Translate buttons END -->
                                    </b-tab>

                                    <!-- Other Language Tabs (ONLY Translatable Fields - No other fields) -->
                                    <b-tab v-for="(lang, index) in languages.filter(lang => !lang.is_default)" :key="'lang-tab-' + lang.id" lazy>
                                        <template #title>
                                            <span>
                                                {{ lang.name }}
                                            </span>
                                        </template>

                                        <div class="row">
                                            <!-- Name (Translatable) -->
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label for="name">{{ __('name') }}</label>
                                                    <input type="text" name="name" :id="'name_' + lang.id"
                                                        v-model="translations[lang.id].name" class="form-control"
                                                        :placeholder="__('name')">
                                                </div>
                                            </div>
                                        </div>
                                    </b-tab>
                                </b-tabs>

                                <!-- Main Form Fields (Only show when default language tab is active or no tabs) -->
                                <div
                                    v-if="!languages.length || (defaultLanguage && getCurrentLanguage() && getCurrentLanguage().is_default)">
                                    <!-- Personal Information Section -->
                                    <div class="row mt-3">
                                        <!-- Name (Default Language) -->
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="name">{{ __('name') }}<span
                                                        class="text-danger text-xs">*</span></label>
                                                <input type="text" name="name" id="name" v-if="defaultLanguage"
                                                    v-model="translations[defaultLanguage.id].name" class="form-control"
                                                    :placeholder="__('name')">
                                            </div>
                                        </div>

                                        <!-- Date Of Birth -->
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="dob">{{ __('date_of_birth') }} <span
                                                        class="text-danger text-xs">*</span></label>
                                                <AppDatePicker id="dob" name="dob" v-model="deliveryBoys.dob" required :max="todayDate"
                                                    :placeholder="__('date_of_birth')" @change="validateDateOfBirth" />
                                                <span v-if="dobvalidationError" class="error">{{ dobvalidationError
                                                }}</span>
                                            </div>
                                        </div>

                                        <!-- Mobile -->
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="mobile">{{ __('mobile') }}<span
                                                        class="text-danger text-xs">*</span></label>
                                                <input type="number" name="mobile" id="mobile"
                                                    v-model="deliveryBoys.mobile" class="form-control"
                                                    :placeholder="__('mobile_no')" @input="validateMobileNumber">
                                                <span v-if="mobilevalidationError" class="error">{{
                                                    mobilevalidationError }}</span>
                                            </div>
                                        </div>

                                        <!-- Email -->
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="email">{{ __('email') }}<span
                                                        class="text-danger text-xs">*</span></label>
                                                <input type="text" name="email" id="email" v-model="deliveryBoys.email"
                                                    :readonly="this.$roleDeliveryBoy === this.login_user.role.name"
                                                    class="form-control" :placeholder="__('email')">
                                            </div>
                                        </div>

                                        <!-- Password (only for admin) -->
                                        <div class="col-md-6"
                                            v-if="this.$roleDeliveryBoy !== this.login_user.role.name">
                                            <div class="form-group">
                                                <label for="password">{{ __('password') }}<span
                                                        class="text-danger text-xs" v-if="!deliveryBoys.id">*</span></label>
                                                <div class="input-group">
                                                    <input :type="showPassword ? 'text' : 'password'" name="password"
                                                        id="password" v-model="deliveryBoys.password"
                                                        class="form-control" :placeholder="__('password')">
                                                    <button type="button" v-on:click="showPassword = !showPassword"
                                                        class="btn btn-outline-secondary db-pw-toggle">
                                                        <img v-if="showPassword"
                                                            :src="$baseUrl + '/images/icons/show_password.svg'"
                                                            class="db-pw-icon" />
                                                        <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'"
                                                            class="db-pw-icon" />
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Confirm Password (only for admin) -->
                                        <div class="col-md-6"
                                            v-if="this.$roleDeliveryBoy !== this.login_user.role.name">
                                            <div class="form-group">
                                                <label for="confirm_password">{{ __('confirm_password') }}<span
                                                        class="text-danger text-xs"
                                                        v-if="!deliveryBoys.id || deliveryBoys.password">*</span></label>
                                                <div class="input-group">
                                                    <input :type="showConfirmPassword ? 'text' : 'password'"
                                                        name="confirm_password" id="confirm_password"
                                                        v-model="deliveryBoys.confirm_password" class="form-control"
                                                        :placeholder="__('confirm_password')">
                                                    <button type="button"
                                                        v-on:click="showConfirmPassword = !showConfirmPassword"
                                                        class="btn btn-outline-secondary db-pw-toggle">
                                                        <img v-if="showConfirmPassword"
                                                            :src="$baseUrl + '/images/icons/show_password.svg'"
                                                            class="db-pw-icon" />
                                                        <img v-else :src="$baseUrl + '/images/icons/hide_password.svg'"
                                                            class="db-pw-icon" />
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Select or Search City -->
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label for="city_name">{{ __('select_or_search_city') }}<span
                                                        class="text-danger text-xs">*</span></label>
                                                <!-- AppSelect works with ids; the page keeps the chosen city objects. -->
                                                <AppSelect id="city_name" multiple :options="cities || []"
                                                    :model-value="city.map(c => c.id)"
                                                    @update:model-value="ids => city = ids.map(id => (cities || []).find(c => String(c.id) === String(id))).filter(Boolean)"
                                                    @change="setCityId" :placeholder="__('select_or_search_city')">
                                                    <template #option="{ option }">{{ option.formatted_address || option.name }}</template>
                                                </AppSelect>
                                            </div>
                                        </div>

                                    </div>
                                </div>
                            </div>
                    </div>

                    <div v-if="!languages.length || (defaultLanguage && getCurrentLanguage() && getCurrentLanguage().is_default)">
                                    <!-- Bonus Details Section -->
                                    <div class="card db-form-card">
                                        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                                            <h4 class="db-section-title mb-0">{{ __('delivery_boy_bonus_details') }}</h4>
                                            <div class="d-flex flex-wrap gap-2" v-if="this.$roleDeliveryBoy !== this.login_user.role.name">
                                                <b-button @click="resetBonus" v-if="deliveryBoys.id" type="button"
                                                    variant="outline-secondary" size="sm">
                                                    {{ __('reset_bonus') }}
                                                </b-button>
                                                <b-button @click="getBonusSettings"
                                                    v-if="$deliveryBoyBonusSettings == 1" type="button"
                                                    variant="primary" size="sm">
                                                    {{ __('add_default_bonus') }}
                                                </b-button>
                                            </div>
                                        </div>
                                        <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6 col-xl-3">
                                                <div class="form-group">
                                                    <label for="bonus_type">{{ __('bonus_type') }}<span
                                                            class="text-danger text-xs">*</span></label>
                                                    <AppSelect id="bonus_type" v-model="deliveryBoys.bonus_type" @change="changeBonusType"
                                                        :disabled="$roleDeliveryBoy === login_user.role.name" :placeholder="__('select')"
                                                        :options="[{ id: '1', name: __('commission') }, { id: '0', name: __('fixed_salaried') }]" />
                                                </div>
                                            </div>
                                            <div v-if="deliveryBoys.bonus_type == 1" class="col-md-6 col-xl-3">
                                                <div class="form-group">
                                                    <label for="bonus_percentage">{{ __('bonus_percentage') }}<span
                                                            class="text-danger text-xs">*</span></label>
                                                    <input type="number" min="0.1" max="100" step="0.1"
                                                        name="bonus_percentage" id="bonus_percentage"
                                                        v-model="deliveryBoys.bonus_percentage" class="form-control"
                                                        :placeholder="__('bonus_percentage')"
                                                        :readonly="this.$roleDeliveryBoy === this.login_user.role.name">
                                                </div>
                                            </div>
                                            <div v-if="deliveryBoys.bonus_type == 1" class="col-md-6 col-xl-3">
                                                <div class="form-group">
                                                    <label for="bonus_min_amount">{{ __('minimum_bonus_amount')
                                                    }}</label>
                                                    <input type="number" min="0" step="0.1" required
                                                        class="form-control" name="bonus_min_amount"
                                                        id="bonus_min_amount" v-model="deliveryBoys.bonus_min_amount"
                                                        :placeholder="__('minimum_bonus_amount', 'Minimum bonus amount')"
                                                        :readonly="this.$roleDeliveryBoy === this.login_user.role.name"
                                                        @input="validateBonusMinAmount" />
                                                    <span class="form-text text-muted small d-block"
                                                        v-if="this.$roleDeliveryBoy !== this.login_user.role.name">{{
                                                            __('set_0_if_you_want_to_remove_limit') }}</span>
                                                    <span v-if="bonusMinAmountValidationError" class="error">{{
                                                        bonusMinAmountValidationError }}</span>
                                                </div>
                                            </div>
                                            <div v-if="deliveryBoys.bonus_type == 1" class="col-md-6 col-xl-3">
                                                <div class="form-group">
                                                    <label for="bonus_max_amount">{{ __('maximum_bonus_amount')
                                                    }}</label>
                                                    <input type="number" min="0" step="0.1" required
                                                        class="form-control" name="bonus_max_amount"
                                                        id="bonus_max_amount" v-model="deliveryBoys.bonus_max_amount"
                                                        :placeholder="__('maximum_bonus_amount')"
                                                        :readonly="this.$roleDeliveryBoy === this.login_user.role.name"
                                                        @input="validateBonusMaxAmount" />
                                                    <span class="form-text text-muted small d-block"
                                                        v-if="this.$roleDeliveryBoy !== this.login_user.role.name">{{
                                                            __('set_0_if_you_want_to_remove_limit') }}</span>
                                                    <span v-if="bonusMaxAmountValidationError" class="error">{{
                                                        bonusMaxAmountValidationError }}</span>
                                                </div>
                                            </div>
                                        </div>
                                        </div>
                                    </div>

                                    <!-- Status Section (only for edit mode) -->
                                    <div class="card db-form-card"
                                        v-if="deliveryBoys.id && this.$roleDeliveryBoy !== this.login_user.role.name">
                                        <div class="card-header">
                                            <h4 class="db-section-title mb-0">{{ __('status') }}</h4>
                                        </div>
                                        <div class="card-body">
                                    <div class="row">
                                        <div class="col-lg-8">
                                            <div class="form-group">
                                                <label>{{ __('status') }}<span
                                                        class="text-danger text-xs">*</span></label>
                                                <b-form-radio-group v-model="deliveryBoys.status" :options="[
                                                    { text: __('registered'), 'value': 0 },
                                                    { text: __('active'), 'value': 1 },
                                                    { text: __('rejected', 'Rejected'), 'value': 2 },
                                                    { text: __('deactive'), 'value': 3 },
                                                    { text: __('blocked', 'Blocked'), 'value': 4 },
                                                ]" buttons button-variant="outline-primary"
                                                    class="d-flex flex-wrap db-status-group"
                                                    required></b-form-radio-group>
                                            </div>
                                        </div>
                                        <div class="col-lg-4" v-if="[2, 3, 4].includes(deliveryBoys.status)">
                                            <div class="form-group">
                                                <label for="remark">{{ __('remark') }}<span
                                                        class="text-danger text-xs">*</span></label>
                                                <textarea class="form-control" name="remark" id="remark" required
                                                    v-model="deliveryBoys.remark"
                                                    :placeholder="__('remark')"></textarea>
                                            </div>
                                        </div>
                                    </div>
                                        </div>
                                    </div>

                                    <!-- Documents: driving licence and national ID (the "Driving License" / "National ID Card"
                                         custom fields when they exist, else the legacy upload fields the API maps onto them) -->
                                    <div class="card db-form-card">
                                        <div class="card-header">
                                            <h4 class="db-section-title mb-0">{{ __('documents', 'Documents') }}</h4>
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="col-md-6" v-for="doc in documentFields" :key="doc.key">
                                                    <div class="form-group">
                                                        <label :for="'doc_' + doc.key">{{ doc.label }}
                                                            <span v-if="doc.field && doc.field.is_required" class="text-danger">*</span></label>
                                                        <div class="db-doc-row">
                                                            <receipt-thumb v-if="doc.url" :url="doc.url" :name="doc.label" :size="56" />
                                                            <file-drop-zone class="flex-grow-1" :id="'doc_' + doc.key" compact accept=""
                                                                @change="setDocumentFile(doc, $event)" />
                                                        </div>
                                                        <small class="text-muted">{{ doc.url ? __('upload_to_replace_document', 'Upload a new file to replace the current one.') : __('image_or_pdf_up_to_5mb', 'Image or PDF, up to 5 MB.') }}</small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Custom Fields -->
                                    <div class="card db-form-card" v-if="visibleCustomFields.length">
                                        <div class="card-header">
                                            <h4 class="db-section-title mb-0">{{ __('custom_fields') }}</h4>
                                        </div>
                                        <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6" v-for="field in visibleCustomFields" :key="field.id">
                                            <div class="form-group">
                                                <label>{{ field.name }}
                                                    <span v-if="field.is_required" class="text-danger">*</span></label>

                                                <textarea v-if="field.type === 'textarea'" class="form-control"
                                                    v-model="customFieldValues[field.id]"
                                                    :placeholder="field.name"></textarea>

                                                <AppSelect v-else-if="field.type === 'dropdown'" v-model="customFieldValues[field.id]"
                                                    :options="field.options || []" :placeholder="__('select', 'Select')" />

                                                <template v-else-if="field.type === 'file'">
                                                    <file-drop-zone compact accept=""
                                                        @change="handleCustomFieldFile($event, field.id)" />
                                                    <a v-if="customFieldExistingFileUrl(field.id)"
                                                        :href="customFieldExistingFileUrl(field.id)" target="_blank"
                                                        data-preview :data-preview-name="field.name"
                                                        class="badge bg-success mt-1"><i class="fa fa-eye"></i> {{ __('view', 'View') }}</a>
                                                </template>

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
                    </div>
                            <!-- End of Main Form Fields (only visible on default language tab) -->

                            <!-- Action Buttons (admins: sticky at the bottom of the screen while the form scrolls) -->
                            <div class="db-form-actions" :class="{ 'db-form-actions--sticky': $roleDeliveryBoy !== login_user.role.name }">
                                <span v-if="isFormDirty" class="db-form-dirty me-auto" role="status">
                                    <i class="bi bi-dot" aria-hidden="true"></i>{{ __('unsaved_changes', 'Unsaved changes') }}
                                </span>
                                <template v-if="deliveryBoys.id">
                                    <b-button type="submit" variant="primary" :disabled="isLoading">
                                        {{ __('update') }}
                                        <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </template>
                                <template v-else>
                                    <button v-if="this.$roleDeliveryBoy !== this.login_user.role.name" type="reset"
                                        class="btn btn-outline-secondary">{{ __('clear') }}</button>
                                    <button v-else type="button" class="btn btn-outline-secondary" @click="$router.go(-1)">{{
                                        __('back') }}</button>
                                    <b-button type="submit" variant="primary" :disabled="isLoading">
                                        {{ __('save') }}
                                        <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </template>
                            </div>
                        </form>

                </div>
            </div>
    </div>
</template>
<script>
import axios from "axios";
import Select2 from 'vue3-select2-component';

import Auth from '../../Auth.js';
import TranslationHelper from '../../mixins/TranslationHelper.js';
import UnsavedChanges from '../../mixins/UnsavedChanges.js';
import ReceiptThumb from '../../components/ReceiptThumb.vue';

export default {
    mixins: [TranslationHelper, UnsavedChanges],
    components: {
        Select2,
        ReceiptThumb,
    },
    data: function () {
        return {
            activeLanguageTab: 0,
            languagesKey: 0,
            currentLanguage: null,
            languages: [],
            defaultLanguage: null,


            translations: {},
            login_user: Auth.user,
            isLoading: false,
            showPassword: false,
            showConfirmPassword: false,
            record: null,
            city: [],
            cities: [],
            id: null,
            bonusSettings: null,
            deliveryBoys: {
                language_id: null,
                id: null,
                admin_id: "",
                name: "",
                dob: "",
                mobile: "",
                email: "",
                password: "",
                confirm_password: "",
                city_id: "",

                status: 0,
                remark: "",

                bonus_type: "",
                bonus_percentage: "",
                bonus_min_amount: "",
                bonus_max_amount: "",
            },
            mobilevalidationError: null,
            dobvalidationError: null,
            bonusMinAmountValidationError: null,
            bonusMaxAmountValidationError: null,

            // Translate buttons (defaultLanguageId set when languages load)
            defaultLanguageId: null,
            translatableFields: ['name'],
            translateSuccessMessage: '',
            loadingEmpty: false,
            loadingOverwrite: false,

            // Custom fields
            customFields: [],
            customFieldValues: {},
            customFieldFiles: {},
            customFieldExistingValues: {},
            // Documents card: files picked for the legacy upload fields (used only when the matching custom field is missing)
            legacyDocFiles: { driving_license: null, national_identity_card: null },
            ucTouched: false, // the admin has typed / picked something (the load-time re-snapshot then stops)
        };
    },
    created: function () {


        this.id = this.$route.params.id;
        if (this.$roleDeliveryBoy === this.login_user.role.name) {
            this.id = this.login_user.delivery_boy.id;
        }
        this.fetchLanguages().then(() => {
            if (this.id) {
                this.deliveryBoys.id = this.id;
                this.getDeliveryBoy();
            }
        });

        this.getCities();
        this.getCustomFields();
    },
    computed: {
        // Latest allowed date of birth (local date, YYYY-MM-DD).
        todayDate() {
            const d = new Date();
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        },
        // Custom fields shown to the end user in the current app locale, falling back to the
        // default-language name/options when no translation exists for it.
        currentDisplayLanguageId: function () {
            if (!Array.isArray(this.languages) || this.languages.length === 0) {
                return null;
            }
            const appLocale = window.appLocale || 'en';
            const currentLanguage = this.languages.find(lang => lang.code === appLocale);
            if (currentLanguage) return currentLanguage.id;
            const defaultLanguage = this.languages.find(lang => lang.is_default === 1);
            return defaultLanguage ? defaultLanguage.id : null;
        },
        // Driving licence + national ID: shown in their own "Documents" card. Each one uses its custom field
        // ("Driving License" / "National ID Card", file type) when that field is active, else the legacy upload field.
        documentFields() {
            const defs = [
                { key: 'driving_license', name: 'Driving License', label: __('driving_license', 'Driving License'), recordUrl: 'driving_license_url' },
                { key: 'national_identity_card', name: 'National ID Card', label: __('national_identity_card', 'National Identity Card'), recordUrl: 'national_identity_card_url' },
            ];
            const list = Array.isArray(this.customFields) ? this.customFields : [];
            return defs.map(d => {
                const field = list.find(f => f.type === 'file' && String(f.name || '').trim().toLowerCase() === d.name.toLowerCase()) || null;
                const url = (field ? this.customFieldExistingFileUrl(field.id) : '') || (this.record && this.record[d.recordUrl]) || '';
                return { ...d, field, url };
            });
        },
        // Custom fields card without the two document fields (they are in the Documents card).
        visibleCustomFields() {
            const docIds = this.documentFields.filter(d => d.field).map(d => d.field.id);
            return this.translatedCustomFields.filter(f => !docIds.includes(f.id));
        },
        translatedCustomFields: function () {
            const list = Array.isArray(this.customFields) ? this.customFields : [];

            if (!this.currentDisplayLanguageId || list.length === 0) {
                return list;
            }

            return list.map(field => {
                const translatedField = { ...field };

                if (Array.isArray(field.translations)) {
                    const translation = field.translations.find(
                        t => t.language_id === this.currentDisplayLanguageId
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
        getCustomFields() {
            axios.get(this.$apiUrl + '/custom_fields/list', { params: { module: 'delivery_boy', active_only: 1 } })
                .then((response) => {
                    this.customFields = response.data.data || [];
                    this.applyCustomFieldValues();
                })
                .catch(() => {
                    this.customFields = [];
                });
        },
        applyCustomFieldValues() {
            const values = {};
            this.customFields.forEach(field => {
                const existing = this.customFieldExistingValues[field.id];
                values[field.id] = (field.type !== 'file' && existing !== undefined) ? existing : '';
            });
            this.customFieldValues = values;
        },
        setDocumentFile(doc, file) {
            this.ucTouched = true;
            if (doc.field) {
                this.customFieldFiles[doc.field.id] = file || null;
            } else {
                this.legacyDocFiles[doc.key] = file || null;
            }
        },
        handleCustomFieldFile(file, fieldId) {
            this.customFieldFiles[fieldId] = file || null;
        },
        customFieldExistingFileUrl(fieldId) {
            // Private documents come with a signed, short-lived link from the server (record.custom_field_urls);
            // older public files keep the plain storage URL.
            const signed = this.record && this.record.custom_field_urls ? this.record.custom_field_urls[fieldId] : '';
            if (signed) return signed;
            const path = this.customFieldExistingValues[fieldId];
            if (path && String(path).indexOf('private_documents/') === 0) return '';
            return path ? this.$storageUrl + path : '';
        },
        validateCustomFields() {
            for (const field of this.customFields) {
                if (!field.is_required) continue;
                if (field.type === 'file') {
                    if (!this.customFieldFiles[field.id] && !this.customFieldExistingValues[field.id]) {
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
        // Get the currently active language based on activeLanguageTab
        getCurrentLanguage() {
            if (!this.languages.length || this.activeLanguageTab === null || this.activeLanguageTab === undefined) {
                return null;
            }
            // Reconstruct the rendered tab order: defaults first, then non-defaults
            const orderedLangs = [
                ...this.languages.filter(l => l.is_default),
                ...this.languages.filter(l => !l.is_default),
            ];
            return orderedLangs[this.activeLanguageTab] || null;
        },
        fetchLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(res => {
                    const langs = res.data.data;

                    this.languages = [];
                    this.translations = {};

                    this.languages = langs;
                    this.languagesKey++;

                    const defaultLang = langs.find(l => l.is_default == 1);

                    if (!defaultLang) {
                        this.showError(__('no_default_language_configured', 'No default language configured.'));
                        return;
                    }


                    this.defaultLanguage = defaultLang;
                    this.defaultLanguageId = defaultLang ? defaultLang.id : null;
                    this.currentLanguage = defaultLang.id;
                    // Set activeLanguageTab to default language index
                    this.activeLanguageTab = langs.findIndex(l => l.id === defaultLang.id);
                    this.deliveryBoys.language_id = defaultLang.id;

                    langs.forEach(lang => {
                        this.translations[lang.id] = {
                            name: '',
                        };
                    });
                });
        },

        validateDateOfBirth() {
            const selectedDate = new Date(this.deliveryBoys.dob);
            const currentDate = new Date();
            if (selectedDate > currentDate) {
                this.dobvalidationError = __('date_of_birth_cannot_be_in_the_future', 'Date of Birth cannot be in the future.');
                this.deliveryBoys.dob = null;
            } else {
                this.dobvalidationError = null;
            }
        },
        validateMobileNumber() {
            if (this.deliveryBoys.mobile < 0) {
                this.mobilevalidationError = __('mobile_number_must_be_numeric', 'Mobile Number must be numeric value.');
                this.deliveryBoys.mobile = null;
            } else {
                this.mobilevalidationError = null;
            }
        },
        validateBonusMinAmount() {

            this.bonusMinAmountValidationError = null;

            const minAmount = parseFloat(this.deliveryBoys.bonus_min_amount);
            const maxAmount = parseFloat(this.deliveryBoys.bonus_max_amount);


            if (minAmount > 0 && maxAmount > 0 && minAmount > maxAmount) {
                this.bonusMinAmountValidationError = __('min_bonus_greater_than_max_bonus', 'Minimum bonus amount cannot be greater than maximum bonus amount.');
                return;
            }

            if (minAmount < 0) {
                this.bonusMinAmountValidationError = __('min_bonus_cannot_be_negative', 'Minimum bonus amount cannot be negative.');
                return;
            }
        },
        validateBonusMaxAmount() {

            this.bonusMaxAmountValidationError = null;

            const minAmount = parseFloat(this.deliveryBoys.bonus_min_amount);
            const maxAmount = parseFloat(this.deliveryBoys.bonus_max_amount);

            if (minAmount > 0 && maxAmount > 0 && maxAmount < minAmount) {
                this.bonusMaxAmountValidationError = __('max_bonus_less_than_min_bonus', 'Maximum bonus amount cannot be less than minimum bonus amount.');
                return;
            }

            if (maxAmount < 0) {
                this.bonusMaxAmountValidationError = __('max_bonus_cannot_be_negative', 'Maximum bonus amount cannot be negative.');
                return;
            }
        },
        getBonusSettings() {
            axios.get(this.$apiUrl + '/delivery_boys/bonus_settings')
                .then((response) => {
                    let data = response.data;
                    this.bonusSettings = data.data

                    if (this.bonusSettings.delivery_boy_bonus_settings == 1) {
                        this.deliveryBoys.bonus_type = this.bonusSettings.delivery_boy_bonus_type;
                        this.deliveryBoys.bonus_percentage = this.bonusSettings.delivery_boy_bonus_percentage;
                        this.deliveryBoys.bonus_min_amount = this.bonusSettings.delivery_boy_bonus_min_amount;
                        this.deliveryBoys.bonus_max_amount = this.bonusSettings.delivery_boy_bonus_max_amount;
                    }
                });
        },
        resetBonus() {
            this.deliveryBoys.bonus_type = this.record ? this.record.bonus_type : 0;
            this.deliveryBoys.bonus_percentage = this.record ? this.record.bonus_percentage : 0;
            this.deliveryBoys.bonus_min_amount = this.record ? this.record.bonus_min_amount : 0;
            this.deliveryBoys.bonus_max_amount = this.record ? this.record.bonus_max_amount : 0;
        },
        changeBonusType() {
            if (this.deliveryBoys.bonus_type == 0) {
                this.deliveryBoys.bonus_percentage = 0;
                this.deliveryBoys.bonus_min_amount = 0;
                this.deliveryBoys.bonus_max_amount = 0;

                this.bonusMinAmountValidationError = null;
                this.bonusMaxAmountValidationError = null;
            } else {
                this.deliveryBoys.bonus_percentage = this.record ? this.record.bonus_percentage : "";
                this.deliveryBoys.bonus_min_amount = this.record ? this.record.bonus_min_amount : "";
                this.deliveryBoys.bonus_max_amount = this.record ? this.record.bonus_max_amount : "";
                // Trigger validation when switching to commission type
                this.validateBonusMinAmount();
                this.validateBonusMaxAmount();
            }
        },

        getCities() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/cities')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    // API returns data.data = { total, cities }; ensure we always set an array for multiselect
                    const raw = data.data;
                    const list = (raw && raw.cities) ? raw.cities : raw;
                    this.cities = Array.isArray(list) ? list : (list && typeof list === 'object' ? Object.values(list) : []);

                    if (this.deliveryBoys.id && this.record && Array.isArray(this.cities)) {
                        this.selectRecordCities();
                    }
                });
        },
        setCityId() {
            this.deliveryBoys.city_id = this.city.length ? this.city[0].id : '';
        },
        // Pre-select every city the driver serves (city_ids), falling back to the single city_id.
        selectRecordCities() {
            const ids = (this.record.city_ids && this.record.city_ids.length)
                ? this.record.city_ids
                : (this.record.city_id ? [this.record.city_id] : []);
            this.city = this.cities.filter(item => ids.includes(item.id));
            this.setCityId();
        },

        // Unsaved-changes guard (mixins/UnsavedChanges.js): an admin editing an existing delivery boy only; the create
        // form and the delivery boy's own profile return a constant (never dirty).
        formState() {
            if (!this.id || this.$roleDeliveryBoy === this.login_user.role.name) return null;
            return { deliveryBoys: this.deliveryBoys, translations: this.translations,
                customFieldValues: this.customFieldValues, customFieldFiles: this.customFieldFiles };
        },
        getDeliveryBoy() {
            axios.get(this.$apiUrl + '/delivery_boys/edit/' + this.id)
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    if (data.status === 1) {
                        this.record = data.data
                        this.translations = {};
                        if (!this.languages.length) return;

                        // Helper: show empty string when value is null, undefined, or string "null"
                        const emptyIfNull = (val) => (val != null && val !== "null") ? val : "";

                        this.translations = {};
                        this.languages.forEach(lang => {
                            let t = this.record.translations?.find(tr => tr.language_id === lang.id);

                            if (lang.is_default) {
                                this.translations[lang.id] = {
                                    name: emptyIfNull(t?.name) || emptyIfNull(this.record.name),
                                };
                            } else {
                                this.translations[lang.id] = {
                                    name: emptyIfNull(t?.name),
                                };
                            }
                        });

                        this.deliveryBoys.id = this.record ? this.record.id : null;
                        this.deliveryBoys.admin_id = emptyIfNull(this.record?.admin_id);
                        this.deliveryBoys.name = emptyIfNull(this.record?.name);
                        this.deliveryBoys.dob = emptyIfNull(this.record?.dob);
                        this.deliveryBoys.mobile = emptyIfNull(this.record?.mobile);
                        this.deliveryBoys.email = (this.record?.admin) ? (this.record.admin.email || '') : '';
                        this.deliveryBoys.password = "";
                        this.deliveryBoys.confirm_password = "";

                        if (Array.isArray(this.cities)) {
                            this.selectRecordCities();
                        }
                        this.deliveryBoys.city_id = emptyIfNull(this.record?.city_id);

                        this.deliveryBoys.status = this.record ? this.record.status : 0;
                        this.deliveryBoys.remark = this.record ? this.record.remark : "";

                        this.deliveryBoys.bonus_type = this.record ? this.record.bonus_type : 0;
                        this.deliveryBoys.bonus_percentage = this.record ? this.record.bonus_percentage : 0;
                        this.deliveryBoys.bonus_min_amount = this.record ? this.record.bonus_min_amount : 0;
                        this.deliveryBoys.bonus_max_amount = this.record ? this.record.bonus_max_amount : 0;

                        this.customFieldExistingValues = this.record?.custom_field_values || {};
                        this.applyCustomFieldValues();

                        // Clean snapshot now, and again once the city select / custom fields have settled (unless the
                        // admin has already started editing).
                        this.captureFormBaseline();
                        setTimeout(() => { if (!this.ucTouched) this.captureFormBaseline(); }, 1200);

                    } else {
                        this.showError(data.message);
                        setTimeout(() => {
                            this.$router.back();
                        }, 1000);
                    }
                }).catch(error => {
                    this.isLoading = false;
                    if (error.request?.statusText) {
                        this.showError(error.request.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    }
                });
        },

        async saveRecord() {
            // --- Client-side validation BEFORE setting isLoading ---
            if (!this.defaultLanguage) {
                this.showError(__('default_language_not_found', 'Default language not loaded.'));
                return;
            }

            const defaultLang = this.defaultLanguage;
            const defaultTrans = this.translations[defaultLang.id];

            const switchToDefault = () => {
                this.activeLanguageTab = this.languages.findIndex(l => l.id === defaultLang.id);
            };

            if (!defaultTrans?.name?.trim()) {
                this.showError(__('please_fill_name_in_default_language', 'Please fill the name in the default language.'));
                switchToDefault();
                return;
            }
            if (!this.deliveryBoys.dob) {
                this.showError(__('please_fill_date_of_birth', 'Please fill the date of birth.'));
                switchToDefault();
                return;
            }
            if (!this.deliveryBoys.mobile) {
                this.showError(__('please_fill_mobile', 'Please fill the mobile number.'));
                switchToDefault();
                return;
            }
            if (!this.deliveryBoys.email) {
                this.showError(__('please_fill_email', 'Please fill the email.'));
                switchToDefault();
                return;
            }
            if (!this.deliveryBoys.city_id) {
                this.showError(__('please_select_city', 'Please select a city.'));
                switchToDefault();
                return;
            }

            const isEdit = !!this.deliveryBoys.id;

            // Password validation: on create required; on edit if filled then confirm must match
            if (!isEdit) {
                if (!this.deliveryBoys.password) {
                    this.showError(__('please_fill_password'));
                    switchToDefault();
                    return;
                }
                if (this.deliveryBoys.password !== this.deliveryBoys.confirm_password) {
                    this.showError(__('password_and_confirm_password_must_match'));
                    switchToDefault();
                    return;
                }
            } else if (this.deliveryBoys.password) {
                if (!this.deliveryBoys.confirm_password) {
                    this.showError(__('please_fill_confirm_password'));
                    switchToDefault();
                    return;
                }
                if (this.deliveryBoys.password !== this.deliveryBoys.confirm_password) {
                    this.showError(__('password_and_confirm_password_must_match'));
                    switchToDefault();
                    return;
                }
            }

            if (!this.validateCustomFields()) {
                return;
            }

            // All client-side checks passed — start loading
            this.isLoading = true;

            try {
                const isEdit = !!this.deliveryBoys.id;
                const fd = new FormData();

                if (isEdit) {
                    fd.append('id', this.deliveryBoys.id);
                }

                // default language
                fd.append('language_id', defaultLang.id);
                fd.append('name', defaultTrans.name);

                // main fields
                fd.append('dob', this.deliveryBoys.dob);
                fd.append('mobile', this.deliveryBoys.mobile);
                fd.append('email', this.deliveryBoys.email);
                fd.append('city_id', this.deliveryBoys.city_id);
                this.city.forEach(c => fd.append('city_ids[]', c.id));
                fd.append('status', this.deliveryBoys.status);
                fd.append('remark', this.deliveryBoys.remark ?? '');
                fd.append('bonus_type', this.deliveryBoys.bonus_type);
                fd.append('bonus_percentage', this.deliveryBoys.bonus_percentage ?? 0);
                fd.append('bonus_min_amount', this.deliveryBoys.bonus_min_amount ?? 0);
                fd.append('bonus_max_amount', this.deliveryBoys.bonus_max_amount ?? 0);

                // password: required on CREATE; on EDIT send only when filled
                if (!isEdit) {
                    fd.append('password', this.deliveryBoys.password ?? '');
                    fd.append('confirm_password', this.deliveryBoys.confirm_password ?? '');
                } else if (this.deliveryBoys.password) {
                    fd.append('password', this.deliveryBoys.password);
                    fd.append('confirm_password', this.deliveryBoys.confirm_password ?? '');
                }

                if (this.customFields.length) {
                    const textValues = {};
                    this.customFields.forEach(field => {
                        if (field.type !== 'file') {
                            textValues[field.id] = this.customFieldValues[field.id] || '';
                        } else if (this.customFieldExistingValues[field.id] && !this.customFieldFiles[field.id]) {
                            textValues[field.id] = this.customFieldExistingValues[field.id];
                        }
                    });
                    fd.append('custom_field_values', JSON.stringify(textValues));

                    this.customFields.forEach(field => {
                        if (field.type === 'file' && this.customFieldFiles[field.id]) {
                            fd.append('custom_field_file_' + field.id, this.customFieldFiles[field.id]);
                        }
                    });
                }

                // Documents without a matching custom field: the legacy upload fields (the API maps them onto the fields).
                Object.keys(this.legacyDocFiles).forEach(key => {
                    if (this.legacyDocFiles[key]) fd.append(key, this.legacyDocFiles[key]);
                });

                const url = isEdit
                    ? this.$apiUrl + '/delivery_boys/update'
                    : this.$apiUrl + '/delivery_boys/save';

                const response = await axios.post(url, fd);

                if (!response.data || response.data.status !== 1) {
                    throw new Error(response.data?.message || __('something_went_wrong'));
                }

                if (!isEdit) {
                    this.deliveryBoys.id = response.data.data?.id;
                }

                // Save non-default language translations
                for (const lang of this.languages) {
                    if (lang.is_default) continue;

                    const t = this.translations[lang.id];
                    if (!t || !t.name) {
                        continue;
                    }

                    const tfd = new FormData();
                    tfd.append('id', this.deliveryBoys.id);
                    tfd.append('language_id', lang.id);
                    tfd.append('name', t.name ?? '');

                    const tRes = await axios.post(this.$apiUrl + '/delivery_boys/update', tfd);
                    if (!tRes.data || tRes.data.status !== 1) {
                        throw new Error(tRes.data?.message || __('something_went_wrong'));
                    }
                }

                this.showMessage('success', isEdit
                    ? (__('delivery_boy_updated_successfully'))
                    : (__('delivery_boy_saved_successfully'))
                );

                // Saved = clean: leaving must not ask about unsaved changes.
                this.captureFormBaseline();
                if (!this.login_user || this.login_user.role_id !== 4) {
                    this.$router.push({ path: '/delivery_boys' });
                }

            } catch (error) {
                this.showError(
                    error.message || error?.response?.data?.message || __('something_went_wrong', 'Something went wrong.')
                );
            } finally {
                this.isLoading = false;
            }
        }

    }
};
</script>
<style scoped>
@import "../../../../node_modules/vue-multiselect/dist/vue-multiselect.min.css";

/* Documents card: current file thumbnail next to the upload box */
.db-doc-row {
    display: flex;
    align-items: center;
    gap: 12px;
}

/* Sectioned form cards */
.db-form-card {
    margin-bottom: 20px;
}

.db-section-title {
    font-size: 16px;
    font-weight: 700;
    color: var(--ui-heading);
}

.db-pw-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    padding: 0;
    border-color: var(--ui-border-strong);
    background: var(--ui-surface);
}

.db-pw-icon {
    width: 18px;
    height: 18px;
    opacity: 0.6;
}

/* Status choices: hide the native radio dot inside the button-style options */
.db-status-group {
    gap: 8px;
}

.db-status-group :deep(.btn) {
    margin: 0;
    border-radius: var(--ui-radius) !important; /* beat BootstrapVue btn-group joined corners */
    font-size: 13px;
    font-weight: 600;
}

.db-status-group :deep(.btn input[type="radio"]) {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}

.db-form-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 10px;
    margin-bottom: 24px;
}

/* Admin edit: the Save bar stays in view at the bottom of the screen */
.db-form-actions--sticky {
    position: sticky;
    bottom: 0;
    z-index: 5;
    align-items: center;
    margin-bottom: 0;
    padding: 12px 16px;
    background: var(--ui-surface);
    border-top: 1px solid var(--ui-border);
    box-shadow: 0 -6px 16px -10px color-mix(in srgb, var(--theme-neutral-950) 35%, transparent);
}
body.theme-dark .db-form-actions--sticky {
    background: var(--ui-surface);
    border-top-color: var(--ui-border);
}
.db-form-dirty {
    align-self: center;
    color: var(--theme-warn-600);
    font-size: 13px;
    font-weight: 600;
}
body.theme-dark .db-form-dirty {
    color: var(--theme-warn-400) !important;
}

@media (max-width: 575.98px) {
    .db-form-actions .btn {
        flex: 1 1 0;
    }
}
</style>