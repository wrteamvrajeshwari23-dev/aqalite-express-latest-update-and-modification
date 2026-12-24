<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('contact_us')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />

            <section class="section">
                <form @submit.prevent="saveRecord">
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('update_information') }}</h4>
                            <p class="text-muted small mb-0 mt-1">{{ tr('contact_us_desc', 'Contact details shown on the Contact Us page of your store, per language.') }}</p>
                        </div>

                        <div class="card-body">

                            <!-- Language Tabs -->
                            <div v-if="languages.length">
                                <b-tabs v-model:index="activeLanguageTab" content-class="mt-3">
                                    <b-tab
                                        v-for="language in languages"
                                        :key="language.id"
                                        lazy
                                    >
                                        <template #title>
                                            <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                                {{ language.name }}
                                            </span>
                                        </template>

                                        <!-- Translate buttons -->
                                        <div class="mb-3" v-if="language.is_default && languages.length > 1">
                                            <b-button size="sm" variant="outline-primary" class="mr-2" @click="translateEmpty(language)"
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
                                            <div v-if="translateSuccessMessage" class="text-success mt-2 font-weight-bold">
                                                {{ translateSuccessMessage }}
                                            </div>
                                        </div>
                                        <!-- Translate buttons END -->

                                        <div class="form-group">
                                            <label>
                                                {{ __('contact_us') }}
                                                <i class="text-danger" v-if="language.is_default">*</i>
                                            </label>

                                            <rich-editor
                                                :placeholder="__('enter_contact_us', 'Enter Contact Us')"
                                                v-model="translations[language.id].contact_us"
                                            />
                                        </div>
                                    </b-tab>
                                </b-tabs>
                            </div>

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

    data() {
        return {
            isLoading: false,
            isLoadingLanguages: false,
            languages: [],
            translations: {},
            defaultLanguageId: null,
            activeLanguageTab: 0,
            record: null,

            translatableFields: ['contact_us'],
            translateSuccessMessage: '',
            loadingEmpty: false,
            loadingOverwrite: false,
        };
    },

    created() {
        this.fetchActiveLanguages();
        this.getContactUs();
    },

    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },

        fetchActiveLanguages() {
            this.isLoadingLanguages = true;
            return axios.get(this.$apiUrl + "/active_languages")
                .then(res => {
                    this.languages = res.data.data || [];
                    const def = this.languages.find(l => l.is_default === 1);
                    this.defaultLanguageId = def ? def.id : null;
                    this.initTranslations();
                    this.isLoadingLanguages = false;
                });
        },

        initTranslations() {
            const t = {};
            this.languages.forEach(lang => {
                t[lang.id] = { contact_us: "" };
            });
            this.translations = t;
        },

        getContactUs() {
            axios.get(this.$apiUrl + "/contact_us").then(res => {
                this.record = res.data.data;
                if (!this.record) return;

                try {
                    const parsed = JSON.parse(this.record.value);
                    this.languages.forEach(lang => {
                        if (parsed[lang.code]) {
                            this.translations[lang.id].contact_us = parsed[lang.code];
                        }
                    });
                } catch {
                    if (this.defaultLanguageId) {
                        this.translations[this.defaultLanguageId].contact_us = this.record.value;
                    }
                }
            });
        },

        validateDefaultLanguage() {
            const def = this.translations[this.defaultLanguageId];
            if (!def || !def.contact_us.trim()) {
                this.showError(__('please_fill_default_language_required_fields'));
                this.switchToDefaultTab();
                return false;
            }
            return true;
        },

        switchToDefaultTab() {
            const index = this.languages.findIndex(l => l.id === this.defaultLanguageId);
            if (index !== -1) this.activeLanguageTab = index;
        },

        saveRecord() {
            if (!this.validateDefaultLanguage()) return;

            this.isLoading = true;

            const dataByLang = {};
            this.languages.forEach(lang => {
                dataByLang[lang.code] = this.translations[lang.id].contact_us || "";
            });

            axios.post(this.$apiUrl + "/contact_us/save", {
                contact_us: JSON.stringify(dataByLang),
            })
            .then(res => {
                if (res.data.status === 1) {
                    this.showMessage("success", res.data.message);
                } else {
                    this.showError(res.data.message);
                }
                this.isLoading = false;
            })
            .catch(() => {
                this.showError(__('something_went_wrong'));
                this.isLoading = false;
            });
        },
    },
};
</script>
