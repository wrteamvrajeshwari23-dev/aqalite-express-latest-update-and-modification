<template>
  <div>
    <div class="page-heading">
      <page-header :title="__('manage_promo_code')" />

      <section class="section">
        <div class="card figma-main-section-card">
          <div class="card-body p-0">
            <!-- Modern Filter Action Bar -->
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
              <div class="flex-grow-1">
                <search-box v-model="filter" :placeholder="__('search')" />
              </div>
              <div class="d-flex gap-2 align-items-center flex-wrap">
                <ExportMenu :load="exportData" filename="promo_codes" :title="__('manage_promo_code')" :disabled="!totalRows" />
                <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="getPromoCode()"
                  v-b-tooltip.hover :title="__('refresh')">
                  <i class="fa fa-refresh"></i>
                  <span>{{ __('refresh') }}</span>
                </button>

                <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="create_new = true"
                  v-if="$can('promo_code_create')">
                  <i class="fa fa-plus"></i>
                  <span>{{ __('add_promo_code') }}</span>
                </button>
              </div>
            </div>
            <div>
                <data-table hide-footer :items="promocode" :fields="fields" :busy="isLoading">
                  <template #empty>
                    <empty-state v-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                      :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                      <button type="button" class="btn btn-outline-secondary btn-sm" @click="filter = ''">{{ __('clear_search', 'Clear search') }}</button>
                    </empty-state>
                    <empty-state v-else icon="percent" compact :title="__('no_promo_codes_yet', 'No promo codes yet')"
                      :text="__('no_promo_codes_yet_text', 'Create a promo code to give customers a discount at checkout.')"
                      :action-label="$can('promo_code_create') ? __('add_promo_code') : ''" @action="create_new = true" />
                  </template>

                  <template #cell(promo_code)="row">
                    <span class="d-inline-flex align-items-center gap-1">
                      <span class="promo-code-pill">{{ row.item.promo_code }}</span>
                      <button type="button" class="promo-copy-btn" v-clipboard="row.item.promo_code" @click="onCopied(row.item.promo_code)"
                        :aria-label="__('copy_code', 'Copy code') + ': ' + row.item.promo_code" v-b-tooltip.hover :title="__('copy_code', 'Copy code')">
                        <i class="bi bi-clipboard" aria-hidden="true"></i>
                      </button>
                    </span>
                    <span v-if="Number(row.item.is_hidden) === 1" class="badge bg-secondary ms-1">{{ __('hidden') }}</span>
                  </template>
                  <template #cell(image)="row">
                    <img :src="row.item.image_url" class="promo-thumb" :alt="__('promo_code_image', 'Promo code image')" />
                  </template>
                  <template #cell(message)="row">
                    {{ getTranslatedMessage(row.item) }}
                  </template>

                  <template #cell(no_of_users)="row">
                    <span v-if="row.item.user_limit_type === 'unlimited'">{{ __('unlimited') }}</span>
                    <span v-else>{{ row.item.no_of_users }}</span>
                  </template>

                  <!-- One state per code: Disabled (switched off) wins, else Scheduled / Expired / Active from the dates. -->
                  <template #cell(state)="row">
                    <span class="figma-status-pill" :class="stateOf(row.item).cls">{{ stateOf(row.item).label }}</span>
                  </template>

                  <template #cell(actions)="row">
                    <row-actions :can-edit="$can('promo_code_update')" :can-delete="$can('promo_code_delete')"
                      @edit="edit_record = row.item" @delete="deleteSlider(row.item)" />
                  </template>
                </data-table>
            </div>
          </div>
          <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
            :total-rows="totalRows" :page-options="pageOptions" />
        </div>

      </section>
    </div>

    <!-- Add / Edit -->

    <app-edit-record v-if="create_new || edit_record" :record="edit_record" @modalClose="hideModal()"></app-edit-record>

  </div>
</template>
<script>
import EditRecord from "./Edit.vue";
import axios from "axios";
import ExportMenu from "../../components/ExportMenu.vue";
import { undoableDelete } from "../../utils/undoDelete";

export default {
  components: {
    "app-edit-record": EditRecord,
    ExportMenu,
  },
  data: function () {
    return {
      fields: [
        // The API pages the list and always orders by newest first (no sort params), so the columns are not
        // sortable here: a header sort would only reorder the 10-odd rows of the current page.
        { key: "id", label: __("id"), headAttr: { width: '80px', textAlign: 'center' } },
        { key: "promo_code", label: __('promo_code'), class: "text-center" },
        { key: "message", label: __('message'), class: "text-center" },
        { key: "start_date", label: __('start_date'), class: "text-center" },
        { key: "end_date", label: __('end_date'), class: "text-center" },
        { key: "no_of_users", label: __('no_of_users'), class: "text-center" },
        { key: "minimum_order_amount", label: __('minimum_order_amount'), class: "text-center", formatter: (v) => window.$money(v) },
        { key: "discount", label: __('discount'), class: "text-center" },
        { key: "discount_type", label: __('discount_type'), class: "text-center" },
        { key: 'image', label: __('image'), class: 'text-center' },
        { key: "state", label: __('status'), class: "text-center" },
        { key: "actions", label: __('actions') },
      ],
      totalRows: 1,
      currentPage: 1,
      perPage: this.$perPage,
      pageOptions: this.$pageOptions,
      sortBy: "",
      sortDesc: false,
      sortDirection: "asc",
      filter: null,
      filterOn: [],
      page: 1,

      promocode: [],
      isLoading: false,
      sectionStyle: "style_1",
      max_visible_promocode: 12,
      max_col_in_single_row: 12,
      create_new: false,
      edit_record: null,
      // Language handling for translations
      currentLanguageId: null,
      activeLanguages: []
    };
  },
  computed: {
    sortOptions() {
      // Create an options list from our fields
      return this.fields
        .filter((f) => f.sortable)
        .map((f) => {
          return { text: f.label, value: f.key };
        });
    },
    pageEnd() {
      return Math.min(this.currentPage * this.perPage, this.totalRows);
    },
  },
  mounted() {
    // Set the initial number of items
    this.totalRows = this.promocode.length;
  },
  watch: {
    $route(to, from) {
      this.showCreateModal();
    },
    filter() {
      this.onFilterChange();
    },
    currentPage() {
      this.getPromoCode();
    },
    perPage() {
      if (this.currentPage !== 1) {
        this.currentPage = 1;
      } else {
        this.getPromoCode();
      }
    },
  },
  created: function () {
    this.showCreateModal();
    this.$eventBus.$on("PromoCodeSaved", (message) => {
      this.showMessage("success", message);
      this.getPromoCode();
    });
    // Load languages first so we know currentLanguageId before mapping translations
    this.fetchActiveLanguages().then(() => {
      this.getPromoCode();
    }).catch(() => {
      this.getPromoCode();
    });
  },
  methods: {
      // Filters start again from page 1 (the page watcher reloads when not on page 1)
      onFilterChange() {
          if (this.currentPage !== 1) {
              this.currentPage = 1;
          } else {
              this.getPromoCode();
          }
      },
    // Fetch active languages and set current language ID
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
        .catch(() => {
          // No language list: messages fall back to the base text (getTranslatedMessage).
        });
    },
    // Get translated message with fallback logic
    getTranslatedMessage(promoCode) {
      // If no language is set yet, return the base message
      if (!this.currentLanguageId || !this.activeLanguages.length) {
        return promoCode.message || '';
      }

      // Get default language ID for fallback
      const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
      const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

      // Check if translations array exists
      if (promoCode.translations && Array.isArray(promoCode.translations) && promoCode.translations.length > 0) {
        // First try to find translation for current language
        let translation = promoCode.translations.find(
          t => t.language_id === this.currentLanguageId
        );

        // If not found, try default language
        if (!translation && defaultLanguageId) {
          translation = promoCode.translations.find(
            t => t.language_id === defaultLanguageId
          );
        }

        // Use translation message if available and not empty
        if (translation && translation.message && translation.message.trim() !== '') {
          return translation.message;
        }
      }

      // Fallback to base message
      return promoCode.message || '';
    },
    // Single state shown in the list and the export.
    stateOf(r) {
      if (Number(r.status) !== 1) return { key: 'disabled', cls: 'bg-secondary', label: this.__('disabled', 'Disabled') };
      if (r.validity_status === 'upcoming') return { key: 'scheduled', cls: 'bg-info', label: this.__('scheduled', 'Scheduled') };
      if (r.validity_status === 'expired' || (!r.validity_status && r.is_applicable !== 1)) return { key: 'expired', cls: 'bg-danger', label: this.__('expired', 'Expired') };
      return { key: 'active', cls: 'bg-success', label: this.__('active', 'Active') };
    },
    onCopied(code) {
      this.showMessage('success', this.__('code_copied', 'Code copied') + ': ' + code);
    },
    getPromoCode() {
      this.isLoading = true;
      axios.get(this.$apiUrl + "/promo_code", {
        params: { search: this.filter || "", limit: this.perPage, page: this.currentPage }
      }).then((response) => {
        this.isLoading = false;
        let data = response.data;
        // Ensure promo codes have proper structure with translations
        this.promocode = (data.data || []).map(code => {
          // Ensure translations array exists
          if (!code.translations) {
            code.translations = [];
          }
          return code;
        });
        this.totalRows = response.data.total;
      }).catch((error) => {
        this.isLoading = false;
        this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
      });
    },
    // Every promo code matching the search (paged requests of 100).
    async exportData() {
      const all = [];
      const limit = 100;
      for (let page = 1; page <= 100; page++) {
        const { data } = await axios.get(this.$apiUrl + "/promo_code", { params: { search: this.filter || "", limit, page } });
        const rows = Array.isArray(data && data.data) ? data.data : [];
        all.push(...rows);
        if (rows.length < limit || all.length >= (Number(data.total) || 0)) break;
      }
      const cols = this.fields.filter(f => !['actions', 'image'].includes(f.key));
      return {
        columns: cols.map(f => f.label),
        rows: all.map(r => cols.map(f => {
          if (f.key === 'message') return this.getTranslatedMessage(r);
          if (f.key === 'no_of_users') return r.user_limit_type === 'unlimited' ? __('unlimited') : r.no_of_users;
          if (f.key === 'state') return this.stateOf(r).label;
          return r[f.key] ?? '';
        })),
      };
    },

    // Hidden at once with an Undo toast; the promo code (and its image) is deleted after a few seconds.
    deleteSlider(item) {
      undoableDelete({
        message: this.__('promo_code_deleted', 'Promo code deleted') + (item.promo_code ? ': ' + item.promo_code : ''),
        hide: () => { this.promocode = this.promocode.filter(p => p.id !== item.id); },
        restore: () => this.getPromoCode(),
        commit: () => axios.post(this.$apiUrl + "/promo_code/delete", { id: item.id }),
      }).then(done => { if (done) this.getPromoCode(); });
    },

    showCreateModal() {
      let create = this.$route.params.create;
      if (create) {
        this.create_new = true;
      }
    },
    hideModal() {
      this.create_new = false
      this.edit_record = false
      this.$router.push({ path: '/promo_code' });
    },
  },
  beforeUnmount() {
    this.$eventBus.$off('PromoCodeSaved');
  }
};
</script>

<style scoped>
.promo-code-pill {
    display: inline-block;
    padding: 4px 10px;
    font-family: var(--ui-font);
    font-size: 12px !important;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    white-space: nowrap;
    color: var(--theme-primary-700) !important;
    background: var(--ui-primary-soft);
    border: 1px dashed var(--theme-primary-300);
    border-radius: var(--ui-radius-sm);
}

.promo-copy-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    padding: 0;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface);
    color: var(--ui-text-muted);
}
.promo-copy-btn:hover,
.promo-copy-btn:focus-visible {
    color: var(--theme-primary-500);
    border-color: var(--theme-primary-500);
    background: var(--ui-primary-soft);
}
body.theme-dark .promo-copy-btn i { color: inherit !important; }

.promo-thumb {
    width: 44px;
    aspect-ratio: 1 / 1;
    height: auto;
    object-fit: cover;
    border-radius: var(--ui-radius) !important;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
}
</style>
