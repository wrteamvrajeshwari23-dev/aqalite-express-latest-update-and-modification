<template>
  <b-modal :key="id" ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" scrollable no-close-on-backdrop
    no-fade static size="lg">

    <template #footer><div class="d-flex justify-content-end flex-wrap gap-2 w-100">
      <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
      <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">
        {{ __('save') }}
        <b-spinner v-if="isLoading" small :label="__('spinning')"></b-spinner>
      </b-button>
    </div></template>

    <form ref="my-form" @submit.prevent="saveRecord" novalidate>

      <!-- Editing an attribute products already use: say what a change affects -->
      <div class="attr-in-use" v-if="id && usage && usage.variants > 0" role="note">
        <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
        <div>
          <strong>{{ tr('attribute_in_use', 'This attribute is in use') }}</strong>
          <div>{{ tr('attribute_in_use_detail', 'Used by :products product(s) across :variants variant(s). Renaming a value updates it on all of them; values in use cannot be removed.')
            .replace(':products', usage.products).replace(':variants', usage.variants) }}</div>
        </div>
      </div>

      <!-- Language Tabs -->
      <b-tabs :key="tabsKey" v-if="languages.length" v-model:index="activeTab" content-class="mt-3">
        <b-tab v-for="(lang, index) in languages" :key="lang.id" :title="lang.name" :active="lang.is_default == 1">

          <!-- Translate buttons (attribute name only) -->
          <div class="d-flex flex-wrap gap-2 mb-3" v-if="lang.is_default && languages.length > 1">
            <b-button size="sm" variant="outline-primary" @click="translateEmpty(lang)" v-b-tooltip.hover
              :title="__('only_empty_fields_will_be_translated_existing_content_will_not_be_changed')"
              :disabled="loadingEmpty">
              <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
              <b-spinner v-else small></b-spinner>
            </b-button>

            <b-button size="sm" variant="outline-danger" @click="translateOverwrite(lang)" v-b-tooltip.hover
              :title="__('all_fields_will_be_translated_and_existing_content_will_be_overwritten')"
              :disabled="loadingOverwrite">
              <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span>
              <b-spinner v-else small></b-spinner>
            </b-button>
          </div>
          <!-- Translate buttons END -->

          <div class="row">
            <div class="form-group" :class="lang.is_default ? 'col-md-6' : 'col-12'">
              <label>{{ __('name') }} <i class="text-danger" v-if="lang.is_default">*</i></label>
              <input type="text" class="form-control" v-model="form[lang.id].name" :placeholder="__('enter_name')"
                :required="lang.is_default ? true : undefined">
            </div>

            <!-- Type (not translatable; applies to the whole attribute, not per value) -->
            <div class="form-group col-md-6" v-if="lang.is_default">
              <label>{{ __('type') }} <i class="text-danger">*</i></label>
              <AppSelect v-model="type" :allow-empty="false"
                :options="[{ id: 'text', name: __('text') }, { id: 'color', name: __('colour') }, { id: 'image', name: __('image') }]" />
              <small class="text-muted d-block mt-1">{{ __('type_applies_to_the_whole_attribute_not_per_value') }}</small>
            </div>

            <!-- Values (not translatable; managed on the default language tab) -->
            <div class="form-group col-12" v-if="lang.is_default">
              <label>{{ __('values') }} <i class="text-danger">*</i></label>

              <div class="d-flex mb-1 attr-values-row">
                <small class="text-muted attr-value-col">{{ __('value') }} <i class="text-danger">*</i></small>
                <small v-if="type === 'text'" class="text-muted flex-grow-1 text-left">{{ __('short_code') }} <i class="text-danger">*</i></small>
                <small v-if="type === 'color'" class="text-muted flex-grow-1 text-left">{{ __('colour') }}</small>
                <small v-if="type === 'image'" class="text-muted flex-grow-1 text-left">{{ __('image') }}</small>
                <span v-if="values.length > 1" class="attr-remove-spacer"></span>
              </div>

              <div v-for="(val, idx) in values" :key="val.uid" class="d-flex align-items-center mb-2 attr-values-row">
                <input type="text" class="form-control attr-value-col" v-model="val.value"
                  :placeholder="__('enter_value')" required>

                <input v-if="type === 'text'" type="text" class="form-control flex-grow-1"
                  v-model="val.short_code" :placeholder="__('enter_short_code')" required>

                <div v-if="type === 'color'" class="d-flex align-items-center flex-grow-1">
                  <input type="color" v-model="val.color_code" class="color-swatch-input">
                </div>

                <div v-if="type === 'image'" class="d-flex align-items-center gap-2 flex-grow-1">
                  <img v-if="val.image_url" :src="val.image_url" class="img-thumbnail attr-value-thumb">
                  <file-drop-zone compact class="flex-grow-1" accept="image/*" @change="onValueImageChange($event, idx)" />
                </div>

                <span v-if="isValueInUse(val)" class="attr-in-use-badge" v-b-tooltip.hover
                  :title="tr('value_in_use_cannot_remove', 'Used by products, so it cannot be removed')">
                  <i class="fas fa-lock" aria-hidden="true"></i> {{ tr('in_use', 'In use') }}
                </span>
                <b-button v-else-if="values.length > 1" variant="outline-danger" size="sm" class="attr-remove-btn" @click="removeValue(idx)"
                  v-b-tooltip.hover :title="__('delete')">
                  <i class="fa fa-times"></i>
                </b-button>
              </div>

              <b-button variant="outline-primary" size="sm" @click="addValue()">
                <i class="fa fa-plus"></i> {{ __('add_value') }}
              </b-button>
            </div>

            <!-- Category assignment (seller only - admin assigns attributes to a category from
                 the Category edit page instead). Restricted server-side to the seller's own
                 allowed categories regardless of what's checked here. -->
            <div class="form-group col-12" v-if="isSeller && lang.is_default">
              <label>{{ __('categories') }}</label>
              <small class="text-muted d-block mb-1">{{ __('assign_attribute_to_own_categories', 'Assign this attribute to your own categories') }}</small>
              <div v-if="sellerCategories.length" class="d-flex flex-wrap gap-2">
                <b-form-checkbox v-for="cat in sellerCategories" :key="cat.id" v-model="selectedCategoryIds"
                  :value="cat.id" class="category-checkbox">
                  {{ cat.name }}
                </b-form-checkbox>
              </div>
              <small v-else class="text-muted">{{ __('no_categories_assigned_to_you_yet', 'No categories assigned to you yet - ask admin to assign one.') }}</small>
            </div>

            <div class="form-group col-12 mb-0" v-if="id && lang.is_default">
              <label class="d-block">{{ __('status') }}</label>
              <div class="text-left mt-1">
                <b-form-radio-group v-model="status" :options="[
                  { text: __('deactivate'), 'value': 0 },
                  { text: __('activate'), 'value': 1 }
                ]" buttons button-variant="outline-primary" required></b-form-radio-group>
              </div>
            </div>

          </div>
        </b-tab>
      </b-tabs>

      <button ref="dummy_submit" style="display:none;"></button>

    </form>
  </b-modal>
</template>

<script>
import axios from 'axios';
import Auth from '../../../Auth.js';
import TranslationHelper from '../../../mixins/TranslationHelper.js';

export default {
  mixins: [TranslationHelper],
  props: {
    record: { type: Object, default: null },
    // Opened from the product form: link a new attribute to the product's category so it shows there.
    linkCategoryId: { type: [Number, String], default: null },
  },
  data() {
    return {
      id: null,
      status: 1,
      type: 'text',
      languages: [],
      defaultLanguageId: null,
      activeTab: 0,
      form: {},
      values: [],
      error: null,
      isLoading: false,
      tabsKey: 0,
      sellerCategories: [],
      selectedCategoryIds: [],
      // Products/variants using this attribute (edit mode, from the API)
      usage: null,

      // Translate buttons (attribute name)
      translatableFields: ['name'],
      loadingEmpty: false,
      loadingOverwrite: false,
    };
  },
  watch: {
    record: {
      immediate: true,
      deep: true,
      handler(newVal) {
        if (newVal && newVal.id) {
          this.id = newVal.id;
          this.resetForm();
          if (this.languages.length > 0) {
            this.loadAttributeWithTranslations();
          }
        } else {
          this.id = null;
          this.resetForm();
        }
      }
    }
  },
  computed: {
    modal_title() {
      return this.id ? __('edit_attribute') : __('add_attribute');
    },
    isSeller() {
      return !!(Auth.user && Auth.user.role && Auth.user.role.name === 'Seller' && Auth.user.seller !== null);
    },
  },
  methods: {
    tr(key, fallback) {
      const v = this.__(key);
      return v && v !== key ? v : fallback;
    },
    isValueInUse(val) {
      return !!(val && val.id && this.usage && (this.usage.used_value_ids || []).includes(Number(val.id)));
    },
    loadSellerCategories() {
      if (!this.isSeller) return;
      // Same endpoint the seller's own "Manage Categories" page uses - already scoped
      // server-side to just the categories assigned to this seller.
      axios.get(this.$sellerApiUrl + '/seller_categories_list').then(res => {
        this.sellerCategories = res.data.data || [];
      });
    },
    uid() {
      return '_' + Math.random().toString(36).slice(2);
    },
    resetForm() {
      this.form = {};
      this.status = 1;
      this.type = 'text';
      this.activeTab = 0;

      this.languages.forEach(lang => {
        this.form[lang.id] = { name: '' };
      });

      // Start with a single empty value row
      this.values = [this.blankValue()];
      this.selectedCategoryIds = [];
      // New attribute from the product form: its category starts ticked (sellers see the list).
      if (!this.id && this.linkCategoryId) {
        this.selectedCategoryIds = [Number(this.linkCategoryId)];
      }
    },
    blankValue() {
      return {
        uid: this.uid(), id: null, value: '', short_code: '',
        color_code: '#000000', image: null, image_url: null,
      };
    },
    showModal() {
      this.$refs['my-modal'].show();
    },
    hideModal() {
      this.$refs['my-modal'].hide();
    },
    addValue() {
      this.values.push(this.blankValue());
    },
    onValueImageChange(file, index) {
      if (!file) return;
      this.values[index].image = file;
      this.values[index].image_url = URL.createObjectURL(file);
    },
    removeValue(index) {
      if (this.values.length <= 1) return;
      const val = this.values[index];

      // A saved value (has an id) may already back a live product variant - the backend
      // silently keeps it (FK is RESTRICT) instead of deleting, which would otherwise
      // confuse the admin ("I removed it but it's still there after reload").
      if (val.id) {
        this.$swal.fire({
          title: __('are_you_sure'),
          text: __('removing_a_value_already_used_by_a_product_variant_will_not_delete_it'),
          confirmButtonText: __('yes_sure'),
          cancelButtonText: __('cancel'),
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: 'var(--theme-error-500)',
                  }).then(result => {
          if (result.value) this.values.splice(index, 1);
        });
        return;
      }

      this.values.splice(index, 1);
    },
    initializeForm() {
      this.languages.forEach(lang => {
        if (!this.form[lang.id]) {
          this.form[lang.id] = { name: '' };
        }
      });
    },
    loadLanguages() {
      return axios.get(this.$apiUrl + '/active_languages')
        .then(res => {
          this.languages = res.data.data;

          const defaultLang = this.languages.find(l => l.is_default);
          this.defaultLanguageId = defaultLang?.id || null;

          this.initializeForm();

          if (this.id) {
            return this.loadAttributeWithTranslations();
          }
        });
    },
    loadAttributeWithTranslations() {
      if (!this.id) return;

      if (!this.languages.length) {
        return this.loadLanguages();
      }

      return axios.get(this.$apiUrl + '/products/attributes', { params: { id: this.id } }).then(res => {
        const attribute = Array.isArray(res.data.data) ? res.data.data[0] : res.data.data;

        if (!attribute) {
          console.error('Attribute not found');
          return;
        }

        this.status = attribute.status;
        this.type = attribute.type || 'text';
        this.usage = attribute.usage || null;

        this.initializeForm();

        // Attribute name per language (fallback to base for default language)
        this.languages.forEach(lang => {
          const translation = Array.isArray(attribute.translations)
            ? attribute.translations.find(t => t.language_id === lang.id)
            : null;

          if (lang.is_default) {
            this.form[lang.id] = {
              name: (translation && translation.name && translation.name.trim() !== '')
                ? translation.name
                : (attribute.name || ''),
            };
          } else {
            this.form[lang.id] = {
              name: (translation && translation.name) ? translation.name : '',
            };
          }
        });

        // Value rows (not translatable)
        const values = Array.isArray(attribute.values) ? attribute.values : [];
        this.values = values.map(v => ({
          uid: this.uid(),
          id: v.id,
          value: v.value || '',
          short_code: v.short_code || '',
          color_code: v.color_code || '#000000',
          image: null,
          image_url: v.image_url || null,
        }));

        if (this.values.length === 0) {
          this.values = [this.blankValue()];
        }

        this.selectedCategoryIds = Array.isArray(attribute.categories)
          ? attribute.categories.map(c => c.id)
          : [];

        this.tabsKey++;
      });
    },
    validateDefaultLanguage() {
      if (!this.defaultLanguageId) {
        this.showError(__('default_language_not_found'));
        return false;
      }

      const defaultForm = this.form[this.defaultLanguageId];

      if (!defaultForm.name || defaultForm.name.trim() === '') {
        this.showError(__('please_fill_name_in_default_language'));
        this.switchToDefaultLanguageTab();
        return false;
      }

      const filledValues = this.values.filter(v => v.value && v.value.trim() !== '');

      if (filledValues.length === 0) {
        this.showError(__('please_add_at_least_one_value'));
        this.switchToDefaultLanguageTab();
        return false;
      }

      // A "Text" typed attribute's short_code doubles as the measurement-unit abbreviation
      // shown across cart/orders/invoices - blank ones render an empty unit there with no warning.
      if (this.type === 'text') {
        const missing = filledValues.some(v => !v.short_code || v.short_code.trim() === '');
        if (missing) {
          this.showError(__('please_set_a_short_code_for_every_value'));
          this.switchToDefaultLanguageTab();
          return false;
        }
      }

      // A "Colour" or "Image" typed attribute must actually carry the swatch/photo for
      // every value, otherwise the storefront renders a broken/blank chip with no warning.
      if (this.type === 'color') {
        const missing = filledValues.some(v => !v.color_code || v.color_code.trim() === '');
        if (missing) {
          this.showError(__('please_set_a_colour_for_every_value'));
          this.switchToDefaultLanguageTab();
          return false;
        }
      }

      if (this.type === 'image') {
        const missing = filledValues.some(v => !v.image && !v.image_url);
        if (missing) {
          this.showError(__('please_upload_an_image_for_every_value'));
          this.switchToDefaultLanguageTab();
          return false;
        }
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
      const defaultLangIndex = this.languages.findIndex(lang => lang.id === this.defaultLanguageId);
      if (defaultLangIndex !== -1) {
        this.activeTab = defaultLangIndex;
      }
    },

    saveRecord() {
      if (!this.validateDefaultLanguage()) return;
      const isUpdate = !!this.id;
      this.isLoading = true;

      // Only keep value rows that actually have text (values are not translatable)
      const values = this.values.filter(v => v.value && v.value.trim() !== '');

      // FormData (not plain JSON) so per-value image files can be uploaded alongside the rest.
      const formData = new FormData();
      formData.append('status', this.status);
      formData.append('type', this.type);
      if (this.id) formData.append('id', this.id);

      this.languages.forEach(lang => {
        formData.append(`translations[${lang.id}][name]`, this.form[lang.id].name || '');
      });

      values.forEach((v, index) => {
        if (v.id) formData.append(`values[${index}][id]`, v.id);
        formData.append(`values[${index}][sequence]`, index);
        formData.append(`values[${index}][value]`, v.value.trim());
        formData.append(`values[${index}][short_code]`, (v.short_code && v.short_code.trim() !== '') ? v.short_code.trim() : '');
        if (this.type === 'color') {
          formData.append(`values[${index}][color_code]`, v.color_code || '');
        }
        if (this.type === 'image' && v.image) {
          formData.append(`values[${index}][image]`, v.image);
        }
      });

      if (!this.id && this.linkCategoryId && !this.isSeller) {
        // New attribute from the product form: link it to the product's category.
        formData.append('category_ids_provided', '1');
        formData.append('category_ids[]', this.linkCategoryId);
      } else if (this.isSeller) {
        if (!this.id && this.linkCategoryId && !this.selectedCategoryIds.map(Number).includes(Number(this.linkCategoryId))) {
          this.selectedCategoryIds.push(Number(this.linkCategoryId));
        }
        // FormData drops an empty array entirely, so category_ids would be absent (= "leave
        // assignment untouched") even when the seller deliberately unchecked everything -
        // this flag tells the backend the field was actually submitted.
        formData.append('category_ids_provided', '1');
        this.selectedCategoryIds.forEach(catId => formData.append('category_ids[]', catId));
      }

      const url = this.id
        ? this.$apiUrl + '/products/attributes/update'
        : this.$apiUrl + '/products/attributes/save';

      axios.post(url, formData, { headers: { 'Content-Type': 'multipart/form-data' } })
        .then(res => {
          if (res.data.status === 0) {
            this.showError(res.data.message);
            return;
          }

          const message = isUpdate
            ? __('attribute_updated_successfully')
            : __('attribute_saved_successfully');

          const savedId = res.data.data?.id || this.id;
          const keptValues = res.data.data?.kept_values;
          if (keptValues && keptValues.length) {
            this.$swal.fire({
              title: __('some_values_were_kept'),
              text: __('these_values_are_used_by_product_variants_and_were_not_removed') + ': ' + keptValues.join(', '),
              icon: 'info',
              confirmButtonColor: 'var(--theme-error-500)',
            }).then(() => {
              this.$emit('saved', message, savedId);
              this.hideModal();
            });
            return;
          }

          this.$emit('saved', message, savedId);
          this.hideModal();
        })
        .catch(error => {
          const msg = error.response?.data?.message || __('something_went_wrong');
          this.showError(msg);
        })
        .finally(() => this.isLoading = false);
    }
  },
  mounted() {
    this.loadLanguages();
    this.resetForm();
    this.loadSellerCategories();
    this.showModal();
  }
};
</script>

<style scoped>
/* Strip the browser's default color-input padding/border so the fill sits centered
   and evenly inset, instead of the native swatch floating off-center in a big box. */
.category-checkbox :deep(.custom-control-label) {
  margin-left: 8px;
}

.attr-values-row {
  gap: 8px;
}

.attr-value-col {
  flex: 0 0 40%;
  width: 40%;
}

.attr-remove-spacer,
.attr-remove-btn {
  flex: 0 0 38px;
  width: 38px;
  height: 38px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.attr-value-thumb {
  width: 32px;
  height: 32px;
  padding: 0;
  object-fit: cover;
  flex-shrink: 0;
}

.color-swatch-input {
  width: 64px;
  height: 40px;
  padding: 0;
  border: 1px solid var(--ui-border-strong);
  border-radius: var(--ui-radius-sm);
  cursor: pointer;
  background: none;
}

.color-swatch-input::-webkit-color-swatch-wrapper {
  padding: 3px;
}

.color-swatch-input::-webkit-color-swatch {
  border: none;
  border-radius: 4px;
}

.color-swatch-input::-moz-color-swatch {
  border: none;
  border-radius: 4px;
}

/* In-use warning (edit mode) and locked values */
.attr-in-use { display: flex; gap: 12px; align-items: flex-start; padding: 12px 14px; margin-bottom: 14px; border-radius: 8px;
  background: rgba(245, 158, 11, .12); border: 1px solid rgba(245, 158, 11, .35); font-size: 13.5px; }
.attr-in-use > i { color: #d97706; margin-top: 3px; }
.attr-in-use-badge { display: inline-flex; align-items: center; gap: 5px; flex: none; padding: 4px 8px; border-radius: 999px;
  font-size: 11.5px; font-weight: 600; color: #b45309; background: rgba(245, 158, 11, .14); white-space: nowrap; }
</style>
