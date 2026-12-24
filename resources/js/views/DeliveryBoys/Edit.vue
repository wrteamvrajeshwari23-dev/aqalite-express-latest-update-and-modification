<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" size="lg" scrollable no-close-on-backdrop
        no-fade static>
        <template #footer><div class="d-flex flex-wrap justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">{{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('spinning')"></b-spinner>
            </b-button>
        </div></template>
        <form ref="my-form" @submit.prevent="saveRecord">
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="name">{{ __('name') }}</label>
                        <input type="text" name="name" id="name" v-model="deliveryBoys.name" class="form-control"
                            :placeholder="__('enter_name', 'Enter name')">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="dob">{{ __('date_of_birth') }}</label>
                        <AppDatePicker id="dob" name="dob" v-model="deliveryBoys.dob" required :max="todayDate"
                            :placeholder="__('enter_date_of_birth', 'Enter date of birth')" @change="validateDateOfBirth" />
                        <span v-if="validationError" class="error">{{ validationError }}</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="mobile">{{ __('mobile') }}</label>
                        <input type="number" name="mobile" id="mobile" v-model="deliveryBoys.mobile"
                            class="form-control" :placeholder="__('enter_mobile_number', 'Enter mobile number')" @input="validateMobileNumber">
                        <span v-if="validationError" class="error">{{ validationError }}</span>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-group">
                        <label for="email">{{ __('email') }}</label>
                        <input type="text" name="email" id="email" v-model="deliveryBoys.email" class="form-control"
                            :placeholder="__('enter_email', 'Enter email')">
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-group">
                        <label for="password">{{ __('password') }}</label>
                        <input type="password" name="password" id="password" v-model="deliveryBoys.password"
                            class="form-control" :placeholder="__('enter_password', 'Enter password')">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="confirm_password">{{ __('confirm_password') }}</label>
                        <input type="password" name="confirm_password" id="confirm_password"
                            v-model="deliveryBoys.confirm_password" class="form-control"
                            :placeholder="__('enter_password_again', 'Enter password again')">
                    </div>
                </div>


                <div class="col-md-6">
                    <div class="form-group">
                        <label for="driving_license">{{ __('driving_license') }}</label>
                        <file-drop-zone id="driving_license" name="driving_license" accept="" @change="handleFileUploadLicense" />

                        <div class="row mt-2" v-if="deliveryBoys.driving_license_url">
                            <div v-if="isImage(deliveryBoys.driving_license_url)" class="col-md-2">
                                <img class="custom-image" :src="deliveryBoys.driving_license_url"
                                    :title="__('driving_license', 'Driving License')" :alt="__('driving_license', 'Driving License')" />
                            </div>
                            <div v-else class="col-md-2 mt-2">
                                <a target="_blank" :href="deliveryBoys.driving_license_url" data-preview :data-preview-name="__('driving_license')" class="badge bg-success"> <i
                                        class="fa fa-eye"></i>
                                    {{ __('identity_card') }}</a>
                            </div>
                        </div>

                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="national_identity_card">{{ __('national_identity_card') }}</label>
                        <file-drop-zone id="national_identity_card" name="national_identity_card" accept="" @change="handleFileUploadCard" />

                        <div class="row mt-2" v-if="deliveryBoys.national_identity_card_url">
                            <div v-if="isImage(deliveryBoys.national_identity_card_url)" class="col-md-2">
                                <img class="custom-image" :src="deliveryBoys.national_identity_card_url"
                                    :title="__('national_identity_card', 'National Identity Card')" :alt="__('national_identity_card', 'National Identity Card')" />
                            </div>
                            <div v-else class="col-md-2 mt-2">
                                <a target="_blank" :href="deliveryBoys.national_identity_card_url" data-preview :data-preview-name="__('national_identity_card')"
                                    class="badge bg-success"> <i class="fa fa-eye"></i> {{ __('identity_card') }}</a>
                            </div>
                        </div>

                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="bonus">{{ __('bonus') }} (%)</label>
                        <input type="number" name="bonus" id="bonus" v-model="deliveryBoys.bonus" class="form-control"
                            :placeholder="__('enter_bonus_percent', 'Enter Bonus (%)')">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="ifsc_code">{{ __('bank_ifsc_code') }}</label>
                        <input type="text" name="ifsc_code" id="ifsc_code" v-model="deliveryBoys.ifsc_code"
                            class="form-control" :placeholder="__('enter_bank_ifsc_code', 'Enter bank\'s IFSC code')">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="bank_name">{{ __('bank_name') }}</label>
                        <input type="text" name="bank_name" id="bank_name" v-model="deliveryBoys.bank_name"
                            class="form-control" :placeholder="__('enter_bank_name', 'Enter bank name')">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="account_number">{{ __('account_number') }}</label>
                        <input type="number" name="account_number" id="account_number"
                            v-model="deliveryBoys.bank_account_number" class="form-control"
                            :placeholder="__('enter_account_number', 'Enter account number')" @input="validateAccountNumber">
                        <span v-if="validationError" class="error">{{ validationError }}</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="account_name">{{ __('bank_account_name') }}</label>
                        <input type="text" name="account_name" id="account_name" v-model="deliveryBoys.account_name"
                            class="form-control" :placeholder="__('enter_bank_account_name', 'Enter bank account name')">
                    </div>
                </div>
                <div class="col-md-6 form-group">
                    <label for="city_name">{{ __('select_or_search_city') }}</label>
                    <AppSelect id="city_name" v-model="deliveryBoys.city_id" :options="cities || []" @change="onCityPicked"
                        :placeholder="__('select_and_search_city', 'Select & Search City')">
                        <template #option="{ option }">{{ option.formatted_address || option.name }}</template>
                    </AppSelect>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="address">{{ __('address') }}</label>
                        <textarea name="address" id="address" v-model="deliveryBoys.address" rows='3'
                            class="form-control" :placeholder="__('enter_address', 'Enter address')"></textarea>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="other_payment_info">{{ __('other_payment_information') }}</label>
                        <textarea name="other_payment_info" id="other_payment_info"
                            v-model="deliveryBoys.other_payment_information" rows='3' class="form-control"
                            :placeholder="__('enter_other_payment_information', 'Enter other payment information')"></textarea>
                    </div>
                </div>

                <div class="col-md-12" v-if="deliveryBoys.id">
                    <div class="form-group">
                        <label>{{ __('status') }}</label>
                        <b-form-radio-group v-model="deliveryBoys.status" :options="[
                            { text: __('registered'), 'value': 0 },
                            { text: __('active'), 'value': 1 },
                            { text: __('rejected', 'Rejected'), 'value': 2 },
                            { text: __('deactive'), 'value': 3 },
                            { text: __('blocked', 'Blocked'), 'value': 4 },
                        ]" buttons button-variant="outline-primary" class="d-flex flex-wrap db-status-group" required></b-form-radio-group>

                    </div>
                </div>
                <div v-if="[2, 3].includes(deliveryBoys.status)" class="form-group col-md-12">
                    <div class="form-group">
                        <label for="remark">{{ __('remark') }}</label>
                        <textarea class="form-control" name="remark" id="remark" v-model="deliveryBoys.remark"
                            :placeholder="__('add_remark_for_this_status', 'Add a remark for this status...')"></textarea>
                    </div>
                </div>

                <!-- Custom Fields -->
                <template v-if="customFields.length">
                    <div class="col-md-12">
                        <h6 class="db-section-title">{{ __('custom_fields') }}</h6>
                    </div>
                    <div class="col-md-6" v-for="field in translatedCustomFields" :key="field.id">
                        <div class="form-group">
                            <label>{{ field.name }}
                                <span v-if="field.is_required" class="text-danger">*</span></label>

                            <textarea v-if="field.type === 'textarea'" class="form-control"
                                v-model="customFieldValues[field.id]" :placeholder="field.name"></textarea>

                            <AppSelect v-else-if="field.type === 'dropdown'" v-model="customFieldValues[field.id]"
                                :options="field.options || []" :placeholder="__('select', 'Select')" />

                            <template v-else-if="field.type === 'file'">
                                <file-drop-zone compact accept="" @change="handleCustomFieldFile($event, field.id)" />
                                <a v-if="customFieldExistingFileUrl(field.id)" :href="customFieldExistingFileUrl(field.id)"
                                    target="_blank" class="badge bg-success mt-1"><i class="fa fa-eye"></i> {{ __('view', 'View') }}</a>
                            </template>

                            <custom-field-date v-else-if="field.type === 'date'" v-model="customFieldValues[field.id]"
                                :placeholder="field.name"></custom-field-date>
                            <input v-else :type="field.type === 'number' ? 'number' : 'text'" class="form-control"
                                v-model="customFieldValues[field.id]" :placeholder="field.name">
                        </div>
                    </div>
                </template>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';

export default {
    props: ['record'],
    components: {
    },
    data: function () {
        return {

            language_id: 46,
            languages: [],
            defaultLanguage: null,
            currentLanguage: null,

            translations: {},


            isLoading: false,
            city: "",
            cities: [],
            deliveryBoys: {
                language_id: this.currentLanguage.id,
                id: this.record ? this.record.id : null,
                admin_id: this.record ? this.record.admin_id : "",
                name: this.record ? this.record.name : "",
                mobile: this.record ? this.record.mobile : "",
                email: this.record ? this.record.admin.email : "",
                password: "",
                confirm_password: "",
                dob: this.record ? this.record.dob : "",
                bonus: this.record ? this.record.bonus : "",

                driving_license: "",
                driving_license_url: this.record ? this.$storageUrl + this.record.driving_license : "",
                national_identity_card: "",
                national_identity_card_url: this.record ? this.$storageUrl + this.record.national_identity_card : "",

                ifsc_code: this.record ? this.record.ifsc_code : "",
                bank_name: this.record ? this.record.bank_name : "",
                bank_account_number: this.record ? this.record.bank_account_number : "",
                account_name: this.record ? this.record.account_name : "",
                address: this.record ? this.record.address : "",
                other_payment_information: this.record ? this.record.other_payment_information : "",
                city_id: this.record ? this.record.city_id : "",
                status: this.record ? this.record.status : 0,
                remark: this.record ? this.record.remark : ""
            },
            validationError: null,

            customFields: [],
            customFieldValues: {},
            customFieldFiles: {},
            customFieldExistingValues: this.record && this.record.custom_field_values ? this.record.custom_field_values : {},
            currentDisplayLanguageId: null,
            activeDisplayLanguages: [],
        };
    },
    created: function () {
        this.getCities();
        this.fetchActiveDisplayLanguages();
        this.getCustomFields();
    },
    computed: {
        // Latest allowed date of birth (local date, YYYY-MM-DD).
        todayDate() {
            const d = new Date();
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        },
        isDefaultLanguage() {
            return this.deliveryBoys.language_id === this.defaultLanguage.id
        },
        modal_title: function () {
            let title = this.deliveryBoys.id ? __('edit') : __('add');
            title += __('delivery_boys');
            return title;
        },
        // Custom fields shown to the end user in the current app locale, falling back to the
        // default-language name/options when no translation exists for it.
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
        fetchActiveDisplayLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data && Array.isArray(response.data.data)) {
                        this.activeDisplayLanguages = response.data.data;

                        const appLocale = window.appLocale || 'en';

                        const currentLanguage = this.activeDisplayLanguages.find(
                            lang => lang.code === appLocale
                        );

                        if (currentLanguage) {
                            this.currentDisplayLanguageId = currentLanguage.id;
                        } else {
                            const defaultLanguage = this.activeDisplayLanguages.find(
                                lang => lang.is_default === 1
                            );
                            if (defaultLanguage) {
                                this.currentDisplayLanguageId = defaultLanguage.id;
                            }
                        }
                    }
                })
                .catch(error => {
                    console.error('Error loading languages:', error);
                });
        },
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
        handleFileUploadLicense(file) {
            if (!file) return;
            this.deliveryBoys.driving_license = file;
            this.deliveryBoys.driving_license_url = URL.createObjectURL(file);
        },
        handleFileUploadCard(file) {
            if (!file) return;
            this.deliveryBoys.national_identity_card = file;
            this.deliveryBoys.national_identity_card_url = URL.createObjectURL(file);
        },
        validateDateOfBirth() {
            const selectedDate = new Date(this.deliveryBoys.dob);
            const currentDate = new Date();
            if (selectedDate > currentDate) {
                this.validationError = __('date_of_birth_cannot_be_in_future', 'Date of Birth cannot be in the future.');
            } else {
                this.validationError = null;
            }
        },
        validateMobileNumber() {

            if (this.deliveryBoys.mobile < 0) {
                this.validationError = __('mobile_number_must_be_numeric', 'Mobile Number must be numeric value.');
                this.deliveryBoys.mobile = null;
            } else {
                this.validationError = null;
            }
        },
        validateAccountNumber() {
            if (this.deliveryBoys.bank_account_number < 1) {
                this.validationError = __('account_number_must_be_numeric', 'Account Number must be numeric value.');
                this.deliveryBoys.bank_account_number = null;
            } else {
                this.validationError = null;
            }
        },
        getCities() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/cities')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.cities = data.data

                    if (this.deliveryBoys.id) {
                        this.city = this.cities.filter((item) => {
                            return item.id === this.record.city_id;
                        });
                    }
                });
        },
        // The picker binds deliveryBoys.city_id; keep the city object in step.
        onCityPicked(id) {
            this.city = (this.cities || []).find(c => String(c.id) === String(id)) || '';
            if (this.city) this.setCityId();
        },
        setCityId() {
            this.deliveryBoys.city_id = this.city.id;
        },
        getCustomFields() {
            axios.get(this.$apiUrl + '/custom_fields/list', { params: { module: 'delivery_boy', active_only: 1 } })
                .then((response) => {
                    this.customFields = response.data.data || [];
                    const values = {};
                    this.customFields.forEach(field => {
                        const existing = this.customFieldExistingValues[field.id];
                        values[field.id] = (field.type !== 'file' && existing !== undefined) ? existing : '';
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
        customFieldExistingFileUrl(fieldId) {
            // Private documents come with a signed, short-lived link from the server (record.custom_field_urls).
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

        saveRecord: function () {
            if (!this.deliveryBoys.id && !this.isDefaultLanguage) {
                this.showMessage('warning', __('default_language_required_first', 'Please save default language first'))
                return
            }

            if (!this.validateCustomFields()) {
                return;
            }

            let formData = new FormData()

            for (let key in this.deliveryBoys) {
                formData.append(key, this.deliveryBoys[key])
            }
            let vm = this;
            this.isLoading = true;
            let formObject = this.deliveryBoys;
            // let formData = new FormData();
            for (let key in formObject) {
                formData.append(key, formObject[key]);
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
                formData.append('custom_field_values', JSON.stringify(textValues));

                this.customFields.forEach(field => {
                    if (field.type === 'file' && this.customFieldFiles[field.id]) {
                        formData.append('custom_field_file_' + field.id, this.customFieldFiles[field.id]);
                    }
                });
            }

            const isUpdate = !!this.deliveryBoys.id;
            let url = this.$apiUrl + '/delivery_boys/save';
            if (isUpdate) {
                url = this.$apiUrl + '/delivery_boys/update';
            }

            axios.post(url, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            }).then(res => {
                let data = res.data;

                if (data.status === 1) {

                    const message = isUpdate
                        ? __('delivery_boy_updated_successfully', 'Delivery boy updated successfully')
                        : __('delivery_boy_saved_successfully', 'Delivery boy saved successfully');

                    this.$eventBus.$emit('deliveryBoysSaved', message);

                    this.hideModal();
                } else {
                    this.showError(data.message);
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
    },
    mounted() {
        this.showModal();
    }
}
</script>

<style scoped>
@import "../../../../node_modules/vue-multiselect/dist/vue-multiselect.min.css";

.db-section-title {
    margin: 8px 0 12px;
    padding-top: 16px;
    border-top: 1px solid var(--ui-border);
    font-size: 15px;
    font-weight: 700;
    color: var(--ui-heading);
}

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

.custom-image {
    width: 100%;
    max-width: 96px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
}
</style>
