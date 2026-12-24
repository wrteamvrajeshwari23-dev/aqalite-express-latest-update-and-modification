<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('view_product')" :current="__('product_details')"
                :home-to="isSellerRoute ? '/seller/dashboard' : '/dashboard'"
                :crumbs="[{ label: __('manage_products'), to: isSellerRoute ? '/seller/manage_products' : '/manage_products' }]" />

            <skeleton-page v-if="!record" variant="detail" :heading="false"></skeleton-page>

            <!-- Approval state: waiting for review / rejected with the admin's reason (seller: + Resubmit for review) -->
            <product-approval-banner v-if="record" :product-id="record.id" :status="record.is_approved" :seller="isSellerRoute"
                @resubmitted="v => { record.is_approved = v; }" />

            <div class="row product-view" v-if="record">
                <!-- Main column: gallery + info, description, variants -->
                <div class="col-12 col-lg-8">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h4>{{ __('product_details') }}</h4>
                            <span>
                                <router-link :to="isSellerRoute ? '/seller/manage_products' : '/manage_products'" class="btn btn-sm btn-outline-secondary">{{ __('manage_products')
                                    }}</router-link>
                            </span>
                        </div>
                        <div class="card-body">
                            <div class="row g-4">
                                <div class="col-12 col-md-5">
                                    <div class="product-view-main-image">
                                        <img :src="$storageUrl + record.image" v-if="record.image" alt="" />
                                        <i v-else class="bi bi-image"></i>
                                    </div>
                                    <div class="product-view-thumbs" v-if="other_images && other_images.length">
                                        <template v-if="other_images" v-for="image in other_images">
                                            <img :src="$storageUrl + image.image" alt="" />
                                        </template>
                                    </div>
                                </div>
                                <div class="col-12 col-md-7">
                                    <h4 class="product-view-name">{{ translatedRecord ? translatedRecord.name : '' }}</h4>
                                    <dl class="product-view-dl">
                                        <div>
                                            <dt>{{ __('product_id') }}</dt>
                                            <dd>#{{ record.id }}</dd>
                                        </div>
                                        <div>
                                            <dt>{{ __('category') }}</dt>
                                            <dd>
                                                <template v-if="translatedRecord && translatedRecord.category">
                                                    {{ translatedRecord.category.name }}
                                                </template>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{{ __('seller') }}</dt>
                                            <dd>
                                                <template v-if="translatedRecord && translatedRecord.seller">
                                                    {{ translatedRecord.seller.name }}
                                                </template>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{{ __('manufacturer') }}</dt>
                                            <dd>{{ translatedRecord ? translatedRecord.manufacturer : '' }}</dd>
                                        </div>
                                        <div>
                                            <dt>{{ __('made_in') }}</dt>
                                            <dd>
                                                <template v-if="record.made_in_country">
                                                    {{ record.made_in_country.name }}
                                                </template>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{{ __('tax') }}</dt>
                                            <dd>
                                                <template v-if="translatedRecord && translatedRecord.tax">
                                                    {{ translatedRecord.tax.title }} {{
                                                        translatedRecord.tax.percentage }}%
                                                </template>
                                            </dd>
                                        </div>
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h4>{{ __('product_request_description') }}</h4>
                        </div>
                        <div class="card-body">
                            <rich-editor :placeholder="__('enter_product_description')"
                                :model-value="translatedRecord ? translatedRecord.description : ''"
                                readonly :height="260" />
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h4>{{ __('product_variants') }}</h4>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table mb-0">
                                    <thead>
                                        <tr>
                                            <th>{{ __('image') }}</th>
                                            <th>{{ __('product_name') }}</th>
                                            <th>{{ __('variant_id') }}</th>
                                            <th>{{ __('variant') }}</th>
                                            <th>{{ __('stock') }}</th>
                                            <th>{{ __('price') }}({{ $currency }})</th>
                                            <th>{{ __('discounted_price') }}({{ $currency }})</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="variant in record.variants" :key="variant.id">
                                            <td>
                                                <img v-if="variant.images && variant.images.length"
                                                    :src="variant.images[0].image_url"
                                                    class="variant-thumb" alt="">
                                                <img v-else-if="record.image" :src="$storageUrl + record.image"
                                                    class="variant-thumb" alt="">
                                            </td>
                                            <td>{{ record.name }}</td>
                                            <td>{{ variant.id }}</td>
                                            <td>{{ variantLabel(variant) }}</td>
                                            <td>{{ variant.stock }}</td>
                                            <td>{{ variant.price }}</td>
                                            <td>{{ variant.discounted_price }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Side column: status & settings -->
                <div class="col-12 col-lg-4">
                    <div class="card">
                        <div class="card-header">
                            <h4>{{ __('product_status') }}</h4>
                        </div>
                        <div class="card-body">
                            <dl class="product-view-dl product-view-dl--side">
                                <div>
                                    <dt>{{ __('is_approved') }}</dt>
                                    <dd>
                                        <span class='badge bg-success' v-if="Number(record.is_approved) === 1">{{
                                            __('approved') }}</span>
                                        <span class='badge bg-danger' v-else-if="Number(record.is_approved) === 2">{{
                                            __('rejected', 'Rejected') }}</span>
                                        <span class='badge bg-warning' v-else>{{ __('pending_review', 'Pending review') }}</span>
                                    </dd>
                                </div>
                                <!-- Approve / reject (admin panel only, same permission as the status toggle) -->
                                <div v-if="canApprove && Number(record.is_approved) !== 1" class="product-view-approval">
                                    <button type="button" class="btn btn-sm btn-primary" :disabled="approvalBusy" @click="setApproval(1)">
                                        <i class="bi bi-check2-circle"></i> {{ __('approve', 'Approve') }}
                                    </button>
                                    <button v-if="Number(record.is_approved) !== 2" type="button" class="btn btn-sm btn-outline-danger"
                                        :disabled="approvalBusy" @click="setApproval(2)">
                                        <i class="bi bi-x-circle"></i> {{ __('reject', 'Reject') }}
                                    </button>
                                </div>
                                <div>
                                    <dt>{{ __('status') }}</dt>
                                    <dd>
                                        <span v-if="record.status === 1" class="badge bg-success">{{
                                            __('active') }}</span>
                                        <span v-if="record.status === 0" class="badge bg-danger">{{
                                            __('deactive') }}</span>
                                    </dd>
                                </div>
                                <!-- Indicator = the product's own Veg / Non-veg choice ("Product Type" custom field), not its status -->
                                <div>
                                    <dt>{{ __('indicator') }}</dt>
                                    <dd>
                                        <span v-if="Number(record.indicator) === 1" class="badge bg-success">{{ __('veg') }}</span>
                                        <span v-else-if="Number(record.indicator) === 2" class="badge bg-danger">{{ __('non_veg') }}</span>
                                        <span v-else class="badge bg-secondary">{{ __('none') }}</span>
                                    </dd>
                                </div>
                                <div>
                                    <dt>{{ __('return') }}</dt>
                                    <dd>
                                        <span class='badge bg-danger' v-if="record.return_status === 0">{{
                                            __('not_allowed') }}</span>
                                        <span class='badge bg-success' v-if="record.return_status === 1">{{
                                            __('allowed') }}</span>
                                    </dd>
                                </div>
                                <div>
                                    <dt>{{ __('cancellation') }}</dt>
                                    <dd>
                                        <span class='badge bg-danger'
                                            v-if="record.cancelable_status === 0">{{ __('not_allowed')
                                            }}</span>
                                        <span class='badge bg-success'
                                            v-if="record.cancelable_status === 1">{{ __('allowed') }}</span>
                                    </dd>
                                </div>
                                <!-- "Till which status" only matters when cancellation is allowed -->
                                <div v-if="Number(record.cancelable_status) === 1">
                                    <dt>{{ __('till_status') }}</dt>
                                    <dd>
                                        <span class='badge bg-success' v-if="tillStatusName">{{ tillStatusName }}</span>
                                        <span v-else>-</span>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
import axios from "axios";
import ProductApprovalBanner from '../../components/ProductApprovalBanner.vue';
export default {
    components: { ProductApprovalBanner },
    data: function () {
        return {
            image: null,
            main_image_path: "",
            other_images: null,
            id: null,
            record: null,
            // Language handling
            languages: [],
            activeLanguages: [],
            currentLanguageId: null,
            defaultLanguageId: null,
            isLoadingLanguages: false,
            orderStatuses: [],
            approvalBusy: false,
        }
    },
    computed: {
        canApprove() {
            return !this.isSellerRoute && this.$can('product_update');
        },
        // Name of the order status cancellation is allowed until (same list as the product form's select).
        tillStatusName() {
            if (!this.record || this.record.till_status === null || this.record.till_status === '' || Number(this.record.till_status) === 0) return '';
            const st = (this.orderStatuses || []).find(s => String(s.id) === String(this.record.till_status));
            if (!st) return '';
            const sn = st.status_name;
            if (sn && typeof sn === 'object' && !Array.isArray(sn)) {
                const loc = window.appLocale || 'en';
                const v = sn[loc] || Object.values(sn).find(x => x != null && String(x).trim() !== '');
                if (v) return String(v).trim();
            } else if (typeof sn === 'string' && sn.trim() !== '') {
                return sn.trim();
            }
            return st.status || '';
        },
        isSellerRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/seller/');
        },
        translatedRecord() {
            if (!this.record || !this.currentLanguageId || !this.activeLanguages.length) {
                return this.record;
            }

            const defaultLang = this.activeLanguages.find(lang => lang.is_default === 1);
            const defaultLanguageId = defaultLang ? defaultLang.id : null;

            const translated = { ...this.record };

            // Helper to pick translation for a translations value
            const pickTranslation = (translations) => {
                if (!translations) return null;

                // Case 1: accessor from HasTranslations (single object for current lang)
                if (!Array.isArray(translations) && typeof translations === 'object') {
                    return translations;
                }

                // Case 2: full array of translations (all languages)
                if (Array.isArray(translations)) {
                    let t = translations.find(tr => tr.language_id === this.currentLanguageId);
                    if (!t && defaultLanguageId) {
                        t = translations.find(tr => tr.language_id === defaultLanguageId);
                    }
                    return t || null;
                }

                return null;
            };

            // Product fields
            const productTr = pickTranslation(this.record.translations);
            if (productTr) {
                if (productTr.name && productTr.name.trim() !== '') {
                    translated.name = productTr.name;
                }
                if (productTr.description && productTr.description.trim() !== '') {
                    translated.description = productTr.description;
                }
                if (productTr.manufacturer && productTr.manufacturer.trim() !== '') {
                    translated.manufacturer = productTr.manufacturer;
                }
            }

            // Seller name
            if (this.record.seller) {
                translated.seller = { ...this.record.seller };
                const sellerTr = pickTranslation(this.record.seller.translations);
                if (sellerTr && sellerTr.name && sellerTr.name.trim() !== '') {
                    translated.seller.name = sellerTr.name;
                }
            }

            // Tax title
            if (this.record.tax) {
                translated.tax = { ...this.record.tax };
                const taxTr = pickTranslation(this.record.tax.translations);
                if (taxTr && taxTr.title && taxTr.title.trim() !== '') {
                    translated.tax.title = taxTr.title;
                }
            }

            // Category name
            if (this.record.category) {
                translated.category = { ...this.record.category };
                const catTr = pickTranslation(this.record.category.translations);
                if (catTr && catTr.name && catTr.name.trim() !== '') {
                    translated.category.name = catTr.name;
                }
            }

            return translated;
        }
    },
    created: function () {
        this.id = this.$route.params.id;
        axios.get(this.$apiUrl + '/order_statuses')
            .then(response => { this.orderStatuses = (response.data && response.data.data) || []; })
            .catch(() => { this.orderStatuses = []; });
        // Load languages first so we know currentLanguageId before mapping translations
        this.fetchActiveLanguages().then(() => {
            if (this.id) {
                this.getProduct();
            }
        }).catch(() => {
            if (this.id) {
                this.getProduct();
            }
        });
    },
    methods: {
        variantUnitShortCode(variant) {
            return variant.attribute_values && variant.attribute_values.length
                ? variant.attribute_values[0].short_code
                : null;
        },
        // Attribute-based variants (Size, Color, ...): show every attribute value picked.
        // Legacy variants saved before the attribute system: fall back to measurement + unit.
        variantLabel(variant) {
            if (variant.attribute_values && variant.attribute_values.length) {
                return variant.attribute_values.map(v => v.value).join(' / ');
            }
            const unitShortCode = this.variantUnitShortCode(variant);
            return unitShortCode ? (variant.measurement + ' ' + unitShortCode) : ('' + variant.measurement);
        },
        // Approve (1) / reject (2) this product, same endpoint as the Approve Requests page.
        setApproval(value) {
            const t = (k, f) => { const v = __(k); return v && v !== k ? v : f; };
            const text = value === 1
                ? t('approve_products_confirm', 'Approve :count product(s)? They become visible to customers.')
                : t('reject_products_confirm', 'Reject :count product(s)? They stay hidden from customers and leave this list.');
            this.$swal.fire({
                title: t('are_you_sure', 'Are you sure?'),
                text: text.replace(':count', 1),
                icon: 'warning', showCancelButton: true,
                confirmButtonText: value === 1 ? t('approve', 'Approve') : t('reject', 'Reject'),
                cancelButtonText: t('cancel', 'Cancel'),
                confirmButtonColor: value === 1 ? 'var(--theme-primary-500)' : 'var(--theme-error-500)',
                            }).then(result => {
                if (!result.value) return;
                this.approvalBusy = true;
                axios.post(this.$apiUrl + '/products/approval', { ids: [this.record.id], is_approved: value })
                    .then(({ data }) => {
                        if (data.status === 1) {
                            this.record.is_approved = value;
                            this.showMessage('success', data.message);
                        } else {
                            const err = data.data && data.data.errors && data.data.errors[0];
                            this.showError((err && err.message) || data.message);
                        }
                    })
                    .catch(() => this.showError(__('something_went_wrong')))
                    .finally(() => { this.approvalBusy = false; });
            });
        },
        fetchActiveLanguages() {
            this.isLoadingLanguages = true;
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    this.isLoadingLanguages = false;
                    if (response.data.data) {
                        this.languages = response.data.data;
                        this.activeLanguages = response.data.data;

                        const defaultLang = this.languages.find(lang => lang.is_default === 1);
                        if (defaultLang) {
                            this.defaultLanguageId = defaultLang.id;
                        }

                        const appLocale = window.appLocale || 'en';
                        const currentLang = this.languages.find(lang => lang.code === appLocale);
                        this.currentLanguageId = currentLang ? currentLang.id : (defaultLang ? defaultLang.id : null);
                    }
                })
                .catch(() => {
                    this.isLoadingLanguages = false;
                });
        },
        getProduct() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/products/edit/' + this.id)
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    if (data.status === 1) {
                        this.record = data.data
                        this.main_image_path = this.record.image;
                        this.other_images = this.record.images;
                    } else {
                        this.showError(data.message);
                        setTimeout(() => {
                            this.$router.back();
                        }, 1000);
                    }
                }).catch(error => {
                    this.isLoading = false;
                    if (error.request.statusText) {
                        this.showError(error.request.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    }
                });
        },
        // Deletes one variant and its images; the last variant takes the whole product (and its images) with it.
        deleteRecord(variant_id) {
            const t = (k, f) => { const v = __(k); return v && v !== k ? v : f; };
            const html = '<p class="mb-2">' + t('delete_variant_warning', 'This variant and its images will be deleted permanently.') + '</p>'
                + '<p class="mb-0 small">' + t('delete_last_variant_note', 'If it is the last variant, the whole product is deleted too, with every product image. This cannot be undone.') + '</p>';
            this.$swal.fire({
                title: (__('delete_variant_title') !== 'delete_variant_title' ? __('delete_variant_title') : 'Delete this variant?'),
                html: html,
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                if (!result.value) return;
                axios.post(this.$apiUrl + '/products/delete', { id: variant_id })
                    .then((response) => {
                        const data = response.data;
                        if (data.status !== 1) { this.showError(data.message); return; }
                        if (data.data && data.data.product_deleted) {
                            this.showMessage("success", data.message);
                            this.$router.push(this.$route.path.startsWith('/seller') ? '/seller/manage_products' : '/manage_products');
                            return;
                        }
                        this.getProduct();
                        this.showMessage("success", data.message);
                    })
                    .catch(() => this.showError(__('something_went_wrong')));
            });
        },
    }
};
</script>
<style scoped>
.variant-thumb {
    width: 40px;
    height: 40px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
}

.product-view .card {
    margin-bottom: 20px;
}

.product-view .card > .card-body:not(.p-0) {
    padding-top: 20px;
}

.product-view .card > .card-header h4 {
    font-size: 16px;
    font-weight: 700;
    color: var(--ui-heading);
    margin-bottom: 0;
}

/* Gallery */
.product-view-main-image {
    aspect-ratio: 1 / 1;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    background: var(--ui-surface-muted);
    overflow: hidden;
}

.product-view-main-image img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.product-view-main-image i {
    font-size: 40px;
    color: var(--ui-text-subtle);
}

.product-view-thumbs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 10px;
}

.product-view-thumbs img {
    width: 56px;
    height: 56px;
    object-fit: cover;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
}

/* Main info */
.product-view-name {
    font-size: 20px;
    font-weight: 700;
    color: var(--ui-heading);
    margin-bottom: 14px;
    overflow-wrap: anywhere;
}

.product-view-dl {
    margin: 0;
}

.product-view-dl > div {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--ui-border);
}

.product-view-dl > div:last-child {
    border-bottom: 0;
}

.product-view-dl dt {
    flex: 0 0 auto;
    font-size: 13px;
    font-weight: 400;
    color: var(--ui-text-muted);
}

.product-view-dl dd {
    margin: 0;
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-text);
    text-align: end;
    overflow-wrap: anywhere;
}

.product-view-dl > div.product-view-approval {
    justify-content: flex-end;
    gap: 8px;
}

.product-view-dl--side > div:first-child {
    padding-top: 0;
}

.product-view .table th,
.product-view .table td {
    white-space: nowrap;
}
</style>
