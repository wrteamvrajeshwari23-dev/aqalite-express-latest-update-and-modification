<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('seller_privacy_policy_terms_conditions')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
            <section class="section">
                <form id="contact_us_form" method="post" enctype="multipart/form-data" @submit.prevent="saveRecord">
                    <div class="card settings-editor-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('update_privacy_policy') }}</h4>
                            <p class="text-muted small mb-0 mt-1">{{ tr('seller_policies_desc', 'Privacy policy and terms that sellers accept, per language.') }}</p>
                        </div>
                        <div class="card-body">
                                <!-- Language Tabs -->
                                <div class="mb-3" v-if="languages.length > 0">
                                    <b-tabs v-model:index="activeLanguageTab" content-class="mt-3">
                                        <b-tab v-for="language in languages" :key="language.id" :title="language.name"
                                            lazy>
                                            <template #title>
                                                <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                                    {{ language.name }}
                                                </span>
                                            </template>

                                            <!-- Translate buttons -->
                                            <div class="mb-3" v-if="language.is_default && languages.length > 1">
                                                <b-button size="sm" variant="outline-primary" class="mr-2"
                                                    @click="translateEmpty(language)" v-b-tooltip.hover
                                                    :title="__('only_empty_fields_will_be_translated_existing_content_will_not_be_changed')"
                                                    :disabled="loadingEmpty">
                                                    <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                                                    <b-spinner v-else small></b-spinner>
                                                </b-button>

                                                <b-button size="sm" variant="outline-danger"
                                                    @click="translateOverwrite(language)" v-b-tooltip.hover
                                                    :title="__('all_fields_will_be_translated_and_existing_content_will_be_overwritten')"
                                                    :disabled="loadingOverwrite">
                                                    <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite')
                                                        }}</span>
                                                    <b-spinner v-else small></b-spinner>
                                                </b-button>

                                            </div>
                                            <!-- Translate buttons END -->

                                            <div class="form-group">
                                                <div class="d-flex justify-content-between align-items-center mb-2 settings-editor-label-row">
                                                    <label class="form-label mb-0"> {{ __('privacy_policy') }} <i class="text-danger"
                                                            v-if="language.is_default">*</i></label>
                                                    <a :href="$baseUrl + '/seller-privacy-policy?lang=' + language.code"
                                                        v-b-tooltip.hover.viewport :title="__('privacy_policy')" target="_blank"
                                                        class="btn btn-sm btn-outline-secondary"><i class="fa fa-eye"></i></a>
                                                </div>
                                                <rich-editor :placeholder="__('privacy_policy')"
                                                    v-model="translations[language.id].privacy_policy_seller" />
                                            </div>

                                            <h4 class="settings-subsection-title"> {{ __('update_terms_conditions') }}</h4>
                                            <div class="form-group">
                                                <div class="d-flex justify-content-between align-items-center mb-2 settings-editor-label-row">
                                                    <label class="form-label mb-0"> {{ __('terms_conditions') }} <i class="text-danger"
                                                            v-if="language.is_default">*</i></label>
                                                    <a :href="$baseUrl + '/seller-terms-conditions?lang=' + language.code"
                                                        v-b-tooltip.hover.viewport :title="__('terms_conditions')"
                                                        target="_blank" class="btn btn-sm btn-outline-secondary"><i
                                                            class="fa fa-eye"></i></a>
                                                </div>
                                                <rich-editor :placeholder="__('terms_conditions')"
                                                    v-model="translations[language.id].terms_conditions_seller" />
                                            </div>
                                        </b-tab>
                                    </b-tabs>
                                </div>

                                <!-- Loading state for languages -->
                                <skeleton-form v-else-if="isLoadingLanguages" :fields="2" :columns="1" class="p-3"></skeleton-form>
                                <div class="d-flex justify-content-end border-top pt-3 mt-2">
                                <b-button type="submit" variant="primary" :disabled="isLoading">
                                    {{ __('update') }}
                                    <b-spinner v-if="isLoading" small />
                                </b-button>
                                </div>
                            </div>
                    </div>

                </form>
            </section>
        </div>
    </div>
</template>
<script>
import axios from "axios";
import TranslationHelper from '../../mixins/TranslationHelper.js';

export default {
    mixins: [TranslationHelper],
    components: { },
    data: function () {
        return {
            isLoading: false,
            isLoadingLanguages: false,
            policies: {
                privacy_policy_seller: "",
                terms_conditions_seller: ""
            },
            record: null,
            // Multi-language support
            activeLanguageTab: 0,
            translations: {},
            defaultLanguageId: null,
            languages: [],

            // Translate buttons
            translatableFields: ['privacy_policy_seller', 'terms_conditions_seller'],
            loadingEmpty: false,
            loadingOverwrite: false,
        }
    },
    created: function () {
        this.fetchActiveLanguages();
        this.getPrivacyPolicySeller();
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },

        fetchActiveLanguages() {
            this.isLoadingLanguages = true;
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data) {
                        this.languages = response.data.data;
                        const defaultLang = this.languages.find(lang => lang.is_default === 1);
                        if (defaultLang) {
                            this.defaultLanguageId = defaultLang.id;
                        }
                        this.initializeTranslations();
                        this.isLoadingLanguages = false;
                    } else {
                        this.isLoadingLanguages = false;
                    }
                })
                .catch(error => {
                    console.error('Error loading languages:', error);
                    this.isLoadingLanguages = false;
                });
        },

        initializeTranslations() {
            const allTranslations = {};
            this.languages.forEach(language => {
                allTranslations[language.id] = {
                    privacy_policy_seller: '',
                    terms_conditions_seller: ''
                };
            });
            this.translations = allTranslations;
        },

        getPrivacyPolicySeller() {
            axios.get(this.$apiUrl + '/privacy_policy_seller').then((response) => {
                this.record = response.data.data;

                // Parse language-wise data from settings
                const privacyPolicyData = {};
                const termsConditionsData = {};

                this.record.forEach((item) => {
                    if (item.variable === 'privacy_policy_seller') {
                        // Try to parse as JSON (language-wise), fallback to plain text
                        try {
                            const parsed = JSON.parse(item.value);
                            if (typeof parsed === 'object' && parsed !== null) {
                                // It's JSON with language codes
                                Object.keys(parsed).forEach(langCode => {
                                    const lang = this.languages.find(l => l.code === langCode);
                                    if (lang) {
                                        privacyPolicyData[lang.id] = parsed[langCode];
                                    }
                                });
                            } else {
                                // It's a string, assign to default language
                                if (this.defaultLanguageId) {
                                    privacyPolicyData[this.defaultLanguageId] = item.value;
                                }
                            }
                        } catch (e) {
                            // Not JSON, it's plain text - assign to default language
                            if (this.defaultLanguageId) {
                                privacyPolicyData[this.defaultLanguageId] = item.value;
                            }
                        }
                    } else if (item.variable === 'terms_conditions_seller') {
                        // Try to parse as JSON (language-wise), fallback to plain text
                        try {
                            const parsed = JSON.parse(item.value);
                            if (typeof parsed === 'object' && parsed !== null) {
                                // It's JSON with language codes
                                Object.keys(parsed).forEach(langCode => {
                                    const lang = this.languages.find(l => l.code === langCode);
                                    if (lang) {
                                        termsConditionsData[lang.id] = parsed[langCode];
                                    }
                                });
                            } else {
                                // It's a string, assign to default language
                                if (this.defaultLanguageId) {
                                    termsConditionsData[this.defaultLanguageId] = item.value;
                                }
                            }
                        } catch (e) {
                            // Not JSON, it's plain text - assign to default language
                            if (this.defaultLanguageId) {
                                termsConditionsData[this.defaultLanguageId] = item.value;
                            }
                        }
                    }
                });

                // Update translations
                const updatedTranslations = { ...this.translations };
                this.languages.forEach(language => {
                    if (!updatedTranslations[language.id]) {
                        updatedTranslations[language.id] = {
                            privacy_policy_seller: '',
                            terms_conditions_seller: ''
                        };
                    }
                    if (privacyPolicyData[language.id]) {
                        updatedTranslations[language.id].privacy_policy_seller = privacyPolicyData[language.id];
                    }
                    if (termsConditionsData[language.id]) {
                        updatedTranslations[language.id].terms_conditions_seller = termsConditionsData[language.id];
                    }
                });
                this.translations = updatedTranslations;
            });
        },

        saveRecord: function () {
            // Validate default language
            if (!this.validateDefaultLanguage()) {
                return;
            }

            this.isLoading = true;
            let vm = this;

            // Build language-wise data structure
            const privacyPolicyByLang = {};
            const termsConditionsByLang = {};

            this.languages.forEach(language => {
                const translation = this.translations[language.id];
                if (translation) {
                    privacyPolicyByLang[language.code] = translation.privacy_policy_seller || '';
                    termsConditionsByLang[language.code] = translation.terms_conditions_seller || '';
                }
            });

            // Prepare form data with JSON-encoded language-wise values
            let formData = {
                privacy_policy_seller: JSON.stringify(privacyPolicyByLang),
                terms_conditions_seller: JSON.stringify(termsConditionsByLang)
            };

            let url = this.$apiUrl + '/privacy_policy_seller/save';
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    vm.showMessage("success", data.message || __('privacy_policy_and_terms_conditions_saved_successfully', 'Privacy Policy and Terms & Conditions saved successfully!'));
                    vm.isLoading = false;
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                if (error.request.statusText) {
                    vm.showError(error.request.statusText);
                } else if (error.message) {
                    vm.showError(error.message);
                } else {
                    vm.showError(__('something_went_wrong'));
                }
                vm.isLoading = false;
            });
        },

        validateDefaultLanguage() {
            if (!this.defaultLanguageId) {
                this.showError(__('default_language_not_found'));
                return false;
            }

            const defaultTranslation = this.translations[this.defaultLanguageId];

            if (!defaultTranslation.privacy_policy_seller || defaultTranslation.privacy_policy_seller.trim() === '') {
                this.showError(__('please_fill_privacy_policy_in_default_language'));
                this.switchToDefaultLanguageTab();
                return false;
            }

            if (!defaultTranslation.terms_conditions_seller || defaultTranslation.terms_conditions_seller.trim() === '') {
                this.showError(__('please_fill_terms_conditions_in_default_language'));
                this.switchToDefaultLanguageTab();
                return false;
            }

            return true;
        },

        switchToDefaultLanguageTab() {
            const defaultLangIndex = this.languages.findIndex(lang => lang.id === this.defaultLanguageId);
            if (defaultLangIndex !== -1) {
                this.showError(__('please_fill_default_language_required_fields'));
                this.activeLanguageTab = defaultLangIndex;
            }
        }
    }
}
</script>

<style scoped>
.settings-editor-label-row label {
    margin-bottom: 0;
}
.settings-subsection-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--ui-heading);
    margin: 24px 0 12px;
    padding-top: 16px;
    border-top: 1px solid var(--ui-border);
}
</style>
