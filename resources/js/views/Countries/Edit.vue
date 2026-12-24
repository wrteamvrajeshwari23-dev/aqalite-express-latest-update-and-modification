<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" scrollable no-close-on-backdrop no-fade
        static size="lg">

        <template #footer><div class="d-flex justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">
                {{ __('cancel') }}
            </b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">
                {{ __('save') }}
                <b-spinner v-if="isLoading" small></b-spinner>
            </b-button>
        </div></template>
        <skeleton-form v-if="isLoadingData" :fields="6" textarea class="p-3"></skeleton-form>
        <form ref="my-form" @submit.prevent="saveRecord">

            <b-tabs v-model:index="activeLanguageTab" content-class="mt-3" v-if="languages.length > 0">
                <b-tab v-for="language in languages" :key="language.id">
                    <template #title>
                        <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                            {{ language.name }}
                        </span>
                    </template>

                    <!-- Translate buttons -->
                    <div class="mb-3 d-flex flex-wrap gap-2" v-if="language.is_default && languages.length > 1">
                        <b-button size="sm" variant="outline-primary" @click="translateEmpty(language)"
                            v-b-tooltip.hover
                            :title="__('only_empty_fields_will_be_translated_existing_content_will_not_be_changed')"
                            :disabled="loadingEmpty">
                            <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                            <b-spinner v-else small></b-spinner>
                        </b-button>
                        <b-button size="sm" variant="outline-danger" @click="translateOverwrite(language)"
                            v-b-tooltip.hover
                            :title="__('all_fields_will_be_translated_and_existing_content_will_be_overwritten')"
                            :disabled="loadingOverwrite">
                            <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span>
                            <b-spinner v-else small></b-spinner>
                        </b-button>
                        <div v-if="translateSuccessMessage" class="text-success w-100 font-weight-bold">
                            {{ translateSuccessMessage }}
                        </div>
                    </div>

                    <div class="row">

                        <!-- Country Name (Translatable) -->
                        <div class="form-group col-md-12">
                            <label>{{ __('name') }} <span v-if="language.is_default" class="text-danger">*</span></label>
                            <input type="text" class="form-control" v-model="translations[language.id].name"
                                :required="language.is_default == 1 ? true : undefined" :placeholder="__('name')">

                        </div>

                        <!-- Default Language Only Fields -->
                        <template v-if="language.is_default">

                            <div class="form-group col-md-6">
                                <label>{{ __('dial_code') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" v-model="dial_code" required :placeholder="__('dial_code')">
                            </div>

                            <div class="form-group col-md-6">
                                <label>{{ __('code') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" v-model="code" required :placeholder="__('code')">
                            </div>

                            <!-- Logo and Status in flex row (side by side) -->
                            <div class="col-md-12 d-flex flex-wrap gap-3">
                                <div class="form-group flex-fill logo-status-col">
                                    <label class="d-block">{{ __('logo') }} <span class="text-danger">*</span></label>
                                    <span v-if="logoError" class="error">{{ logoError }}</span>
                                    <file-drop-zone v-model="logo" name="country_logo"
                                        accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" @change="setLogoFile" />
                                    <div v-if="logo_url" class="mt-2">
                                        <img :src="logo_url" width="120" class="img-thumbnail custom-image">
                                    </div>
                                </div>
                                <div class="form-group flex-fill logo-status-col" v-if="id">
                                    <label class="d-block">{{ __('status') }}</label>
                                    <b-form-radio-group v-model="status" :options="[
                                        { text: __('deactive'), value: 0 },
                                        { text: __('active'), value: 1 }
                                    ]" buttons button-variant="outline-primary" class="d-block mt-1">
                                    </b-form-radio-group>
                                </div>
                            </div>
                            
                            <div class="form-group col-md-6" v-if="globalColors && globalColors.country_background_color_mode === 'item-wise'">
                                <label>{{ __('background_color_for_light_theme') }}</label>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <input type="text" class="form-control color-text-input" v-model="background_color_for_light_theme">
                                    <input type="color" class="form-control cursor-pointer color-swatch-input" :value="(background_color_for_light_theme && background_color_for_light_theme.startsWith('#') && (background_color_for_light_theme.length === 4 || background_color_for_light_theme.length === 7 || background_color_for_light_theme.length === 9)) ? background_color_for_light_theme.substring(0, 7) : '#ffffff'" @input="background_color_for_light_theme = $event.target.value">
                                    <b-button size="sm" variant="outline-secondary" @click="background_color_for_light_theme = '#ffffff00'">
                                        {{ __('transparent', 'Transparent') }}
                                    </b-button>
                                </div>
                                <small class="text-muted d-block mt-1">{{ __('note_plain_bg_and_bg_less', 'Note: Plain bg and bg less that\'s bg set perfectly category wise. That selected bg set in app and web cat image bg colur.') }}</small>
                            </div>
                            <div class="form-group col-md-6" v-if="globalColors && globalColors.country_background_color_mode === 'item-wise'">
                                <label>{{ __('background_color_for_dark_theme') }}</label>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <input type="text" class="form-control color-text-input" v-model="background_color_for_dark_theme">
                                    <input type="color" class="form-control cursor-pointer color-swatch-input" :value="(background_color_for_dark_theme && background_color_for_dark_theme.startsWith('#') && (background_color_for_dark_theme.length === 4 || background_color_for_dark_theme.length === 7 || background_color_for_dark_theme.length === 9)) ? background_color_for_dark_theme.substring(0, 7) : '#000000'" @input="background_color_for_dark_theme = $event.target.value">
                                    <b-button size="sm" variant="outline-secondary" @click="background_color_for_dark_theme = '#00000000'">
                                        {{ __('transparent', 'Transparent') }}
                                    </b-button>
                                </div>
                                <small class="text-muted d-block mt-1">{{ __('note_plain_bg_and_bg_less', 'Note: Plain bg and bg less that\'s bg set perfectly category wise. That selected bg set in app and web cat image bg colur.') }}</small>
                            </div>
                        </template>
                    </div>
                </b-tab>
            </b-tabs>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios'
import TranslationHelper from '../../mixins/TranslationHelper.js'

export default {
    props: ['record', 'globalColors'],
    mixins: [TranslationHelper],

    data() {
        return {
            isLoadingData: true,
            isLoading: false,

            id: this.record ? this.record.id : null,
            dial_code: this.record ? this.record.dial_code : '',
            code: this.record ? this.record.code : '',
            logo_url: this.record ? this.record.logo_url : null,
            status: this.record ? this.record.status : 1,
            logo: null,
            logoError: null,
            background_color_for_light_theme: this.record?.background_color_for_light_theme || this.globalColors?.country_background_color_light_theme || null,
            background_color_for_dark_theme: this.record?.background_color_for_dark_theme || this.globalColors?.country_background_color_dark_theme || null,

            languages: [],
            translations: {},
            activeLanguageTab: 0,
            defaultLanguageId: null,

            translatableFields: ['name'],
            translateSuccessMessage: '',
            loadingEmpty: false,
            loadingOverwrite: false,
        }
    },

    computed: {
        modal_title: function () {
            let title = this.id ? __('edit_country') : __('add_country');
            return title;
        },
    },


    methods: {

        resetForm() {
            this.id = null
            this.dial_code = ''
            this.code = ''
            this.logo = null
            this.logo_url = null
            this.status = 1
            this.background_color_for_light_theme = this.globalColors?.country_background_color_light_theme || null
            this.background_color_for_dark_theme = this.globalColors?.country_background_color_dark_theme || null
            this.translations = {}
        },

        deferDataLoad() {
            this.isLoadingData = true;

            this.fetchActiveLanguages()
                .then(() => {

                    const defaultLang = this.languages.find(lang => lang.is_default == 1);
                    if (defaultLang) {
                        this.defaultLanguageId = defaultLang.id;
                    }

                    // Initialize ONCE
                    this.initializeTranslations();

                    if (this.id) {
                        return this.loadCountryWithTranslations();
                    } else {
                        this.isLoadingData = false;
                    }
                })
                .catch(error => {
                    console.error('Error loading data:', error);
                    this.isLoadingData = false;
                });
        },

        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data) {
                        // translations must exist before the tabs render, or `translations[language.id].name` throws
                        const languages = response.data.data;
                        const translations = {};
                        languages.forEach(language => { translations[language.id] = { name: '' }; });
                        this.translations = translations;
                        this.languages = languages;
                        return this.languages;
                    } else {
                        throw new Error('No languages found');
                    }
                });
        },

        initializeTranslations() {
            this.translations = {};

            this.languages.forEach(language => {
                this.translations[language.id] = {
                    name: ''
                };
            });
        },
        loadCountryWithTranslations() {

            return axios.get(this.$apiUrl + '/countries', {
                params: { id: this.id }
            })
                .then(response => {

                    if (!response.data.data) {
                        this.isLoadingData = false;
                        return;
                    }

                    const country = Array.isArray(response.data.data)
                        ? response.data.data[0]
                        : response.data.data;

                    if (!country) {
                        this.isLoadingData = false;
                        return;
                    }

                    // Base table data
                    this.dial_code = country.dial_code;
                    this.code = country.code;
                    this.status = country.status;
                    this.logo_url = country.logo_url;
                    this.background_color_for_light_theme = country.background_color_for_light_theme || this.globalColors?.country_background_color_light_theme || null;
                    this.background_color_for_dark_theme = country.background_color_for_dark_theme || this.globalColors?.country_background_color_dark_theme || null;

                    // Always create fresh object 
                    const updatedTranslations = {};

                    this.languages.forEach(language => {
                        updatedTranslations[language.id] = { name: '' };
                    });

                    // Fill from translation table
                    if (country.translations && Array.isArray(country.translations)) {
                        country.translations.forEach(trans => {
                            updatedTranslations[trans.language_id] = {
                                name: trans.name || ''
                            };
                        });
                    }

                    // Fallback for default language
                    const defaultLang = this.languages.find(l => l.is_default == 1);
                    if (defaultLang && !updatedTranslations[defaultLang.id].name) {
                        updatedTranslations[defaultLang.id].name = country.name || '';
                    }

                    this.translations = updatedTranslations;

                    this.isLoadingData = false;
                })
                .catch(error => {
                    console.error(error);
                    this.isLoadingData = false;
                });
        },

        validateDefaultLanguage() {

            if (!this.defaultLanguageId) {
                this.showError(__('default_language_not_found'));
                return false;
            }

            const defaultTranslation = this.translations[this.defaultLanguageId];

            if (!defaultTranslation || !defaultTranslation.name || defaultTranslation.name.trim() === '') {

                this.showError(__('please_fill_default_language_required_fields'));
                this.switchToDefaultLanguageTab();
                return false;
            }

            return true;
        },

        validateDefaultLanguageForTranslation() {
            const form = this.$refs['my-form'];
            if (form && !form.reportValidity()) {
                this.$nextTick(() => this.switchToDefaultLanguageTab());
                return false;
            }
            return this.validateDefaultLanguage();
        },

        switchToDefaultLanguageTab() {
            // Use $nextTick so tab switch happens after any error toast/modal renders
            this.$nextTick(() => {
                const index = this.languages.findIndex(l => l.is_default == 1);
                if (index !== -1) {
                    this.activeLanguageTab = index;
                }
            });
        },

        // Type (JPEG/PNG/JPG/GIF/WEBP) is checked by <file-drop-zone>.
        setLogoFile(file) {
            if (!file) return
            this.logoError = null
            this.logo = file
            this.logo_url = URL.createObjectURL(file)
        },

        async saveRecord() {

            if (!this.validateDefaultLanguage()) return

            // Use HTML5 required validation
            if (!this.$refs['my-form'].checkValidity()) {
                this.showError(__('please_fill_default_language_required_fields'))
                this.switchToDefaultLanguageTab()
                return
            }

            // Extra check for logo: on create OR when no existing logo, require a file
            if (!this.id && !this.logo && !this.logo_url) {
                this.showError(this.__('please_fill_default_language_required_fields'))
                return
            }
            if (this.id && !this.logo && !this.logo_url) {
                this.showError(this.__('please_fill_default_language_required_fields'))
                return
            }

            this.isLoading = true

            try {

                let formData = new FormData()

                if (this.id) {
                    formData.append('id', this.id)
                }

                formData.append('dial_code', this.dial_code)
                formData.append('code', this.code)
                formData.append('status', this.status)
                if (this.background_color_for_light_theme) formData.append('background_color_for_light_theme', this.background_color_for_light_theme);
                if (this.background_color_for_dark_theme) formData.append('background_color_for_dark_theme', this.background_color_for_dark_theme);

                const logoFile = this.logo
                if (logoFile) {
                    formData.append('logo', logoFile, logoFile.name)
                }

                //  Send all translations at once
                formData.append('translations', JSON.stringify(this.translations))

                let url = this.id
                    ? this.$apiUrl + '/countries/update'
                    : this.$apiUrl + '/countries/save'

                const res = await axios.post(url, formData)
                // Only a saved country is a success: a refused save (duplicate code, bad logo ...) shows the server's message.
                if (!res || !res.data || Number(res.data.status) !== 1) {
                    this.showError((res && res.data && res.data.message) || __('something_went_wrong'))
                    this.isLoading = false
                    return
                }

                this.$eventBus.$emit('recordSaved', __('country_saved_successfully'))
                this.$router.push({ path: '/countries' })
                this.hideModal()

            } catch (error) {
                console.error(error)
            }

            this.isLoading = false
        }
        ,

        showModal() {
            this.$refs['my-modal'].show()
        },

        hideModal() {
            const modal = this.$refs['my-modal'];
            if (modal && typeof modal.hide === 'function') {
                modal.hide();
            } else {
                // modal ref unavailable (its content failed to render): still close via the parent
                this.$emit('modalClose');
            }
        }
    },

    mounted() {
        this.showModal();
        this.$nextTick(() => {
            this.deferDataLoad();
        });
    }

}
</script>

<style scoped>
.image_preview {
    margin-top: 5px;
}

.logo-status-col {
    flex: 1 1 200px;
    min-width: 0;
}

.color-text-input {
    flex: 1 1 140px;
    min-width: 0;
}
</style>
