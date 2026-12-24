<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" scrollable no-close-on-backdrop no-fade
        static size="xl">
        <template #footer><div class="d-flex justify-content-end flex-wrap gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">{{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
            </b-button>
        </div></template>

        <!-- Loading overlay while fetching translation data -->
        <skeleton-form v-if="isLoadingData" :fields="6" textarea class="p-3"></skeleton-form>

        <form v-else ref="my-form" @submit.prevent="saveRecord" novalidate>
            <form-draft-banner :draft="formDraft" @restore="restoreFormDraft" @discard="discardFormDraft" />
            <!-- Language Tabs with lazy rendering -->
            <b-tabs v-model:index="activeLanguageTab" content-class="mt-3" v-if="languages.length > 0">
                <b-tab v-for="language in languages" :key="language.id" :title="language.name" lazy>
                    <template #title>
                        <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                            {{ language.name }}
                        </span>
                    </template>

                    <!-- Translate buttons -->
                    <div class="d-flex flex-wrap gap-2 mb-3" v-if="language.is_default && languages.length > 1">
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
                    </div>
                    <!-- Translate buttons END -->

                    <div class="row">
                        <!-- Parent Category (only show in default language tab) -->
                        <div class="form-group col-md-6" v-if="language.is_default">
                            <label>{{ __("parent_category") }}</label>
                            <AppSelect v-model="parent_id" :options="parentCategoryOptions" :allow-empty="false" />
                        </div>

                        <div class="form-group col-md-6" :class="{ required: language.is_default }">
                            <label>{{ __('category_name') }} <i class="text-danger" v-if="language.is_default">*</i></label>
                            <input type="text" class="form-control"
                                v-model="translations[language.id].name" :placeholder="__('enter_category_name')"
                                @keyup="language.is_default ? createSlug() : null">
                        </div>

                        <!-- Slug (only show for default language) -->
                        <div class="form-group col-md-6" v-if="language.is_default">
                            <label>{{ __('slug') }} <i class="text-danger">*</i></label>
                            <input type="text" class="form-control" :placeholder="__('enter_slug')"
                                v-model="slug">
                        </div>

                        <div class="form-group col-md-6" :class="{ required: language.is_default }">
                            <label>{{ __('category_subtitle') }} <i class="text-danger" v-if="language.is_default">*</i></label>
                            <input type="text" class="form-control"
                                v-model="translations[language.id].subtitle"
                                :placeholder="__('enter_category_subtitle')">
                        </div>

                        <div class="form-group col-12" v-if="language.is_default">
                            <label class="mb-1">{{ __('image') }} <i class="text-danger">*</i></label>
                            <p class="text-muted small mb-2">{{ __('please_choose_square_image_of_larger_than_350px_350px_and_smaller_than_550px_550px').replace(/&amp;/g, '&') }}</p>
                            <span v-if="error" class="error">{{ error }}</span>

                            <file-drop-zone name="category_image" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp,image/svg+xml"
                                :max-size="2" :placeholder-name="image && image.name ? __('selected_file_name') + ' ' + image.name : ''"
                                @change="setImageFile" />
                            <div class="row" v-if="image_url">
                                <div class="col-md-4">
                                    <img class="custom-image" :src="image_url" :title="__('category_image', 'Category Image')"
                                        :alt="__('category_image', 'Category Image')" />
                                </div>
                            </div>
                        </div>

                        <div class="form-group col-md-6" v-if="language.is_default && globalColors && globalColors.category_background_color_mode === 'item-wise'">
                            <label>{{ __('background_color_for_light_theme') }}</label>
                            <div class="color-field d-flex">
                                <input type="text" class="form-control" v-model="background_color_for_light_theme">
                                <input type="color" class="form-control cursor-pointer color-swatch" :value="(background_color_for_light_theme && background_color_for_light_theme.startsWith('#') && (background_color_for_light_theme.length === 4 || background_color_for_light_theme.length === 7 || background_color_for_light_theme.length === 9)) ? background_color_for_light_theme.substring(0, 7) : '#ffffff'" @input="background_color_for_light_theme = $event.target.value">
                                <b-button size="sm" variant="outline-secondary" @click="background_color_for_light_theme = '#ffffff00'">
                                    {{ __('transparent', 'Transparent') }}
                                </b-button>
                            </div>
                            <small class="text-muted d-block mt-1">{{ __('note_plain_bg_and_bg_less', 'Note: Plain bg and bg less that\'s bg set perfectly category wise. That selected bg set in app and web cat image bg colur.') }}</small>
                        </div>
                        <div class="form-group col-md-6" v-if="language.is_default && globalColors && globalColors.category_background_color_mode === 'item-wise'">
                            <label>{{ __('background_color_for_dark_theme') }}</label>
                            <div class="color-field d-flex">
                                <input type="text" class="form-control" v-model="background_color_for_dark_theme">
                                <input type="color" class="form-control cursor-pointer color-swatch" :value="(background_color_for_dark_theme && background_color_for_dark_theme.startsWith('#') && (background_color_for_dark_theme.length === 4 || background_color_for_dark_theme.length === 7 || background_color_for_dark_theme.length === 9)) ? background_color_for_dark_theme.substring(0, 7) : '#000000'" @input="background_color_for_dark_theme = $event.target.value">
                                <b-button size="sm" variant="outline-secondary" @click="background_color_for_dark_theme = '#00000000'">
                                    {{ __('transparent', 'Transparent') }}
                                </b-button>
                            </div>
                            <small class="text-muted d-block mt-1">{{ __('note_plain_bg_and_bg_less', 'Note: Plain bg and bg less that\'s bg set perfectly category wise. That selected bg set in app and web cat image bg colur.') }}</small>
                        </div>

                        <!-- Meta Title (Translatable - Optional) -->
                        <div class="form-group col-md-6">
                            <label>{{ __('meta_title') }}</label>
                            <input type="text" class="form-control" v-model="translations[language.id].meta_title"
                                :placeholder="__('enter_meta_title')">
                        </div>

                        <div class="form-group col-md-6">
                            <label>{{ __('meta_keywords') }}</label>
                            <input type="text" class="form-control" v-model="translations[language.id].meta_keywords"
                                :placeholder="__('enter_meta_keywords')">
                        </div>

                        <div class="form-group col-12">
                            <label>{{ __('schema_markup') }}
                                <i class="fa fa-info-circle text-muted ml-1 cursor-pointer"
                                    v-b-tooltip.hover="{ html: true, title: schemaMarkupHelpHtml, boundary: 'window' }"></i>
                            </label>
                            <input type="text" class="form-control" v-model="translations[language.id].schema_markup"
                                :placeholder="__('enter_schema_markup')">
                        </div>

                        <div class="form-group col-12">
                            <label>{{ __('meta_description') }}</label>
                            <textarea type="text" class="form-control"
                                v-model="translations[language.id].meta_description"
                                :placeholder="__('enter_meta_description')" rows="4"></textarea>
                        </div>

                    <!-- Attributes that apply to this category -->
                        <div class="form-group col-12 attr-section" v-if="language.is_default">
                            <div class="d-flex justify-content-between align-items-start flex-wrap mb-2">
                                <div>
                                    <label class="mb-0 d-inline-flex align-items-center">
                                        {{ __('attributes') }}
                                        <span v-if="attribute_ids.length" class="attr-count-pill ml-2">
                                            {{ attribute_ids.length }}
                                        </span>
                                    </label>
                                    <p class="text-muted small mb-0 text-break">
                                        {{ __('select_attributes_that_apply_to_this_category') }} ({{ __('optional') }} - {{ __('sellers_can_assign_their_own_attribute_to_this_category_later', 'sellers can assign their own attribute to this category later') }})
                                    </p>
                                </div>

                                <div v-if="allAttributes.length" class="attr-actions">
                                    <button type="button" class="btn btn-link btn-sm p-0"
                                        @click="selectAllAttributes" :disabled="allAttributesSelected">
                                        {{ __('select_all') }}
                                    </button>
                                    <span class="attr-sep">|</span>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-danger"
                                        @click="clearAttributes" :disabled="!attribute_ids.length">
                                        {{ __('clear') }}
                                    </button>
                                </div>
                            </div>

                            <div v-if="isLoadingAttributes" class="text-muted small py-2">
                                <b-spinner small></b-spinner> {{ __('loading') }}...
                            </div>

                            <div v-else-if="allAttributes.length === 0" class="attr-empty">
                                <i class="fa fa-tags text-muted mb-2"></i>
                                <p class="text-muted small mb-1">{{ __('no_attributes_found') }}</p>
                                <router-link to="/attributes" class="small">
                                    <i class="fa fa-plus"></i> {{ __('add_attribute') }}
                                </router-link>
                            </div>

                            <div v-else class="row attr-grid">
                                <div class="col-12 col-md-6" v-for="attribute in allAttributes" :key="attribute.id">
                                    <div class="attr-card" :class="{ 'is-selected': isAttributeSelected(attribute.id) }"
                                        role="button" tabindex="0" @click="toggleAttribute(attribute.id)"
                                        @keydown.space.prevent="toggleAttribute(attribute.id)"
                                        @keydown.enter.prevent="toggleAttribute(attribute.id)">
                                        <input type="checkbox" class="attr-check" tabindex="-1"
                                            :checked="isAttributeSelected(attribute.id)">

                                        <span class="attr-body">
                                            <span class="attr-name">{{ attribute.name }}</span>
                                            <span class="attr-values" v-if="(attribute.values || []).length">
                                                {{ attributeValuesPreview(attribute) }}
                                            </span>
                                        </span>

                                        <span class="attr-badge">
                                            {{ (attribute.values || []).length }} {{ __('vals') }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-group col-12 mb-0" v-if="id && language.is_default">
                            <label class="d-block">{{ __('status') }}</label>
                            <div class="text-left mt-1">
                                <b-form-radio-group v-model="status" :options="[
                                    { text: __('deactivate'), 'value': 0 },
                                    { text: __('activate'), 'value': 1 },
                                ]" buttons button-variant="outline-primary"></b-form-radio-group>
                            </div>
                        </div>
                    </div>
                </b-tab>
            </b-tabs>

            <!-- Loading state -->
            <skeleton-form v-else :fields="2" :columns="1" class="p-3"></skeleton-form>
            <button ref="dummy_submit" style="display:none;"></button>


        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';
import TranslationHelper from '../../mixins/TranslationHelper.js';
import FormDraft from '../../utils/formDraft.js';
import FormDraftBanner from '../../components/FormDraftBanner.vue';

// Category fields kept in the unsaved draft (utils/formDraft.js); the image is not.
const DRAFT_FIELDS = ['slug', 'status', 'parent_id', 'background_color_for_light_theme', 'background_color_for_dark_theme', 'attribute_ids'];

export default {
    components: { FormDraftBanner },
    props: {
        record: {
            type: Object,
            default: null
        },
        globalColors: {
            type: Object,
            default: null
        },
        // Opened from another page (e.g. the product form): stay on that page after saving.
        inline: {
            type: Boolean,
            default: false
        },
        // Admin product form: add the new category to this seller's categories so it can be picked.
        assignSellerId: {
            type: [Number, String],
            default: null
        }
    },
    data: function () {
        return {
            isLoading: false,
            isLoadingData: true, // Start with loading state
            image: null,

            // Basic fields
            id: this.record ? this.record.id : null,
            slug: this.record ? this.record.slug : null,
            image_url: this.record ? this.record.image_url : null,
            status: this.record ? this.record.status : 1,
            parent_id: this.record ? this.record.parent_id : 0,
            background_color_for_light_theme: this.record?.background_color_for_light_theme || this.globalColors?.category_background_color_light_theme || null,
            background_color_for_dark_theme: this.record?.background_color_for_dark_theme || this.globalColors?.category_background_color_dark_theme || null,
            error: null,

            parent_categories: null,

            // Multi-language support
            activeLanguageTab: 0,
            translations: {},
            defaultLanguageId: null,
            languages: [],

            translatableFields: ['name', 'subtitle', 'meta_title', 'meta_keywords', 'schema_markup', 'meta_description'],
            loadingEmpty: false,
            loadingOverwrite: false,

            // Attributes that apply to this category (optional)
            allAttributes: [],
            attribute_ids: [],
            isLoadingAttributes: false,
        };
    },
    mixins: [TranslationHelper, FormDraft],

    created() {


        this.$apiUrl = '/api';
    },

    computed: {
        // The server sends the indented category tree as <option> HTML; turn it into dropdown options.
        parentCategoryOptions() {
            if (!this.parent_categories) return [];
            const doc = new DOMParser().parseFromString('<select>' + this.parent_categories + '</select>', 'text/html');
            return [...doc.querySelectorAll('option')].map(o => ({
                id: o.value, name: o.textContent.replace(/\u00a0/g, ' ').trimEnd(), disabled: o.disabled,
            }));
        },
        schemaMarkupHelpHtml() {
            return '<p>' + __('schema_markup_help_text') + ' <a href="https://www.rankranger.com/schema-markup-generator" '
                + 'target="_blank">' + __('rank_ranger_schema_markup_generator') + '</a></p>';
        },
        modal_title: function () {
            let title = this.id ? __('edit_category') : __('add_category');
            return title;
        },
        allAttributesSelected: function () {
            return this.allAttributes.length > 0
                && this.attribute_ids.length === this.allAttributes.length;
        },
    },

    methods: {
        // Unsaved draft (utils/formDraft.js)
        formDraftKey() {
            return 'category:' + (this.id || 'new');
        },
        formDraftRecordTime() {
            return this.record && this.record.updated_at;
        },
        formDraftValues() {
            const v = {};
            DRAFT_FIELDS.forEach(k => { v[k] = this[k]; });
            v.translations = this.translations;
            return v;
        },
        applyFormDraft(v) {
            DRAFT_FIELDS.forEach(k => { if (v[k] !== undefined) this[k] = v[k]; });
            if (v.translations && typeof v.translations === 'object') {
                const next = { ...this.translations };
                Object.keys(v.translations).forEach(id => {
                    if (next[id] && v.translations[id]) next[id] = { ...next[id], ...v.translations[id] };
                });
                this.translations = next;
            }
        },

        // Used by TranslationHelper mixin (Translate buttons). Validates default language is filled.
        validateDefaultLanguageForTranslation() {
            return this.validateDefaultLanguage();
        },

        deferDataLoad() {
            this.isLoadingData = true;

            // Load languages and parent categories in parallel
            Promise.all([
                this.fetchActiveLanguages(),
                this.getParentCategories()
            ])
                .then(() => {
                    // Find default language
                    const defaultLang = this.languages.find(lang => lang.is_default === 1);
                    if (defaultLang) {
                        this.defaultLanguageId = defaultLang.id;
                    }

                    // Initialize translations efficiently (single operation)
                    this.initializeTranslations();

                    // Load translations only if editing
                    if (this.id) {
                        return this.loadCategoryWithTranslations();
                    } else {
                        // For new category, no translations to load
                        this.isLoadingData = false;
                    }
                })
                .then(() => this.$nextTick(() => this.startFormDraft()))
                .catch(error => {
                    console.error('Error loading data:', error);
                    this.isLoadingData = false;
                });
        },

        fetchActiveLanguages() {
            return new Promise((resolve, reject) => {
                // Fetch from API directly - no caching
                axios.get(this.$apiUrl + '/active_languages')
                    .then(response => {
                        if (response.data.data) {
                            this.languages = response.data.data;
                            resolve(this.languages);
                        } else {
                            reject(new Error('No languages found'));
                        }
                    })
                    .catch(error => {
                        reject(error);
                    });
            });
        },

        initializeTranslations() {
            // Create all translations in one object assignment
            const allTranslations = {};
            this.languages.forEach(language => {
                allTranslations[language.id] = {
                    name: '',
                    subtitle: '',
                    meta_title: '',
                    meta_keywords: '',
                    schema_markup: '',
                    meta_description: '',
                };
            });
            // Single reactive assignment
            this.translations = allTranslations;
        },

        isAttributeSelected(id) {
            return this.attribute_ids.includes(id);
        },
        toggleAttribute(id) {
            const index = this.attribute_ids.indexOf(id);
            if (index === -1) {
                this.attribute_ids.push(id);
            } else {
                this.attribute_ids.splice(index, 1);
            }
        },
        selectAllAttributes() {
            this.attribute_ids = this.allAttributes.map(a => a.id);
        },
        clearAttributes() {
            this.attribute_ids = [];
        },
        attributeValuesPreview(attribute) {
            const values = (attribute.values || []).map(v => v.value);
            if (values.length <= 3) return values.join(', ');
            return values.slice(0, 3).join(', ') + ' +' + (values.length - 3);
        },

        loadAttributes() {
            this.isLoadingAttributes = true;
            return axios.get(this.$apiUrl + '/products/attributes/get')
                .then(response => {
                    this.allAttributes = response.data.data || [];
                })
                .catch(() => {
                    this.allAttributes = [];
                })
                .finally(() => {
                    this.isLoadingAttributes = false;
                });
        },

        loadCategoryWithTranslations() {
            return axios.get(this.$apiUrl + '/categories', {
                params: {
                    id: this.id
                }
            })
                .then(response => {
                    if (response.data.data) {
                        // Response is now an array of categories, get the first one (filtered by id)
                        const categories = Array.isArray(response.data.data) ? response.data.data : [response.data.data];
                        const category = categories.length > 0 ? categories[0] : null;

                        if (!category) {
                            this.isLoadingData = false;
                            return;
                        }

                        // Load base data
                        this.slug = category.slug;
                        this.parent_id = category.parent_id;
                        this.image_url = category.image_url;
                        this.status = category.status;
                        this.attribute_ids = Array.isArray(category.attributes)
                            ? category.attributes.map(a => a.id)
                            : [];
                        this.background_color_for_light_theme = category.background_color_for_light_theme || this.globalColors?.category_background_color_light_theme || null;
                        this.background_color_for_dark_theme = category.background_color_for_dark_theme || this.globalColors?.category_background_color_dark_theme || null;

                        // Load translations from the category object
                        const updatedTranslations = { ...this.translations };

                        if (category.translations && Array.isArray(category.translations)) {
                            category.translations.forEach(trans => {
                                const langId = trans.language_id;
                                updatedTranslations[langId] = {
                                    name: trans.name || '',
                                    subtitle: trans.subtitle || '',
                                    meta_title: trans.meta_title || '',
                                    meta_keywords: trans.meta_keywords || '',
                                    schema_markup: trans.schema_markup || '',
                                    meta_description: trans.meta_description || '',
                                };
                            });
                        }

                        this.languages.forEach(language => {
                            if (!updatedTranslations[language.id] ||
                                (!updatedTranslations[language.id].name && !updatedTranslations[language.id].subtitle)) {
                                if (language.is_default) {
                                    updatedTranslations[language.id] = {
                                        name: category.name || '',
                                        subtitle: category.subtitle || '',
                                        meta_title: category.meta_title || '',
                                        meta_keywords: category.meta_keywords || '',
                                        schema_markup: category.schema_markup || '',
                                        meta_description: category.meta_description || '',
                                    };
                                }
                            }
                        });

                        // Single assignment for reactivity
                        this.translations = updatedTranslations;
                    }
                    this.isLoadingData = false;
                })
                .catch(error => {
                    this.isLoadingData = false;
                    throw error;
                });
        },

        createSlug() {
            if (!this.defaultLanguageId) return;

            const name = this.translations[this.defaultLanguageId].name;
            if (name !== "") {
                let slug = name.toLowerCase()
                    .replace(/[^\w ]+/g, '')
                    .replace(/ +/g, '-');

                // Check for uniqueness
                axios.get(this.$apiUrl + `/categories/check-slug/${slug}`)
                    .then(response => {
                        if (response.data.unique) {
                            this.slug = slug;
                        } else {
                            this.slug = slug + '-' + response.data.count;
                        }
                    })
                    .catch(error => {
                        console.error('Error checking slug uniqueness: ' + error);
                    });
            }
        },

        getParentCategories() {
            return axios.get(this.$apiUrl + '/categories/options', {
                params: {
                    exclude_id: this.record ? this.record.id : 0
                }
            })
                .then((response) => {
                    this.parent_categories = response.data;
                });
        },

        showModal() {
            this.$refs['my-modal'].show()
        },

        hideModal() {
            this.$refs['my-modal'].hide()
        },

        // Type (JPEG/PNG/JPG/GIF/WEBP/SVG) and size (2 MB) are checked by <file-drop-zone>.
        setImageFile(file) {
            if (!file) return;
            this.error = null;
            this.imageUrl = URL.createObjectURL(file);
            this.image = file;
            this.image_url = URL.createObjectURL(file);
        },

        validateDefaultLanguage() {
            if (!this.defaultLanguageId) {
                this.showError(__('default_language_not_found'));
                return false;
            }

            const defaultTranslation = this.translations[this.defaultLanguageId];

            // Check required fields for default language - show generic message for any missing field
            if (!defaultTranslation.name || defaultTranslation.name.trim() === '') {
                this.switchToDefaultLanguageTab();
                this.showError(__('please_fill_default_language_required_fields'));
                return false;
            }

            if (!defaultTranslation.subtitle || defaultTranslation.subtitle.trim() === '') {
                this.switchToDefaultLanguageTab();
                this.showError(__('please_fill_default_language_required_fields'));
                return false;
            }

            if (!this.slug || this.slug.trim() === '') {
                this.switchToDefaultLanguageTab();
                this.showError(__('please_fill_default_language_required_fields'));
                return false;
            }

            if (!this.id && !this.image && !this.image_url) {
                this.switchToDefaultLanguageTab();
                this.showError(__('please_fill_default_language_required_fields'));
                return false;
            }

            return true;
        },


        // Switches to default language tab so user sees the required fields. Caller shows the specific error.
        switchToDefaultLanguageTab() {
            const defaultLangIndex = this.languages.findIndex(lang => lang.id === this.defaultLanguageId);
            if (defaultLangIndex !== -1) {
                this.activeLanguageTab = defaultLangIndex;
            }
        },

        saveRecord: function () {
            if (!this.validateDefaultLanguage()) return;

            let vm = this;

            this.isLoading = true;

            const languagesToSave = [];
            const defaultLang = this.languages.find(lang => lang.is_default);

            // Add default language first
            if (defaultLang) {
                languagesToSave.push(defaultLang);
            }

            // Add other languages that have data
            this.languages.forEach(language => {
                if (language.is_default) return; // Skip default, already added

                const translation = this.translations[language.id];
                const hasData = this.translatableFields.some(field => {
                    const val = translation[field];
                    return val != null && String(val).trim() !== '';
                });

                if (hasData || this.id) {
                    languagesToSave.push(language);
                }
            });

            let savedCategoryId = this.id;
            // New category: how many sellers with "All categories" get it automatically (from the save answer).
            let allAccessSellers = 0;

            // Save sequentially: default language first, then others
            const saveSequentially = async () => {
                let categoryId = this.id; // For edit mode

                for (let i = 0; i < languagesToSave.length; i++) {
                    const language = languagesToSave[i];
                    const translation = this.translations[language.id];

                    let formData = new FormData();

                    // Basic fields
                    if (categoryId) {
                        formData.append('id', categoryId);
                    }
                    formData.append('language_id', language.id);
                    formData.append('slug', this.slug);
                    formData.append('status', this.status);
                    formData.append('parent_id', this.parent_id);
                    if (this.background_color_for_light_theme) formData.append('background_color_for_light_theme', this.background_color_for_light_theme);
                    if (this.background_color_for_dark_theme) formData.append('background_color_for_dark_theme', this.background_color_for_dark_theme);

                    // Translatable fields
                    formData.append('name', translation.name || '');
                    formData.append('subtitle', translation.subtitle || '');
                    formData.append('meta_title', translation.meta_title || '');
                    formData.append('meta_keywords', translation.meta_keywords || '');
                    formData.append('schema_markup', translation.schema_markup || '');
                    formData.append('meta_description', translation.meta_description || '');

                    // Image (only send with default language)
                    if (language.is_default && this.image) {
                        formData.append('image', this.image);
                    }

                    // Attributes for this category (only send with default language).
                    // JSON-encoded so an empty selection still clears the existing links.
                    if (language.is_default) {
                        formData.append('attribute_ids', JSON.stringify(this.attribute_ids));
                        if (this.assignSellerId && !this.id) {
                            formData.append('assign_seller_id', this.assignSellerId);
                        }
                    }

                    let url = this.$apiUrl + '/categories/save';
                    if (categoryId) {
                        url = this.$apiUrl + '/categories/update';
                    }

                    try {
                        const response = await axios.post(url, formData, {
                            headers: {
                                'Content-Type': 'multipart/form-data'
                            }
                        });
                        // Validation errors come back as HTTP 200 with status 0: stop and show them.
                        if (response.data && response.data.status === 0) {
                            const err = new Error(__(response.data.message) || response.data.message);
                            err.isApiError = true;
                            throw err;
                        }

                        // If this was the first save (default language), get the category ID
                        if (!categoryId && response.data.data && response.data.data.id) {
                            categoryId = response.data.data.id;
                            savedCategoryId = categoryId;
                            allAccessSellers = Number(response.data.data.all_access_sellers) || 0;
                        }
                    } catch (error) {
                        console.error('Save failed:', error);
                        throw error;
                    }
                }

                return true;
            };

            // Execute sequential save
            saveSequentially()
                .then(() => {
                    const message = __('category_saved_successfully', 'Category saved successfully');
                    // Emit to parent only (parent shows toast once)
                    vm.clearFormDraft();
                    vm.$emit('saved', message, savedCategoryId);
                    // Notify other pages to refresh list only (no toast)
                    vm.$eventBus.$emit('categorySaved', savedCategoryId);
                    if (!vm.id && allAccessSellers > 0 && vm.$toast) {
                        vm.$toast.open({ type: 'info', duration: 6000,
                            message: __('category_all_access_sellers_note', ':count seller(s) with All categories get this category automatically.')
                                .replace(':count', allAccessSellers) });
                    }

                    vm.hideModal();
                    if (!vm.inline) {
                        vm.$router.push({ path: '/manage_categories' });
                    }
                })
                .catch(error => {
                    vm.isLoading = false;
                    if (error.isApiError) {
                        vm.showError(error.message);
                    } else if (error.response && error.response.data && error.response.data.message) {
                        vm.showError(error.response.data.message);
                    } else if (error.request && error.request.statusText) {
                        vm.showError(error.request.statusText);
                    } else if (error.message) {
                        vm.showError(error.message);
                    } else {
                        vm.showError(__('something_went_wrong'));
                    }
                });
        },
    },
    mounted() {
        this.showModal();
        this.loadAttributes();
        this.$nextTick(() => {
            this.deferDataLoad();
        });
    },
}
</script>

<style scoped>
.image_preview {
    margin-top: 5px;
}

/* ---- Attributes section ---- */
.attr-section {
    border-top: 1px solid color-mix(in srgb, var(--theme-neutral-500) 20%, transparent);
    padding-top: 16px;
    margin-top: 8px;
}

.attr-count-pill {
    display: inline-block;
    min-width: 20px;
    padding: 1px 7px;
    font-size: 11px;
    font-weight: 600;
    line-height: 16px;
    text-align: center;
    border-radius: 10px;
    color: var(--theme-neutral-50);
    background: var(--theme-primary-500);
}

.attr-actions {
    display: flex;
    align-items: center;
    gap: 2px;
}

/* btn-link inherits a near-black colour that disappears on the dark theme,
   so both actions get explicit colours that hold up on light and dark. */
.attr-actions .btn-link {
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    padding: 2px 6px !important;
    border-radius: 4px;
    color: var(--primary, var(--theme-primary-500));
    transition: background-color .15s ease, color .15s ease;
}

.attr-actions .btn-link:hover:not(:disabled),
.attr-actions .btn-link:focus:not(:disabled) {
    text-decoration: none;
    background-color: color-mix(in srgb, var(--theme-primary-500) 14%, transparent);
    color: var(--primary, var(--theme-primary-500));
}

.attr-actions .btn-link.text-danger {
    color: var(--theme-error-500) !important;
}

.attr-actions .btn-link.text-danger:hover:not(:disabled),
.attr-actions .btn-link.text-danger:focus:not(:disabled) {
    background-color: color-mix(in srgb, var(--theme-error-400) 14%, transparent);
}

.attr-actions .btn-link:disabled {
    opacity: 0.4;
    background-color: transparent;
    cursor: not-allowed;
}

.attr-actions .attr-sep {
    opacity: 0.35;
    font-size: 12px;
}

.attr-grid {
    margin-left: -6px;
    margin-right: -6px;
}

.attr-grid>[class*='col-'] {
    padding-left: 6px;
    padding-right: 6px;
}

.attr-card {
    display: flex;
    align-items: center;
    padding: 10px 14px;
    margin-bottom: 10px;
    border: 1px solid color-mix(in srgb, var(--theme-neutral-500) 28%, transparent);
    border-radius: 8px;
    cursor: pointer;
    user-select: none;
    transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
}

.attr-card:hover {
    border-color: var(--primary, var(--theme-primary-500));
    background-color: color-mix(in srgb, var(--theme-primary-500) 6%, transparent);
}

.attr-card:focus {
    outline: none;
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--theme-primary-500) 25%, transparent);
}

.attr-card.is-selected {
    border-color: var(--primary, var(--theme-primary-500));
    background-color: color-mix(in srgb, var(--theme-primary-500) 10%, transparent);
}

.attr-check {
    flex: 0 0 auto;
    width: 16px;
    height: 16px;
    margin: 0 14px 0 0;
    /* the card handles the click; the box is purely a visual indicator */
    pointer-events: none;
    cursor: pointer;
    accent-color: var(--primary, var(--theme-primary-500));
}

.attr-body {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    flex-direction: column;
    padding-right: 12px;
}

.attr-name {
    font-weight: 600;
    font-size: 13px;
    line-height: 1.3;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.attr-values {
    font-size: 11px;
    opacity: 0.6;
    line-height: 1.3;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.attr-badge {
    flex: 0 0 auto;
    font-size: 11px;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--theme-neutral-500) 30%, transparent);
    opacity: 0.85;
    white-space: nowrap;
}

.attr-empty {
    text-align: center;
    padding: 20px 12px;
    border: 1px dashed color-mix(in srgb, var(--theme-neutral-500) 35%, transparent);
    border-radius: 8px;
}

.attr-empty .fa-tags {
    font-size: 20px;
    display: block;
}
</style>