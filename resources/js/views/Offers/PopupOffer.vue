<template>
    <div>
        <page-header :title="__('popup_offer')" />
        <section class="section">
            <div class="row">
                <div class="col-12 col-md-12 order-md-1 order-last">
                    <form method="post" enctype="multipart/form-data" @submit.prevent="saveRecord">
                        <div class="card">
                            <!-- Title removed: the page heading already says "Popup Offer". -->
                            <div class="card-header d-flex justify-content-end">
                                <span class="pull-right">
                                    <button type="button" class="btn btn-figma-columns d-flex align-items-center gap-2"
                                        v-b-tooltip.hover :title="__('refresh')" @click="getPopupData()">
                                        <i class="fa fa-refresh" aria-hidden="true"></i>
                                        <span>{{ __('refresh') }}</span>
                                    </button>
                                </span>
                            </div>
                            <div class="card-body">
                                <form-draft-banner :draft="formDraft" @restore="restoreFormDraft" @discard="discardFormDraft" />
                                <div class="row">

                                    <!-- Order: Enabled, Type, Category / Product / Link, Visibility, Date range -->
                                    <div class="form-group col-12 col-md-6 col-lg-4">
                                        <label class="control-label d-block">{{ __('popup_offer_enabled_on_off') }}</label>
                                        <b-form-radio-group v-model="popup_enabled" :options="[
                                            { text: __('ON'), 'value': 1 },
                                            { text: __('OFF'), 'value': 0 },
                                        ]" buttons button-variant="outline-primary" required></b-form-radio-group>
                                    </div>

                                    <div class="form-group col-12 col-md-6 col-lg-4">
                                        <label>{{ __('type') }}</label>
                                        <AppSelect v-model="popup_type" :allow-empty="false" @change="popup_type_id = ''"
                                            :options="[{ id: 'default', name: __('default') }, { id: 'category', name: __('category') }, { id: 'product', name: __('product') }, { id: 'popup_url', name: __('popup_url') }]" />
                                    </div>

                                    <div class="form-group col-12 col-md-6 col-lg-4" v-if="popup_type == 'category'">
                                        <label>{{ __('category') }}</label>
                                        <AppSelect v-model="popup_type_id" :options="(categories || []).map(x => ({ id: x.id, name: x.name }))"
                                            :placeholder="__('select_category')" />
                                    </div>
                                    <div class="form-group col-12 col-md-6 col-lg-4" v-if="popup_type == 'product'">
                                        <label>{{ __('products') }}</label>
                                        <AppSelect v-model="popup_type_id" :options="(products || []).map(x => ({ id: x.id, name: x.name }))"
                                            :placeholder="__('select_product')" />
                                    </div>
                                    <div class="form-group col-12 col-md-6 col-lg-4" v-if="popup_type == 'popup_url'">
                                        <label>{{ __('link') }}</label>
                                        <input type="url" class="form-control" v-model="popup_url"
                                            :placeholder="__('enter_link', 'Enter Link')">
                                    </div>
                                    <div class="w-100"></div>

                                    <div class="form-group col-12 col-md-6 col-lg-4" v-if="popup_enabled == 1">
                                        <label class="control-label d-block">{{ __('popup_visibility', 'Visibility') }}</label>
                                        <b-form-radio-group v-model="popup_visibility" :options="[
                                            { text: __('popup_visibility_permanent', 'Permanent'), 'value': 'permanent' },
                                            { text: __('scheduled', 'Scheduled'), 'value': 'scheduled' },
                                        ]" buttons button-variant="outline-primary"></b-form-radio-group>
                                        <small class="text-muted d-block mt-1">{{ popup_visibility === 'scheduled'
                                            ? __('popup_visibility_scheduled_hint', 'Shown only from the start date to the end date.')
                                            : __('popup_visibility_permanent_hint', 'Shown all the time while the popup is on.') }}</small>
                                    </div>
                                    <div class="form-group col-12 col-md-6 col-lg-4" v-if="popup_enabled == 1 && popup_visibility === 'scheduled'">
                                        <label>{{ __('popup_schedule_dates', 'Start and end date') }} <i class="text-danger">*</i></label>
                                        <AppDateRange v-model="popupDateRange" :presets="[]" :clearable="false"
                                            :placeholder="__('select_date_range', 'Select date range')" />
                                        <span v-if="dateRangeError" class="error d-block mt-1">{{ dateRangeError }}</span>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label>{{ __('image') }}</label>
                                            <p class="text-muted small mb-2">{{
                                                __('please_choose_square_image_of_larger_than_500_500') }}</p>
                                            <span v-if="error" class="error">{{ error }}</span>
                                            <file-drop-zone name="slider_image" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp"
                                                :max-size="2" @change="handleFileUpload" />
                                            <div class="row mt-3" v-if="image_url">
                                                <div class="col-6 col-md-3">
                                                    <img class="custom-image" :src="image_url"
                                                        :title="__('popup_image_offer', 'Popup Offer Image')" :alt="__('popup_image_offer', 'Popup Offer Image')" />
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer d-flex justify-content-end">
                                <b-button v-if="$can('popup_offer')" type="submit" variant="primary" :disabled="isLoading">{{ __('save') }}
                                    <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                                </b-button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </div>
</template>
<script>
import axios from "axios";
import moment from "moment";
import FormDraft from '../../utils/formDraft.js';
import FormDraftBanner from '../../components/FormDraftBanner.vue';

// Popup fields kept in the unsaved draft (utils/formDraft.js); the image is not.
const DRAFT_FIELDS = ['popup_enabled', 'popup_type', 'popup_type_id', 'popup_url', 'popup_start_date', 'popup_end_date', 'popup_visibility'];

export default {
    mixins: [FormDraft],
    components: { FormDraftBanner },
    data: function () {
        return {
            isLoading: false,
            categories: [],
            products: [],

            popup_enabled: 0,
            popup_always_show_home: 0,
            popup_type: 'default',
            popup_type_id: "",
            popup_slug: "",
            image: "",
            image_url: "",
            popup_url: "",
            popup_start_date: "",
            popup_end_date: "",
            // permanent = no dates; scheduled = shown only between the start and end date
            popup_visibility: "permanent",
            dateRangeError: null,
            error: null
        };
    },

    computed: {
        // One range picker for the two saved settings (YYYY-MM-DD strings).
        popupDateRange: {
            get() {
                return {
                    startDate: this.popup_start_date ? moment(this.popup_start_date, 'YYYY-MM-DD').toDate() : null,
                    endDate: this.popup_end_date ? moment(this.popup_end_date, 'YYYY-MM-DD').toDate() : null,
                };
            },
            set(v) {
                this.popup_start_date = v && v.startDate ? moment(v.startDate).format('YYYY-MM-DD') : '';
                this.popup_end_date = v && v.endDate ? moment(v.endDate).format('YYYY-MM-DD') : this.popup_start_date;
                this.dateRangeError = null;
            },
        },
    },
    created: function () {
        this.getCategories();
        this.getProducts();
        this.getPopupData();
    },
    methods: {
        // Unsaved draft (utils/formDraft.js)
        formDraftKey() {
            return 'popup_offer';
        },
        formDraftValues() {
            const v = {};
            DRAFT_FIELDS.forEach(k => { v[k] = this[k]; });
            return v;
        },
        applyFormDraft(v) {
            DRAFT_FIELDS.forEach(k => { if (v[k] !== undefined) this[k] = v[k]; });
        },
        getPopupData() {
            axios.get(this.$apiUrl + '/popup').then((response) => {
                if (response.data.data) {
                    this.record = response.data.data;
                    this.popup_enabled = this.record.popup_enabled ?? 0;
                    this.popup_always_show_home = this.record.popup_always_show_home ?? 0;
                    this.popup_type = this.record.popup_type;
                    this.popup_type_id = this.record.popup_type_id;
                    this.popup_slug = this.record.popup_slug || "";
                    this.popup_url = this.record.popup_url;
                    this.popup_start_date = this.record.popup_start_date ?? "";
                    this.popup_end_date = this.record.popup_end_date ?? "";
                    this.popup_visibility = this.record.popup_visibility === 'scheduled' ? 'scheduled' : 'permanent';
                    this.image_url = this.record.popup_image ?? "";
                }
                this.$nextTick(() => this.startFormDraft());
            }).catch(error => {
                if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
            });
        },
        // Type (JPEG/PNG/JPG/GIF/WEBP) and size (2 MB) are checked by <file-drop-zone>.
        handleFileUpload(file) {
            this.error = null;
            if (!file) return;
            this.imageUrl = URL.createObjectURL(file);
            this.image = file;
            this.image_url = URL.createObjectURL(file);
        },
        getCategories() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/categories/active')
                .then((response) => {
                    this.isLoading = false
                    this.categories = response.data.data;
                }).catch(error => {
                    if (error.request && error.request.statusText) {
                        this.showError(error.request.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong'));
                    }
                    this.isLoading = false;
                });
        },
        getProducts() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/products/active')
                .then((response) => {
                    this.isLoading = false
                    this.products = response.data.data;
                }).catch(error => {
                    if (error.request && error.request.statusText) {
                        this.showError(error.request.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong'));
                    }
                    this.isLoading = false;
                });
        },

        saveRecord: function () {
            if (this.popup_enabled == 1 && this.popup_visibility === 'scheduled' && (!this.popup_start_date || !this.popup_end_date)) {
                this.dateRangeError = __('popup_schedule_dates_required', 'Select the start and end date, or choose Permanent.');
                return;
            }
            this.dateRangeError = null;
            this.isLoading = true;

            // Resolve slug from selected category/product before sending payload
            let slug = "";
            if (this.popup_type === "category" && this.popup_type_id) {
                const cat = this.categories.find(c => String(c.id) === String(this.popup_type_id));
                slug = cat && cat.slug ? cat.slug : "";
            } else if (this.popup_type === "product" && this.popup_type_id) {
                const prod = this.products.find(p => String(p.id) === String(this.popup_type_id));
                slug = prod && prod.slug ? prod.slug : "";
            }
            if (this.popup_type === "default" || this.popup_type === "popup_url") {
                slug = "";
            }
            this.popup_slug = slug;

            let formData = new FormData();
            formData.append('popup_enabled', this.popup_enabled);
            formData.append('popup_always_show_home', this.popup_always_show_home);
            formData.append('popup_type', this.popup_type);
            formData.append('popup_type_id', this.popup_type_id);
            formData.append('popup_slug', this.popup_slug || "");
            formData.append('popup_image', this.image);
            formData.append('popup_url', this.popup_url);
            // Permanent sends no dates, so a schedule saved earlier is cleared.
            const scheduled = this.popup_visibility === 'scheduled';
            formData.append('popup_visibility', scheduled ? 'scheduled' : 'permanent');
            formData.append('popup_start_date', scheduled ? (this.popup_start_date || '') : '');
            formData.append('popup_end_date', scheduled ? (this.popup_end_date || '') : '');

            let url = this.$apiUrl + '/popup/save';
            let vm = this;

            axios.post(url, formData).then(res => {

                let data = res.data;
                if (data.status === 1) {
                    vm.clearFormDraft();
                    //this.showSuccess(data.message);
                    this.showMessage("success", data.message);
                    setTimeout(
                        function () {
                            vm.$swal.close();
                            vm.$router.push({ path: '/popup' });
                            vm.getPopupData();
                            vm.isLoading = false;

                        }, 1000);
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }

            }).catch(error => {
                if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
                vm.isLoading = false;
            });

        }
    }
}
</script>

<style scoped>
/* The whole picture, not the 120px cropped thumbnail other uploads get (img.upload-preview-img). */
.custom-image {
    display: block;
    width: 100%;
    max-width: 360px;
    height: auto;
    max-height: none;
    object-fit: contain;
    border-radius: var(--ui-radius-lg);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
}
</style>
