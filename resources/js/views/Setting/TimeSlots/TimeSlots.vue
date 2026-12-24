<template>
  <div>
    <div class="page-heading">
      <page-header :title="__('manage_time_slots')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />

      <div class="row">
                <div class="col-12 col-xl-4 timeslot-config-col mb-3 mb-xl-0">
                  <div class="card mb-0">
                    <div class="card-header">
                      <h4 class="card-title float-none">{{ __('time_slot_config') }}</h4>
                      <p class="text-muted small mb-0 mt-1">{{ tr('time_slot_config_desc', 'Turn delivery time slots on or off and choose how customers pick a delivery time.') }}</p>
                    </div>
                  <div class="card-body">
                    <div class="form-group">
                      <label for="time_slots_is_enabled">{{ __('enable') }} / {{ __('disable') }} {{ __('time_slots')
                        }}</label>
                      <div class="form-check form-switch mt-1">
                      <input type="checkbox" id="time_slots_is_enabled"
                        v-model="timeSlot_settingsObject.time_slots_is_enabled" class="form-check-input"
                        :true-value="1" :false-value="0">
                      </div>
                    </div>
                    <template v-if="timeSlot_settingsObject.time_slots_is_enabled == 1">
                      <div class="form-group">
                        <label class="d-block mb-1">{{ __('slot_type', 'Slot Type') }}</label>
                        <div class="mt-1 d-inline-block" v-b-tooltip.hover.bottom
                          :title="oneSellerCart ? '' : tr('quick_delivery_needs_one_seller_cart_hint', 'Quick Delivery needs One Seller Cart turned on (Settings \u2192 Seller Setting).')">
                          <b-form-radio-group v-model="timeSlot_settingsObject.time_slot_type" :options="[
                            { text: __('fixed_time_window', 'Fixed Time Window'), 'value': 'fixed' },
                            { text: __('express', 'Quick Delivery'), 'value': 'express', disabled: !oneSellerCart },
                          ]" buttons button-variant="outline-primary" class="slot-type-group"></b-form-radio-group>

                        </div>
                      </div>
                      <div class="form-group" v-if="timeSlot_settingsObject.time_slot_type !== 'express'">

                        <label>{{ __('delivery_estimate_days') }}</label>
                        <input type="number" min="1" class="form-control" required
                          v-model="timeSlot_settingsObject.delivery_estimate_days" @input="validateNoOfEstimateDays">
                        <span v-if="validationNoOfEstimateDaysError" class="error">{{ validationNoOfEstimateDaysError
                          }}</span>
                      </div>
                      <div class="form-group" v-if="timeSlot_settingsObject.time_slot_type !== 'express'">
                        <label>{{ __('how_many_days_you_want_to_allow') }}?</label>
                        <input type="number" min="1" class="form-control" required
                          v-model="timeSlot_settingsObject.time_slots_allowed_days" @input="validateNoOfDays">
                        <span v-if="validationNoOfDaysError" class="error">{{ validationNoOfDaysError }}</span>
                        <br />
                      </div>
                    </template>

                    <div class="d-flex justify-content-end border-top pt-3 mt-2">
                      <button v-if="$can('delivery_settings')" type="submit" class="btn btn-primary" @click="addTimeSlotsSettings" :disabled="isSaving">
                        {{ __('save') }} <b-spinner v-if="isSaving" small :label="__('spinning', 'Spinning')"></b-spinner></button>
                    </div>
                  </div>
                  </div>
                </div>
                <!-- Quick Delivery has a single slot: its form is shown here directly instead of a one-row list. -->
                <div class="col-12 col-xl-8 timeslot-list-col" v-if="timeSlot_settingsObject.time_slots_is_enabled == 1 && isQuickDelivery">
                  <div class="card mb-0">
                    <div class="card-header">
                      <h4 class="card-title float-none">{{ __('express', 'Quick Delivery') }}</h4>
                      <p class="text-muted small mb-0 mt-1">{{ tr('quick_delivery_slot_desc', 'One delivery time for every order: customers get their order within the minutes set here.') }}</p>
                    </div>
                    <div class="card-body">
                      <div v-if="!slotsLoaded" class="text-center text-muted py-4"><b-spinner small></b-spinner></div>
                      <app-edit-record v-else :key="'quick-' + (quickDeliverySlot ? quickDeliverySlot.id : 'new')"
                        inline :record="quickDeliverySlot" global-slot-type="express"
                        :can-save="quickDeliverySlot ? $can('time_slot_update') : $can('time_slot_create')"></app-edit-record>
                    </div>
                  </div>
                </div>
                <div class="col-12 col-xl-8 timeslot-list-col" v-else-if="timeSlot_settingsObject.time_slots_is_enabled == 1">
                  <div class="card mb-0">
                  <div class="card-body">
                  <div
                    class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row mb-3">
                    <div class="flex-grow-1">
                      <search-box v-model="filter" />
                    </div>
                    <div class="d-flex gap-2 align-items-center flex-wrap timeslot-actions">
                      <button class="btn btn-figma-filter d-flex align-items-center gap-2 timeslot-add-btn" @click="edit_record = true"
                        v-if="$can('time_slot_create')" :disabled="quickDeliverySlotExists"
                        v-b-tooltip.hover
                        :title="quickDeliverySlotExists ? (__('quick_delivery_slot_already_exists', 'A Quick Delivery slot already exists. Delete it before adding a new one.')) : ''">
                        <i class="fa fa-plus"></i>
                        <span>{{ __('add_new_time_slot') }}</span>
                      </button>
                      <button class="btn btn-figma-filter d-flex align-items-center justify-content-center timeslot-refresh-btn"
                        @click="getTimeSlots()" v-b-tooltip.hover
                        :title="__('refresh')">
                        <i class="fa fa-refresh"></i>
                      </button>
                    </div>
                  </div>

                    <data-table :items="translatedTimeSlots" :fields="visibleFields" local-paging
                      v-model:current-page="currentPage" v-model:per-page="perPage" :total-rows="totalRows"
                      :page-options="pageOptions" :hide-footer="timeSlot_settingsObject.time_slot_type === 'express'"
                      :filter="filter" :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                      v-model:sort-desc="sortDesc" :sort-direction="sortDirection" :busy="isLoading">

                      <template #empty="scope">
                        <div class="text-center text-muted py-4"><i class="fa fa-clock-o fa-2x d-block mb-2"></i>{{ scope.emptyText }}</div>
                      </template>

                      <template #cell(status)="row">
                        <span class="figma-status-pill"
                          :class="row.item.status == 1 ? 'status-delivered' : 'status-cancelled'">
                          {{ row.item.status == 1 ? __('active') : __('deactive') }}
                        </span>
                      </template>

                      <template #cell(is_free_delivery)="row">
                        <span class="figma-status-pill"
                          :class="row.item.is_free_delivery == 1 ? 'status-delivered' : 'status-default'">
                          {{ row.item.is_free_delivery == 1 ? __('yes') : __('no') }}
                        </span>
                      </template>

                      <template #cell(slot_type)="row">
                        <span class="figma-status-pill"
                          :class="row.item.slot_type === 'express' ? 'status-delivered' : 'status-default'">
                          {{ row.item.slot_type === 'express' ? (__('express', 'Quick Delivery')) : (__('fixed', 'Fixed')) }}
                        </span>
                      </template>
                      <template #cell(from_time)="row">
                        <template v-if="row.item.slot_type === 'express'">
                          {{ (row.item.duration_minutes || '—') + ' ' + (__('min', 'min')) }}
                        </template>
                        <template v-else>{{ timeSlotTimeLabel(row.item, 'from_time') }}</template>
                      </template>
                      <template #cell(to_time)="row">
                        <template v-if="row.item.slot_type === 'express'">—</template>
                        <template v-else>{{ timeSlotTimeLabel(row.item, 'to_time') }}</template>
                      </template>
                      <template #cell(last_order_time)="row">
                        <template v-if="row.item.slot_type === 'express' && !row.item.last_order_time">—</template>
                        <template v-else>{{ timeSlotTimeLabel(row.item, 'last_order_time') }}</template>
                      </template>

                      <template #cell(actions)="row">
                        <div class="d-flex gap-2 justify-content-center">
                          <button class="figma-action-btn" @click="edit_record = row.item"
                            v-if="$can('time_slot_update')" v-b-tooltip.hover.top.viewport.noninteractive :title="__('edit')">
                            <base-icon name="edit icon" hoverName="edit Hover" width="24" height="24" />
                          </button>
                          <button class="figma-action-btn figma-delete-btn"
                            @click="deleteTimeSlots(row.index, row.item.id)" v-if="$can('time_slot_delete')"
                            v-b-tooltip.hover.top.viewport.noninteractive :title="__('delete')">
                            <base-icon name="Type=Default" hoverName="Type=Hover" width="24" height="24" />
                          </button>
                        </div>
                      </template>
                    </data-table>
                  </div>
                  </div>
                </div>
      </div>
    </div>

    <!-- Add / Edit -->
    <app-edit-record v-if="edit_record" :record="edit_record" :global-slot-type="timeSlot_settingsObject.time_slot_type"
      @modalClose="edit_record = null"></app-edit-record>
  </div>
</template>
<script>
import EditRecord from "./Edit.vue";

export default {
  components: {
    "app-edit-record": EditRecord,
  },
  data: function () {
    return {
      fields: [
        { key: "id", label: __('id'), sortable: true, sortDirection: "desc" },
        { key: "title", label: __('title'), sortable: true, sortDirection: "desc", class: "text-center" },
        { key: "slot_type", label: __('slot_type', 'Slot Type'), sortable: true, sortDirection: "desc", class: "text-center" },
        { key: "from_time", label: __('from_time'), sortable: true, sortDirection: "desc", class: "text-center" },
        { key: "to_time", label: __('to_time'), sortable: true, sortDirection: "desc", class: "text-center" },
        { key: "last_order_time", label: __('last_order_time'), sortable: true, sortDirection: "desc", class: "text-center" },
        { key: "status", label: __('status'), sortable: true, sortDirection: "desc", class: "text-center" },
        { key: "is_free_delivery", label: __('free_delivery'), sortable: true, sortDirection: "desc", class: "text-center" },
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

      time_slots: [],
      slotsLoaded: false, // the Quick Delivery form waits for the list, so it never opens empty over an existing slot
      isLoading: false,
      isSaving: false, // Save button only; isLoading is the time slot table
      sectionStyle: "style_1",
      max_visible_categories: 12,
      max_col_in_single_row: 3,
      edit_record: null,


      is_time_slots_enabled: false,
      delivery_starts_from: "",
      allowed_days: 1,

      timeSlot_settingsObject: {
        time_slots_is_enabled: false,
        time_slot_type: 'fixed',
      },
      timeSlot_settings: {},
      oneSellerCart: false,
      validationNoOfDaysError: null,
      validationNoOfEstimateDaysError: null,
      currentLanguageId: null,
      activeLanguages: [],
    };
  },
  computed: {
    // Table only shows slots matching the currently selected Slot Type radio - a Fixed slot
    // has no meaning while managing Quick Delivery (and vice versa).
    filteredTimeSlots() {
      return this.time_slots.filter(slot => slot.slot_type === this.timeSlot_settingsObject.time_slot_type);
    },
    // Quick Delivery is one "ready in N minutes" setting per module, not a set of windows to
    // pick between - only one express slot may exist, so hide "Add" once one is already there.
    isQuickDelivery() {
      return this.timeSlot_settingsObject.time_slot_type === 'express';
    },
    // The one Quick Delivery slot (raw row with its translations), or null when none is saved yet.
    quickDeliverySlot() {
      return this.isQuickDelivery ? (this.filteredTimeSlots[0] || null) : null;
    },
    quickDeliverySlotExists() {
      return this.timeSlot_settingsObject.time_slot_type === 'express' && this.filteredTimeSlots.length > 0;
    },
    translatedTimeSlots() {
      if (!this.currentLanguageId || this.filteredTimeSlots.length === 0) {
        return this.filteredTimeSlots;
      }

      return this.filteredTimeSlots.map(slot => {
        const translatedSlot = { ...slot };

        if (slot.translations && Array.isArray(slot.translations)) {
          const translation = slot.translations.find(
            t => t.language_id === this.currentLanguageId
          );

          if (translation && translation.title && translation.title.trim() !== '') {
            translatedSlot.title = translation.title;
          }
        }

        return translatedSlot;
      });
    },
    showingEnd() {
      return Math.min(this.currentPage * this.perPage, this.totalRows);
    },
    // Quick Delivery has no window to close - it's ready N minutes after the order, not a
    // from/to range - so the To Time column has nothing to show and is dropped entirely.
    visibleFields() {
      return this.timeSlot_settingsObject.time_slot_type === 'express'
        ? this.fields.filter(f => f.key !== 'to_time')
        : this.fields;
    },
    sortOptions() {
      // Create an options list from our fields
      return this.visibleFields
        .filter((f) => f.sortable)
        .map((f) => {
          return { text: f.label, value: f.key };
        });
    },
  },
  created: function () {
    this.$eventBus.$on("TimeSlotsSaved", (message) => {
      this.showMessage("success", message);
      this.getTimeSlots();
    });

    this.fetchActiveLanguages().then(() => {
      this.getTimeSlots();
    });

    this.getTimeSlotsSettings();
  },
  watch: {
    filteredTimeSlots: {
      immediate: true,
      handler(list) {
        this.totalRows = list.length;
        this.currentPage = 1;
      }
    },
    perPage() {
      this.currentPage = 1;
    }
  },
  methods: {
    tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
    /**
     * List: show store-formatted time from API (*_display). Edit modal still uses raw HH:mm fields on the same row.
     */
    timeSlotTimeLabel(item, field) {
      if (!item) return '';
      const displayKey = `${field}_display`;
      const v = item[displayKey];
      if (v !== undefined && v !== null && String(v).trim() !== '') {
        return v;
      }
      return item[field] != null ? item[field] : '';
    },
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
        .catch(err => {
          console.error('Language load error', err);
        });
    }
    ,
    validateNoOfDays() {
      if (this.timeSlot_settingsObject.time_slots_allowed_days < 1) {
        this.validationNoOfDaysError = __('no_of_users_must_be_integer_value', 'No of Users must be integer value.');
        this.timeSlot_settingsObject.time_slots_allowed_days = "";
      } else {
        this.validationNoOfDaysError = null;
      }
    },
    validateNoOfEstimateDays() {
      if (this.timeSlot_settingsObject.delivery_estimate_days < 1) {
        this.validationNoOfEstimateDaysError = __('no_of_users_must_be_integer_value', 'No of Users must be integer value.');
        this.timeSlot_settingsObject.delivery_estimate_days = "";
      } else {
        this.validationNoOfEstimateDaysError = null;
      }
    },
    getTimeSlots() {
      this.isLoading = true;
      axios.get(this.$apiUrl + "/delivery_settings").then((response) => {
        this.isLoading = false;
        let data = response.data;
        this.time_slots = data.data;
        this.slotsLoaded = true;
      }).catch(() => {
        this.isLoading = false;
        this.slotsLoaded = true;
      });
    },
    deleteTimeSlots(index, id) {
      this.$swal
        .fire({
          title: __('are_you_sure', 'Are you Sure?'),
          text: __('you_want_be_able_to_revert_this', 'You won\'t be able to revert this'),
          confirmButtonText: __('yes_sure', 'Yes, Sure'),
          cancelButtonText: __('cancel', 'Cancel'),
          icon: "warning",
          showCancelButton: true,
          confirmButtonColor: 'var(--theme-error-500)',
                  })
        .then((result) => {
          if (result.value) {
            this.isLoading = true;
            let postData = {
              id: id,
            };
            axios
              .post(this.$apiUrl + "/delivery_settings/delete", postData)
              .then((response) => {
                this.isLoading = false;
                let data = response.data;
                this.time_slots.splice(index, 1);
                this.showMessage("success", data.message);
              });
          }
        });
    },
    getTimeSlotsSettings() {
      axios.get(this.$apiUrl + "/delivery_settings/getTimeSlotsSettings").then((response) => {
        let data = response.data.data;
        const settings = { ...data.timeSlot_settingsObject };
        this.oneSellerCart = Number(data.one_seller_cart) === 1;
        this.timeSlot_settings = data.timeSlot_settings || [];
        // Saved rows carry the module suffix (time_slots_is_enabled_4); map them back onto the
        // plain field names so a save does not post "<field>_4" and create "<field>_4_4" rows.
        this.timeSlot_settings.forEach((item) => {
          const field = String(item.variable).replace(/_\d+$/, '');
          if (!(field in settings)) return;
          settings[field] = (item.value === 'false' || item.value === 'true') ? item.value === 'true' : item.value;
        });
        // Normalize to 1/0 regardless of how it was saved previously (boolean "true"/"false"
        // strings from an old save, or "1"/"0") - every v-if in this form checks == 1.
        const enabledRaw = settings.time_slots_is_enabled;
        settings.time_slots_is_enabled =
          (enabledRaw === true || enabledRaw === 1 || enabledRaw === '1' || enabledRaw === 'true') ? 1 : 0;
        this.timeSlot_settingsObject = settings;
      });
    },
    addTimeSlotsSettings() {
      this.isSaving = true;
      let timeSlot_settingsObject = this.timeSlot_settingsObject;
      let formData = new FormData();
      for (let key in timeSlot_settingsObject) {
        const value = timeSlot_settingsObject[key];
        formData.append(key, value === null || value === undefined ? '' : value);
      }
      axios.post(this.$apiUrl + "/delivery_settings/saveTimeSlotsSettings", formData)
        .then((response) => {
          let data = response.data;
          if (data.status === 1) {
            this.getTimeSlotsSettings();
            this.isSaving = false;
            this.showMessage("success", data.message);
          } else {
            this.isSaving = false;
            this.showMessage("error", data.message);
          }
        }).catch(() => {
          this.isSaving = false;
          this.showError(__('something_went_wrong'));
        });
    },
  },
  beforeUnmount() {
    this.$eventBus.$off('TimeSlotsSaved');
  }
};
</script>

<style>
/* Time slot config card (left) and slot list card (right) */
.timeslot-refresh-btn {
  width: 38px;
  padding: 0 !important; /* global .btn-figma-filter padding is !important */
}

/* Selected slot type: BootstrapVue marks the checked button with .active (global outline style has no .active state) */
.slot-type-group > .btn.btn-outline-primary.active {
  background: var(--theme-primary-500) !important; /* beats global !important outline background */
  border-color: var(--theme-primary-500) !important;
  color: var(--theme-neutral-50) !important;
}

/* Button-style radio group: hide the native radio circles at every width */
.slot-type-group input[type="radio"] {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}

/* Unscoped on purpose: the toggle buttons are rendered inside BootstrapVue's b-form-radio-group,
   outside this component's scope. Phones: slot-type toggle fills the row (two equal halves, no stray radio circles), and the
   "Add New Time Slot" button takes the free width beside a fixed-size refresh button instead
   of being squeezed into a narrow half-width cell. */
@media (max-width: 575.98px) {
  .slot-type-group {
    display: flex;
    width: 100%;
  }

  .slot-type-group > .btn {
    flex: 1 1 0;
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
  }


  .timeslot-list-col .figma-action-bar-row > .timeslot-actions {
    display: flex !important;
    flex-wrap: nowrap;
    gap: 8px !important;
  }

  .timeslot-actions > .timeslot-add-btn {
    flex: 1 1 auto;
    width: auto;
  }

  .timeslot-actions > .timeslot-refresh-btn {
    flex: 0 0 38px;
  }
}
</style>
