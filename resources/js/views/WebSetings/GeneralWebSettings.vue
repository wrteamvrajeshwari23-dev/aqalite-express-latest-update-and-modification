<template>
    <div>
        <div class="page-heading">
            <div class="page-title">
                <div class="row">
                    <div class="col-12 col-md-6 order-md-1 order-last">
                        <router-link to="/system_settings" class="settings-back-link">
                            <i class="fas fa-arrow-left settings-back-link__icon" aria-hidden="true"></i>
                            <span>{{ __('settings') }}</span>
                        </router-link>
                        <h3>{{ __('general_web_settings') }}</h3>
                    </div>
                    <div class="col-12 col-md-6 order-md-2 order-first">
                        <nav :aria-label="__('breadcrumb', 'Breadcrumb')" class="breadcrumb-header float-start float-lg-end">
                            <ol class="breadcrumb">
                                <li class="breadcrumb-item"><router-link to="/dashboard">{{ __('dashboard')
                                        }}</router-link></li>
                                <li class="breadcrumb-item"><router-link to="/system_settings">{{ __('settings') }}</router-link></li>
                                <li class="breadcrumb-item active" aria-current="page">{{ __('general_web_settings') }}
                                </li>
                            </ol>
                        </nav>
                    </div>
                </div>
            </div>
            <section class="section">
                <form method="post" enctype="multipart/form-data" @submit.prevent="saveRecord" novalidate>

                    <div class="card mb-3">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('header_settings') }}</h4>
                            <p class="text-muted small mb-0 mt-1">{{ tr('header_settings_desc', 'Website title, SEO meta, maintenance mode, logos and favicon.') }}</p>
                        </div>

                        <div class="card-body">

                            <b-tabs v-model:index="activeLanguageTab" nav-class="mb-4 border-bottom" content-class="mt-3"
                                :lazy="false">
                                <b-tab v-for="language in languages" :key="language.id">
                                    <template #title>
                                        <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                            {{ language.name }}
                                        </span>
                                    </template>
                                    <div class="p-0">
                                        <!-- Translate buttons (Web setting) -->
                                        <div class="mb-3" v-if="language.is_default && languages.length > 1">
                                            <b-button size="sm" variant="outline-primary" class="mr-2"
                                                @click="translateEmptyWebSetting(language)" v-b-tooltip.hover
                                                :title="__('only_empty_fields_will_be_translated', 'Only empty fields will be translated.')"
                                                :disabled="loadingEmpty || loadingOverwrite">
                                                <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>
                                            <b-button size="sm" variant="outline-danger"
                                                @click="translateOverwriteWebSetting(language)" v-b-tooltip.hover
                                                :title="__('all_fields_will_be_translated_and_overwritten', 'All fields will be translated and overwritten.')"
                                                :disabled="loadingEmpty || loadingOverwrite">
                                                <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite')
                                                    }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>
                                            <div v-if="translateSuccessMessage"
                                                class="text-success mt-2 font-weight-bold">{{ translateSuccessMessage }}
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="form-group col-sm-6 col-md-6 col-lg-4 mt-0">
                                                <label for="site_title">{{ __('site_title') }}</label>
                                                <i class="text-danger" v-if="language.is_default">*</i>
                                                <input type="text" name="site_title" id="site_title"
                                                    v-model="webTranslations.site_title[language.code]"
                                                    class="form-control" :placeholder="__('site_title')"
                                                    :required="language.is_default ? true : undefined" />
                                            </div>
                                            <div class="form-group col-sm-6 col-md-6 col-lg-4" v-if="language.is_default">
                                                <label for="website_url">{{ __('website_url') }}</label>
                                                <i class="text-danger">*</i>
                                                <div class="input-group">
                                                    <input type="text" name="website_url" id="website_url"
                                                        v-model="settings.website_url" class="form-control"
                                                        :placeholder="__('website_url')"
                                                        :required="language.is_default ? true : undefined" />
                                                    <button type="button" class="btn btn-primary"
                                                        v-if="settings.website_url"
                                                        @click="openUrl(settings.website_url)">
                                                        <i class="fa fa-solid fa-globe fs-5"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="form-group col-sm-6 col-md-6 col-lg-4">
                                                <label for="common_meta_title">{{ __('common_meta_title') }}</label>
                                                <i class="text-danger" v-if="language.is_default">*</i>
                                                <div class="input-group">
                                                    <input type="text" name="common_meta_title" id="common_meta_title"
                                                        v-model="webTranslations.common_meta_title[language.code]"
                                                        class="form-control" :placeholder="__('common_meta_title')"
                                                        :required="language.is_default ? true : undefined" />
                                                </div>
                                            </div>
                                            <div class="form-group col-md-12 col-lg-8">
                                                <label for="common_meta_description">{{
                                                    __('common_meta_description') }}</label>
                                                <i class="text-danger" v-if="language.is_default">*</i>
                                                <div class="input-group">
                                                    <textarea type="text" name="common_meta_description"
                                                        id="common_meta_description"
                                                        v-model="webTranslations.common_meta_description[language.code]"
                                                        class="form-control"
                                                        :placeholder="__('common_meta_description')"
                                                        :required="language.is_default ? true : undefined" />
                                                </div>
                                            </div>
                                            <div class="form-group col-md-12 col-lg-4">
                                                <label for="website_mode" class="website_maitenance_mode">{{
                                                    __('website_maitenance_mode') }} <span
                                                        class="text-muted font-size-13">( {{ __('enable') }}/{{
                                                            __('disable') }}
                                                        ) </span> &nbsp; &nbsp;
                                                    <span class="form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0"
                                                            class="form-check-input" name="website_mode"
                                                            id="website_mode" v-model="settings.website_mode">
                                                    </span>
                                                </label>
                                                <div class="form-floating mb-3" v-if="settings.website_mode == 1">
                                                    <textarea name="message" id="website_mode_remark"
                                                        v-model="webTranslations.website_mode_remark[language.code]"
                                                        class="form-control"
                                                        :placeholder="__('enter_notification_message_here', 'Enter Notification Message Here!')"></textarea>
                                                    <label for="website_mode_remark">{{ __('website_remark') }}</label>
                                                </div>
                                            </div>

                                            <div class="row mt-3 mb-3 align-items-baseline" v-if="language.is_default">
                                                <div class="form-group col-sm-6 col-md-6 col-xl-3">
                                                    <div class="row">
                                                        <div class="col-md-12 col-xxl-12">
                                                            <label for="web_logo">{{ __('light_theme_web_logo') }}</label>
                                                            <i class="text-danger">*</i>
                                                            <file-drop-zone id="web_logo" name="web_logo" accept="image/*"
                                                                :placeholder-name="pickedName(web_logo_name)" @change="handleWebLogoUpload" />
                                                        </div>
                                                        <div class="col-md-12 col-xxl-12" v-if="web_logo_url">
                                                            <img class="custom-row-image img-fluid image-preview" :src="web_logo_url"
                                                                :title="__('light_theme_web_logo', 'Light Theme Web Logo')" :alt="__('light_theme_web_logo', 'Light Theme Web Logo')" />
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="form-group col-sm-6 col-md-6 col-xl-3">
                                                    <div class="row">
                                                        <div class="col-md-12 col-xxl-12">
                                                            <label for="dark_web_logo">{{ __('dark_theme_web_logo') }}</label>
                                                            <i class="text-danger">*</i>
                                                            <file-drop-zone id="dark_web_logo" name="dark_web_logo" accept="image/*"
                                                                :placeholder-name="pickedName(dark_web_logo_name)" @change="handleDarkWebLogoUpload" />
                                                        </div>
                                                        <div class="col-md-12 col-xxl-12" v-if="dark_web_logo_url">
                                                            <img class="custom-row-image img-fluid image-preview" :src="dark_web_logo_url"
                                                                :title="__('dark_theme_web_logo', 'Dark Theme Web Logo')" :alt="__('dark_theme_web_logo', 'Dark Theme Web Logo')" />
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="form-group col-sm-6 col-md-6 col-xl-3">
                                                    <div class="row">
                                                        <div class="col-md-12 col-xxl-12">
                                                            <label for="favicon">{{ __('favicon_icon') }} </label>
                                                            <i class="text-danger">*</i>
                                                            <file-drop-zone id="favicon" name="favicon" accept="image/*"
                                                                :placeholder-name="pickedName(favicon_name)" @change="handleFaviconUpload" />
                                                        </div>
                                                        <div class="col-md-12 col-xxl-12" v-if="favicon_url">
                                                            <img class="custom-row-image img-fluid image-preview" :src="favicon_url"
                                                                :title="__('favicon_icon', 'Favicon Icon')" :alt="__('favicon_icon', 'Favicon Icon')" />
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="form-group col-sm-6 col-md-6 col-xl-3">
                                                    <div class="row">
                                                        <div class="col-md-12 col-xxl-12">
                                                            <label for="placeholder_image">{{ __('placeholder_image') }}
                                                            </label>
                                                            <i class="text-danger">*</i>
                                                            <file-drop-zone id="placeholder_image" name="placeholder_image" accept="image/*"
                                                                :placeholder-name="pickedName(placeholder_image_name)" @change="handlePlaceholderImageUpload" />
                                                        </div>
                                                        <div class="col-md-12 col-xxl-12" v-if="placeholder_image_url">
                                                            <img class="custom-row-image img-fluid image-preview"
                                                                :src="placeholder_image_url"
                                                                :title="__('placeholder_image', 'Placeholder Image')"
                                                                :alt="__('placeholder_image', 'Placeholder Image')" />
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </b-tab></b-tabs>
                        </div>
                    </div>

                    <!-- Website loader disabled (2 Dec 2026).
                    <div class="card mb-3">
                        <div class="card-header">
                            <h4 class="card-title float-none">
                                {{ tr('website_loader', 'Website Loader') }}
                                <small v-if="loader.moduleName">({{ loader.moduleName }})</small>
                            </h4>
                            <p class="text-muted small mb-0 mt-1">{{ tr('website_loader_desc', 'Loader shown on the website only, for this module. Switch the module in the header to set another module\'s loader.') }}</p>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div v-for="mode in ['light', 'dark']" :key="mode" class="form-group col-md-6">
                                    <label :for="'web_loader_' + mode">{{ mode === 'light' ? tr('light_theme_loader', 'Light Theme Loader') : tr('dark_theme_loader', 'Dark Theme Loader') }}</label>
                                    <file-drop-zone :id="'web_loader_' + mode" :name="'web_loader_' + mode" accept=".gif,.svg,.webp"
                                        :max-size="2" :placeholder-name="pickedName(loader[mode].name)" @change="file => pickLoader(mode, file)" />
                                    <div v-if="loader[mode].url" class="web-loader-preview mt-2">
                                        <img :src="loader[mode].url" :alt="mode === 'light' ? tr('light_theme_loader', 'Light Theme Loader') : tr('dark_theme_loader', 'Dark Theme Loader')" />
                                        <b-button type="button" size="sm" variant="outline-danger" @click="removeLoader(mode)">
                                            <i class="fa fa-trash-alt me-1"></i>{{ __('remove', 'Remove') }}
                                        </b-button>
                                    </div>
                                </div>
                            </div>
                            <div class="web-loader-note">
                                <div class="fw-semibold mb-1"><i class="fa fa-info-circle me-1"></i>{{ tr('web_loader_note_title', 'GIF, SVG or WebP only (max 2 MB)') }}</div>
                                <ul class="mb-0">
                                    <li>{{ tr('web_loader_note_gif', 'GIF: plays its animation on the website.') }}</li>
                                    <li>{{ tr('web_loader_note_webp', 'WebP: an animated WebP plays like a GIF. A WebP without animation frames shows as a still image, so the loader looks fixed on the website.') }}</li>
                                    <li>{{ tr('web_loader_note_svg', 'SVG: shows as a still image without animation, so the loader looks fixed on the website.') }}</li>
                                    <li>{{ tr('web_loader_note_empty', 'No image: the website keeps its default spinner.') }}</li>
                                </ul>
                            </div>
                        </div>
                        <div class="card-footer d-flex justify-content-end">
                            <b-button type="button" variant="primary" :disabled="loader.saving" @click="saveLoader">{{ __('update') }}
                                <b-spinner v-if="loader.saving" small :label="__('spinning', 'Spinning')"></b-spinner>
                            </b-button>
                        </div>
                    </div>
                    -->
                    <div class="card mb-3">

                        <div class="card-header">
                            <h4 class="card-title float-none">
                                {{ __('app_download_section') }}
                                <small v-if="activeLanguage">
                                    ({{ activeLanguage.name }})
                                </small>
                            </h4>
                            <p class="text-muted small mb-0 mt-1">{{ tr('app_download_section_desc', 'Content and store links shown in the website\'s app download section.') }}</p>
                        </div>

                        <div class="card-body" v-if="activeLanguage">

                            <div class="row">

                                <!-- App Title (ALL languages) -->
                                <div class="form-group col-md-6">
                                    <label>{{ __('app_title') }}</label>
                                    <input type="text" v-model="webTranslations.app_title[activeLanguage.code]"
                                        class="form-control" :placeholder="__('enter_app_title')">
                                </div>

                                <!-- Short Description (ALL languages) -->
                                <div class="form-group col-md-6">
                                    <label>{{ __('short_description') }}</label>
                                    <textarea v-model="webTranslations.app_short_description[activeLanguage.code]"
                                        rows="5" class="form-control"
                                        :placeholder="__('enter_app_short_description_here')"></textarea>
                                </div>

                                <div class="col-md-12" v-if="activeLanguage.is_default">
                                    <div class="row">
                                        <div class="col-12 col-lg-6 mb-3 mb-lg-0">
                                            <div class="app-store-box h-100">
                                                <div class="mb-3">
                                                    <label>{{ __('android_app') }}</label>
                                                    <div class="form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0"
                                                            class="form-check-input" v-model="settings.is_android_app">
                                                    </div>
                                                </div>

                                                <div v-if="settings.is_android_app == 1" class="mb-4">
                                                    <div class="form-group">
                                                        <label>{{ __('android_application_url') }}</label>
                                                        <input type="text" v-model="settings.android_app_url"
                                                            class="form-control"
                                                            :placeholder="__('enter_android_app_url')" />
                                                    </div>

                                                    <div class="form-group mt-3">
                                                        <label>{{ __('android_play_store_logo') }}</label>
                                                        <i class="text-danger">*</i>
                                                        <file-drop-zone name="play_store_logo" accept="image/*"
                                                            :placeholder-name="pickedName(play_store_logo_name)" @change="handlePlayStoreLogoUpload" />

                                                        <div v-if="play_store_logo_url" class="mt-2">
                                                            <img class="custom-row-image img-fluid image-preview"
                                                                :src="play_store_logo_url" :alt="__('play_store_logo', 'Play Store Logo')" />
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- IOS SECTION: half width on lg+, full width on small screens; separate border -->
                                        <div class="col-12 col-lg-6">
                                            <div class="app-store-box h-100">
                                                <div class="mb-3">
                                                    <label>{{ __('ios_app') }}</label>
                                                    <div class="form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0"
                                                            class="form-check-input" v-model="settings.is_ios_app">
                                                    </div>
                                                </div>

                                                <div v-if="settings.is_ios_app == 1">
                                                    <div class="form-group">
                                                        <label>{{ __('ios_application_url') }}</label>
                                                        <input type="text" v-model="settings.ios_app_url"
                                                            class="form-control"
                                                            :placeholder="__('enter_ios_app_url')" />
                                                    </div>

                                                    <div class="form-group mt-3">
                                                        <label>{{ __('ios_store_logo') }}</label>
                                                        <i class="text-danger">*</i>
                                                        <file-drop-zone name="ios_store_logo" accept="image/*"
                                                            :placeholder-name="pickedName(ios_store_logo_name)" @change="handleIosStoreLogoUpload" />

                                                        <div v-if="ios_store_logo_url" class="mt-2">
                                                            <img class="custom-row-image img-fluid image-preview"
                                                                :src="ios_store_logo_url" :alt="__('ios_store_logo', 'IOS Store Logo')" />
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer d-flex justify-content-end">
                            <b-button type="submit" variant="primary" :disabled="isLoading">{{ __('update') }}
                                <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                            </b-button>
                        </div>
                    </div>
                </form>
            </section>
        </div>
    </div>
</template>
<script>
import axios from "axios";

export default {

    data: function () {
        return {
            languages: [],
            activeLanguageTab: 0,
            defaultLanguageId: null,
            translateSuccessMessage: '',
            loadingEmpty: false,
            loadingOverwrite: false,

            webTranslations: {
                site_title: {},
                common_meta_title: {},
                common_meta_description: {},
                website_mode_remark: {},
                app_title: {},
                app_short_description: {},
            },

            colors: "",

            isLoading: false,
            settings: {},
            record: null,

            web_logo_url: "",
            web_logo_name: "",

            dark_web_logo_url: "",
            dark_web_logo_name: "",

            favicon_url: "",
            favicon_name: "",
            placeholder_image_url: "",
            placeholder_image_name: "",

            play_store_logo_url: "",
            play_store_logo_name: "",

            ios_store_logo_url: "",
            ios_store_logo_name: "",

            // Website loader disabled (2 Dec 2026).
            // // Website loader of the active module (light / dark), saved on its own with the card's Update button.
            // loader: {
            //     moduleName: '',
            //     saving: false,
            //     light: { url: '', name: '', file: null, remove: false },
            //     dark: { url: '', name: '', file: null, remove: false },
            // },

        }
    },
    created: function () {
        //this.getSettings()
        this.getLanguages();
        // Website loader disabled (2 Dec 2026).
        // this.getLoader();
    },
    computed: {
        activeLanguage() {
            return this.languages[this.activeLanguageTab] || null;
        }
    },

    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        getLanguages() {
            axios.get(this.$apiUrl + '/active_languages').then(response => {
                this.languages = response.data.data || [];
                const def = this.languages.find(l => l.is_default);
                this.defaultLanguageId = def ? def.id : null;
                // after languages load → load settings
                this.getSettings();
            });
        },

        _translateWebSetting(emptyOnly) {
            const defaultLang = this.languages.find(l => l.is_default);
            if (!defaultLang || !defaultLang.code) {
                this.showError(__('default_language_data_missing', 'Default language not found'));
                return Promise.reject();
            }
            const fields = ['site_title', 'common_meta_title', 'common_meta_description', 'website_mode_remark', 'app_title', 'app_short_description'];
            const source = {};
            fields.forEach(f => { source[f] = this.webTranslations[f] && this.webTranslations[f][defaultLang.code] ? this.webTranslations[f][defaultLang.code] : ''; });
            if (Object.values(source).every(v => !v || !String(v).trim())) {
                this.showError(__('default_language_data_missing', 'Fill default language fields first'));
                return Promise.reject();
            }

            if (emptyOnly) {
                let hasEmptyField = false;
                for (const lang of this.languages) {
                    if (lang.is_default) continue;
                    for (const field of fields) {
                        const val = this.webTranslations[field] && this.webTranslations[field][lang.code];
                        if (!val || String(val).trim() === '') {
                            hasEmptyField = true;
                            break;
                        }
                    }
                    if (hasEmptyField) break;
                }

                if (!hasEmptyField) {
                    this.showError(__('translation_error_all_fields_filled', 'All fields already have values. There is nothing to translate.'));
                    return Promise.reject();
                }
            }
            this.translateSuccessMessage = '';
            if (emptyOnly) this.loadingEmpty = true; else this.loadingOverwrite = true;
            const url = emptyOnly ? 'languages/translate-empty' : 'languages/translate-overwrite';
            return axios.post(this.$apiUrl + '/' + url, { target_language: defaultLang.code, data: source })
                .then(res => {
                    const allTranslations = res.data.data || {};
                    this.languages.forEach(lang => {
                        if (lang.is_default) return;
                        const translated = allTranslations[lang.code];
                        if (!translated) return;
                        fields.forEach(f => {
                            const val = translated[f];
                            if (val == null) return;
                            if (emptyOnly && this.webTranslations[f] && this.webTranslations[f][lang.code]) return;
                            if (!this.webTranslations[f]) this.webTranslations[f] = {};
                            this.webTranslations[f][lang.code] = val;
                        });
                    });
                    this.translateSuccessMessage = emptyOnly
                        ? (__('translation_completed_successfully', 'Translation completed successfully'))
                        : (__('translation_overwritten_successfully', 'Translation overwritten successfully'));
                    setTimeout(() => { this.translateSuccessMessage = ''; }, 5000);
                })
                .catch(err => {
                    this.showError(err.response?.data?.message || err.message || __('something_went_wrong'));
                    throw err;
                })
                .finally(() => {
                    if (emptyOnly) this.loadingEmpty = false; else this.loadingOverwrite = false;
                });
        },
        translateEmptyWebSetting(language) {
            if (!language || !language.is_default) return;
            this._translateWebSetting(true);
        },
        translateOverwriteWebSetting(language) {
            if (!language || !language.is_default) return;
            this._translateWebSetting(false);
        },

        safeJson(value) {
            try {
                const parsed = JSON.parse(value);
                return (typeof parsed === 'object' && parsed !== null) ? parsed : null;
            } catch (e) {
                return null;
            }
        },
        ValidURL(str) {
            var regex = /(?:https?):\/\/(\w+:?\w*)?(\S+)(:\d+)?(\/|\/([\w#!:.?+=&%!\-\/]))?/;
            if (!regex.test(str)) {
                this.showError(__('please_enter_valid_url', 'Please enter valid URL.'));
                return false;
            } else {
                return true;
            }
        },
        openUrl(url) {
            if (this.ValidURL(url)) {
                window.open(url, '__blank');
            }
        },
        getSettings() {
            axios.get(this.$apiUrl + '/web_settings').then((response) => {

                this.settings = response.data.data.settingsObject;
                this.record = response.data.data.settings;

                // Fill settings
                this.record.forEach((item) => {
                    this.settings[item.variable] = item.value;
                });

                // Now handle translations ONLY ONCE
                const translatableFields = [
                    'site_title',
                    'common_meta_title',
                    'common_meta_description',
                    'website_mode_remark',
                    'app_title',
                    'app_short_description'
                ];

                translatableFields.forEach(field => {

                    const raw = this.settings[field] || '';
                    const json = this.safeJson(raw);

                    if (!this.webTranslations[field]) {
                        this.webTranslations[field] = {};
                    }

                    this.languages.forEach(lang => {

                        // If JSON exists
                        if (json && typeof json === 'object') {

                            // raw (the whole JSON string, e.g. "{}") is only a valid fallback
                            // when raw ISN'T JSON at all - that's the plain-text migration case
                            // handled in the else branch below. Here JSON parsing already
                            // succeeded, so a missing key just means "no value for this
                            // language yet", never "fall back to the raw JSON text itself".
                            this.webTranslations[field][lang.code] = json[lang.code] ?? '';

                        } else {

                            // Fallback to plain text
                            this.webTranslations[field][lang.code] = lang.is_default ? raw : '';
                        }

                    });

                });

                // Images
                this.web_logo_url = this.settings.web_logo
                    ? this.$storageUrl + this.settings.web_logo
                    : this.$baseUrl + '/images/logo.png';

                this.dark_web_logo_url = this.settings.dark_web_logo
                    ? this.$storageUrl + this.settings.dark_web_logo
                    : '';

                this.favicon_url = this.settings.favicon
                    ? this.$storageUrl + this.settings.favicon
                    : '';

                this.placeholder_image_url = this.settings.placeholder_image
                    ? this.$storageUrl + this.settings.placeholder_image
                    : '';

                this.play_store_logo_url = this.settings.play_store_logo
                    ? this.$storageUrl + this.settings.play_store_logo
                    : '';

                this.ios_store_logo_url = this.settings.ios_store_logo
                    ? this.$storageUrl + this.settings.ios_store_logo
                    : '';
            });
        },

        // <file-drop-zone> (image/*) hands over the picked File; it also keeps the name shown after a re-render.
        pickedName(name) {
            return name ? `${__('selected_file_name')} ${name}` : '';
        },
        handlePlayStoreLogoUpload(file) {
            if (!file) return;
            this.settings.play_store_logo = file;
            this.play_store_logo_url = URL.createObjectURL(file);
            this.play_store_logo_name = file.name;
        },
        handleIosStoreLogoUpload(file) {
            if (!file) return;
            this.settings.ios_store_logo = file;
            this.ios_store_logo_url = URL.createObjectURL(file);
            this.ios_store_logo_name = file.name;
        },
        handleFaviconUpload(file) {
            if (!file) return;
            this.settings.favicon = file;
            this.favicon_url = URL.createObjectURL(file);
            this.favicon_name = file.name;
        },
        handlePlaceholderImageUpload(file) {
            if (!file) return;
            this.settings.placeholder_image = file;
            this.placeholder_image_url = URL.createObjectURL(file);
            this.placeholder_image_name = file.name;
        },
        handleWebLogoUpload(file) {
            if (!file) return;
            this.settings.web_logo = file;
            this.web_logo_url = URL.createObjectURL(file);
            this.web_logo_name = file.name;
        },
        handleDarkWebLogoUpload(file) {
            if (!file) return;
            this.settings.dark_web_logo = file;
            this.dark_web_logo_url = URL.createObjectURL(file);
            this.dark_web_logo_name = file.name;
        },

        validateDefaultLanguage() {
            if (!this.defaultLanguageId) {
                this.showError(__('default_language_not_found'));
                return false;
            }

            const defaultLang = this.languages.find(l => l.id === this.defaultLanguageId);
            if (!defaultLang || !defaultLang.code) {
                this.showError(__('default_language_not_found'));
                return false;
            }

            // Validate all required default language fields
            const siteTitle = this.webTranslations?.site_title?.[defaultLang.code];
            const commonMetaTitle = this.webTranslations?.common_meta_title?.[defaultLang.code];
            const commonMetaDesc = this.webTranslations?.common_meta_description?.[defaultLang.code];
            const websiteUrl = this.settings?.website_url || '';

            const isEmpty = (v) => !v || String(v).trim() === '';

            if (isEmpty(siteTitle)) {
                this.showError(__('please_fill_site_title_in_default_language'));
                this.switchToDefaultLanguageTab();
                return false;
            }
            if (isEmpty(commonMetaTitle)) {
                this.showError(__('please_fill_default_language_required_fields'));
                this.switchToDefaultLanguageTab();
                return false;
            }
            if (isEmpty(commonMetaDesc)) {
                this.showError(__('please_fill_default_language_required_fields'));
                this.switchToDefaultLanguageTab();
                return false;
            }
            if (isEmpty(websiteUrl)) {
                this.showError(__('please_fill_default_language_required_fields'));
                this.switchToDefaultLanguageTab();
                return false;
            }

            return true;
        },

        switchToDefaultLanguageTab() {
            const defaultLangIndex = this.languages.findIndex(lang => lang.id === this.defaultLanguageId);
            if (defaultLangIndex !== -1) {
                this.activeLanguageTab = defaultLangIndex;
            }
        },

        // Website loader disabled (2 Dec 2026).
        // getLoader() {
        //     axios.get(this.$apiUrl + '/web_settings/loader').then(res => {
        //         const data = res.data && res.data.status === 1 ? res.data.data : null;
        //         if (!data) return;
        //         this.loader.moduleName = data.module_name || '';
        //         ['light', 'dark'].forEach(mode => {
        //             this.loader[mode] = { url: data[mode] ? data[mode].url : '', name: '', file: null, remove: false };
        //         });
        //     }).catch(() => {});
        // },
        // pickLoader(mode, file) {
        //     if (!file) return;
        //     this.loader[mode] = { url: URL.createObjectURL(file), name: file.name, file, remove: false };
        // },
        // removeLoader(mode) {
        //     this.loader[mode] = { url: '', name: '', file: null, remove: true };
        // },
        // saveLoader() {
        //     const formData = new FormData();
        //     ['light', 'dark'].forEach(mode => {
        //         const item = this.loader[mode];
        //         if (item.file) formData.append('web_loader_' + mode, item.file, item.file.name);
        //         else if (item.remove) formData.append('remove_web_loader_' + mode, 1);
        //     });
        //     this.loader.saving = true;
        //     axios.post(this.$apiUrl + '/web_settings/loader/save', formData).then(res => {
        //         const data = res.data;
        //         if (data.status === 1) {
        //             this.showMessage('success', data.message);
        //             this.getLoader();
        //         } else {
        //             this.showError(data.message);
        //         }
        //     }).catch(error => {
        //         this.showError((error.response && error.response.data && error.response.data.message) || error.message || __('something_went_wrong', 'Something went wrong!'));
        //     }).finally(() => {
        //         this.loader.saving = false;
        //     });
        // },
        saveRecord: function () {
            if (!this.validateDefaultLanguage()) return;
            this.isLoading = true;
            let settingsObject = this.settings;
            let formData = new FormData();
            const fileKeys = ['web_logo', 'dark_web_logo', 'favicon', 'placeholder_image', 'play_store_logo', 'ios_store_logo', 'loading'];
            for (let key in settingsObject) {
                const val = settingsObject[key];
                if (val === undefined || val === null) continue;
                if (val instanceof File) {
                    formData.append(key, val, val.name);
                } else if (!fileKeys.includes(key) || typeof val === 'string') {
                    formData.append(key, val);
                }
            }
            const cleanLangObject = (obj = {}) => {
                const cleaned = {};
                Object.keys(obj).forEach(lang => {
                    let value = obj[lang];
                    if (typeof value === 'string') {
                        value = value.replace(/\r?\n|\r/g, ' ')
                            .replace(/\s+/g, ' ')
                            .trim();
                    }
                    cleaned[lang] = value || '';
                });
                return cleaned;
            };

            formData.append('site_title', JSON.stringify(cleanLangObject(this.webTranslations.site_title)));
            formData.append('common_meta_title', JSON.stringify(cleanLangObject(this.webTranslations.common_meta_title)));
            formData.append('common_meta_description', JSON.stringify(cleanLangObject(this.webTranslations.common_meta_description)));
            formData.append('website_mode_remark', JSON.stringify(cleanLangObject(this.webTranslations.website_mode_remark)));
            formData.append('app_title', JSON.stringify(cleanLangObject(this.webTranslations.app_title)));
            formData.append('app_short_description', JSON.stringify(cleanLangObject(this.webTranslations.app_short_description)));

            let url = this.$apiUrl + '/web_settings/save';
            let vm = this;
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    vm.isLoading = false; // refresh the values in place instead of reloading the page
                    this.showMessage("success", data.message);
                    this.getSettings();
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
                vm.isLoading = false;
            });
        }
    }
}
</script>
<style scoped>
/* Website loader disabled (2 Dec 2026). Website loader card: preview tile and the format note
.web-loader-preview {
    display: flex;
    align-items: center;
    gap: 12px;
}
.web-loader-preview img {
    width: 72px;
    height: 72px;
    object-fit: contain;
    padding: 8px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
}
.web-loader-note {
    padding: 12px 16px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 0.875rem;
}
.web-loader-note .fw-semibold {
    color: var(--ui-text);
}
.web-loader-note ul {
    padding-inline-start: 1.25rem;
}
*/
/* Keep label inline so the * sits beside it, not below */
.form-group label {
    display: inline;
}
/* ...and give the control below it the usual label gap */
.form-group > .form-control,
.form-group > .input-group,
.form-group > .file-drop-zone,
.form-group > .form-floating {
    margin-top: 6px;
}

/* Upload field labels sit in a nested column (not ".form-group > label"), so give them the form label look */
.form-group .row > [class*="col-"] > label {
    color: var(--ui-text);
    font-size: 13px;
    font-weight: 400;
}
.website_maitenance_mode .font-size-13 {
    font-size: 12px;
}

/* Android / iOS app boxes in the App Download section */
.app-store-box {
    padding: 16px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    background: var(--ui-surface-muted);
}

/* Image preview size - consistent max dimensions for all previews */
.image-preview {
    max-width: 150px;
    max-height: 150px;
    height: auto;
    object-fit: contain;
}

/* Form-floating labels styling for Bootstrap 4 support in both light and dark modes */
.form-floating {
    position: relative;
}
.form-floating > .form-control {
    height: calc(3.5rem + 2px);
    padding: 1rem 0.75rem;
}
.form-floating > textarea.form-control {
    height: auto !important;
    min-height: calc(3.5rem + 2px);
}
/* Text areas keep their size: no drag handle to stretch them (Meta description, Website remark, short description) */
.form-control:is(textarea) {
    resize: none;
}
.form-floating > label {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    padding: 1rem 0.75rem;
    overflow: hidden;
    text-align: start;
    text-overflow: ellipsis;
    white-space: nowrap;
    pointer-events: none;
    border: 1px solid transparent;
    transform-origin: 0 0;
    transition: opacity .1s ease-in-out, transform .1s ease-in-out;
}
.form-floating > .form-control::placeholder {
    color: transparent !important;
}
.form-floating > .form-control:focus,
.form-floating > .form-control:not(:placeholder-shown) {
    padding-top: 1.625rem !important;
    padding-bottom: .625rem !important;
}
.form-floating > .form-control:focus ~ label,
.form-floating > .form-control:not(:placeholder-shown) ~ label {
    opacity: .65;
    transform: scale(.85) translateY(-0.5rem) translateX(0.15rem);
}
</style>