<template>
  <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" size="lg" scrollable no-close-on-backdrop
    no-fade static>
    <template #footer><div class="d-flex justify-content-end flex-wrap gap-2 w-100">
      <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
      <b-button variant="primary" @click="$refs['dummy_submit'].click()"
        :disabled="isLoading || (discount_type === 'amount' && Number(this.minimum_order_amount) < Number(this.discount)) || !!validationMaxOrderAmountError">
        {{ __('save') }}
        <b-spinner v-if="isLoading" small :label="__('spinning')"></b-spinner>
      </b-button>
    </div></template>
    <form ref="my-form" @submit.prevent="saveRecord">
      <form-draft-banner :draft="formDraft" @restore="restoreFormDraft" @discard="discardFormDraft" />
      <!-- Promo from a goal: AI fills the form below; nothing is saved until Save. -->
      <ai-writer-box :url="$apiUrl + '/promo_code/ai_suggest'" :payload="aiPayload" instruction-key="goal" :with-tone="false" require-instruction
        :label="__('ai_promo_from_goal', 'Suggest a promo with AI')" :prompt-label="__('ai_promo_goal', 'What is the goal?')"
        :placeholder="__('ai_promo_goal_placeholder', 'e.g. Bring back customers who have not ordered for 60 days')" @result="onAiPromo" />

      <div v-if="discount_type === 'amount' && Number(this.minimum_order_amount) < Number(this.discount)"
        class="alert alert-light-danger color-danger alert-dismissible fade show" role="alert">
        <strong><i class="bi bi-exclamation-triangle"></i> {{ __('error') }}</strong>
        {{ __('discount_is_grater_than_minimun_order_amount') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" :aria-label="__('close', 'Close')"></button>
      </div>


      <!-- Language Tabs: Show all fields in default language, only message in others -->
      <div class="col-md-12 mb-3" v-if="languages.length > 0">
        <b-tabs v-model:index="activeLanguageTab" content-class="mt-3">
          <b-tab v-for="language in languages" :key="language.id" :title="language.name" lazy>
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

              <b-button size="sm" variant="outline-danger" @click="translateOverwrite(language)" v-b-tooltip.hover
                :title="__('all_fields_will_be_translated_and_existing_content_will_be_overwritten')"
                :disabled="loadingOverwrite">
                <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span>
                <b-spinner v-else small></b-spinner>
              </b-button>

            </div>
            <!-- Translate buttons END -->

            <!-- Other languages: only the translatable message. -->
            <div class="row" v-if="!language.is_default">
              <div class="form-group col-md-12 mt-0">
                <label :for="'promo-message-' + language.id">{{ __('message') }}</label>
                <input :id="'promo-message-' + language.id" type="text" class="form-control"
                  v-model="translations[language.id].message"
                  :placeholder="__('message', { language: language.name })" />
              </div>
            </div>

            <!-- Default language: every field, grouped in sections (field names and payload unchanged). -->
            <template v-else>
              <fieldset class="promo-section">
                <legend class="promo-section__title">{{ __('promo_section_code_validity', 'Code & validity') }}</legend>
                <div class="row">
                  <div class="form-group col-md-12">
                    <label for="promo-code">{{ __('promo_code') }} <i class="text-danger">*</i></label>
                    <input id="promo-code" type="text" class="form-control promo-code-input" v-model="promo_code" :placeholder="__('promo_code')" />
                  </div>
                  <div class="form-group col-md-6">
                    <label for="promo-start-date">{{ __('start_date') }} <i class="text-danger">*</i></label>
                    <AppDatePicker id="promo-start-date" v-model="start_date" required :placeholder="__('start_date')" @change="validateStartDate" />
                    <span v-if="validationStartDateError" class="error">{{ validationStartDateError }}</span>
                  </div>
                  <div class="form-group col-md-6">
                    <label for="promo-end-date">{{ __('end_date') }} <i class="text-danger">*</i></label>
                    <AppDatePicker id="promo-end-date" v-model="end_date" required :min="start_date || ''" :placeholder="__('end_date')" @change="validateEndDate" />
                    <span v-if="validationEndDateError" class="error">{{ validationEndDateError }}</span>
                  </div>
                  <div class="form-group col-md-12" v-if="id">
                    <label id="promo-status-label">{{ __('status') }}</label>
                    <div class="text-left mt-1">
                      <b-form-radio-group v-model="status" aria-labelledby="promo-status-label" :options="[
                        { text: ' ' + __('deactivated', 'Deactivated'), 'value': 0 },
                        { text: ' ' + __('activated', 'Activated'), 'value': 1 },
                      ]" buttons button-variant="outline-primary" required></b-form-radio-group>
                    </div>
                  </div>
                </div>
              </fieldset>

              <fieldset class="promo-section">
                <legend class="promo-section__title">{{ __('promo_section_who', 'Who can use') }}</legend>
                <div class="row">
                  <!-- AppSelect has no id: its toggle takes the placeholder as aria-label, so the placeholder repeats the label. -->
                  <div class="form-group col-md-6">
                    <label>{{ __('applicable_for') }} <i class="text-danger">*</i></label>
                    <AppSelect v-model="applicable_type" :allow-empty="false" :placeholder="__('applicable_for')"
                      :options="[{ id: 'all', name: __('all_customers') }, { id: 'specific', name: __('specific_customers') }]" />
                  </div>
                  <div class="form-group col-md-6">
                    <label>{{ __('visible_to_customers') }}</label>
                    <AppSelect v-model="is_hidden" :allow-empty="false" :placeholder="__('visible_to_customers')"
                      :options="[{ id: 0, name: __('visible_in_offers_list') }, { id: 1, name: __('hidden_enter_code_manually') }]" />
                  </div>
                  <div class="form-group col-md-12" v-if="applicable_type === 'specific'">
                    <label>{{ __('customers') }} <i class="text-danger">*</i></label>
                    <AppSelect v-model="user_ids" :options="userOptions" multiple label-key="label"
                      :internal-search="false" :loading="loadingUsers" :placeholder="__('search_customers')"
                      @search-change="searchUsers" />
                  </div>
                  <template v-if="applicable_type !== 'specific'">
                    <div class="form-group col-md-6">
                      <label>{{ __('user_limit_type') }} <i class="text-danger">*</i></label>
                      <AppSelect v-model="user_limit_type" :allow-empty="false" :placeholder="__('user_limit_type')"
                        :options="[{ id: 'limited', name: __('limited') }, { id: 'unlimited', name: __('unlimited') }]" />
                    </div>
                    <div class="form-group col-md-6" v-if="user_limit_type === 'limited'">
                      <label for="promo-no-of-users">{{ __('no_of_users') }} <i class="text-danger">*</i></label>
                      <input id="promo-no-of-users" type="number" step="1" class="form-control" v-model="no_of_users"
                        :placeholder="__('no_of_users')" @input="validateNoOfUsers" />
                      <span v-if="validationNoOfUsersError" class="error">{{ validationNoOfUsersError }}</span>
                    </div>
                  </template>
                </div>
              </fieldset>

              <fieldset class="promo-section">
                <legend class="promo-section__title">{{ __('promo_section_benefit', 'Benefit') }}</legend>
                <div class="row">
                  <div class="form-group col-md-6">
                    <label>{{ __('promo_benefit', 'Benefit') }} <i class="text-danger">*</i></label>
                    <AppSelect v-model="benefit_type" :allow-empty="false" :placeholder="__('promo_benefit', 'Benefit')"
                      :options="[{ id: 'discount', name: __('instant_discount', 'Instant discount') }, { id: 'cashback', name: __('wallet_cashback', 'Wallet cashback') }]" />
                  </div>
                  <div class="form-group col-md-6">
                    <label>{{ benefit_type === 'cashback' ? __('cashback_type', 'Cashback type') : __('discount_type') }} <i class="text-danger">*</i></label>
                    <AppSelect v-model="discount_type" :allow-empty="false" :placeholder="__('select_discount_type')"
                      :options="[{ id: 'percentage', name: __('percentage') }, { id: 'amount', name: __('amount') }]" />
                  </div>
                  <small v-if="benefit_type === 'cashback'" class="form-text text-muted col-12 mt-0 mb-2">{{ __('promo_cashback_hint', 'Nothing is taken off the bill. The amount goes to the customer\'s wallet when the return period of the order ends, or at once if the customer chooses to give up returns.') }}</small>

                  <div class="form-group col-md-6" v-if="discount_type != ''">
                    <label for="promo-discount">{{ benefit_type === 'cashback' ? __('cashback', 'Cashback') : __('discount') }} <i class="text-danger">*</i></label>
                    <input id="promo-discount" type="number" required min="0.01" max="100" step="0.01" class="form-control"
                      v-if="discount_type == 'percentage'" v-model="discount" :placeholder="__('discount_percentage')"
                      @input="validateDiscountPercentage" />
                    <input id="promo-discount" type="number" required min="0" step="0.01" class="form-control"
                      v-if="discount_type == 'amount'" v-model="discount" :placeholder="__('discount_amount')" />
                    <p v-if="discountPercentagevalidationError" class="error">{{ discountPercentagevalidationError }}</p>
                  </div>

                  <div class="form-group col-md-6" v-if="discount_type == 'percentage'">
                    <label for="promo-max-discount">{{ benefit_type === 'cashback' ? __('max_cashback_amount', 'Maximum cashback amount') : __('max_discount_amount') }} <i class="text-danger">*</i></label>
                    <input id="promo-max-discount" type="number" class="form-control" v-model="max_discount_amount"
                      :placeholder="__('max_discount_amount')" @input="validateMaxDiscountAmount" />
                    <span v-if="validationMaxDiscountAmountError" class="error">{{ validationMaxDiscountAmountError }}</span>
                  </div>
                </div>
              </fieldset>

              <fieldset class="promo-section">
                <legend class="promo-section__title">{{ __('promo_section_limits', 'Limits') }}</legend>
                <div class="row">
                  <div class="form-group col-md-6">
                    <label for="promo-min-order">{{ __('minimum_order_amount') }} <i class="text-danger">*</i></label>
                    <input id="promo-min-order" type="number" min="0" step="0.01" class="form-control" v-model="minimum_order_amount"
                      :placeholder="__('minimum_order_amount')" />
                  </div>
                  <div class="form-group col-md-6">
                    <label>{{ __('repeat_usage') }} <i class="text-danger">*</i></label>
                    <AppSelect v-model="repeat_usage" :allow-empty="false" :placeholder="__('repeat_usage')"
                      :options="[{ id: '1', name: __('allowed') }, { id: '0', name: __('not_allowed') }]" />
                  </div>
                  <div class="form-group col-md-6" v-if="repeat_usage === 1 || repeat_usage === '1'">
                    <label for="promo-repeat-count">{{ __('no_of_repeat_usage') }} <i class="text-danger">*</i></label>
                    <input id="promo-repeat-count" type="number" min="0" step="1" class="form-control" required v-model="no_of_repeat_usage"
                      :placeholder="__('no_of_repeat_usage')" aria-describedby="promo-repeat-hint" />
                    <small id="promo-repeat-hint" class="form-text text-muted">{{ __('set_0_if_you_want_ro_remove_limit') }}</small>
                  </div>
                </div>
              </fieldset>

              <fieldset class="promo-section">
                <legend class="promo-section__title">{{ __('promo_section_appearance', 'Appearance') }}</legend>
                <div class="row">
                  <div class="form-group col-md-12">
                    <label :for="'promo-message-' + language.id">{{ __('message') }} <i class="text-danger">*</i></label>
                    <input :id="'promo-message-' + language.id" type="text" class="form-control" required
                      v-model="translations[language.id].message"
                      :placeholder="__('message', { language: language.name })" />
                  </div>
                  <div class="form-group col-12">
                    <label>{{ __('image') }}</label>
                    <small class="form-text text-muted d-block mt-0 mb-2">{{
                      __('please_choose_square_image_of_larger_than_350px_350px_and_smaller_than_550px_550px').replace(/&amp;/g, '&') }}</small>
                    <file-drop-zone ref="imageZone" name="image" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" :max-size="2"
                      @change="handleFileUpload" />
                    <div class="row mt-3" v-if="image_url">
                      <div class="col-6 col-md-3">
                        <img class="custom-image" :src="image_url" :title="__('promo_code_image', 'Promo code image')" :alt="__('promo_code_image', 'Promo code image')" />
                        <button type="button" class="btn btn-ui-secondary is-danger w-100 mt-2" @click="removeImage"><i class="bi bi-trash"></i> {{ __('remove', 'Remove') }}</button>
                      </div>
                    </div>
                  </div>
                </div>
              </fieldset>
            </template>
          </b-tab>
        </b-tabs>
      </div>

      <!-- Loading state for languages -->
      <skeleton-form v-else-if="isLoadingLanguages" :fields="2" :columns="1" class="p-3"></skeleton-form>
      <button ref="dummy_submit" style="display:none;"></button>
    </form>
  </b-modal>
</template>

<script>
import axios from "axios";
import TranslationHelper from '../../mixins/TranslationHelper.js';
import moment from "moment";
import AiWriterBox from '../../components/AiWriterBox.vue';
import FormDraft from '../../utils/formDraft.js';
import FormDraftBanner from '../../components/FormDraftBanner.vue';

// Promo fields kept in the unsaved draft (utils/formDraft.js); the image is not.
const DRAFT_FIELDS = ['promo_code', 'start_date', 'end_date', 'user_limit_type', 'applicable_type', 'user_ids', 'is_hidden',
  'no_of_users', 'minimum_order_amount', 'discount_type', 'benefit_type', 'discount', 'max_discount_amount', 'repeat_usage',
  'no_of_repeat_usage', 'status'];

export default {
  mixins: [TranslationHelper, FormDraft],
  components: { AiWriterBox, FormDraftBanner },
  props: ["record"],
  data: function () {
    return {
      isLoading: false,
      isLoadingLanguages: false,
      validationMaxOrderAmountError: null,
      id: this.record ? this.record.id : "",
      promo_code: this.record ? this.record.promo_code : "",
      message: this.record ? this.record.message : "",
      start_date: (this.record && this.record.start_date) ? moment(this.record.start_date, ['YYYY-MM-DD', 'DD-MM-YYYY', 'DD/MM/YYYY', 'MM/DD/YYYY', 'DD MMM YYYY', 'DD, MMM YYYY'], true).format('YYYY-MM-DD') : "",
      end_date: (this.record && this.record.end_date) ? moment(this.record.end_date, ['YYYY-MM-DD', 'DD-MM-YYYY', 'DD/MM/YYYY', 'MM/DD/YYYY', 'DD MMM YYYY', 'DD, MMM YYYY'], true).format('YYYY-MM-DD') : "",
      user_limit_type: this.record && this.record.user_limit_type ? this.record.user_limit_type : "limited",
      applicable_type: this.record && this.record.applicable_type ? this.record.applicable_type : "all",
      user_ids: this.record && Array.isArray(this.record.user_ids) ? [...this.record.user_ids] : [],
      userOptions: this.record && Array.isArray(this.record.users) ? this.record.users.map(u => this.userOption(u)) : [],
      is_hidden: this.record && Number(this.record.is_hidden) === 1 ? 1 : 0,
      loadingUsers: false,
      userSearchTimer: null,
      no_of_users: this.record ? this.record.no_of_users : "",
      minimum_order_amount: this.record ? this.record.minimum_order_amount : "",
      discount_type: (this.record && this.record.length !== 0) ? this.record.discount_type : "",
      benefit_type: (this.record && this.record.length !== 0 && this.record.benefit_type) ? this.record.benefit_type : "discount",
      discount: this.record ? this.record.discount : "",
      max_discount_amount: this.record ? this.record.max_discount_amount : "",
      repeat_usage: this.record ? this.record.repeat_usage : "",
      no_of_repeat_usage: this.record ? this.record.no_of_repeat_usage : 0,
      status: this.record ? this.record.status : 1,
      // A code without a picture gets a placeholder in image_url: show no preview (and no Remove) for it.
      image: this.record && this.record.image ? this.record.image_url : "",
      image_url: this.record && this.record.image ? this.record.image_url : "",
      imageRemoved: false,
      validationEndDateError: null,
      validationStartDateError: null,
      validationNoOfUsersError: null,
      validationMaxDiscountAmountError: null,
      discountPercentagevalidationError: null,
      // Multi-language support
      activeLanguageTab: 0,
      translations: {},
      defaultLanguageId: null,
      languages: [],

      // Translate buttons
      translatableFields: ['message'],
      loadingEmpty: false,
      loadingOverwrite: false,
    };
  },
  computed: {
    modal_title: function () {
      let title = this.id ? __('edit') : __('add');
      title += ' ';
      title += __('promo_code');
      return title;
    },
    isInvalidDiscount() {
      return this.discount_type === 'amount' && this.minimum_order_amount < this.discount;
    }


  },
  methods: {
    // Unsaved draft (utils/formDraft.js)
    formDraftKey() {
      return 'promo_code:' + (this.id || 'new');
    },
    formDraftRecordTime() {
      return this.record && this.record.updated_at;
    },
    formDraftValues() {
      const v = {};
      DRAFT_FIELDS.forEach(k => { v[k] = this[k]; });
      v.translations = this.translations;
      // labels of the picked customers, so their chips read right after a restore
      v.userOptions = this.userOptions.filter(o => (this.user_ids || []).includes(o.id));
      return v;
    },
    applyFormDraft(v) {
      DRAFT_FIELDS.forEach(k => { if (v[k] !== undefined) this[k] = v[k]; });
      if (Array.isArray(v.userOptions)) {
        const ids = new Set(this.userOptions.map(o => o.id));
        this.userOptions = [...this.userOptions, ...v.userOptions.filter(o => !ids.has(o.id))];
      }
      if (v.translations && typeof v.translations === 'object') {
        Object.keys(v.translations).forEach(id => {
          if (this.translations[id] && v.translations[id]) this.translations[id].message = v.translations[id].message || '';
        });
        if (this.defaultLanguageId && this.translations[this.defaultLanguageId]) {
          this.message = this.translations[this.defaultLanguageId].message;
        }
      }
    },
    aiPayload() {
      const lang = this.languages.find(l => l.id === this.defaultLanguageId);
      return { language: lang ? lang.name : 'English' };
    },
    // AI promo draft: fill every field it suggests; customers are picked by the admin (shown in the note).
    onAiPromo(d, note) {
      ['promo_code', 'discount_type', 'discount', 'max_discount_amount', 'minimum_order_amount', 'start_date', 'end_date',
        'applicable_type', 'user_limit_type', 'no_of_users', 'no_of_repeat_usage', 'is_hidden'].forEach(k => {
        if (d[k] !== undefined && d[k] !== null) this[k] = d[k];
      });
      if (d.repeat_usage !== undefined) this.repeat_usage = String(d.repeat_usage);
      if (d.message && this.defaultLanguageId && this.translations[this.defaultLanguageId]) {
        this.translations[this.defaultLanguageId].message = d.message;
        this.message = d.message;
      }
      const parts = [];
      if (d.audience) parts.push(this.__('ai_promo_audience', 'For:') + ' ' + d.audience);
      if (d.reason) parts.push(d.reason);
      if (d.applicable_type === 'specific') parts.push(this.__('ai_promo_pick_customers', 'Pick the customers in "Specific customers" below.'));
      note(parts.join(' '));
    },
    userOption(u) {
      const extra = [u.email, u.mobile].filter(Boolean).join(' · ');
      return { id: u.id, label: extra ? `${u.name} (${extra})` : u.name };
    },
    searchUsers(query) {
      clearTimeout(this.userSearchTimer);
      this.userSearchTimer = setTimeout(() => {
        this.loadingUsers = true;
        axios.get(this.$apiUrl + '/customers', { params: { search: query || '', limit: 20 } })
          .then(res => {
            const found = (res.data.data || []).map(u => this.userOption(u));
            // keep already-selected users in the pool so their chips keep their labels
            const selected = this.userOptions.filter(o => this.user_ids.includes(o.id));
            const ids = new Set(found.map(o => o.id));
            this.userOptions = [...found, ...selected.filter(o => !ids.has(o.id))];
          })
          .catch(() => { /* the picker keeps its current options; typing again retries */ })
          .finally(() => { this.loadingUsers = false; });
      }, 300);
    },
    showModal() {
      this.searchUsers('');
      this.$refs["my-modal"].show();
      this.fetchActiveLanguages().then(() => {
        if (this.id) {
          this.loadTranslations();
        }
        this.$nextTick(() => this.startFormDraft());
      });
    },
    hideModal() {
      this.$refs["my-modal"].hide();
    },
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
          this.isLoadingLanguages = false;
          this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
        });
    },
    initializeTranslations() {
      const allTranslations = {};
      this.languages.forEach(language => {
        allTranslations[language.id] = {
          message: ''
        };
      });
      this.translations = allTranslations;

      // If editing and we have a message, set it for default language
      if (this.id && this.message && this.defaultLanguageId) {
        this.translations[this.defaultLanguageId]['message'] = this.message;
      }
    },
    loadTranslations() {
      if (!this.id) return;

      // Wait for languages to be loaded first
      if (this.languages.length === 0) {
        this.fetchActiveLanguages().then(() => {
          this.loadTranslationsData();
        });
        return;
      }

      this.loadTranslationsData();
    },
    loadTranslationsData() {
      // Method 1: Check for all_active_language_translations (from getAllActiveLanguageTranslations)
      if (this.record && this.record.all_active_language_translations) {
        const translationsData = this.record.all_active_language_translations;

        this.languages.forEach(language => {
          if (translationsData[language.id]) {
            this.translations[language.id]['message'] = translationsData[language.id].message || '';
          }
        });
        return;
      }

      // Method 2: Check for translations array directly
      if (this.record && this.record.translations && Array.isArray(this.record.translations)) {
        const translationsArray = this.record.translations;

        this.languages.forEach(language => {
          const translation = translationsArray.find(t => t.language_id === language.id);
          if (translation && translation.message) {
            this.translations[language.id]['message'] = translation.message;
          }
        });
        return;
      }

      // Method 3: Fallback to main table message for default language
      if (this.message && this.defaultLanguageId) {
        this.translations[this.defaultLanguageId]['message'] = this.message;
      }
    },
    // Type and size (JPEG/PNG/GIF/WEBP, 2 MB) are checked by <file-drop-zone>.
    // The saved picture is only deleted on Save.
    removeImage() {
      this.image = "";
      this.image_url = "";
      this.imageRemoved = true;
      if (this.$refs.imageZone) [].concat(this.$refs.imageZone).forEach(zone => zone.clear());
    },
    handleFileUpload(file) {
      if (!file) return;
      this.image = file;
      this.image_url = URL.createObjectURL(this.image);
      this.imageRemoved = false;
    },
    validateStartDate() {
      const today = new Date();
      const year = today.getFullYear();
      const month = String(today.getMonth() + 1).padStart(2, '0');
      const day = String(today.getDate()).padStart(2, '0');
      this.currentDate = `${year}-${month}-${day}`;


      const startDate = new Date(this.start_date);
      const currentDate = new Date(this.currentDate);
      const endDate = new Date(this.end_date);

      if (startDate < currentDate || startDate > endDate) {
        this.validationStartDateError = __('start_date_cannot_be_past_or_after_end', 'Start date cannot be a past date or after the end date.');
        this.start_date = "";
      } else {
        this.validationStartDateError = null;
      }
    },
    validateEndDate() {
      if (this.end_date < this.start_date) {
        this.validationEndDateError = __('end_date_must_be_after_start', 'End Date must be equal or greater than Start Date.');
        this.end_date = "";
      } else {
        this.validationEndDateError = null;
      }
    },
    validateNoOfUsers() {
      if (this.no_of_users < 1) {
        this.validationNoOfUsersError = __('no_of_users_must_be_integer', 'No of Users must be integer value.');
        this.no_of_users = "";
      } else {
        this.validationNoOfUsersError = null;
      }
    },
    validateMaxDiscountAmount() {
      if (this.max_discount_amount < 1) {
        this.validationMaxDiscountAmountError = __('max_discount_amount_must_be_integer', 'Max Discount Amount must be integer value.');
        this.max_discount_amount = "";
      } else {
        this.validationMaxDiscountAmountError = null;
      }
    },
    validateDiscountPercentage() {
      if (this.discount < 1 || this.discount > 100) {
        this.discountPercentagevalidationError = __('discount_must_be_between_1_and_100', 'Discount must be between 1 and 100.');
        this.discount = null;
      } else {
        this.discountPercentagevalidationError = null;
      }
    },
    saveRecord: function () {
      // Validate default language message
      if (!this.validateDefaultLanguage()) {
        return;
      }

      let vm = this;
      this.isLoading = true;
      let formData = new FormData();
      if (this.id) {
        formData.append("id", this.id);
      }
      const defaultLang = this.languages.find(lang => lang.is_default === 1);
      if (!defaultLang) {
        vm.showError(__('default_language_not_found'));
        vm.isLoading = false;
        return;
      }

      const defaultTranslation = this.translations[defaultLang.id];

      formData.append("promo_code", this.promo_code);
      // Use default language message for main table
      formData.append("message", defaultTranslation.message || '');
      formData.append("start_date", this.start_date);
      formData.append("end_date", this.end_date);
      formData.append("applicable_type", this.applicable_type);
      formData.append("is_hidden", this.is_hidden ? 1 : 0);
      formData.append("user_ids", JSON.stringify(this.applicable_type === 'specific' ? this.user_ids : []));
      const limited = this.applicable_type !== 'specific' && this.user_limit_type === 'limited';
      formData.append("user_limit_type", this.applicable_type === 'specific' ? 'unlimited' : this.user_limit_type);
      formData.append("no_of_users", limited ? this.no_of_users : 0);
      formData.append("minimum_order_amount", this.minimum_order_amount);
      formData.append("discount", this.discount);
      formData.append("discount_type", this.discount_type);
      formData.append("benefit_type", this.benefit_type || 'discount');
      formData.append("max_discount_amount", this.max_discount_amount);
      formData.append("repeat_usage", this.repeat_usage);
      formData.append("no_of_repeat_usage", this.no_of_repeat_usage);
      formData.append("status", this.status);
      // Only a newly chosen file; on edit `image` holds the saved picture's URL.
      if (this.image instanceof File) formData.append("image", this.image);
      else if (this.imageRemoved) formData.append("remove_image", 1);

      const allTranslations = [];

      this.languages.forEach(language => {
        const translation = this.translations[language.id];
        allTranslations.push({
          language_id: language.id,
          message: (translation && translation.message) ? translation.message : ''
        });
      });

      formData.append("translations", JSON.stringify(allTranslations));

      let url = this.$apiUrl + "/promo_code/save";
      if (this.id) {
        url = this.$apiUrl + "/promo_code/update";
      }

      axios.post(url, formData, {
        headers: {
          "Content-Type": "multipart/form-data",
        },
      })
        .then((res) => {
          let data = res.data;

          if (data.status === 1) {

            this.clearFormDraft();
            this.$eventBus.$emit("PromoCodeSaved", data.message);
            vm.$router.push({ path: '/promo_code' });
            this.hideModal();

          } else {
            vm.showError(data.message);
            vm.isLoading = false;
          }
        }).catch((error) => {
          vm.isLoading = false;
          if (error.request && error.request.statusText) {
            this.showError(error.request.statusText);
          } else if (error.message) {
            this.showError(error.message);
          } else {
            this.showError(__('something_went_wrong'));
          }
        });
    },
    validateDefaultLanguage() {
      if (!this.defaultLanguageId) {
        this.showError(__('default_language_not_found'));
        return false;
      }

      const defaultTranslation = this.translations[this.defaultLanguageId];

      if (!defaultTranslation || !defaultTranslation.message || defaultTranslation.message.trim() === '') {
        this.showError(__('please_fill_message_in_default_language'));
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
      const defaultLangIndex = this.languages.findIndex(lang => lang.id === this.defaultLanguageId);
      if (defaultLangIndex !== -1) {
        this.showError(__('please_fill_default_language_required_fields'));
        this.activeLanguageTab = defaultLangIndex;
      }
    },

  },
  mounted() {
    this.showModal();
  },
};
</script>

<style scoped>
.promo-code-input {
    font-weight: 700;
    letter-spacing: 0.08em;
}

.promo-code-input::placeholder {
    font-weight: 400;
    letter-spacing: normal;
}

/* Form sections: a heading and a divider between groups (theme variables, visible in both themes). */
.promo-section {
    border: 0;
    margin: 0 0 4px;
    padding: 0 0 8px;
}
.promo-section + .promo-section {
    border-top: 1px solid var(--ui-border);
    padding-top: 14px;
}
.promo-section__title {
    float: none;
    width: auto;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--ui-text-muted);
}
body.theme-dark .promo-section__title {
    color: var(--ui-text-muted) !important;
}

.custom-image {
    display: block;
    width: 100%;
    aspect-ratio: 1 / 1;
    height: auto;
    object-fit: cover;
    border-radius: var(--ui-radius-lg);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
}
</style>
