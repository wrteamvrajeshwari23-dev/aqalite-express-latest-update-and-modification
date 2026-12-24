<template>
    <div class="product-form-page" :style="{ '--pf-top': pfTop + 'px' }">
        <div class="page-heading d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <h3 class="mb-0">
                <template v-if="clone">
                    {{ __('clone') }}
                </template>
                <template v-else-if="id">
                    {{ __('edit') }}
                </template>
                <template v-else>
                    {{ __('add') }}
                </template>
                {{ __('product') }}
            </h3>
            <!-- Form layout: remembered in this browser until the admin changes it (first time: single page) -->
            <div class="pf-layout-switch ms-auto me-2" role="radiogroup" :aria-label="tr('form_layout', 'Form layout')">
                <button v-for="o in pfLayouts" :key="o.value" type="button" role="radio" :aria-checked="pfLayout === o.value ? 'true' : 'false'"
                    :class="{ on: pfLayout === o.value }" @click="pfSetLayout(o.value)">
                    <i :class="o.icon" aria-hidden="true"></i>{{ o.label }}
                </button>
            </div>
            <nav :aria-label="__('breadcrumb')">
                <ol class="breadcrumb mb-0">
                    <!-- Conditionally render breadcrumb item based on the current route -->
                    <li class="breadcrumb-item" v-if="isSellerRoute">
                        <router-link to="/seller/dashboard">{{ __('dashboard') }}</router-link>
                    </li>
                    <li class="breadcrumb-item" v-else>
                        <router-link to="/dashboard">{{ __('dashboard') }}</router-link>
                    </li>
                    <!-- Conditionally render breadcrumb item based on the current route -->
                    <li class="breadcrumb-item" v-if="isSellerRoute">
                        <router-link to="/seller/manage_products">{{ __('manage_products') }}</router-link>
                    </li>
                    <li class="breadcrumb-item" v-else>
                        <router-link to="/manage_products">{{ __('manage_products') }}</router-link>
                    </li>

                    <li class="breadcrumb-item active" aria-current="page">
                        <template v-if="clone">
                            {{ __('clone') }}
                        </template>
                        <template v-else-if="id">
                            {{ __('edit') }}
                        </template>
                        <template v-else>
                            {{ __('add') }}
                        </template>
                        {{ __('product') }}
                    </li>
                </ol>
            </nav>
        </div>

            <div class="row pf-shell" :class="'pf-layout-' + pfLayout">
                <!-- Single page: section list that follows the scroll -->
                <div v-if="pfLayout === 'page'" class="col-xl-2 d-none d-xl-block">
                    <nav class="pf-nav" :aria-label="tr('form_sections', 'Form sections')">
                        <a v-for="st in pfSteps" :key="st.key" :href="'#pf-' + st.key" class="pf-nav-link" :class="{ active: pfActive === st.key, done: pfStepDone(st.key) }"
                            @click.prevent="pfScrollTo(st.key)">
                            <span class="pf-dot" aria-hidden="true"></span>{{ st.title }}
                        </a>
                    </nav>
                </div>
                <div class="col-12 order-md-1 order-last" :class="pfLayout === 'page' ? 'col-xl-10' : ''" id="mymodal">
                    <!-- Stepper: one section at a time -->
                    <ol v-if="pfLayout === 'stepper'" class="pf-stepper" :aria-label="tr('steps', 'Steps')">
                        <li v-for="(st, i) in pfSteps" :key="st.key">
                            <button type="button" :disabled="i > pfSeen" :aria-current="i === pfStep ? 'step' : 'false'"
                                :class="{ cur: i === pfStep, done: i !== pfStep && i <= pfSeen && pfStepDone(st.key) }" @click="pfGo(i)">
                                <span class="pf-num">{{ i + 1 }}</span><span class="pf-lbl">{{ st.title }}</span>
                            </button>
                        </li>
                    </ol>
                    <!-- New product: the unsaved draft from an earlier visit was put back (kept 7 days) -->
                    <div v-if="draftRestoredAt" class="pf-draft-note" role="status">
                        <i class="bi bi-clock-history" aria-hidden="true"></i>
                        <span class="pf-draft-note__text">{{ tr('draft_restored', 'Draft restored') }} · {{ draftRestoredText }}</span>
                        <button type="button" class="btn btn-sm pf-draft-note__discard" @click="discardDraft">{{ __('discard', 'Discard') }}</button>
                    </div>
                    <!-- Seller: approval state of this product (waiting / rejected with the admin's reason + resubmit) -->
                    <product-approval-banner v-if="isSellerRole && id && !clone" :product-id="id" :status="approvalStatus" seller
                        @resubmitted="v => { approvalStatus = v; }" />
                    <form ref="my-form" @submit.prevent="saveRecord" @keydown.enter="$event.preventDefault()">
                        <!-- Step 1: seller and category belong together: the seller decides which categories can be picked,
                             the category decides the attributes for variants. -->
                        <div class="card pf-section" id="pf-source" v-if="languages.length > 0 && languages[activeLanguageTab] && languages[activeLanguageTab].is_default" v-show="pfShows('source')">
                            <div class="card-header">
                                <h4>{{ isSellerRole ? __('category') : tr('seller_and_category', 'Seller & category') }}</h4>
                                <p class="pf-section-sub">{{ isSellerRole ? tr('category_step_hint', 'The category decides which attributes you can use for variants.') : tr('seller_category_step_hint', 'Choose the seller first: the category list shows that seller\'s categories, and the category decides the attributes for variants.') }}</p>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                                        <template v-if="isSellerRole">
                                        <input type="hidden" v-model="seller_id" required>   
                                    </template>
                                    <template v-else>
                                        <div class="col-md-6">
                                            <div class="form-group mb-3">
                                                <label class="control-label" for="seller_id">{{
                                                    __('seller') }} <i class="text-danger">*</i></label>
                                                <AppSelect id="seller_id" v-model="seller_id" :allow-empty="false"
                                                    :placeholder="__('select_seller')"
                                                    :options="(translatedSellers || []).map(s => ({ id: s.id, name: s.name }))"
                                                    @change="getSellerCategories(); getSeller()" />
                                            </div>
                                        </div>
                                    </template>
                                    <!-- Row: Category, Product type, Product status -->
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <div class="pf-label-row">
                                                <label class="mb-0">{{ __('category') }} <i class="text-danger">*</i></label>
                                                <!-- Add a category / attribute without leaving the form; the lists refresh in place -->
                                                <div class="pf-quick-add">
                                                    <button type="button" class="pf-chip" v-if="canAddCategory" :disabled="!seller_id"
                                                        @click="openCategoryModal" v-b-tooltip.hover
                                                        :title="seller_id ? tr('add_category_here', 'Create a category and select it') : tr('select_seller_first', 'Select a seller first')">
                                                        <i class="fa fa-plus" aria-hidden="true"></i> {{ __('category') }}
                                                    </button>
                                                    <button type="button" class="pf-chip" v-if="$can('attributes')" :disabled="!category_id"
                                                        @click="openAttributeModal(null)" v-b-tooltip.hover
                                                        :title="category_id ? tr('add_attribute_here', 'Create an attribute for this category') : tr('select_category_first', 'Select a category first')">
                                                        <i class="fa fa-plus" aria-hidden="true"></i> {{ tr('attribute', 'Attribute') }}
                                                    </button>
                                                </div>
                                            </div>
                                            <!-- Category tree from the server; parents with children stay disabled (pick the last level). -->
                                            <AppSelect v-model="category_id" :options="categoryOptionsArray" label-key="text"
                                                :allow-empty="false"
                                                :disabled="!seller_id && !isSellerRole"
                                                :placeholder="__('select_category')">
                                                <template #option="{ option }">
                                                    <span class="cat-tree">
                                                        <span v-for="(guide, g) in option.guides" :key="g" class="cat-tree__guide" :class="'is-' + guide" aria-hidden="true"></span>
                                                        <span class="cat-tree__name" :class="{ 'is-parent': option.isParent }">{{ option.text }}</span>
                                                    </span>
                                                </template>
                                            </AppSelect>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card pf-section" id="pf-basics" v-show="pfShows('basics')">
                            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <h4><template v-if="clone">{{ __('clone') }}</template><template v-else-if="id">{{
                                    __('edit') }}</template><template v-else>{{ __('add') }}</template> {{
                                            __('product') }}</h4>
                                <span class="product-form-header-action">
                                    <template v-if="isSellerRole">
                                        <router-link to="/seller/manage_products" class="btn btn-sm btn-outline-secondary"
                                            v-b-tooltip.hover :title="__('manage_products', 'Manage Products')">{{ __('manage_products')
                                            }}</router-link>
                                    </template>
                                    <template v-else>
                                        <router-link to="/manage_products" class="btn btn-sm btn-outline-secondary" v-b-tooltip.hover
                                            :title="__('manage_products', 'Manage Products')">{{ __('manage_products') }}</router-link>
                                    </template>
                                </span>
                            </div>
                            <div class="card-body">
                                <!-- Language Tabs -->
                                <div class="mb-3 product-lang-tabs" v-if="languages.length > 0">
                                    <b-tabs v-model:index="activeLanguageTab" content-class="mt-3">
                                        <b-tab v-for="language in languages" :key="language.id" :title="language.name"
                                            lazy>
                                            <template #title>
                                                <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                                    {{ language.name }}
                                                </span>
                                            </template>

                                            <!-- Translate buttons -->
                                            <div class="mb-3 d-flex flex-wrap align-items-center gap-2 product-translate-actions" v-if="language.is_default && languages.length > 1">
                                                <b-button size="sm" variant="outline-primary"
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

                                                <div v-if="translateSuccessMessage"
                                                    class="text-success small w-100 font-weight-bold">
                                                    {{ translateSuccessMessage }}
                                                </div>
                                            </div>
                                            <!-- Translate buttons END -->

                                            <div v-if="translations[language.id]">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <div class="form-group mb-3">
                                                            <label>{{ __('product_name') }} <i class="text-danger"
                                                                    v-if="language.is_default">*</i></label>
                                                            <input type="text" class="form-control"
                                                                :placeholder="__('enter_product_name')"
                                                                v-model="translations[language.id].name"
                                                                :required="language.is_default ? true : undefined"
                                                                @input="handleDefaultLanguageInput('name', language)">
                                                        </div>
                                                    </div>

                                                    <template v-if="language.is_default">
                                                        <div class="col-md-6">
                                                            <div class="form-group mb-3">
                                                                <label>{{ __('slug') }} <i class="text-danger">*</i></label>
                                                                <input type="text" class="form-control"
                                                                    :placeholder="__('enter_product_slug')" v-model="slug"
                                                                    readonly>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <div class="form-group mb-3">
                                                                <label for="tax_id">{{ __('tax_category') }}</label>
                                                                <AppSelect id="tax_id" v-model="tax_id" :allow-empty="false"
                                                                    :options="[{ id: '0', name: __('select_tax_category') }, ...(translatedTaxes || []).map(t => ({ id: t.id, name: t.title }))]" />
                                                            </div>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <div class="form-group mb-3">
                                                                <label for="brands">{{ __('brands') }}</label>
                                                                <!-- brand stays an object (saved as brand.id); the dropdown works on ids -->
                                                                <AppSelect id="brands" :model-value="brand ? brand.id : ''"
                                                                    @update:model-value="v => brand = (translatedBrands || []).find(b => String(b.id) === String(v)) || null"
                                                                    :options="translatedBrands || []"
                                                                    :placeholder="__('select_and_search_brands')">
                                                                    <template #singleLabel="props">
                                                                        <span class="option__desc">
                                                                            <span class="option__title">{{
                                                                                props.option.name }}</span>
                                                                        </span>
                                                                    </template>
                                                                    <template #option="props">
                                                                        <div class="option__desc">
                                                                            <span class="option__small">
                                                                                <img style="height: 25px; "
                                                                                    class="option__image"
                                                                                    :src="props.option.image_url"
                                                                                    :alt="__('brand_logo', 'Brand Logo')">
                                                                            </span>
                                                                            <span class="option__title">{{
                                                                                props.option.name }}</span>
                                                                        </div>
                                                                    </template>
                                                                </AppSelect>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-12" v-if="isFoodDeliveryModule && addonGroupOptions.length">
                                                            <div class="form-group mb-3">
                                                                <label for="addon_groups">{{ __('addons', 'Addons') }}</label>
                                                                <!-- selectedAddonGroups stays a list of group objects; the dropdown works on ids -->
                                                                <AppSelect id="addon_groups" multiple
                                                                    :model-value="(selectedAddonGroups || []).map(g => g.id)"
                                                                    @update:model-value="ids => selectedAddonGroups = (addonGroupOptions || []).filter(g => (ids || []).map(String).includes(String(g.id)))"
                                                                    :options="addonGroupOptions || []"
                                                                    :placeholder="__('select_addons', 'Select addon groups')" />
                                                            </div>
                                                        </div>
                                                    </template>

                                                    <!-- Translatable Fields: Tags (shown in all language tabs) -->
                                                    <div class="col-md-12">
                                                        <div class="form-group mb-3">
                                                            <label for="tags">{{ __('tags') }} (
                                                                {{
                                                                    __('these_tags_help_you_in_search_result') }} )</label>
                                                            <!-- Pick existing tags or type a new one and press Enter (same values as before: ids / new text) -->
                                                            <AppSelect
                                                                :key="'tags_' + language.id + '_' + activeLanguageTab"
                                                                multiple taggable label-key="text"
                                                                :model-value="(language.is_default ? tag_ids : (tagIdsByLanguage[language.id] || [])) || []"
                                                                @update:model-value="handleTagInput(language.id, $event)"
                                                                :options="tagsOptions"
                                                                :placeholder="__('enter_product_tag')" />
                                                        </div>
                                                    </div>

                                                    <!-- Translatable Fields: Description (shown in all language tabs) -->
                                                    <div class="col-md-12">
                                                        <div class="form-group mb-3">
                                                            <label class="mb-2 d-block">{{ __('description') }} <i class="text-danger" v-if="language.is_default">*</i></label>
                                                            <!-- Write with AI (default language): description, empty SEO fields and tags; Translate fills the other languages -->
                                                            <ai-writer-box v-if="language.is_default"
                                                                :url="$apiUrl + (isSellerRole ? '/seller/products/ai_write' : '/products/ai_write')"
                                                                seller-feature="product" instruction-key="notes" :payload="() => aiProductPayload(language)"
                                                                :label="__('ai_write_product', 'Write description, SEO and tags with AI')"
                                                                :prompt-label="__('ai_product_notes', 'Facts and keywords to use (optional)')"
                                                                :placeholder="__('custom_prompt_placeholder_example')"
                                                                @result="(d, note) => onAiProduct(language, d, note)" />
                                                            <rich-editor :placeholder="__('enter_product_description')"
                                                                v-model="translations[language.id].description"
                                                                @update:model-value="handleDefaultLanguageInput('description', language)" />
                                                        </div>
                                                    </div>

                                                    <!-- Translatable Fields: Manufacturer (shown in other language tabs only, not in default) -->
                                                    <div class="col-md-6" v-if="!language.is_default">
                                                        <div class="form-group mb-3">
                                                            <label>{{ __('manufacturer') }}</label>
                                                            <input type="text" class="form-control"
                                                                :placeholder="__('enter_manufacturer')"
                                                                v-model="translations[language.id].manufacturer">
                                                        </div>
                                                    </div>

                                                </div>
                                            </div>
                                        </b-tab>
                                    </b-tabs>
                                </div>

                                <!-- Loading state for languages -->
                                <skeleton-form v-else-if="isLoadingLanguages" :fields="2" :columns="1" class="p-3"></skeleton-form>
                            </div>
                        </div>

                        <!-- Non-translatable Fields: Only show in default language tab -->
                        <div class="card pf-section" id="pf-settings" v-show="pfShows('settings')"
                            v-if="languages.length > 0 && languages[activeLanguageTab] && languages[activeLanguageTab].is_default">
                            <div class="card-header">
                                <h4>{{ __('product_settings') }}</h4>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                                        <template v-if="isSellerRole">
                                            <input type="hidden" v-model="is_approved">
                                        </template>
                                        <template v-else>
                                            <div class="form-group mb-3">
                                                <label>{{ __('product_status') }}</label><br>
                                                <div id="status" class="btn-group btn-group-toggle segmented-toggle product-status-toggle">
                                                    <label class="btn" :class="is_approved == 1 ? 'btn-success' : 'btn-outline-secondary'" data-toggle-class="btn-primary"
                                                        data-toggle-passive-class="btn-default">
                                                        <input type="radio" v-model="is_approved" value="1"> {{
                                                            __('approved') }}
                                                    </label>
                                                    <label class="btn" :class="is_approved == 0 ? 'btn-danger' : 'btn-outline-secondary'" data-toggle-class="btn-danger"
                                                        data-toggle-passive-class="btn-default">
                                                        <input type="radio" v-model="is_approved" value="0">
                                                        {{ __('not_approved') }}
                                                    </label>
                                                    <!-- Rejected (2) is set from Approve Requests; shown here so the state is visible and can be changed -->
                                                    <label v-if="is_approved == 2" class="btn btn-danger">
                                                        <input type="radio" v-model="is_approved" value="2">
                                                        {{ __('rejected', 'Rejected') }}
                                                    </label>
                                                </div>
                                            </div>
                                        </template>
                                    </div>

                                    <!-- Row: Manufacturer, Made in -->
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="manufacturer">{{ __('manufacturer') }} </label>
                                            <input type="text" id="manufacturer" class="form-control" v-model="manufacturer"
                                                :placeholder="__('enter_manufacturer')">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="made_in">{{ __('made_in') }}</label>
                                            <!-- made_in stays a country object (saved as made_in.id); the dropdown works on names -->
                                            <AppSelect id="made_in" :model-value="made_in ? made_in.name : ''"
                                                @update:model-value="n => made_in = (countries || []).find(c => c.name === n) || null"
                                                :options="countries || []" track-by="name"
                                                :placeholder="__('select_and_search_country_name')">
                                                <template #singleLabel="props">
                                                    <span class="option__desc">
                                                        <span class="option__title">{{ props.option.name }}</span>
                                                    </span>
                                                </template>
                                                <template #option="props">
                                                    <div class="option__desc">

                                                        <span class="option__title">{{ props.option.name }}</span>
                                                        <span class="option__small">[{{ props.option.code }}]</span>
                                                    </div>
                                                </template>
                                            </AppSelect>

                                        </div>
                                    </div>


                                    <!-- Row: Barcode, Total allowed quantity -->
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="barcode">{{ __('barcode') }}</label>
                                            <input type="text" id="barcode" class="form-control" :placeholder="__('barcode')"
                                                v-model="barcode" @input="validateBarcode">
                                            <p class="small text-danger mt-1 mb-0" v-if="validationBarcodeMessage">{{
                                                validationBarcodeMessage }}</p>
                                            <p class="small text-success mt-1 mb-0" v-else-if="isBarcodeValid">{{ __('barcode_is_valid', 'Barcode is valid!') }}
                                            </p>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="max_allowed_quantity">{{ __('total_allowed_quantity') }} ({{ __('keep_blank_if_no_such_limit')
                                                }}) </label>
                                            <input type="number" id="max_allowed_quantity" min="0" class="form-control"
                                                v-model="max_allowed_quantity">
                                        </div>
                                    </div>

                                    <!-- Row: Is returnable, Is cancelable, Is COD allowed -->
                                    <div class="col-md-6 col-xl-4">
                                        <div class="form-group mb-3 d-flex flex-wrap align-items-start gap-2">
                                            <div>
                                                <label>{{ __('is_returnable') }}</label><br>
                                                <b-form-radio-group v-model="return_status" :options="[
                                                    { text: __('no'), 'value': 0 },
                                                    { text: __('yes'), 'value': 1 },
                                                ]" buttons button-variant="outline-primary" required></b-form-radio-group>
                                            </div>
                                            <div v-if="return_status == 1" class="ms-2">
                                                <label for="return_day">{{ __('max_return_days') }}</label>
                                                <input type="number" step="any" :min="return_status == 1 ? 1 : 0"
                                                    :required="return_status == 1 ? true : undefined" id="return_day"
                                                    class="form-control" :placeholder="__('number_of_days_to_return')"
                                                    v-model="return_days">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-4">
                                        <div class="form-group mb-3 d-flex flex-wrap align-items-start gap-2">
                                            <div>
                                                <label>{{ __('is_cancelable') }}</label><br>
                                                <b-form-radio-group v-model="cancelable_status" :options="[
                                                    { text: __('no'), 'value': 0 },
                                                    { text: __('yes'), 'value': 1 },
                                                ]" buttons button-variant="outline-primary"></b-form-radio-group>
                                            </div>
                                            <div v-if="cancelable_status === 1" class="ms-2">
                                                <label for="till_status">{{ __('till_which_status') }} <i
                                                    class="text-danger">*</i></label>
                                                <AppSelect id="till_status" v-model="till_status" :allow-empty="false"
                                                    :placeholder="__('select_order_status')"
                                                    :options="(order_status || []).map(st => ({ id: st.id, name: getStatusDisplayName(st) }))" />
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-4">
                                        <div class="form-group mb-3">
                                            <label>{{ __('is_cod_allowed') }}</label><br>
                                            <b-form-radio-group v-model="cod_allowed_status" :options="[
                                                { text: __('no'), 'value': 0 },
                                                { text: __('yes'), 'value': 1 },
                                            ]" buttons button-variant="outline-primary"></b-form-radio-group>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-xl-4" v-if="isPharmacyModule">
                                        <div class="form-group mb-3">
                                            <label>{{ __('require_prescription') }}</label><br>
                                            <b-form-radio-group v-model="require_prescription" :options="[
                                                { text: __('no'), 'value': 0 },
                                                { text: __('yes'), 'value': 1 },
                                            ]" buttons button-variant="outline-primary"></b-form-radio-group>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Product Variants: Only show in default language tab -->
                        <div class="card pf-section" id="pf-variants" v-show="pfShows('variants')"
                            v-if="languages.length > 0 && languages[activeLanguageTab] && languages[activeLanguageTab].is_default">
                            <div class="card-header">
                                <h4>{{ __('product_variants') }}</h4>
                            </div>
                            <div class="card-body product-variants-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label class="control-label">{{ __('stock_limit') }} <i
                                                    class="text-danger">*</i></label><br>
                                            <b-form-radio-group v-model="is_unlimited_stock" :options="[
                                                { text: __('limited'), 'value': 0 },
                                                { text: __('unlimited'), 'value': 1 },
                                            ]" buttons button-variant="outline-primary"></b-form-radio-group>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label>{{ __('images') }}</label><br>
                                        <b-form-radio-group v-model="image_mode" :options="[
                                            { text: __('global_images'), 'value': 'global' },
                                            { text: __('variant_wise_images'), 'value': 'variant' },
                                        ]" buttons button-variant="outline-primary"></b-form-radio-group>
                                    </div>
                                    </div>
                                </div>

                                <div class="row" v-if="image_mode === 'global'">
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label>{{ __('main_image') }} <i
                                                    class="text-danger">*</i></label>
                                            <file-drop-zone name="image" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp"
                                                data-crop-square="350-550" :max-size="2" @change="fileImage" @error="onMainImageError">
                                                <template v-if="main_image_name == ''">
                                                    <i class="fa fa-cloud-upload-alt fa-2x d-block mb-1" aria-hidden="true"></i>
                                                    <span>{{ __('drop_files_here_or_click_to_upload') }}</span>
                                                </template>
                                                <template v-else>
                                                    <span class="file-drop-zone__name">{{ __('selected_file_name') }} {{ main_image_name }}</span>
                                                </template>
                                            </file-drop-zone>
                                            <span class="text text-primary">{{ __('please_choose_square_image_of_larger_than_350px_350px_and_smaller_than_550px_550px') }}</span>
                                            <p v-if="mainImageerror" class="error">{{ mainImageerror
                                                }}</p>

                                            <div class="row" v-if="main_image_path">
                                                <div class="col-md-4">
                                                    <img class="custom-image" :src="main_image_path"
                                                        :title="__('main_image', 'Main Image')" :alt="__('main_image', 'Main Image')" />
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="other_images">{{
                                                __('other_images_of_the_product') }}</label>

                                            <file-drop-zone id="other_images" name="other_images[]" accept="image/*" multiple data-crop-square="350-550"
                                                @change="otherImage">
                                                <template v-if="images.length === 0">
                                                    <i class="fa fa-cloud-upload-alt fa-2x d-block mb-1" aria-hidden="true"></i>
                                                    <span>{{ __('drop_files_here_or_click_to_upload') }}</span>
                                                </template>
                                                <template v-else-if="images.length === 1">
                                                    <span class="file-drop-zone__name">{{ __('selected_file_name') }} {{ images[0].name }}</span>
                                                </template>
                                                <template v-else>
                                                    <span class="d-block">{{ __('count_files_selected', { count: images.length }) }}</span>
                                                    <span class="file-drop-zone__name"><small v-for="image in images">{{ image.name }}, </small></span>
                                                </template>
                                            </file-drop-zone>
                                            <span class="text text-primary">{{ __('please_choose_square_image_of_larger_than_350px_350px_and_smaller_than_550px_550px') }} *</span>
                                            <p v-if="otherImageerror" class="error">{{
                                                otherImageerror }}</p>

                                            <div v-if="images && images.length !== 0">
                                                <h6 class="mt-3">{{ __('selected_other_image_list', 'Selected other image list.') }}</h6>
                                                <div class="d-flex flex-wrap variant-image-preview-list">
                                                    <div class="image-container variant-image-preview-item"
                                                        v-for="(image, index) in images" :key="image.url">
                                                        <img class="img-thumbnail custom-image"
                                                            :src="image.url"
                                                            :title="__('selected_other_image', 'Selected Other Image')"
                                                            :alt="__('selected_other_image', 'Selected Other Image')" />
                                                        <button type="button"
                                                            @click="removeOtherImage(images.indexOf(image))"
                                                            class="btn-remove" :title="__('remove', 'Remove')" :aria-label="__('remove', 'Remove')"><i class="fa fa-times"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                            <product-videos-field ref="productVideos" :product-id="clone ? null : (id || null)" class="mt-3" />

                                            <div v-if="other_images && other_images.length !== 0">
                                                <h6 class="mt-3">{{ __('uploaded_other_image_list', 'Uploaded other image list.') }}</h6>
                                                <draggable v-model="other_images" tag="div" class="d-flex flex-wrap variant-image-preview-list"
                                                    :animation="150" item-key="id">
                                                    <template #item="{ element: image, index }">
                                                        <div class="image-container variant-image-preview-item">
                                                        <img class="img-thumbnail custom-image"
                                                            :src="$storageUrl + image.image"
                                                            :title="__('other_image', 'Other Image')" :alt="__('other_image', 'Other Image')" />
                                                        <button type="button"
                                                            @click="deleteImage(index, image.id, true)"
                                                            class="btn-remove" :title="__('remove', 'Remove')" :aria-label="__('remove', 'Remove')"><i class="fa fa-times"></i>
                                                        </button>
                                                        </div>
                                                    </template>
                                                </draggable>
                                            </div>

                                        </div>
                                    </div>
                                </div>

                                <div v-if="attributeOptions.length === 0 && !isLoadingAttributes">
                                    <p class="text-danger mb-2">
                                        {{ category_id ? __('no_attributes_for_this_category') : __('please_select_category_first') }}
                                    </p>
                                </div>

                                <!-- Variant matrix: pick attribute values, generate every combination -->
                                <div class="product-form-subsection" v-if="attributeOptions.length">
                                    <h5 class="mb-1">{{ __('variant_matrix') }}</h5>
                                    <p class="text-muted mb-3">{{ __('select_one_or_more_values_for_each_attribute_every_combination_becomes_a_variant') }}</p>

                                    <div v-for="attribute in attributeOptions" :key="attribute.id" class="mb-3">
                                        <div class="pf-attr-head">
                                            <label class="fw-bold mb-0">{{ attribute.name }}</label>
                                            <button type="button" class="pf-attr-edit" v-if="canEditAttribute(attribute)"
                                                @click="openAttributeModal(attribute)" v-b-tooltip.hover
                                                :title="tr('edit_attribute', 'Edit attribute')" :aria-label="tr('edit_attribute', 'Edit attribute')">
                                                <i class="fas fa-pen" aria-hidden="true"></i>
                                            </button>
                                        </div>

                                        <!-- Colour type: circular swatches -->
                                        <template v-if="attribute.type === 'color'">
                                            <span v-for="value in attribute.values" :key="value.id"
                                                @click="toggleAttributeValueChecked(attribute.id, value.id)"
                                                v-b-tooltip.hover :title="value.value"
                                                class="d-inline-block rounded-circle me-2 mb-1"
                                                :style="{
                                                    background: value.color_code || 'var(--theme-neutral-300)',
                                                    width: '32px', height: '32px', cursor: 'pointer',
                                                    border: isAttributeValueChecked(attribute.id, value.id) ? '3px solid var(--theme-primary-500)' : '1px solid var(--theme-neutral-300)'
                                                }"></span>
                                        </template>

                                        <!-- Image type: thumbnail swatches -->
                                        <template v-else-if="attribute.type === 'image'">
                                            <span v-for="value in attribute.values" :key="value.id"
                                                @click="toggleAttributeValueChecked(attribute.id, value.id)"
                                                v-b-tooltip.hover :title="value.value"
                                                class="d-inline-block me-2 mb-1"
                                                :style="{ cursor: 'pointer', border: isAttributeValueChecked(attribute.id, value.id) ? '3px solid var(--theme-primary-500)' : '1px solid var(--theme-neutral-300)' }">
                                                <img v-if="value.image_url" :src="value.image_url" style="width: 40px; height: 40px; object-fit: cover; display: block;">
                                                <span v-else style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; font-size: 10px;">{{ value.value }}</span>
                                            </span>
                                        </template>

                                        <!-- Text type: current button checkboxes.
                                             Keyed with checkboxRenderKey so we can force a remount when a
                                             toggle is cancelled (see toggleAttributeValueChecked) - bootstrap-vue's
                                             button-style checkbox keeps its own internal pressed state and only
                                             re-syncs from :checked when that prop's value actually changes, so a
                                             cancelled toggle (prop stays the same) would otherwise leave the
                                             button showing the native click's visual state instead of the real one. -->
                                        <div v-else class="pf-value-chips">
                                            <b-form-checkbox v-for="value in attribute.values"
                                                :key="value.id + '_' + (checkboxRenderKey[attribute.id + '_' + value.id] || 0)"
                                                :checked="isAttributeValueChecked(attribute.id, value.id)"
                                                @change="toggleAttributeValueChecked(attribute.id, value.id)"
                                                button button-variant="outline-primary" class="mb-1 me-1">
                                                <i v-if="isAttributeValueChecked(attribute.id, value.id)" class="fa fa-check pf-value-chip__tick" aria-hidden="true"></i>{{ value.value }}<template v-if="value.short_code"> ({{ value.short_code }})</template>
                                            </b-form-checkbox>
                                        </div>
                                    </div>

                                    <div class="pf-gen-bar">
                                        <span class="pf-gen-bar__count">{{ __('total_variants_to_be_generated') }}: <strong>{{ matrixVariantCount }}</strong></span>
                                        <!-- All possible combinations. Ticked values make their own variants without it. -->
                                        <button type="button" class="btn btn-primary btn-sm pf-gen-bar__btn" :disabled="attributeOptions.length === 0"
                                            :key="variantCombosCount > 0 ? 'gen-selected' : 'gen-all'"
                                            v-b-tooltip.hover :title="__('select_every_value_of_every_attribute')"
                                            @click="generateAllVariants">
                                            <i class="fa fa-bolt"></i> {{ __('generate_all_variants') }}
                                        </button>
                                    </div>
                                </div>

                                <!-- Chip list: one chip per generated variant, click to edit its fields below.
                                     Legacy variants saved before the attribute system (no attribute_value_id)
                                     still get a chip - "unmapped" - so they stay editable/recoverable. -->
                                <div class="mb-3 product-form-subsection" v-if="hasEditableVariants">
                                    <h5 class="mb-2">{{ __('product_variants') }}</h5>
                                    <button type="button" v-for="(input, k) in inputs" :key="k"
                                        class="btn btn-sm me-1 mb-1"
                                        :class="[k === activeVariantIndex ? 'btn-primary' : 'btn-outline-secondary', (!input.attribute_value_id || input.orphan_combo) ? 'border-warning' : '']"
                                        @click="selectVariant(k)">
                                        <i v-if="input.orphan_combo" class="fa fa-exclamation-triangle text-warning me-1"
                                            v-b-tooltip.hover :title="__('variant_combo_incomplete_warning')"></i>
                                        #{{ k + 1 }} — {{ input.label || (input.id ? __('unmapped') : input.attribute_value_id) }}
                                        <i class="fa fa-times ms-1" @click.stop="remove(k)"></i>
                                    </button>
                                </div>

                                <div id="packate_div" class="list-group-item product-variant-panel" v-for="(input, k) in inputs" :key="k"
                                    v-show="k === activeVariantIndex && (input.attribute_value_id || input.id)">
                                    <div class="row">
                                        <div class="col-md-12 mb-2" v-if="input.label">
                                            <strong>{{ input.label }}</strong>
                                        </div>

                                        <div class="col-md-12 mb-2" v-if="input.orphan_combo">
                                            <p class="text-warning mb-1">{{ __('variant_combo_incomplete_warning') }}</p>
                                        </div>

                                        <div class="col-md-12 mb-2" v-if="!input.attribute_value_id && input.id">
                                            <p class="text-warning mb-1">{{ __('legacy_variant_no_attribute_assigned') }}</p>
                                            <AppSelect model-value="" :placeholder="__('select_attribute_value')"
                                                :options="(attributeOptions || []).flatMap(a => (a.values || []).map(v => ({ id: v.id, name: a.name + ': ' + v.value + (v.short_code ? ' (' + v.short_code + ')' : '') })))"
                                                @change="v => assignLegacyAttributeValue(k, v)" />
                                        </div>

                                        <div class="col-md-6 col-xl-4">
                                            <div class="form-group mb-3">
                                                <label>{{ __('price') }} ( {{ $currency }} ) <i
                                                        class="text-danger">*</i></label>
                                                <input type="number" min="0" step="any" class="form-control"
                                                    placeholder="0.00" v-model="input.packet_price" required
                                                    @input="input.discounted_price !== null && input.discounted_price !== '' && validateDiscountedPrice(input)">
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-xl-4">
                                            <div class="form-group mb-3">
                                                <label>{{ __('purchase_price') }} ( {{ $currency }} )
                                                    <i class="fa fa-info-circle text-muted" v-b-tooltip.hover
                                                        :title="__('field_used_to_calculate_in_report', 'This field is used to calculate in your report')"></i>
                                                </label>
                                                <input type="number" min="0" step="any" class="form-control"
                                                    placeholder="0.00" v-model="input.packet_purchase_price">
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-xl-4">
                                            <div class="form-group mb-3">
                                                <label>{{ __('discounted_price') }} ( {{ $currency }} )</label>
                                                <input type="number" min="0" step="any" class="form-control"
                                                    placeholder="0.00" v-model="input.discounted_price"
                                                    :class="{ 'is-invalid': input.validationErrorDiscountedPrice }"
                                                    :aria-invalid="input.validationErrorDiscountedPrice ? 'true' : 'false'"
                                                    @input="validateDiscountedPrice(input)">
                                                <span v-if="input.validationErrorDiscountedPrice" class="invalid-feedback d-block">{{
                                                    input.validationErrorDiscountedPrice }}</span>
                                                <!-- Seller: discount % and what reaches the seller after commission (estimate) -->
                                                <div v-else-if="variantEarnings(input)" class="pf-earn" aria-live="polite">
                                                    <span v-if="variantEarnings(input).discount > 0" class="pf-earn__off">{{ variantEarnings(input).discount }}% {{ __('off', 'off') }}</span>
                                                    <span class="pf-earn__text">{{ __('you_receive_approx', 'You receive ≈') }} <strong>{{ $currency }}{{ $money(variantEarnings(input).receive) }}</strong>
                                                        {{ __('after_commission', 'after :rate% commission').replace(':rate', variantEarnings(input).rate) }}<template v-if="!variantEarnings(input).exact"> ({{ __('approx', 'approx') }})</template></span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-xl-4" v-if="is_unlimited_stock != 1">
                                            <div class="form-group mb-3">
                                                <label>{{ __('stock') }} <i class="text-danger">*</i></label>
                                                <input type="number" step="any" min="0" class="form-control"
                                                    placeholder="0" name="packate_stock[]" v-model="input.packet_stock">
                                            </div>
                                        </div>
                                        <div class="col-md-6 col-xl-4">
                                            <div class="form-group mb-3">
                                                <label>{{ __('status') }} <i class="text-danger">*</i></label>
                                                <AppSelect v-model="input.packet_status" :allow-empty="false" :placeholder="__('select_status')"
                                                    :options="[{ id: '1', name: __('available') }, { id: '0', name: __('sold_out') }]" />
                                            </div>
                                        </div>
                                        <div class="col-md-12 mb-3 variant-videos" v-if="image_mode === 'variant' && (input.attribute_value_id || input.id)">
                                            <product-videos-field :ref="'variantVideos_' + k" :key="videoBox(input).key" :queue="videoBox(input).pending"
                                                :product-id="!clone && id && input.id ? id : null" :variant-id="input.id || 0" :active="k === activeVariantIndex" />
                                        </div>
                                        <div class="col-md-12 variant-images" v-if="image_mode === 'variant'">
                                            <div class="form-group">
                                                <label>{{ __('variant_images') }}</label>
                                                <file-drop-zone :ref="'packet_variant_images_' + k" accept=".jpg,.jpeg,.png,.gif" data-crop-square="350-550"
                                                    :max-size="5" multiple @change="variantImagesChanges(k, $event)">
                                                    <i class="fa fa-cloud-upload-alt fa-2x d-block mb-1" aria-hidden="true"></i>
                                                    <span>{{ __('drop_files_here_or_click_to_upload') }}</span>
                                                </file-drop-zone>

                                                <span class="text text-primary">{{ __('please_choose_square_image_of_larger_than_350px_350px_and_smaller_than_550px_550px') }}</span>
                                                <p v-if="variantImageerror" class="error">{{ variantImageerror }}</p>
                                                <draggable v-model="variantFiles[k]" tag="div"
                                                    class="d-flex flex-wrap variant-image-preview-list"
                                                    v-bind="{ animation: 150 }" item-key="url">
                                                    <template #item="{ element: image, index }">
                                                        <div class="image-container variant-image-preview-item"
    >
                                                            <img class="img-thumbnail custom-image" :src="image.url"
                                                                :title="__('selected_variant_image', 'Selected Variant Image')"
                                                                :alt="__('selected_variant_image', 'Selected Variant Image')" />
                                                            <button type="button"
                                                                @click="removeVariantFile(k, index)"
                                                                class="btn-remove" :title="__('remove', 'Remove')" :aria-label="__('remove', 'Remove')"><i class="fa fa-times"></i>
                                                            </button>
                                                        </div>
                                                    </template>
                                                </draggable>

                                                <draggable v-if="input.images && input.images.length !== 0" v-model="input.images" tag="div"
                                                    class="d-flex flex-wrap variant-image-preview-list" :animation="150" item-key="id">
                                                    <template #item="{ element: image, index }">
                                                        <div class="image-container variant-image-preview-item">
                                                        <img class="img-thumbnail custom-image"
                                                            :src="$storageUrl + image.image" :title="__('variant_image', 'Variant Image')"
                                                            :alt="__('variant_image', 'Variant Image')" />
                                                        <button type="button"
                                                            @click="deleteImage(index, image.id, false, k)"
                                                            class="btn-remove" :title="__('remove', 'Remove')" :aria-label="__('remove', 'Remove')"><i class="fa fa-times"></i>
                                                        </button>
                                                        </div>
                                                    </template>
                                                </draggable>

                                            </div>
                                        </div>

                                    </div>
                                </div>

                            </div>
                        </div>

                        <!-- Custom Fields: Only show in default language tab -->
                        <div class="card pf-section" id="pf-custom" v-show="pfShows('custom')" v-if="translatedCustomFields.length > 0 && languages.length > 0 && languages[activeLanguageTab] && languages[activeLanguageTab].is_default">
                            <div class="card-header">
                                <h4>{{ __('custom_fields') }}
                                    <i class="fa fa-info-circle text-muted" v-b-tooltip.hover
                                        :title="__('these_fields_appear_in_product_specification_only_on_web_and_app_side')"></i>
                                </h4>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="form-group mb-3 col-md-6" v-for="field in translatedCustomFields"
                                        :key="field.id">
                                        <label>{{ field.name }}
                                            <i v-if="field.is_required" class="text-danger">*</i></label>

                                        <textarea v-if="field.type === 'textarea'" class="form-control"
                                            v-model="customFieldValues[field.id]"
                                            :placeholder="field.name"></textarea>

                                        <AppSelect v-else-if="field.type === 'dropdown'"
                                            v-model="customFieldValues[field.id]"
                                            :options="field.options || []" :placeholder="__('select', 'Select')" />

                                        <template v-else-if="field.type === 'file'">
                                            <file-drop-zone compact accept="" @change="handleCustomFieldFile($event, field.id)" />
                                            <a v-if="customFieldExistingFileUrl(field.id)"
                                                :href="customFieldExistingFileUrl(field.id)" target="_blank"
                                                data-preview :data-preview-name="field.name"
                                                class="badge bg-success mt-1"><i class="fa fa-eye"></i> {{ __('view', 'View') }}</a>
                                        </template>

                                        <custom-field-date v-else-if="field.type === 'date'" v-model="customFieldValues[field.id]"
                                            :placeholder="field.name"></custom-field-date>
                                        <input v-else :type="field.type === 'number' ? 'number' : 'text'"
                                            class="form-control" v-model="customFieldValues[field.id]"
                                            :placeholder="field.name">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card pf-section" id="pf-seo" v-show="pfShows('seo')">
                            <div class="card-header">
                                <h4>{{ __('seo_settings') }}</h4>
                            </div>
                            <div class="card-body">
                                <!-- Language Tabs for SEO -->
                                <div class="mb-3 product-lang-tabs" v-if="languages.length > 0">
                                    <b-tabs v-model:index="activeLanguageTab" content-class="mt-3">
                                        <b-tab v-for="language in languages" :key="language.id" :title="language.name"
                                            lazy>
                                            <template #title>
                                                <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                                    {{ language.name }}
                                                </span>
                                            </template>

                                            <div v-if="translations[language.id]">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <div class="form-group mb-3">
                                                            <label>{{ __('meta_title') }} </label>
                                                            <input type="text" class="form-control"
                                                                v-model="translations[language.id].meta_title"
                                                                :placeholder="__('enter_meta_title')"
                                                                @input="handleDefaultLanguageInput('meta_title', language)">
                                                        </div>
                                                        <div class="form-group mb-3">
                                                            <label>{{ __('meta_keywords') }} </label>
                                                            <input type="text" class="form-control"
                                                                v-model="translations[language.id].meta_keywords"
                                                                :placeholder="__('enter_meta_keywords')"
                                                                @input="handleDefaultLanguageInput('meta_keywords', language)">
                                                        </div>
                                                        <div class="form-group mb-3">
                                                            <label>{{ __('schema_markup') }} </label>
                                                            <input type="text" class="form-control"
                                                                v-model="translations[language.id].schema_markup"
                                                                :placeholder="__('enter_schema_markup')"
                                                                @input="handleDefaultLanguageInput('schema_markup', language)">
                                                        </div>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="form-group mb-3">
                                                            <label>{{ __('meta_description') }} </label>
                                                            <textarea type="text" class="form-control"
                                                                v-model="translations[language.id].meta_description"
                                                                :placeholder="__('enter_meta_description')" rows="4"
                                                                @input="handleDefaultLanguageInput('meta_description', language)"></textarea>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </b-tab>
                                    </b-tabs>
                                </div>
                            </div>
                        </div>

                        <!-- Save and Clear: after the last section, on every language tab (the stepper has its own bar) -->
                        <div class="card product-form-actions product-form-actions--page">
                            <!-- Clear empties the form: only for a new / cloned product (an edit would wipe the saved product's values) -->
                            <button v-if="!id || clone" type="button" class="btn btn-outline-secondary" @click="clearForm">{{ __('clear')
                                }}</button>
                            <b-button type="submit" @keydown.enter="saveRecord" variant="primary"
                                :disabled="isLoading"> {{ savingStep || __('save') }}
                                <b-spinner v-if="isLoading" small :label="__('spinning')"></b-spinner>
                            </b-button>
                        </div>

                    </form>

                    <!-- Stepper: back / next, save on the last step -->
                    <div v-if="pfLayout === 'stepper'" class="pf-stepbar">
                        <button type="button" class="btn btn-outline-secondary" :disabled="pfStep === 0" @click="pfGo(pfStep - 1)">
                            <i class="fa fa-arrow-left me-1" aria-hidden="true"></i>{{ __('back', 'Back') }}
                        </button>
                        <div class="pf-stepbar__where">
                            <b>{{ pfCurrent ? pfCurrent.title : '' }}</b>
                            <small>{{ __('step_x_of_y', { current: pfStep + 1, total: pfSteps.length }) }}<template v-if="pfSteps[pfStep + 1]"> · {{ tr('next', 'Next') }}: {{ pfSteps[pfStep + 1].title }}</template></small>
                            <span class="pf-stepbar__bar"><i :style="{ width: Math.round((pfStep + 1) / Math.max(1, pfSteps.length) * 100) + '%' }"></i></span>
                        </div>
                        <button v-if="pfStep < pfSteps.length - 1" type="button" class="btn btn-primary" @click="pfNext">
                            {{ __('next', 'Next') }}<i class="fa fa-arrow-right ms-1" aria-hidden="true"></i>
                        </button>
                        <b-button v-else type="button" variant="primary" :disabled="isLoading" @click="pfSubmit">
                            {{ savingStep || __('save') }} <b-spinner v-if="isLoading" small :label="__('spinning')"></b-spinner>
                        </b-button>
                    </div>
                </div>
            </div>

        <!-- Quick add/edit from the product form (stay on this page; lists refresh without a reload) -->
        <category-edit-modal v-if="categoryModalOpen" inline :assign-seller-id="isSellerRole ? null : seller_id"
            @saved="onCategorySaved" @modalClose="categoryModalOpen = false" />
        <attribute-edit-modal v-if="attributeModal.open" :record="attributeModal.record" :link-category-id="category_id"
            @saved="onAttributeSaved" @modalClose="attributeModal.open = false" />
    </div>
</template>
<script>
// import InputTag from 'vue-input-tag';
import axios from "axios";
import draggable from 'vuedraggable';
import Auth from '../../Auth.js';
import TranslationHelper from '../../mixins/TranslationHelper.js';
import UnsavedChanges from '../../mixins/UnsavedChanges.js';
import PanelContext from '../../mixins/PanelContext';
import { draftStorageKey } from '../../utils/formDraft.js';
import CategoryEditModal from '../Category/Edit.vue';
import AiWriterBox from '../../components/AiWriterBox.vue';
import ProductVideosField from '../../components/ProductVideosField.vue';
import ProductApprovalBanner from '../../components/ProductApprovalBanner.vue';
import AttributeEditModal from './Attributes/Edit.vue';

export default {
    mixins: [TranslationHelper, UnsavedChanges, PanelContext],
    // register the component
    components: { draggable, CategoryEditModal, AttributeEditModal, AiWriterBox, ProductVideosField, ProductApprovalBanner },
    data: function () {
        return {
            // Form layout (single page / stepper), remembered per browser; the first time it is the single page.
            pfLayout: (() => { try { return localStorage.getItem('product_form_layout') === 'stepper' ? 'stepper' : 'page'; } catch (e) { return 'page'; } })(),
            pfStep: 0,
            pfSeen: 0,
            pfActive: 'source',
            pfObserver: null,
            pfTop: 120, // px below the fixed banner + sticky header, measured on mount / resize
            login_user: Auth.user,
            isLoading: false,
            savingStep: '', // shown on the Save button while videos upload after the product is saved
            isGeneratingAI: false, // Track AI content generation state
            cacheTimer: null,
            cachedData: null,
            skipCache: false,

            name: '',
            slug: '',
            seller_id: '',
            tags: [],
            addonGroupOptions: [],
            selectedAddonGroups: [],
            tag_ids: '',
            tagIdsByLanguage: {}, // Store tag IDs for each language
            tagSuggestions: [],
            brand: null,
            tax_id: 0,
            /* Variants are defined by an attribute value. The backend maps this back to the legacy
               packet semantics (measurement / stock_unit_id / type) that the cart and reports read. */
            type: 'attribute',
            attributeOptions: [],
            isLoadingAttributes: false,
            selectedAttributeValues: {},
            checkboxRenderKey: {},
            activeVariantIndex: 0,
            image_mode: 'global',
            suppressCategoryWatch: false,
            category_id: '',
            manufacturer: '',
            made_in: '',
            tag: '',

            return_status: 0,
            return_days: 1,
            cancelable_status: 0,
            till_status: "",
            cod_allowed_status: 0,
            max_allowed_quantity: 0,
            description: '',
            require_products_approval: 0,
            require_prescription: 0,
            is_approved: 1,
            sellerCommission: null, // seller form: { rate, type } from sellers/edit (estimated earnings)
            categoryCommission: null, // { [category_id]: { rate, source } } when the seller is on category-wise commission
            approvalStatus: null, // saved products.is_approved (approval banner); is_approved above is the form value
            status: 1,
            is_unlimited_stock: 0,
            tax_included_in_price: 0,
            pincode_ids_exc: null,

            sellers: null,
            taxes: null,
            brands: [],
            countries: [],

            categories: null,
            order_status: null,

            inputs: [{ 'name': '', 'packet_status': '', 'attribute_value_id': '' }],

            image: null,
            main_image_path: "",
            main_image_name: "",


            other_images: null,
            images: [],
            variantFiles: {},
            id: null,
            record: null,
            clone: false,
            // Quick add/edit modals (category, attribute) opened from this form
            categoryModalOpen: false,
            attributeModal: { open: false, record: null },
            categoryOptions: '<option value="">' + __('select_category') + '</option>',
            deleteImageIds: [],
            loggedUser: Auth.user,
            isBarcodeValid: '',
            input: [],
            mainImageerror: null,
            otherImageerror: null,
            variantImageerror: null,
            barcode: "",
            meta_title: "",
            meta_keywords: "",
            schema_markup: "",
            meta_description: "",
            validationBarcodeMessage: "",
            useCustomPrompt: false,
            customPrompt: '',
            loading: false,
            // Multi-language support
            isLoadingLanguages: false,
            activeLanguageTab: 0,
            translations: {},
            defaultLanguageId: null,
            languages: [],
            currentLanguageId: null,
            activeLanguages: [],
            categories: [], // Store categories data for translation

            // Translate buttons
            translatableFields: ['name', 'description', 'manufacturer', 'meta_title', 'meta_keywords', 'schema_markup', 'meta_description', 'tags'],
            translateSuccessMessage: '',
            loadingEmpty: false,
            loadingOverwrite: false,

            // Cache helpers
            cacheTimer: null,
            cachedData: null,
            skipCache: false,
            draftRestoredAt: null, // time of the draft put back on open (shows the "Draft restored" note)
            ucSettleTimer: null,

            // Custom fields
            customFields: [],
            customFieldValues: {},
            customFieldFiles: {},
            customFieldExistingValues: {},
        }
    },

    computed: {
        pfIsDefaultLang() {
            return this.languages.length > 0 && this.languages[this.activeLanguageTab] && this.languages[this.activeLanguageTab].is_default;
        },
        pfLayouts() {
            return [
                { value: 'page', label: this.tr('single_page', 'Single page'), icon: 'fa fa-file-alt me-1' },
                { value: 'stepper', label: this.tr('stepper', 'Stepper'), icon: 'fa fa-list-ol me-1' },
            ];
        },
        // Sections in form order; another language tab only shows the translatable ones.
        pfSteps() {
            if (this.languages.length && !this.pfIsDefaultLang) {
                return [
                    { key: 'basics', title: this.tr('basics', 'Basics') },
                    { key: 'seo', title: this.__('seo_settings') },
                ];
            }
            const list = [
                { key: 'source', title: this.isSellerRole ? this.__('category') : this.tr('seller_and_category', 'Seller & category') },
                { key: 'basics', title: this.tr('basics', 'Basics') },
                { key: 'settings', title: this.__('product_settings') },
                { key: 'variants', title: this.tr('variants_and_pricing', 'Variants & pricing') },
            ];
            if (this.translatedCustomFields.length) list.push({ key: 'custom', title: this.__('custom_fields') });
            list.push({ key: 'seo', title: this.__('seo_settings') });
            return list;
        },
        pfCurrent() {
            return this.pfSteps[this.pfStep] || null;
        },
        // New-product draft: per panel + login (utils/formDraft.js key), so another login never gets it.
        productDraftKey() {
            return draftStorageKey('product:new');
        },
        draftRestoredText() {
            if (!this.draftRestoredAt) return '';
            try {
                return new Date(this.draftRestoredAt).toLocaleString(window.appLocale || undefined, {
                    day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
                });
            } catch (e) {
                return new Date(this.draftRestoredAt).toLocaleString();
            }
        },
        // Custom fields shown in the current app locale, falling back to the default-language
        // name/options when no translation exists for it. Product Type / FSSAI Lic. No. are
        // seeded module=product custom_fields rows themselves, so they render through this same
        // generic loop and only appear when their row still exists (e.g. not removed via the
        // admin Custom Fields page, or not seeded for this module).
        translatedCustomFields: function () {
            const list = Array.isArray(this.customFields) ? this.customFields : [];

            if (!this.currentLanguageId || list.length === 0) {
                return list;
            }

            return list.map(field => {
                const translatedField = { ...field };

                if (Array.isArray(field.translations)) {
                    const translation = field.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedField.name = translation.name;
                    }
                    if (translation && Array.isArray(translation.options) && translation.options.length > 0) {
                        translatedField.options = translation.options;
                    }
                }

                return translatedField;
            });
        },
        // Attributes with at least one checked value, paired with just the checked values.
        selectedAttributeCombos() {
            return this.attributeOptions
                .map(attribute => ({
                    attribute,
                    values: (attribute.values || []).filter(v => this.isAttributeValueChecked(attribute.id, v.id)),
                }))
                .filter(entry => entry.values.length > 0);
        },
        // Every value of every attribute: what the Generate button creates.
        allCombosCount() {
            const counts = this.attributeOptions.map(a => (a.values || []).length).filter(Boolean);
            return counts.length ? counts.reduce((total, n) => total * n, 1) : 0;
        },
        // Variant rows built from attribute values (a removed one is not counted).
        matrixVariantCount() {
            return this.inputs.filter(input => input.attribute_value_id).length;
        },
        variantCombosCount() {
            if (this.selectedAttributeCombos.length === 0) return 0;
            return this.selectedAttributeCombos.reduce((total, entry) => total * entry.values.length, 1);
        },
        // True once there's a real variant to show - matrix-generated or a legacy saved row
        // (id set) that predates the attribute system and has no attribute_value_id yet.
        hasEditableVariants() {
            return this.inputs.some(input => input.attribute_value_id || input.id);
        },
        isSellerRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/seller/');
        },
        tagsOptions() {
            return this.tags.length ? this.tags.map(tag => ({ id: tag.id, text: tag.name })) : [];
        },
        selectedTags() {
            return this.tags.filter(tag => this.tag_ids.includes(tag.id));
        },
        // Computed property to safely access $roleSeller
        roleSeller() {
            return (this.$roleSeller !== undefined) ? this.$roleSeller : '';
        },
        // Computed property to check if current user is seller
        // Sellers cannot create categories (no category_create permission); admins can.
        canAddCategory() {
            return !this.isSellerRole && this.$can('category_create');
        },
        // Seller panel (owner or seller staff, whose roles have their own names): no seller picker, the form
        // starts at the category, limited to this seller's categories. From the URL, not the role name.
        isSellerRole() {
            return this.isSellerPanel;
        },
        canUseAIGenerate() {
            const user = Auth.user || this.login_user;
            return this.$isDemo != 1 && user && user.id == 1;
        },
        // Add-ons belong to the Food Delivery module (id 4) only, like the Addons menu.
        isFoodDeliveryModule() {
            return Number(localStorage.getItem('active_module_id')) === 4;
        },
        isPharmacyModule() {
            const activeModuleId = Number(localStorage.getItem('active_module_id')) || 1;
            return activeModuleId === 2;
        },
        translatedSellers: function () {
            if (!this.currentLanguageId || !this.sellers || this.sellers.length === 0) {
                return this.sellers || [];
            }

            const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
            const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

            return this.sellers.map(seller => {
                const translatedSeller = { ...seller };
                let translatedName = seller.name;

                if (seller.translations && Array.isArray(seller.translations)) {
                    let translation = seller.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (!translation && defaultLanguageId) {
                        translation = seller.translations.find(
                            t => t.language_id === defaultLanguageId
                        );
                    }

                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedName = translation.name;
                    }
                }

                translatedSeller.name = translatedName;
                return translatedSeller;
            });
        },
        translatedBrands: function () {
            if (!this.currentLanguageId || !this.brands || this.brands.length === 0) {
                return this.brands || [];
            }

            const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
            const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

            return this.brands.map(brand => {
                const translatedBrand = { ...brand };
                let translatedTitle = brand.title || brand.name;

                if (brand.translations && Array.isArray(brand.translations)) {
                    let translation = brand.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (!translation && defaultLanguageId) {
                        translation = brand.translations.find(
                            t => t.language_id === defaultLanguageId
                        );
                    }

                    if (translation && translation.title && translation.title.trim() !== '') {
                        translatedTitle = translation.title;
                    }
                }

                translatedBrand.name = translatedTitle;
                translatedBrand.title = translatedTitle;
                return translatedBrand;
            });
        },
        translatedTaxes: function () {
            if (!this.currentLanguageId || !this.taxes || this.taxes.length === 0) {
                return this.taxes || [];
            }

            const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
            const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

            return this.taxes.map(tax => {
                const translatedTax = { ...tax };
                let translatedTitle = tax.title;

                if (tax.translations && Array.isArray(tax.translations)) {
                    let translation = tax.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (!translation && defaultLanguageId) {
                        translation = tax.translations.find(
                            t => t.language_id === defaultLanguageId
                        );
                    }

                    if (translation && translation.title && translation.title.trim() !== '') {
                        translatedTitle = translation.title;
                    }
                }

                translatedTax.title = translatedTitle;
                return translatedTax;
            });
        },
        translatedCategories: function () {
            if (!this.currentLanguageId || !this.categories || this.categories.length === 0) {
                return this.categories || [];
            }

            const defaultLanguage = this.activeLanguages.find(lang => lang.is_default === 1);
            const defaultLanguageId = defaultLanguage ? defaultLanguage.id : null;

            return this.categories.map(category => {
                const translatedCategory = { ...category };
                let translatedName = category.name;

                if (category.translations && Array.isArray(category.translations)) {
                    let translation = category.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (!translation && defaultLanguageId) {
                        translation = category.translations.find(
                            t => t.language_id === defaultLanguageId
                        );
                    }

                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedName = translation.name;
                    }
                }

                translatedCategory.name = translatedName;
                return translatedCategory;
            });
        },
        // Parses the <option> HTML string returned by the backend (which already encodes the
        // seller-restricted / excluded-id / hierarchy logic via CommonHelper::categoryTree) into
        // {id, text} pairs for the Select2 widget - keeps that server-side logic untouched.
        categoryOptionsArray: function () {
            if (!this.categoryOptions) return [];
            const container = document.createElement('div');
            container.innerHTML = this.categoryOptions;
            // The server indents a name with two non-breaking spaces per level; with "pick the last level" on, parents
            // come as <optgroup> headings (shown disabled).
            const rows = Array.from(container.querySelectorAll('optgroup, option'))
                .filter(el => el.tagName === 'OPTGROUP' || el.value !== '')
                .map((el, i) => {
                    const group = el.tagName === 'OPTGROUP';
                    const raw = group ? el.label : el.textContent;
                    return {
                        id: group ? 'group-' + i : el.value,
                        text: raw.replace(/^\s+/, ''),
                        depth: Math.floor(raw.match(/^\u00a0*/)[0].length / 2),
                        disabled: group || el.disabled,
                    };
                });
            // Another row on this level before the tree goes back up = the vertical line continues.
            const continues = (from, level) => {
                for (let j = from + 1; j < rows.length && rows[j].depth >= level; j++) {
                    if (rows[j].depth === level) return true;
                }
                return false;
            };
            return rows.map((row, i) => {
                const guides = [];
                for (let level = 1; level <= row.depth; level++) {
                    const more = continues(i, level);
                    guides.push(level === row.depth ? (more ? 'tee' : 'end') : (more ? 'line' : 'blank'));
                }
                return { ...row, guides, isParent: !!rows[i + 1] && rows[i + 1].depth > row.depth };
            });
        },
    },

    created: function () {
        this.id = this.$route.params.id || null;
        this.clone = this.$route.params.clone || false;

        this.getCustomFields();
        this.fetchActiveLanguages().then(() => {
            this.getSellers();
            this.getTaxes();
            /* Attributes are category-driven: don't fetch until a category is picked (new product)
               or getProduct() sets category_id (edit) - both paths call loadAttributes() themselves. */
            this.getBrands();
            this.getCountries();
            this.getTags();
            this.getAddonGroups();
            this.getOrderStatus();
            if (this.isSellerRole && this.login_user && this.login_user.seller) {
                this.seller_id = this.login_user.seller.id;
                this.getSeller();
                this.getSellerCategories();
            }
            if (this.id) {
                this.getProduct();
            } else {
                this.restoreCache();
            }
            this.ucSettle();
        });
        // Old shared draft key (one for every login): drop it.
        try { localStorage.removeItem('product_form_cache'); } catch (e) { /* storage blocked */ }
    },
    mounted() {
        this.$nextTick(() => { this.pfMeasureTop(); this.pfObserve(); });
        window.addEventListener('resize', this.pfMeasureTop);
    },
    beforeUnmount: function () {
        if (this.pfObserver) this.pfObserver.disconnect();
        window.removeEventListener('resize', this.pfMeasureTop);
        if (!this.id && !this.clone && !this.skipCache) this.saveCache();
        if (this.cacheTimer) clearTimeout(this.cacheTimer);
        if (this.ucSettleTimer) clearTimeout(this.ucSettleTimer);
    },
    methods: {
        // ---------- unsaved changes (mixins/UnsavedChanges.js) ----------
        // What counts as an edit. Display-only state (language tab, step, loaders) is left out.
        formState() {
            return {
                translations: this.translations, slug: this.slug, seller_id: this.seller_id, category_id: this.category_id,
                tag_ids: this.tag_ids, tagIdsByLanguage: this.tagIdsByLanguage, tax_id: this.tax_id,
                brand: this.brand ? this.brand.id : null, made_in: this.made_in ? this.made_in.id : null,
                type: this.type, is_unlimited_stock: this.is_unlimited_stock, barcode: this.barcode,
                return_status: this.return_status, return_days: this.return_days, cancelable_status: this.cancelable_status,
                till_status: this.till_status, cod_allowed_status: this.cod_allowed_status,
                max_allowed_quantity: this.max_allowed_quantity, is_approved: this.is_approved,
                tax_included_in_price: this.tax_included_in_price, status: this.status, inputs: this.inputs,
                image: this.image, other_images: this.other_images, deleteImageIds: this.deleteImageIds,
                customFieldValues: this.customFieldValues, customFieldFiles: this.customFieldFiles,
                addons: (this.selectedAddonGroups || []).map(g => g.id),
            };
        },
        // Take the "clean" snapshot once loading has finished and the form has settled (editors and pickers
        // normalise their values right after load; those are not the person's edits).
        ucSettle(tries = 0) {
            if (this.ucSettleTimer) clearTimeout(this.ucSettleTimer);
            this.ucSettleTimer = setTimeout(() => {
                // Still loading: wait (at most ~30 s, so a stuck loader never leaves the guard off).
                if ((this.isLoading || this.isLoadingAttributes) && tries < 20) { this.ucSettle(tries + 1); return; }
                this.captureFormBaseline();
            }, 1500);
        },
        // ---------- form layout: single page / stepper ----------
        pfSetLayout(value) {
            this.pfLayout = value;
            try { localStorage.setItem('product_form_layout', value); } catch (e) { /* private mode: keep for this visit */ }
            this.$nextTick(() => { this.pfObserve(); if (value === 'stepper') window.scrollTo({ top: 0, behavior: 'smooth' }); });
        },
        // The section list / step header stick right below whatever is pinned at the top (announcement banner, header).
        pfMeasureTop() {
            let bottom = 0;
            document.querySelectorAll('body *').forEach(el => {
                const cs = getComputedStyle(el);
                if (cs.position !== 'fixed' && cs.position !== 'sticky') return;
                if (el.closest('.product-form-page')) return;
                const r = el.getBoundingClientRect();
                if (r.width > window.innerWidth * 0.4 && r.top <= 2 + bottom && r.bottom > bottom && r.bottom < window.innerHeight * 0.4) bottom = r.bottom;
            });
            this.pfTop = Math.round(bottom) + 12;
        },
        pfShows(key) {
            return this.pfLayout !== 'stepper' || (this.pfCurrent && this.pfCurrent.key === key);
        },
        pfDefaultName() {
            const lang = this.languages.find(l => l.is_default);
            return lang && this.translations[lang.id] ? String(this.translations[lang.id].name || '').trim() : '';
        },
        // What blocks "Next" on a step (the full checks still run on save).
        pfProblems(key) {
            if (key === 'source') {
                if (!this.isSellerRole && !this.seller_id) return this.__('select_seller');
                if (!this.category_id) return this.__('select_category');
            }
            if (key === 'basics' && this.pfIsDefaultLang && !this.pfDefaultName()) return this.__('enter_product_name');
            if (key === 'variants') {
                const rows = Array.isArray(this.inputs) ? this.inputs : [];
                for (let i = 0; i < rows.length; i++) {
                    const price = rows[i].packet_price;
                    const n = parseFloat(price);
                    if (price === '' || price === null || price === undefined || isNaN(n) || n < 0) {
                        return this.tr('enter_variant_price', 'Enter a price for variant :n').replace(':n', i + 1);
                    }
                    const d = parseFloat(rows[i].discounted_price);
                    if (!isNaN(d) && d > 0 && d >= n) {
                        return this.__('discounted_price_must_be_less_than_actual_price', 'Discounted Price must be less than Actual Price') + ' (' + (i + 1) + ')';
                    }
                    const lp = parseFloat(rows[i].loose_price);
                    const ld = parseFloat(rows[i].loose_discounted_price);
                    if (!isNaN(ld) && ld > 0 && !isNaN(lp) && ld >= lp) {
                        return this.__('discounted_price_must_be_less_than_actual_price', 'Discounted Price must be less than Actual Price') + ' (' + (i + 1) + ')';
                    }
                }
            }
            return '';
        },
        pfStepDone(key) {
            if (key === 'source') return !this.pfProblems('source');
            if (key === 'basics') return !!this.pfDefaultName();
            if (key === 'variants') return Array.isArray(this.inputs) && this.inputs.some(i => i.attribute_value_id || i.id);
            const filled = v => Array.isArray(v) ? v.length > 0 : !!String(v ?? '').trim();
            if (key === 'settings') {
                // Every field here is optional unless its Yes toggle asks for it; max quantity 0 means untouched.
                if (this.return_status == 1 && !(Number(this.return_days) > 0)) return false;
                if (this.cancelable_status == 1 && !this.till_status) return false;
                return filled(this.manufacturer) || !!this.made_in || filled(this.barcode) || Number(this.max_allowed_quantity) > 0;
            }
            if (key === 'custom') {
                return this.translatedCustomFields.some(f => filled(this.customFieldValues[f.id])
                    || this.customFieldFiles[f.id] || this.customFieldExistingValues[f.id]);
            }
            if (key === 'seo') {
                const lang = this.languages[this.activeLanguageTab];
                const t = (lang && this.translations && this.translations[lang.id]) || {};
                return ['meta_title', 'meta_keywords', 'schema_markup', 'meta_description'].some(k => filled(t[k]));
            }
            return false;
        },
        pfGo(i) {
            this.pfStep = Math.max(0, Math.min(this.pfSteps.length - 1, i));
            this.pfSeen = Math.max(this.pfSeen, this.pfStep);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
        pfNext() {
            const msg = this.pfProblems(this.pfCurrent && this.pfCurrent.key);
            if (msg) { this.showError(msg); return; }
            this.pfGo(this.pfStep + 1);
        },
        // Stepper save: the other steps are hidden, so the browser cannot point at an invalid field there.
        // Jump to the step holding the first problem, focus the field and say what is wrong.
        async pfSubmit() {
            const defaultMissing = this.pfProblems('source') || !this.pfDefaultName();
            if (!this.pfIsDefaultLang && defaultMissing) {
                this.switchToDefaultLanguageTab();
                await this.$nextTick();
            }
            const steps = this.pfSteps;
            for (let i = 0; i < steps.length; i++) {
                const msg = this.pfProblems(steps[i].key);
                if (msg) {
                    this.pfJumpTo(i, null, msg);
                    return;
                }
            }
            const form = this.$refs['my-form'];
            if (form && typeof form.checkValidity === 'function' && !form.checkValidity()) {
                const bad = form.querySelector('input:invalid, select:invalid, textarea:invalid');
                const section = bad ? bad.closest('.pf-section') : null;
                const idx = section ? steps.findIndex(st => 'pf-' + st.key === section.id) : -1;
                if (bad && idx !== -1) {
                    const group = bad.closest('.form-group');
                    const label = group && group.querySelector('label') ? group.querySelector('label').textContent.replace('*', '').trim() : '';
                    this.pfJumpTo(idx, bad, (label ? label + ': ' : '') + (bad.validationMessage || this.tr('fill_required_field', 'Please fill in this field')));
                    return;
                }
            }
            if (form && form.requestSubmit) form.requestSubmit(); else this.saveRecord();
        },
        // Open step i, then focus `field` (or the step's first field) and show `message`.
        pfJumpTo(i, field, message) {
            this.pfGo(i);
            this.showMessage('error', message);
            this.$nextTick(() => {
                setTimeout(() => {
                    const key = this.pfSteps[i] && this.pfSteps[i].key;
                    const section = key ? document.getElementById('pf-' + key) : null;
                    const el = field || (section ? section.querySelector('input:not([type=hidden]):not([disabled]), select, textarea, button') : null);
                    if (!el) return;
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
                    if (field && typeof field.reportValidity === 'function') field.reportValidity();
                }, 60);
            });
        },
        pfScrollTo(key) {
            this.pfMeasureTop();
            const el = document.getElementById('pf-' + key);
            if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); this.pfActive = key; }
        },
        // Highlight the section in view in the single-page list.
        pfObserve() {
            if (this.pfObserver) this.pfObserver.disconnect();
            if (this.pfLayout !== 'page' || typeof IntersectionObserver === 'undefined') return;
            this.pfObserver = new IntersectionObserver(entries => {
                entries.forEach(e => { if (e.isIntersecting) this.pfActive = e.target.id.replace('pf-', ''); });
            }, { rootMargin: '-35% 0px -60% 0px' });
            document.querySelectorAll('.product-form-page .pf-section').forEach(el => this.pfObserver.observe(el));
        },
        getCustomFields() {
            axios.get(this.$apiUrl + '/custom_fields/list', { params: { module: 'product', active_only: 1 } })
                .then((response) => {
                    this.customFields = response.data.data || [];
                    this.applyCustomFieldValues();
                })
                .catch(() => {
                    this.customFields = [];
                });
        },
        applyCustomFieldValues() {
            const values = {};
            this.customFields.forEach(field => {
                const existing = this.customFieldExistingValues[field.id];
                values[field.id] = (field.type !== 'file' && existing !== undefined) ? existing : '';
            });
            this.customFieldValues = values;
        },
        handleCustomFieldFile(file, fieldId) {
            this.customFieldFiles[fieldId] = file || null;
        },
        customFieldExistingFileUrl(fieldId) {
            const path = this.customFieldExistingValues[fieldId];
            return path ? this.$storageUrl + path : '';
        },
        validateCustomFields() {
            for (const field of this.customFields) {
                if (!field.is_required) continue;
                if (field.type === 'file') {
                    if (!this.customFieldFiles[field.id] && !this.customFieldExistingValues[field.id]) {
                        this.showError(field.name + ' ' + (__('is_required', 'is required')));
                        return false;
                    }
                } else {
                    const value = this.customFieldValues[field.id];
                    if (value === undefined || value === null || String(value).trim() === '') {
                        this.showError(field.name + ' ' + (__('is_required', 'is required')));
                        return false;
                    }
                }
            }
            return true;
        },
        validateDefaultLanguageForTranslation() {
            const form = this.$refs['my-form'];

            // Trigger native browser validation UI
            if (form && !form.reportValidity()) {
                // Switch to default language tab so error field is visible
                this.$nextTick(() => {
                    this.switchToDefaultLanguageTab();
                });
                return false;
            }

            // Also validate required fields specifically
            return this.validateDefaultLanguage();
        },
        fetchActiveLanguages() {
            this.isLoadingLanguages = true;
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data) {
                        this.languages = response.data.data;
                        this.activeLanguages = response.data.data;
                        const defaultLang = this.languages.find(lang => lang.is_default === 1);
                        if (defaultLang) {
                            this.defaultLanguageId = defaultLang.id;
                        }

                        // Get current language ID from app_locale
                        const appLocale = window.appLocale || 'en';
                        const currentLanguage = this.activeLanguages.find(
                            lang => lang.code === appLocale
                        );
                        if (currentLanguage) {
                            this.currentLanguageId = currentLanguage.id;
                        } else if (defaultLang) {
                            this.currentLanguageId = defaultLang.id;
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
                    name: '',
                    tags: '',
                    manufacturer: '',
                    description: '',
                    meta_title: '',
                    meta_keywords: '',
                    schema_markup: '',
                    meta_description: ''
                };
            });
            this.translations = allTranslations;
        },

        // Handle input events for default language fields
        handleDefaultLanguageInput(fieldName, language) {
            if (language.is_default && this.translations[language.id]) {
                // Update the main data property with the translation value
                this[fieldName] = this.translations[language.id][fieldName];

                // Special handling for name field - also create slug
                if (fieldName === 'name') {
                    this.createSlug();
                }
            }
        },

        // Handle tag input for any language tab
        handleTagInput(languageId, value) {
            // Ensure value is properly formatted (could be array, string, or undefined)
            let tagIds = value;
            if (!tagIds) {
                tagIds = [];
            } else if (typeof tagIds === 'string') {
                tagIds = tagIds.split(',').map(t => t.trim()).filter(t => t);
            } else if (!Array.isArray(tagIds)) {
                tagIds = [tagIds];
            }

            if (languageId === this.defaultLanguageId) {
                // For default language, update tag_ids
                this.tag_ids = tagIds;
            } else {
                // For other languages, update tagIdsByLanguage
                this.tagIdsByLanguage[languageId] = tagIds;
            }
            // Convert IDs to names for translation
            this.handleTagChange(languageId);
        },

        // Handle tag changes - convert IDs to names for translation
        handleTagChange(languageId) {
            if (!this.translations[languageId]) return;

            // Get tag IDs for this language
            let tagIds = [];
            if (languageId === this.defaultLanguageId) {
                tagIds = Array.isArray(this.tag_ids) ? this.tag_ids : (this.tag_ids ? String(this.tag_ids).split(',').map(t => t.trim()).filter(t => t) : []);
            } else {
                const langTagIds = this.tagIdsByLanguage[languageId];
                if (langTagIds) {
                    tagIds = Array.isArray(langTagIds) ? langTagIds : (String(langTagIds).split(',').map(t => t.trim()).filter(t => t));
                }
            }

            // Convert tag IDs to tag names for translation
            if (tagIds.length > 0) {
                const tagNames = tagIds.map(tagId => {
                    // If it's a number, find the tag name from tags array
                    if (typeof tagId === 'number' || (typeof tagId === 'string' && !isNaN(tagId))) {
                        const tag = this.tags.find(t => t.id == tagId);
                        return tag ? tag.name : tagId;
                    }
                    // If it's already a string (new tag), use it as is
                    return tagId;
                });
                this.translations[languageId]['tags'] = tagNames.join(',');
            } else {
                // Only clear if we explicitly have an empty array (user cleared tags)
                // Don't overwrite if translation.tags already has a value
                if (tagIds.length === 0 && (!this.translations[languageId].tags || this.translations[languageId].tags === '')) {
                    this.translations[languageId]['tags'] = '';
                }
            }
        },


        validateDefaultLanguage() {
            if (!this.defaultLanguageId) {
                this.showError(__('default_language_not_found'));
                return false;
            }

            const defaultTranslation = this.translations[this.defaultLanguageId];

            if (!defaultTranslation.name || defaultTranslation.name.trim() === '') {
                this.showError(__('please_fill_product_name_in_default_language'));
                this.switchToDefaultLanguageTab();
                return false;
            }

            if (!defaultTranslation.description || defaultTranslation.description.trim() === '') {
                this.showError(__('please_fill_description_in_default_language'));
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

        // Load translations from API response (translations array with all language records)
        loadTranslationsData() {
            if (!this.record || !this.record.translations || !Array.isArray(this.record.translations)) {
                return;
            }

            const translationsArray = this.record.translations;

            this.languages.forEach(language => {
                const translation = translationsArray.find(t => t.language_id === language.id);
                if (translation) {
                    this.translations[language.id]['name'] = translation.name || '';
                    this.translations[language.id]['tags'] = translation.tags || '';
                    this.translations[language.id]['manufacturer'] = translation.manufacturer || '';
                    this.translations[language.id]['description'] = translation.description || '';
                    this.translations[language.id]['meta_title'] = translation.meta_title || '';
                    this.translations[language.id]['meta_keywords'] = translation.meta_keywords || '';
                    this.translations[language.id]['schema_markup'] = translation.schema_markup || '';
                    this.translations[language.id]['meta_description'] = translation.meta_description || '';
                }
            });

            if (this.tags && this.tags.length > 0) {
                this.convertTagNamesToIds();
            }
        },

        // Helper method to convert tag names to IDs for Select2 (for all languages)
        convertTagNamesToIds() {
            if (!this.tags || this.tags.length === 0) {
                return; // Tags not loaded yet
            }

            if (!this.languages || this.languages.length === 0) {
                return; // Languages not loaded yet
            }

            this.languages.forEach(language => {
                if (this.translations[language.id] && this.translations[language.id].tags) {
                    const tagsString = this.translations[language.id].tags;
                    if (tagsString && tagsString.trim()) {
                        // Tags in translation are names (comma-separated string)
                        // Convert names to IDs for Select2
                        const tagNames = tagsString.split(',').map(t => t.trim()).filter(t => t);
                        const tagIds = tagNames.map(tagName => {
                            // Try to find tag by name (case-insensitive matching)
                            const tag = this.tags.find(t => {
                                const tagNameTrimmed = String(t.name || '').trim();
                                const searchNameTrimmed = String(tagName || '').trim();
                                return tagNameTrimmed.toLowerCase() === searchNameTrimmed.toLowerCase();
                            });

                            if (tag) {
                                return tag.id;
                            }
                            // If not found, it might be a new tag (keep as string)
                            return tagName;
                        });

                        if (language.is_default) {
                            this.tag_ids = tagIds;
                        } else {
                            // Use $set to ensure reactivity
                            this.tagIdsByLanguage[language.id] = tagIds;
                        }
                    } else {
                        // Set empty array if no tags
                        if (language.is_default) {
                            this.tag_ids = [];
                        } else {
                            this.tagIdsByLanguage[language.id] = [];
                        }
                    }
                } else {
                    // Initialize with empty array if no translation
                    if (!language.is_default) {
                        this.tagIdsByLanguage[language.id] = [];
                    }
                }
            });
        },

        aiProductPayload(language) {
            const cat = (this.categoryOptionsArray || []).find(o => String(o.id) === String(this.category_id));
            const clean = t => String(t || '').replace(/&nbsp;|\u00a0/g, ' ').replace(/^[\s\-–—|>]+/, '').trim();
            return {
                name: this.name || (this.translations[language.id] && this.translations[language.id].name) || '',
                category: cat ? clean(cat.text || cat.name) : '',
                brand: this.brand ? clean(this.brand.name || this.brand.text) : '',
                language: language.name,
            };
        },
        // AI product draft: description always; SEO fields only where empty; tags added (existing tag ids reused).
        onAiProduct(language, d, note) {
            const t = this.translations[language.id];
            if (!t) return;
            if (d.description) { t.description = d.description; this.description = d.description; }
            const filled = [];
            ['meta_title', 'meta_description', 'meta_keywords'].forEach(k => {
                if (d[k] && !String(t[k] || '').trim()) { t[k] = d[k]; filled.push(k); }
            });
            const current = Array.isArray(this.tag_ids) ? [...this.tag_ids] : String(this.tag_ids || '').split(',').map(x => x.trim()).filter(Boolean);
            const names = current.map(id => { const tag = (this.tags || []).find(x => String(x.id) === String(id)); return (tag ? tag.name : String(id)).toLowerCase(); });
            (d.tags || []).forEach(name => {
                if (names.includes(String(name).toLowerCase())) return;
                const existing = (this.tags || []).find(x => String(x.name).toLowerCase() === String(name).toLowerCase());
                current.push(existing ? existing.id : name);
                names.push(String(name).toLowerCase());
            });
            this.tag_ids = current;
            note(filled.length ? this.__('ai_product_seo_filled', 'Description, empty SEO fields and tags were filled. Check them before saving.')
                : this.__('ai_product_desc_filled', 'Description and tags were filled; SEO fields you had already typed were kept.'));
        },
        async generateDescription() {
            if (this.$isDemo == 1) {
                this.showError(__('function_not_available_in_demo_mode', 'This function is not available in demo mode.'));
                return;
            }
            if (!this.name) {
                this.showMessage("error", __('please_enter_the_product_name', 'Please enter the product name.'));
                return;
            }

            const prompt = this.useCustomPrompt && this.customPrompt.trim()
                ? `${this.customPrompt} for product: ${this.name}. Output raw HTML only, no explanatory text, no code blocks, no images.`
                : `Generate a detailed product description for ${this.name} formatted for TinyMCE editor.
            Structure: Start with <strong>Product Overview</strong>, then multiple <p> paragraphs describing features and benefits.
            Include <strong>Key Features</strong> with <ul><li> bullet points.
            Add <strong>Benefits</strong> section with more <p> content.
            Use <strong> for emphasis, <em> for highlights.
            Important: no code blocks, no markdown syntax, no explanatory text.`;

            try {
                this.isGeneratingAI = true; // Start AI processing state

                // The server holds the Gemini key and makes the call; the browser never sees the key.
                const aiUrl = this.isSellerRole ? this.$apiUrl + '/seller/google_gemini' : this.$apiUrl + '/google_gemini_prompt';
                const response = await axios.post(aiUrl, { prompt: prompt, source: 'web' });
                const data = response.data;

                if (data?.status === 1 && typeof data.data === 'string' && data.data !== '') {
                    const generatedText = data.data;
                    this.description = generatedText;
                    if (this.defaultLanguageId && this.translations[this.defaultLanguageId]) {
                        this.translations[this.defaultLanguageId]['description'] = generatedText;
                    }
                } else {
                    this.showMessage("error", data?.message || __('failed_to_generate_description', 'Failed to generate description.'));
                }
            } catch (error) {
                this.showMessage("error", __('error_generating_description', 'An error occurred while generating the description.'));
            } finally {
                this.isGeneratingAI = false; // Stop AI processing state
            }
        },

        createSlug() {
            if (this.name !== "") {
                this.slug = this.name
                    .normalize("NFD") // Normalize Unicode
                    .replace(/[\u0300-\u036f]/g, '') // Remove diacritics
                    .replace(/[^\p{L}\p{N}\s-]/gu, '') // Keep letters, numbers, spaces, and hyphens (any language)
                    .trim()
                    .replace(/\s+/g, '-') // Replace spaces with '-'
                    .toLowerCase();
            } else {
                this.slug = "";
            }
        },

        fetchTags(query) {
            if (query.length > 1) {
                axios.get(this.$apiUrl + '/products/tags', {
                    params: { search: query }
                })
                    .then(response => {
                        this.tagSuggestions = response.data;
                    })
                    .catch(error => {
                        console.error(error);
                    });
            }
        },
        isAttributeValueChecked(attributeId, valueId) {
            return (this.selectedAttributeValues[attributeId] || []).includes(valueId);
        },
        toggleAttributeValueChecked(attributeId, valueId) {
            const current = (this.selectedAttributeValues[attributeId] || []).slice();
            const idx = current.indexOf(valueId);
            const isUnchecking = idx !== -1;

            if (isUnchecking) {
                // Any row that already has a real id (i.e. saved to the DB) and whose combo uses
                // the value being unchecked will disappear from the matrix once we resync - and
                // per the update() cleanup, disappearing here means it gets DELETED on save. Warn
                // before that becomes irreversible instead of silently dropping saved data.
                const affected = this.inputs.filter(input => {
                    if (!input.id) return false;
                    const ids = (input.combo_value_ids && input.combo_value_ids.length)
                        ? input.combo_value_ids : [input.attribute_value_id];
                    return ids.includes(valueId);
                });
                if (affected.length) {
                    this.$swal.fire({
                        title: __('are_you_sure'),
                        text: __('this_will_delete_the_following_saved_variants') + ': '
                            + affected.map(a => a.label || a.name).join(', '),
                        confirmButtonText: __('yes_sure'),
                        cancelButtonText: __('cancel'),
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: 'var(--theme-error-500)',
                                            }).then(result => {
                        if (result.value) {
                            this.applyAttributeValueToggle(attributeId, valueId, current, idx);
                        } else {
                            // Cancel: selectedAttributeValues stays untouched, but the button
                            // checkbox already flipped visually on the native click - force it to
                            // remount so it re-reads the real (still-checked) state.
                            const key = attributeId + '_' + valueId;
                            this.checkboxRenderKey[key] = (this.checkboxRenderKey[key] || 0) + 1;
                        }
                    });
                    return;
                }
            }

            this.applyAttributeValueToggle(attributeId, valueId, current, idx);
        },
        applyAttributeValueToggle(attributeId, valueId, current, idx) {
            if (idx === -1) current.push(valueId); else current.splice(idx, 1);
            this.selectedAttributeValues[attributeId] = current;
            // Legacy rows (saved before the attribute system - no attribute_value_id) aren't part
            // of the combo matrix at all, so they'd otherwise be silently dropped by the full
            // rebuild below. Carry them through untouched on every toggle.
            const legacyRows = this.inputs.filter(input => !input.attribute_value_id && input.id);
            this.syncVariantsFromSelection(legacyRows);
        },
        /* Cartesian product of every checked value across attributes. Existing rows whose combo
           already matches are kept (preserving saved id/price/stock/images), but their label and
           combo_value_ids are always refreshed from the current selection so a row can never keep
           a stale/incorrect label across future syncs; new combos get blank rows. Runs automatically
           on every checkbox toggle - no combos selected just clears back to blank (plus any legacyRows
           passed in, which are always preserved as-is since they aren't part of the matrix). */
        syncVariantsFromSelection(legacyRows) {
            legacyRows = legacyRows || [];
            const combos = this.selectedAttributeCombos;
            if (combos.length === 0) {
                this.inputs = legacyRows.length
                    ? legacyRows.slice()
                    : [{ 'name': '', 'packet_status': '', 'attribute_value_id': '' }];
                this.activeVariantIndex = 0;
                return;
            }

            let rows = [{ valueIds: [], labels: [] }];
            combos.forEach(entry => {
                const next = [];
                rows.forEach(row => {
                    entry.values.forEach(value => {
                        next.push({
                            valueIds: [...row.valueIds, value.id],
                            labels: [...row.labels, value.value],
                        });
                    });
                });
                rows = next;
            });

            const existingByKey = {};
            this.inputs.forEach(input => {
                if (!input.attribute_value_id) return;
                const key = this.comboKey(input.combo_value_ids && input.combo_value_ids.length ? input.combo_value_ids : [input.attribute_value_id]);
                existingByKey[key] = input;
            });

            this.inputs = rows.map(row => {
                const key = this.comboKey(row.valueIds);
                const existing = existingByKey[key];
                if (existing) {
                    // Reuse the saved id/price/stock/status/images, but always refresh the label
                    // and combo_value_ids from the freshly computed combo - otherwise a row whose
                    // label was ever wrong (e.g. loaded from an incomplete attribute_values
                    // relation) would stay wrong forever across every future sync.
                    existing.attribute_value_id = row.valueIds[0];
                    existing.combo_value_ids = row.valueIds;
                    existing.label = row.labels.join(' / ');
                    return existing;
                }
                return {
                    name: '',
                    attribute_value_id: row.valueIds[0],
                    combo_value_ids: row.valueIds,
                    label: row.labels.join(' / '),
                    packet_price: '',
                    packet_purchase_price: '',
                    discounted_price: '',
                    packet_stock: '',
                    packet_status: '',
                    images: [],
                };
            }).concat(legacyRows);
            if (this.activeVariantIndex >= this.inputs.length) this.activeVariantIndex = 0;
        },
        /* Generate button: every value of every attribute, i.e. all possible combinations (ticking values by hand
           already builds just those). Asks first when that is a very large list, or would drop saved variants. */
        generateAllVariants() {
            if (this.attributeOptions.length === 0) {
                this.showError(__('please_select_category_first'));
                return;
            }
            const used = this.attributeOptions.filter(attribute => (attribute.values || []).length);
            const apply = () => {
                used.forEach(attribute => {
                    this.selectedAttributeValues[attribute.id] = attribute.values.map(v => v.id);
                });
                const legacyRows = this.inputs.filter(input => !input.attribute_value_id && input.id);
                this.syncVariantsFromSelection(legacyRows);
            };
            // A saved variant stays only when it has one value from each of those attributes.
            const lost = this.inputs.filter(input => input.id && input.attribute_value_id
                && ((input.combo_value_ids && input.combo_value_ids.length) || 1) !== used.length);
            if (!lost.length && this.allCombosCount <= 100) {
                apply();
                return;
            }
            let text = this.__('generate_all_variants_confirm', 'This creates :count variants.').split(':count').join(this.allCombosCount);
            if (lost.length) {
                text += ' ' + __('this_will_delete_the_following_saved_variants') + ': ' + lost.map(a => a.label || a.name).join(', ');
            }
            this.$swal.fire({
                title: __('are_you_sure'), text, icon: 'warning', showCancelButton: true,
                confirmButtonText: __('yes_sure'), cancelButtonText: __('cancel'),
                confirmButtonColor: 'var(--theme-error-500)',
            }).then(result => { if (result.value) apply(); });
        },
        selectVariant(index) {
            this.activeVariantIndex = index;
        },
        // Repairs a legacy variant row (saved before the attribute system, no attribute_value_id)
        // by assigning it one of the current category's attribute values.
        assignLegacyAttributeValue(index, valueId) {
            if (!valueId) return;
            let label = '';
            for (const attribute of this.attributeOptions) {
                const found = (attribute.values || []).find(v => String(v.id) === String(valueId));
                if (found) {
                    label = found.value + (found.short_code ? ' (' + found.short_code + ')' : '');
                    break;
                }
            }
            const input = this.inputs[index];
            input.attribute_value_id = valueId;
            input.combo_value_ids = [valueId];
            input.label = label;
            this.inputs[index] = { ...input };
        },
        remove(index) {
            let variant_id = (this.inputs[index].id) ? this.inputs[index].id : "";
            if (this.id && variant_id !== "") {
                this.$swal.fire({
                    title: __('are_you_sure'),
                    text: __('you_want_be_able_to_revert_this'),
                    confirmButtonText: __('yes_sure'),
                    cancelButtonText: __('cancel'),
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: 'var(--theme-error-500)',
                                    }).then(result => {
                    if (result.value) {
                        let postData = {
                            id: variant_id
                        }
                        axios.post(this.$apiUrl + '/products/delete', postData)
                            .then((response) => {
                                let data = response.data;
                                if (data.status === false || data.status === 0) {
                                    // Backend refused (e.g. variant is tied to past orders) - the
                                    // row was never touched, so keep showing the chip instead of
                                    // splicing it out and reporting a false "removed" success.
                                    this.showError(data.message);
                                    return;
                                }
                                this.dropVariantRow(index)
                                if (data.data && data.data.product_deleted) {
                                    this.$swal.fire({
                                        title: __('product_deleted'),
                                        text: __('this_was_the_last_variant_the_product_has_been_deleted_please_add_it_as_a_new_product'),
                                        icon: 'warning',
                                        confirmButtonText: __('ok'),
                                        confirmButtonColor: 'var(--theme-error-500)',
                                    }).then(() => {
                                        this.$router.push({ path: this.loggedUser?.role?.name === "Seller" ? '/seller/manage_products' : '/manage_products' });
                                    });
                                    return;
                                }
                                this.showSuccess(data.message)
                            });
                    }
                });
            } else {
                this.dropVariantRow(index);
            }
        },
        // Removes a variant row and unticks the values no other row uses, so it does not stay selected or counted.
        dropVariantRow(index) {
            this.inputs.splice(index, 1);
            const used = new Set();
            this.inputs.forEach(input => {
                if (!input.attribute_value_id) return;
                (input.combo_value_ids && input.combo_value_ids.length ? input.combo_value_ids : [input.attribute_value_id])
                    .forEach(id => used.add(String(id)));
            });
            Object.keys(this.selectedAttributeValues).forEach(attributeId => {
                this.selectedAttributeValues[attributeId] = (this.selectedAttributeValues[attributeId] || []).filter(id => used.has(String(id)));
            });
            if (!this.inputs.length) this.inputs = [{ 'name': '', 'packet_status': '', 'attribute_value_id': '' }];
            if (this.activeVariantIndex >= this.inputs.length) this.activeVariantIndex = Math.max(0, this.inputs.length - 1);
        },

        // Per variant row: stable key and its videos still to upload (kept when rows move).
        videoBox(input) {
            if (!input.video_box || !Array.isArray(input.video_box.pending)) {
                input.video_box = { key: 'vb' + Math.random().toString(36).slice(2), pending: [] };
            }
            return input.video_box;
        },

        // Main image: type (JPEG/PNG/JPG/GIF/WEBP) and size (2 MB) are checked by <file-drop-zone>.
        fileImage(file) {
            this.mainImageerror = null;
            if (!file) return;
            this.imageUrl = URL.createObjectURL(file);
            this.image = file;
            this.main_image_path = URL.createObjectURL(file);
            this.main_image_name = file.name;
        },
        // A refused main image clears the preview, as before (the box shows the reason).
        onMainImageError() {
            this.main_image_path = "";
            this.main_image_name = "";
        },
        removeOtherImage(index) {
            this.images.splice(index, 1);
        },

        // Other images (any image type, checked by <file-drop-zone>). Each pick adds to the list;
        // the submit code sends this.images.
        otherImage(files) {
            (files || []).forEach(file => {
                this.images.push({ url: URL.createObjectURL(file), name: file.name, file });
            });
        },

        removeVariantFile(index, itemIndex) {
            this.variantFiles[index].splice(itemIndex, 1);
        },
        /* Variant images: type (JPG/JPEG/PNG/GIF) and size (5 MB) are checked by <file-drop-zone>.
           Each pick adds to variantFiles[index], which the submit code sends. */
        variantImagesChanges(index, files) {
            if (!this.variantFiles[index]) this.variantFiles[index] = [];
            const accumulated = this.variantFiles[index];
            this.variantImageerror = '';
            (files || []).forEach(file => {
                accumulated.push({ file, url: URL.createObjectURL(file), name: file.name });
            });
            this.variantFiles[index] = accumulated;
        },

        getSellerCategories() {
            const selectPlaceholder = '<option value="">' + __('select_category') + '</option>';
            // When no seller selected, show only placeholder and clear selection
            if (!this.seller_id || this.seller_id === 0 || this.seller_id === '') {
                this.categoryOptions = selectPlaceholder;
                this.category_id = '';
                return Promise.resolve();
            }
            this.isLoading = true;
            return axios.get(this.$apiUrl + '/categories/seller_categories', {
                params: { seller_id: this.seller_id }
            })
                .then((response) => {
                    this.isLoading = false;
                    const data = response.data;
                    let optionsHtml = '';
                    if (typeof data === 'string') {
                        optionsHtml = data;
                    } else if (data && typeof data.data === 'string') {
                        optionsHtml = data.data;
                    }
                    this.categoryOptions = selectPlaceholder + optionsHtml;
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.categoryOptions = selectPlaceholder;
                });
        },
        getSeller() {
            // A seller's own form also loads it when editing: the commission behind "You receive ≈ ..." comes from here.
            const forEarnings = this.isSellerRole && this.seller_id;
            if (this.seller_id !== 0 && this.seller_id !== "" && (!this.id || forEarnings)) {
                this.isLoading = true;
                let param = {
                    "seller_id": this.seller_id
                }
                axios.get(this.$apiUrl + '/sellers/edit/' + this.seller_id, {
                    params: param
                }).then((response) => {
                    this.isLoading = false;
                    const seller = (response.data && response.data.data) || {};
                    if (!this.id) {
                        this.require_products_approval = seller.require_products_approval;
                        this.is_approved = this.require_products_approval == 0 ? 1 : 0;
                    }
                    if (forEarnings) {
                        this.sellerCommission = { rate: parseFloat(seller.commission) || 0, type: seller.commission_type || 'seller' };
                        if (this.sellerCommission.type === 'category') this.loadCategoryCommission();
                    }
                }).catch(() => { this.isLoading = false; });
            }
        },
        // Commission per category (seller on category-wise commission): the same CommissionResolver result the
        // order uses (own category rate, else the closest parent's, else the seller rate). Not allowed for every
        // seller user: then the seller rate is shown as an approximation.
        loadCategoryCommission() {
            if (this.categoryCommission) return;
            axios.get(this.$apiUrl + '/seller/commission_rates')
                .then(({ data }) => { if (data && data.status && data.data) this.categoryCommission = data.data; })
                .catch(() => {});
        },
        // Seller form: discount % and "You receive ≈ X after Y% commission" under a variant's prices.
        // Commission is a % of the selling price (discounted price when set) without tax; tax is ignored here, so ≈.
        variantEarnings(input) {
            if (!this.isSellerRole || !this.sellerCommission) return null;
            const price = parseFloat(input.packet_price);
            if (isNaN(price) || price <= 0) return null;
            const d = parseFloat(input.discounted_price);
            const hasDiscount = !isNaN(d) && d > 0 && d < price;
            const selling = hasDiscount ? d : price;
            let rate = this.sellerCommission.rate;
            let exact = this.sellerCommission.type !== 'category';
            if (this.sellerCommission.type === 'category') {
                const row = this.categoryCommission && this.category_id ? this.categoryCommission[this.category_id] : null;
                if (row) { rate = parseFloat(row.rate) || 0; exact = true; }
            }
            const fee = Math.min(Math.round(selling * rate) / 100, selling);
            return {
                discount: hasDiscount ? Math.round((1 - d / price) * 1000) / 10 : 0,
                receive: Math.round((selling - fee) * 100) / 100,
                rate: Math.round(rate * 100) / 100,
                exact,
            };
        },
        getCategories() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/categories/options')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    const placeholder = '<option value="">' + __('select_category') + '</option>';
                    if (typeof data === 'string') {
                        this.categoryOptions = placeholder + data;
                    } else if (data.data && typeof data.data === 'string') {
                        this.categoryOptions = placeholder + data.data;
                    } else {
                        this.categoryOptions = placeholder;
                    }
                })
                .catch((error) => {
                    this.isLoading = false
                });
        },
        getSellers() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/sellers', { params: { filterStatus: 1 } })
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.sellers = data.data
                });
        },
        getTaxes() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/products/taxes')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.taxes = data.data
                });
        },
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },

        // ---- Quick add/edit from the product form (no page reload) ----
        openCategoryModal() {
            this.categoryModalOpen = true;
        },
        openAttributeModal(attribute) {
            this.attributeModal = { open: true, record: attribute ? { id: attribute.id } : null };
        },
        // Admins edit any attribute; sellers only their own (the API enforces the same rule).
        canEditAttribute(attribute) {
            if (!this.$can('attributes')) return false;
            if (!this.isSellerRole) return true;
            const mySellerId = this.login_user && this.login_user.seller ? Number(this.login_user.seller.id) : null;
            return !!mySellerId && Number(attribute.seller_id) === mySellerId;
        },
        // New category: refresh the seller's category list in place, then select it (which loads its attributes).
        onCategorySaved(message, categoryId) {
            this.showMessage('success', message);
            this.getSellerCategories().then(() => {
                const found = categoryId && this.categoryOptionsArray.some(o => String(o.id) === String(categoryId) && !o.disabled);
                if (found) {
                    this.category_id = String(categoryId);
                } else if (categoryId) {
                    this.showMessage('info', this.tr('category_created_not_selectable', 'Category created. It is not available for this seller here yet.'));
                }
            });
        },
        // Attribute added or edited: reload this category's attributes, keeping the values already ticked
        // (values that no longer exist are dropped from the selection).
        onAttributeSaved(message) {
            this.showMessage('success', message);
            this.loadAttributes().then(() => {
                const valid = {};
                this.attributeOptions.forEach(a => (a.values || []).forEach(v => { valid[v.id] = a.id; }));
                const kept = {};
                Object.entries(this.selectedAttributeValues || {}).forEach(([attrId, ids]) => {
                    const still = (ids || []).filter(id => valid[id] !== undefined);
                    if (still.length) kept[attrId] = still;
                });
                this.selectedAttributeValues = kept;
                if (typeof this.checkboxRenderKey === 'number') this.checkboxRenderKey++;
            });
        },

        /* Variant values come strictly from the attributes assigned to the selected category.
           A category with none assigned shows none - no fallback to the full attribute list. */
        loadAttributes() {
            if (!this.category_id) {
                this.attributeOptions = [];
                return Promise.resolve();
            }

            this.isLoadingAttributes = true;

            return axios.get(this.$apiUrl + '/products/attributes/get', { params: { category_id: this.category_id } })
                .then((response) => {
                    this.attributeOptions = response.data.data || [];
                })
                .catch(() => {
                    this.attributeOptions = [];
                })
                .finally(() => {
                    this.isLoadingAttributes = false;
                });
        },
        getBrands() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/products/brands/get')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.brands = data.data;
                    if (this.cachedData && this.cachedData.brand) {
                        const foundBrand = this.brands.find(b => b.id === this.cachedData.brand.id) || null;
                        // Update brand with translated name
                        this.$nextTick(() => {
                            if (foundBrand && this.translatedBrands && this.translatedBrands.length > 0) {
                                const translatedBrand = this.translatedBrands.find(b => b.id === foundBrand.id);
                                if (translatedBrand) {
                                    this.brand = { ...foundBrand, name: translatedBrand.name, title: translatedBrand.title };
                                } else {
                                    this.brand = foundBrand;
                                }
                            } else {
                                this.brand = foundBrand;
                            }
                        });
                    }
                });
        },
        getCountries() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/countries/active')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.countries = data.data;
                    if (this.cachedData && this.cachedData.made_in) {
                        this.made_in = this.countries.find(c => c.id === this.cachedData.made_in.id) || null;
                    }
                });
        },
        getTags() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/products/tags')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.tags = data.data;

                    // After tags are loaded, convert tag names to IDs for Select2 (if translations are already loaded)
                    if (this.id && this.languages.length > 0) {
                        this.$nextTick(() => {
                            this.convertTagNamesToIds();
                        });
                    }
                });
        },

        getAddonGroups() {
            if (!this.isFoodDeliveryModule) return;
            const url = this.isSellerRole ? '/seller/addons' : '/products/addons';
            axios.get(this.$apiUrl + url, { params: { per_page: 100 } })
                .then((response) => {
                    this.addonGroupOptions = response.data.data || [];
                    this.applySelectedAddonGroups();
                });
        },

        applySelectedAddonGroups() {
            if (!this.record || !this.record.addon_groups || !this.addonGroupOptions.length) {
                return;
            }
            const selectedIds = this.record.addon_groups.map(g => g.id);
            this.selectedAddonGroups = this.addonGroupOptions.filter(g => selectedIds.includes(g.id));
        },

        /**
         * Status label for dropdown. API returns status_name as object by lang code { en: "...", hi: "..." }.
         * Picks current app locale; fallback to status.status.
         */
        getStatusDisplayName(status) {
            if (!status) return '';
            const sn = status.status_name;
            if (sn == null) return status.status || '';
            if (typeof sn === 'string') return sn.trim() || status.status || '';
            if (typeof sn === 'object' && !Array.isArray(sn)) {
                const appLocale = window.appLocale || window.localStorage.getItem('lang') || 'en';
                const forLocale = sn[appLocale];
                if (forLocale != null && String(forLocale).trim() !== '') return String(forLocale).trim();
                const first = Object.values(sn).find(val => val != null && String(val).trim() !== '');
                return first != null ? String(first).trim() : (status.status || '');
            }
            return status.status || '';
        },
        getOrderStatus() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/order_statuses').then((response) => {
                this.isLoading = false
                let data = response.data;
                const statusesToRemoveIds = [6, 7, 8];
                this.order_status = data.data.filter(status => !statusesToRemoveIds.includes(status.id));
            });
        },
        validateBarcode() {
            const barcodePattern = /^[A-Za-z0-9-]+$/;

            if (barcodePattern.test(this.barcode)) {
                this.validationBarcodeMessage = '';
                this.isBarcodeValid = true;
            } else {
                this.validationBarcodeMessage = __('invalid_barcode_number', 'Invalid Barcode Number.');
                this.isBarcodeValid = false;
            }
        },
        // Keep what was typed: the field turns red and pfProblems('variants') blocks Next / Save until it is fixed.
        // 0 / empty = no discount.
        validateDiscountedPrice(input) {
            const discountedPrice = parseFloat(input.discounted_price);
            const actualPrice = parseFloat(input.packet_price);
            if (discountedPrice > 0 && discountedPrice >= actualPrice) {
                input.validationErrorDiscountedPrice = __('discounted_price_must_be_less_than_actual_price', 'Discounted Price must be less than Actual Price');
            } else {
                input.validationErrorDiscountedPrice = null;
            }
        },
        validateDiscountedPriceLoose(input) {
            const discountedPrice = parseFloat(input.loose_discounted_price);
            const actualPrice = parseFloat(input.loose_price);
            if (discountedPrice > 0 && discountedPrice >= actualPrice) {
                input.validationErrorDiscountedPriceLoose = __('discounted_price_must_be_less_than_actual_price', 'Discounted Price must be less than Actual Price');
            } else {
                input.validationErrorDiscountedPriceLoose = null;
            }
        },
        /* Every variant must be backed by an attribute value, and no value may be used twice. */
        comboKey(ids) {
            return (ids || []).slice().sort((a, b) => Number(a) - Number(b)).join('-');
        },
        validateVariantAttributeValues() {
            const seen = [];

            for (let i = 0; i < this.inputs.length; i++) {
                const valueId = this.inputs[i].attribute_value_id;

                if (!valueId) {
                    this.showError(__('please_select_attribute_value_for_variant') + ' ' + (i + 1));
                    return false;
                }

                const comboIds = (this.inputs[i].combo_value_ids && this.inputs[i].combo_value_ids.length)
                    ? this.inputs[i].combo_value_ids : [valueId];
                const key = this.comboKey(comboIds);

                if (seen.indexOf(key) !== -1) {
                    this.showError(__('variations_are_duplicate'));
                    return false;
                }
                seen.push(key);
            }
            return true;
        },
        getProduct() {
            this.isLoading = true;

            axios.get(this.$apiUrl + '/products/edit/' + this.id)
                .then((response) => {
                    let data = response.data;
                    if (data.status === 1) {
                        this.record = data.data

                        // Custom field values
                        this.customFieldExistingValues = (!this.clone && this.record.custom_field_values) ? this.record.custom_field_values : {};
                        this.applyCustomFieldValues();

                        this.name = this.record.name;
                        this.slug = this.record.slug;
                        this.barcode = this.record.barcode;
                        if (this.clone) {
                            this.name = '';
                            this.slug = '';
                            this.barcode = '';
                        }

                        this.seller_id = this.record.seller_id;
                        this.getSellerCategories();
                        this.getSeller();

                        this.tag_ids = this.record.tags.map(item => item.id);
                        this.applySelectedAddonGroups();

                        this.tax_id = this.record.tax_id;

                        const foundBrand = this.brands.find((item) => {
                            return item.id === this.record.brand_id;
                        });
                        // Update brand with translated name after brands are loaded
                        this.$nextTick(() => {
                            if (foundBrand && this.translatedBrands && this.translatedBrands.length > 0) {
                                const translatedBrand = this.translatedBrands.find(b => b.id === foundBrand.id);
                                if (translatedBrand) {
                                    this.brand = { ...foundBrand, name: translatedBrand.name, title: translatedBrand.title };
                                } else {
                                    this.brand = foundBrand;
                                }
                            } else {
                                this.brand = foundBrand;
                            }
                        });

                        /* The stored type is always packet/loose (the legacy stock semantics); the form
                           itself is always attribute-driven. */
                        this.suppressCategoryWatch = true;
                        this.category_id = this.record.category_id;
                        this.$nextTick(() => { this.suppressCategoryWatch = false; });
                        const attributesLoaded = this.loadAttributes();

                        this.manufacturer = (this.record.manufacturer != null && this.record.manufacturer !== "null") ? this.record.manufacturer : "";

                        // Load translations
                        this.loadTranslations();


                        this.made_in = this.countries.find((item) => {
                            return item.id == this.record.made_in;
                        });

                        this.tax_included_in_price = this.record.tax_included_in_price;

                        this.return_status = this.record.return_status;
                        this.return_days = this.record.return_days;
                        this.cancelable_status = this.record.cancelable_status;

                        this.till_status = this.record.till_status;
                        this.cod_allowed_status = this.record.cod_allowed;
                        this.require_prescription = this.record.require_prescription || 0;
                        this.max_allowed_quantity = this.record.total_allowed_quantity;
                        this.description = this.record.description;
                        this.is_approved = this.record.is_approved;
                        this.approvalStatus = this.record.is_approved;
                        this.status = this.record.status;
                        this.is_unlimited_stock = this.record.is_unlimited_stock;
                        this.main_image_path = this.record.image ? (this.$storageUrl + this.record.image) : "";
                        this.other_images = this.record.images;
                        this.image = this.record.image;
                        /* image_mode isn't persisted on the product itself - infer it from what
                           was actually saved: no main image but variants carry images means it
                           was saved as variant-wise. */
                        const anyVariantHasImages = (this.record.variants || []).some(v => v.images && v.images.length > 0);
                        this.image_mode = (!this.record.image && anyVariantHasImages) ? 'variant' : 'global';
                        this.meta_title = this.record.meta_title;
                        this.meta_keywords = this.record.meta_keywords;
                        this.schema_markup = this.record.schema_markup;
                        this.meta_description = this.record.meta_description;

                        // Set default language translation from main record
                        if (this.defaultLanguageId && this.translations[this.defaultLanguageId]) {
                            this.translations[this.defaultLanguageId].name = this.name;
                            // Convert tag_ids to tag names for translation
                            if (Array.isArray(this.tag_ids) && this.tag_ids.length > 0) {
                                const tagNames = this.tag_ids.map(tagId => {
                                    const tag = this.tags.find(t => t.id == tagId);
                                    return tag ? tag.name : tagId;
                                });
                                this.translations[this.defaultLanguageId].tags = tagNames.join(',');
                            } else {
                                this.translations[this.defaultLanguageId].tags = '';
                            }
                            this.translations[this.defaultLanguageId].manufacturer = this.manufacturer;
                            this.translations[this.defaultLanguageId].description = this.description;
                            this.translations[this.defaultLanguageId].meta_title = this.meta_title;
                            this.translations[this.defaultLanguageId].meta_keywords = this.meta_keywords;
                            this.translations[this.defaultLanguageId].schema_markup = this.schema_markup;
                            this.translations[this.defaultLanguageId].meta_description = this.meta_description;
                        }

                        let vm = this;
                        this.selectedAttributeValues = {};
                        // Rows backed by a real attribute value go through the same cartesian/merge
                        // reconciliation as the checkbox picker (see syncVariantsFromSelection) once
                        // attributeOptions has loaded, below - this is what stops a stray/incomplete
                        // saved variant (e.g. one whose combo no longer matches every checked
                        // attribute) from resurfacing as an orphan tab on every reload. Legacy rows
                        // (saved before the attribute system - no attribute_value_id) aren't part of
                        // the matrix and are always preserved as-is.
                        const loadedRows = [];
                        const legacyRows = [];
                        this.record.variants.forEach(function (item) {
                            // attribute_values[] is meant to be a superset that always includes the
                            // primary attribute_value_id alongside any secondary combo values (see
                            // syncVariantComboAttributeValues on the backend) - but don't rely on that
                            // blindly for the label/checkbox state, since legacy/bulk-edited rows can
                            // have an incomplete relation.
                            const allValues = item.attribute_values || [];
                            const comboValueIds = [item.attribute_value_id, ...allValues.map(v => v.id)].filter((id, idx, arr) => id && arr.indexOf(id) === idx);
                            const labels = allValues.map(v => v.value);

                            // Pre-check the matching attribute value checkboxes so the picker reflects saved combos.
                            const checkValue = (attributeId, valueId) => {
                                if (!attributeId || !valueId) return;
                                const current = vm.selectedAttributeValues[attributeId] || [];
                                if (!current.includes(valueId)) current.push(valueId);
                                vm.selectedAttributeValues[attributeId] = current;
                            };
                            allValues.forEach(v => checkValue(v.attribute_id, v.id));

                            const row = {
                                'id': (item.id) ? item.id : "",
                                'attribute_value_id': item.attribute_value_id ?? "",
                                'combo_value_ids': comboValueIds,
                                'label': labels.join(' / '),
                                'packet_price': item.price,
                                'packet_purchase_price': item.purchase_price,
                                'discounted_price': item.discounted_price,
                                'packet_stock': item.stock,
                                'packet_status': item.status,
                                'images': item.images || [],
                            };

                            if (item.attribute_value_id) {
                                loadedRows.push(row);
                            } else {
                                legacyRows.push(row);
                            }
                        });

                        Promise.resolve(attributesLoaded).then(() => {
                            if (vm.attributeOptions.length > 0) {
                                // Reconcile through the same key-based merge as the checkbox picker so
                                // this.inputs never diverges from the checked attribute values - any
                                // loaded row that isn't a full, valid combo across every currently
                                // checked attribute would normally be dropped here.
                                vm.inputs = loadedRows;
                                vm.syncVariantsFromSelection(legacyRows);

                                // A dropped row isn't just hidden - since it also never gets submitted
                                // on save, the backend's delete-orphans sync (ProductApisController::
                                // update) would silently delete it from the database with zero warning
                                // to the seller. Keep it visible instead (flagged), so it's included on
                                // save and the seller can see/fix/delete it deliberately.
                                const survivingIds = new Set(vm.inputs.filter(i => i.id).map(i => i.id));
                                const droppedRows = loadedRows.filter(row => row.id && !survivingIds.has(row.id));
                                if (droppedRows.length) {
                                    droppedRows.forEach(row => { row.orphan_combo = true; });
                                    vm.inputs = vm.inputs.concat(droppedRows);
                                }
                            } else {
                                // No attributes available for this category (e.g. removed since the
                                // variants were saved, or the attributes request failed) - nothing to
                                // reconcile against, so just show what was saved.
                                vm.inputs = loadedRows.concat(legacyRows);
                            }

                            if (vm.inputs.length === 0) {
                                vm.inputs = [{ 'name': '', 'packet_status': '', 'attribute_value_id': '' }];
                            }
                        });
                    } else {
                        this.showError(data.message);
                        setTimeout(() => {
                            this.$router.back();
                        }, 1000);
                    }
                }).catch(error => {
                    this.isLoading = false;
                    if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    }
                });
        },

        saveRecord: function () {
            // An invalid discounted price is kept in its field (marked red) instead of being cleared: refuse to save it.
            const variantProblem = this.pfProblems('variants');
            if (variantProblem) {
                const bad = this.$el && this.$el.querySelector ? this.$el.querySelector('input.is-invalid') : null;
                this.showError(variantProblem);
                if (bad) { bad.scrollIntoView({ behavior: 'smooth', block: 'center' }); bad.focus({ preventScroll: true }); }
                return;
            }
            // Validate default language
            if (!this.validateDefaultLanguage()) {
                return;
            }

            // Every variant must map to a distinct attribute value
            if (!this.validateVariantAttributeValues()) {
                return;
            }

            if (!this.validateCustomFields()) {
                return;
            }

            // These used the HTML `required` attribute on a native <select>; the dropdowns are AppSelect now.
            if (!this.isSellerRole && (this.seller_id === '' || this.seller_id === null || this.seller_id === undefined)) {
                this.showError(__('select_seller'));
                return;
            }
            if (this.cancelable_status === 1 && (this.till_status === '' || this.till_status === null || this.till_status === undefined)) {
                this.showError(__('select_order_status'));
                return;
            }
            if ((this.inputs || []).some(input => input.packet_status === '' || input.packet_status === null || input.packet_status === undefined)) {
                this.showError(__('select_status'));
                return;
            }

            this.isLoading = true;
            let vm = this;

            // Get default language translation for main table
            const defaultLang = this.languages.find(lang => lang.is_default === 1);
            if (!defaultLang) {
                vm.showError(__('default_language_not_found'));
                vm.isLoading = false;
                return;
            }

            const defaultTranslation = this.translations[defaultLang.id];

            let formData = new FormData();
            if (this.id) {
                formData.append('id', this.id);
                formData.append('deleteImageIds', JSON.stringify(this.deleteImageIds));
                // Uploaded images in their dragged order, one list for the product and one per variant.
                const imageOrder = [this.other_images, ...this.inputs.map(input => input.images)]
                    .map(list => (list || []).map(image => image.id))
                    .filter(ids => ids.length > 1);
                formData.append('imageOrder', JSON.stringify(imageOrder));
            }
            // Use default language values for main table
            formData.append('name', defaultTranslation.name || '');
            formData.append('slug', this.slug);
            formData.append('seller_id', this.seller_id);
            // Convert tag_ids array to comma-separated string for backend relationship
            const tagIdsString = Array.isArray(this.tag_ids) ? this.tag_ids.join(',') : (this.tag_ids || '');
            formData.append('tag_ids', tagIdsString);
            // Convert tag_ids to tag names for main products table tags column
            let tagsString = '';
            if (Array.isArray(this.tag_ids) && this.tag_ids.length > 0) {
                const tagNames = this.tag_ids.map(tagId => {
                    // If it's a number, find the tag name from tags array
                    if (typeof tagId === 'number' || (typeof tagId === 'string' && !isNaN(tagId))) {
                        const tag = this.tags.find(t => t.id == tagId);
                        return tag ? tag.name : tagId;
                    }
                    // If it's already a string (new tag), use it as is
                    return tagId;
                });
                tagsString = tagNames.join(',');
            } else if (this.tag_ids) {
                // Handle string case
                const tagIdsArray = String(this.tag_ids).split(',').map(t => t.trim());
                const tagNames = tagIdsArray.map(tagId => {
                    if (!isNaN(tagId)) {
                        const tag = this.tags.find(t => t.id == tagId);
                        return tag ? tag.name : tagId;
                    }
                    return tagId;
                });
                tagsString = tagNames.join(',');
            }
            formData.append('tags', tagsString);
            formData.append('tax_id', this.tax_id);
            formData.append('brand_id', this.brand ? this.brand.id : 0);
            formData.append('description', defaultTranslation.description || '');
            formData.append('type', this.type);
            formData.append('is_unlimited_stock', this.is_unlimited_stock);
            formData.append('barcode', (this.barcode != null && this.barcode !== undefined) ? String(this.barcode).trim() : '');
            formData.append('meta_title', defaultTranslation.meta_title || '');
            formData.append('meta_keywords', defaultTranslation.meta_keywords || '');
            formData.append('schema_markup', defaultTranslation.schema_markup || '');
            formData.append('meta_description', defaultTranslation.meta_description || '');
            (this.selectedAddonGroups || []).forEach((group) => {
                formData.append('addon_group_ids[]', group.id);
            });
            // FormData drops an empty list, so "all add-ons removed" would never reach the server: send it empty.
            if (this.addonGroupOptions.length && !(this.selectedAddonGroups || []).length) {
                formData.append('addon_group_ids', '');
            }

            /* Variants: the chosen attribute value replaces the old measurement + unit pair.
               The backend derives measurement / stock_unit_id / type from it. */
            for (let i = 0; i < this.inputs.length; i++) {

                formData.append('variant_id[]', (this.inputs[i].id) ? this.inputs[i].id : "");
                formData.append('attribute_value_id[]', this.inputs[i].attribute_value_id);

                const comboValueIds = (this.inputs[i].combo_value_ids && this.inputs[i].combo_value_ids.length)
                    ? this.inputs[i].combo_value_ids : [this.inputs[i].attribute_value_id];
                comboValueIds.forEach((valueId) => {
                    formData.append('combo_attribute_value_ids[' + i + '][]', valueId);
                });

                formData.append('packet_price[]', (this.inputs[i].packet_price != undefined) ? this.inputs[i].packet_price : 0);
                formData.append('packet_purchase_price[]', (this.inputs[i].packet_purchase_price != undefined) ? this.inputs[i].packet_purchase_price : 0);
                formData.append('discounted_price[]', (this.inputs[i].discounted_price != undefined) ? this.inputs[i].discounted_price : 0);
                formData.append('packet_stock[]', (this.inputs[i].packet_stock !== undefined && this.inputs[i].packet_stock !== '') ? this.inputs[i].packet_stock : 0);
                formData.append('packet_status[]', (this.inputs[i].packet_status != undefined) ? this.inputs[i].packet_status : 0);

                // Variant images are sent only while their upload box is on screen (variant-wise image mode),
                // as before; the files are the ones listed in the preview (variantFiles[i]), in its order.
                const packetRef = this.$refs['packet_variant_images_' + i];
                const packetZone = Array.isArray(packetRef) ? packetRef[0] : packetRef;
                if (packetZone && Array.isArray(this.variantFiles[i])) {
                    this.variantFiles[i].forEach(item => {
                        formData.append('packet_variant_images_' + i + '[]', item.file);
                    });
                }
            }

            formData.append('status', (this.status != undefined) ? this.status : 0);

            formData.append('category_id', this.category_id);
            formData.append('manufacturer', this.manufacturer || '');

            formData.append('made_in', this.made_in ? this.made_in.id : 0);

            formData.append('shipping_type', this.shipping_type);

            formData.append('pincode_ids_exc', this.pincode_ids_exc);

            formData.append('return_status', this.return_status);
            const returnDaysToStore = (parseInt(this.return_days, 10) > 0) ? this.return_days : 1;
            formData.append('return_days', returnDaysToStore);
            formData.append('cancelable_status', this.cancelable_status);
            formData.append('till_status', this.till_status);
            formData.append('cod_allowed_status', this.cod_allowed_status);
            formData.append('require_prescription', this.require_prescription);
            formData.append('max_allowed_quantity', this.max_allowed_quantity);

            formData.append('is_approved', this.is_approved);
            formData.append('tax_included_in_price', this.tax_included_in_price);
            formData.append('image_mode', this.image_mode);
            if (this.image) {
                formData.append('image', this.image);
            }
            // Other Images - Use files from images array to maintain correct indexing
            for (var i = 0; i < this.images.length; i++) {
                let file = this.images[i].file;
                formData.append('other_images[]', file);
            }

            // Clone: tell the server which of the source product's images are still on the form, so it copies them.
            if (this.clone) {
                formData.append('clone_from', this.id);
                if (this.image_mode === 'variant') {
                    this.inputs.forEach((input, index) => (input.images || []).forEach(image => {
                        formData.append('copy_variant_image_ids[' + index + '][]', image.id);
                    }));
                } else {
                    (this.other_images || []).forEach(image => formData.append('copy_image_ids[]', image.id));
                }
            }

            // Sync manufacturer to default language translation before saving
            if (this.defaultLanguageId && this.translations[this.defaultLanguageId]) {
                this.translations[this.defaultLanguageId].manufacturer = this.manufacturer;
            }

            // Sync tags for all languages before saving (ensure translation.tags is up to date)
            this.languages.forEach(language => {
                if (this.translations[language.id]) {
                    this.handleTagChange(language.id);
                }
            });

            // Prepare translations array
            const allTranslations = [];
            this.languages.forEach(language => {
                const translation = this.translations[language.id];
                // Convert tag IDs to tag names for translation (for all languages)
                let tagsValue = translation.tags || '';

                // Get tag IDs for this language
                let tagIds = [];
                if (language.is_default) {
                    tagIds = Array.isArray(this.tag_ids) ? this.tag_ids : (this.tag_ids ? String(this.tag_ids).split(',').map(t => t.trim()).filter(t => t) : []);
                } else {
                    const langTagIds = this.tagIdsByLanguage[language.id];
                    if (langTagIds) {
                        tagIds = Array.isArray(langTagIds) ? langTagIds : (String(langTagIds).split(',').map(t => t.trim()).filter(t => t));
                    }
                }

                // Convert tag IDs to tag names (only if we have tag IDs)
                // If tagIds is empty but translation.tags already has a value, use that (it was already converted by handleTagChange)
                if (tagIds.length > 0) {
                    const tagNames = tagIds.map(tagId => {
                        // If it's a number, find the tag name from tags array
                        if (typeof tagId === 'number' || (typeof tagId === 'string' && !isNaN(tagId))) {
                            const tag = this.tags.find(t => t.id == tagId);
                            return tag ? tag.name : tagId;
                        }
                        // If it's already a string (new tag), use it as is
                        return tagId;
                    });
                    tagsValue = tagNames.join(',');
                } else if (!tagsValue && translation.tags) {
                    // If no tagIds but translation.tags exists, use it (already converted)
                    tagsValue = translation.tags;
                }

                // For default language, use manufacturer from main field
                if (language.is_default) {
                    translation.manufacturer = this.manufacturer || '';
                }
                allTranslations.push({
                    language_id: language.id,
                    name: translation.name || '',
                    tags: tagsValue,
                    manufacturer: translation.manufacturer || '',
                    description: translation.description || '',
                    meta_title: translation.meta_title || '',
                    meta_keywords: translation.meta_keywords || '',
                    schema_markup: translation.schema_markup || '',
                    meta_description: translation.meta_description || '',
                });
            });
            formData.append('translations', JSON.stringify(allTranslations));

            if (this.customFields.length) {
                const textValues = {};
                this.customFields.forEach(field => {
                    if (field.type !== 'file') {
                        textValues[field.id] = this.customFieldValues[field.id] || '';
                    } else if (this.customFieldExistingValues[field.id] && !this.customFieldFiles[field.id]) {
                        // Keep the previously uploaded file path if a new one wasn't chosen
                        textValues[field.id] = this.customFieldExistingValues[field.id];
                    }
                });
                formData.append('custom_field_values', JSON.stringify(textValues));

                this.customFields.forEach(field => {
                    if (field.type === 'file' && this.customFieldFiles[field.id]) {
                        formData.append('custom_field_file_' + field.id, this.customFieldFiles[field.id]);
                    }
                });
            }

            let url = this.$apiUrl + '/products/save';
            if (this.clone) {

                url = this.$apiUrl + '/products/save';
            } else if (this.id) {
                url = this.$apiUrl + '/products/update';
            }

            axios.post(url, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            }).then(async res => {
                let data = res.data;

                if (data.status === 1) {
                    const videosNote = __('uploading_videos_please_wait', 'Uploading videos, please wait…');
                    // Videos chosen in the form are uploaded now that the product exists (each checked again on the server).
                    const videos = this.$refs.productVideos;
                    const savedId = (data.data && data.data.id) || (!this.clone && this.id);
                    if (videos && savedId && videos.hasPending()) {
                        this.savingStep = videosNote;
                        const failed = await videos.uploadPending(savedId);
                        if (failed) {
                            this.showError(__('some_videos_not_uploaded', 'The product was saved, but some videos could not be uploaded. Open the product to try again.'));
                        }
                    }
                    if (this.image_mode === 'variant' && savedId) {
                        const variantIds = (data.data && data.data.variant_ids) || {};
                        let failed = 0;
                        for (let i = 0; i < this.inputs.length; i++) {
                            const field = [].concat(this.$refs['variantVideos_' + i] || [])[0];
                            if (field && variantIds[i] && field.hasPending()) {
                                this.savingStep = videosNote;
                                failed += await field.uploadPending(savedId, variantIds[i]);
                            }
                        }
                        if (failed) {
                            this.showError(__('some_videos_not_uploaded', 'The product was saved, but some videos could not be uploaded. Open the product to try again.'));
                        }
                    }
                    this.skipCache = true;
                    localStorage.removeItem(this.productDraftKey);
                    this.draftRestoredAt = null;
                    // Saved: leaving now must not ask about unsaved changes.
                    this.captureFormBaseline();

                    // Back to the list as it was (search, filters and page live in its URL): history back when
                    // the list is the previous page, else open the list.
                    const redirectAfterSave = () => {
                        vm.isLoading = false;
                        vm.savingStep = '';
                        const listPath = vm.loggedUser?.role?.name === "Seller" ? '/seller/manage_products' : '/manage_products';
                        const back = window.history.state && window.history.state.back;
                        if (typeof back === 'string' && back.split('?')[0] === listPath) {
                            vm.$router.back();
                        } else {
                            vm.$router.push({ path: listPath });
                        }
                    };

                    // A variant that couldn't actually be removed (tied to past order history)
                    // is kept in place server-side instead of silently vanishing - tell the
                    // seller which ones, instead of letting them believe removal succeeded only
                    // to see the variant reappear on the next reload.
                    const keptVariants = data.data && data.data.kept_variants;
                    if (keptVariants && keptVariants.length) {
                        this.$swal.fire({
                            title: __('some_variants_were_kept', 'Some variants were kept'),
                            text: (__('these_variants_have_order_history_and_were_not_removed', 'These variants are tied to past orders and were not removed')) + ': ' + keptVariants.join(', '),
                            icon: 'info',
                            confirmButtonColor: 'var(--theme-error-500)',
                        }).then(() => {
                            redirectAfterSave();
                        });
                        return;
                    }

                    this.showMessage("success", data.message); // toast: stays visible on the list
                    redirectAfterSave();
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isLoading = false;
                this.showError(__('something_went_wrong', 'Something went wrong!'));
            });
        },
        deleteImage(index, id, productImage, key = "") {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('you_want_be_able_to_revert_this'),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                if (result.value) {
                    this.deleteImageIds.push(id);
                    if (productImage) {
                        this.other_images.splice(index, 1);
                    } else {
                        this.inputs[key].images.splice(index, 1);
                    }
                }
            });
        },

        saveCache: function () {
            if (this.id || this.clone || this.skipCache) return;
            // Nothing typed yet (and no draft open): keep no draft, so the next visit does not show an empty one.
            if (!this.draftRestoredAt && !this.isFormDirty) return;
            try {
                const data = {
                    name: this.name, slug: this.slug, seller_id: this.seller_id, tag_ids: this.tag_ids,
                    tax_id: this.tax_id, brand: this.brand ? { id: this.brand.id } : null,
                    description: this.description, type: this.type, is_unlimited_stock: this.is_unlimited_stock,
                    barcode: this.barcode, meta_title: this.meta_title,
                    meta_keywords: this.meta_keywords, schema_markup: this.schema_markup,
                    meta_description: this.meta_description, category_id: this.category_id,
                    manufacturer: this.manufacturer,
                    made_in: this.made_in ? { id: this.made_in.id } : null, return_status: this.return_status,
                    return_days: (parseInt(this.return_days, 10) > 0) ? this.return_days : 1,
                    cancelable_status: this.cancelable_status,
                    till_status: this.till_status, cod_allowed_status: this.cod_allowed_status,
                    max_allowed_quantity: this.max_allowed_quantity, is_approved: this.is_approved,
                    tax_included_in_price: this.tax_included_in_price, status: this.status,
                    inputs: JSON.parse(JSON.stringify(this.inputs, (key, value) => key === 'video_box' ? undefined : value)), useCustomPrompt: this.useCustomPrompt,
                    customPrompt: this.customPrompt,
                    tagIdsByLanguage: JSON.parse(JSON.stringify(this.tagIdsByLanguage)),
                    translations: JSON.parse(JSON.stringify(this.translations)),
                    timestamp: Date.now()
                };
                localStorage.setItem(this.productDraftKey, JSON.stringify(data));
            } catch (e) { }
        },

        restoreCache: function () {
            try {
                const cached = localStorage.getItem(this.productDraftKey);
                if (!cached) return;
                const data = JSON.parse(cached);
                // Drafts are kept 7 days.
                if (!data.timestamp || Date.now() - data.timestamp > 7 * 24 * 60 * 60 * 1000) {
                    localStorage.removeItem(this.productDraftKey);
                    return;
                }
                this.cachedData = data;
                this.draftRestoredAt = data.timestamp;
                Object.keys(data).forEach(key => {
                    if (key === 'timestamp' || key === 'brand' || key === 'made_in' || key === 'translations' || key === 'tagIdsByLanguage') return;
                    // seller_id is always the logged-in seller's own id for a seller - never let a stale
                    // cache (e.g. left over from an admin's in-progress form for a different seller) override it.
                    if (key === 'seller_id' && this.isSellerRole) return;
                    if ((key in this)) this[key] = data[key] !== undefined ? data[key] : this[key];
                });

                // Restore per-language translation data.
                // At this point initializeTranslations() has already run (it's called inside
                // fetchActiveLanguages before restoreCache, so this.translations already has
                // valid language-keyed slots we can safely overwrite.
                if (data.translations && this.languages && this.languages.length > 0) {
                    this.languages.forEach(language => {
                        if (data.translations[language.id]) {
                            this.translations[language.id] = {
                                ...this.translations[language.id],
                                ...data.translations[language.id]
                            };
                        }
                    });
                }
                // Restore per-language tag ID selections.
                if (data.tagIdsByLanguage && this.languages && this.languages.length > 0) {
                    Object.keys(data.tagIdsByLanguage).forEach(languageId => {
                        this.tagIdsByLanguage[languageId] = data.tagIdsByLanguage[languageId];
                    });
                }

                if (data.brand && this.brands && this.brands.length) {
                    const foundBrand = this.brands.find(b => b.id === data.brand.id) || null;
                    // Update brand with translated name
                    this.$nextTick(() => {
                        if (foundBrand && this.translatedBrands && this.translatedBrands.length > 0) {
                            const translatedBrand = this.translatedBrands.find(b => b.id === foundBrand.id);
                            if (translatedBrand) {
                                this.brand = { ...foundBrand, name: translatedBrand.name, title: translatedBrand.title };
                            } else {
                                this.brand = foundBrand;
                            }
                        } else {
                            this.brand = foundBrand;
                        }
                    });
                }
                if (data.made_in && this.countries && this.countries.length) {
                    this.made_in = this.countries.find(c => c.id === data.made_in.id) || null;
                }
                if (this.seller_id) {
                    this.$nextTick(() => { this.getSellerCategories(); this.getSeller(); });
                }
            } catch (e) {
                localStorage.removeItem(this.productDraftKey);
                this.draftRestoredAt = null;
            }
        },

        // "Draft restored · Discard": empty the form and forget the draft.
        discardDraft() {
            this.resetFormValues();
        },

        clearForm: function () {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('you_want_be_able_to_revert_this'),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                if (result.value) this.resetFormValues();
            });
        },

        // Empty the form (Clear, Discard draft) and remove the saved draft.
        resetFormValues() {
            if (this.$refs['my-form']) this.$refs['my-form'].reset();
            this.suppressCategoryWatch = true;
            this.$nextTick(() => { this.suppressCategoryWatch = false; });
            Object.assign(this, {
                name: '', slug: '', seller_id: 0, tag_ids: '', tax_id: 0, brand: null,
                description: '', type: 'attribute', is_unlimited_stock: 0,
                barcode: '', meta_title: '', meta_keywords: '', schema_markup: '',
                meta_description: '', category_id: '', manufacturer: '',
                made_in: null, return_status: 0, return_days: 1, cancelable_status: 0,
                categoryOptions: '<option value="">' + __('select_category') + '</option>',
                till_status: '', cod_allowed_status: 0, max_allowed_quantity: 0,
                is_approved: 1, tax_included_in_price: 0, status: 1, loose_stock: 0,
                loose_stock_unit_id: '', inputs: [{ 'name': '', 'packet_status': '', 'attribute_value_id': '' }],
                selectedAttributeValues: {},
                image: null, main_image_path: '', main_image_name: '', other_images: null,
                images: [], variantFiles: {}, deleteImageIds: [], useCustomPrompt: false, customPrompt: '',
                tagIdsByLanguage: {}, activeLanguageTab: 0,
                customFieldValues: {}, customFieldFiles: {}, customFieldExistingValues: {},
            });
            this.applyCustomFieldValues();
            this.tag_ids = [];
            this.initializeTranslations();
            localStorage.removeItem(this.productDraftKey);
            this.draftRestoredAt = null;
            // A seller always adds products for its own store.
            if (this.isSellerRole && this.login_user && this.login_user.seller) this.seller_id = this.login_user.seller.id;
            // The emptied form is the new "clean" state (no leave warning, no empty draft saved).
            this.captureFormBaseline();
            this.ucSettle();
        },

        debouncedSave: function () {
            if (this.cacheTimer) clearTimeout(this.cacheTimer);
            this.cacheTimer = setTimeout(() => this.saveCache(), 500);
        }
    },
    watch: {
        // Sections appear/disappear with the language tab and custom fields: keep the step in range, re-observe.
        pfSteps(list) {
            if (this.pfStep > list.length - 1) this.pfStep = Math.max(0, list.length - 1);
            this.$nextTick(this.pfObserve);
        },
        // Watch currentLanguageId to update selected brand name when language changes
        currentLanguageId: function (newVal, oldVal) {
            if (newVal && this.brand && this.translatedBrands && this.translatedBrands.length > 0) {
                // Find the translated brand from translatedBrands
                const translatedBrand = this.translatedBrands.find(b => b.id === this.brand.id);
                if (translatedBrand) {
                    // Update the brand object with translated name
                    this.brand = { ...this.brand, name: translatedBrand.name, title: translatedBrand.title };
                }
            }
        },
        // Watch translatedBrands to update selected brand when brands are loaded or language changes
        translatedBrands: {
            handler: function (newVal) {
                if (newVal && newVal.length > 0 && this.brand && this.brand.id) {
                    // Find the translated brand from translatedBrands
                    const translatedBrand = newVal.find(b => b.id === this.brand.id);
                    if (translatedBrand) {
                        // Update the brand object with translated name
                        this.brand = { ...this.brand, name: translatedBrand.name, title: translatedBrand.title };
                    }
                }
            },
            deep: true
        },
        // Watch activeLanguageTab to ensure Select2 updates when switching tabs
        activeLanguageTab: function (newTab, oldTab) {
            // Force Select2 to update when switching language tabs
            this.$nextTick(() => {
                // Trigger conversion again to ensure tagIdsByLanguage is set
                if (this.tags && this.tags.length > 0 && this.languages.length > 0) {
                    this.convertTagNamesToIds();
                }
            });
        },
        // Auto-save form data to cache (debounced)
        name: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        slug: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        seller_id: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        tag_ids: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        tax_id: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        brand: { handler: function () { if (!this.id && !this.clone) this.debouncedSave(); }, deep: true },
        description: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        type: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        is_unlimited_stock: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        barcode: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        meta_title: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        meta_keywords: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        schema_markup: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        meta_description: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        category_id: function (newVal, oldVal) {
            if (!this.id && !this.clone) this.debouncedSave();
            if (newVal !== oldVal && !this.suppressCategoryWatch) {
                this.selectedAttributeValues = {};
                this.inputs = [{ 'name': '', 'packet_status': '', 'attribute_value_id': '' }];
                this.loadAttributes();
            }
        },
        manufacturer: function () {
            // Sync manufacturer to default language translation
            if (this.defaultLanguageId && this.translations[this.defaultLanguageId]) {
                this.translations[this.defaultLanguageId].manufacturer = this.manufacturer;
            }
            if (!this.id && !this.clone) this.debouncedSave();
        },
        made_in: { handler: function () { if (!this.id && !this.clone) this.debouncedSave(); }, deep: true },
        return_status: function () {
            // When user turns off returnable, default return_days to 1 if empty/0
            if (Number(this.return_status) === 0 && (parseInt(this.return_days, 10) || 0) <= 0) {
                this.return_days = 1;
            }
            if (!this.id && !this.clone) this.debouncedSave();
        },
        return_days: function () {
            // When days cleared or set to 0 (e.g. returnable off), keep default 1 in memory for next save
            if ((this.return_days === '' || this.return_days === null || parseInt(this.return_days, 10) <= 0) && Number(this.return_status) === 0) {
                this.return_days = 1;
            }
            if (!this.id && !this.clone) this.debouncedSave();
        },
        cancelable_status: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        till_status: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        cod_allowed_status: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        max_allowed_quantity: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        is_approved: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        tax_included_in_price: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        status: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        loose_stock: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        loose_stock_unit_id: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        inputs: { handler: function () { if (!this.id && !this.clone) this.debouncedSave(); }, deep: true },
        useCustomPrompt: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        customPrompt: function () { if (!this.id && !this.clone) this.debouncedSave(); },
        translations: { handler: function () { if (!this.id && !this.clone) this.debouncedSave(); }, deep: true }
        ,
        tagIdsByLanguage: { handler: function () { if (!this.id && !this.clone) this.debouncedSave(); }, deep: true }
    },

};
</script>
<style scoped>
/* "Draft restored · Discard" note above the new-product form (same look as components/FormDraftBanner.vue) */
.pf-draft-note {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px 12px;
    margin-bottom: 12px;
    padding: 8px 12px;
    border-radius: var(--ui-radius);
    border: 1px solid color-mix(in srgb, var(--theme-info-500) 40%, transparent);
    background: color-mix(in srgb, var(--theme-info-500) 10%, transparent);
    color: var(--ui-text);
    font-size: 13px;
}
.pf-draft-note > .bi { color: var(--theme-info-500); font-size: 16px; }
.pf-draft-note__text { flex: 1 1 180px; min-width: 0; color: var(--ui-text) !important; }
.pf-draft-note__discard {
    background: var(--ui-surface);
    color: var(--ui-text);
    border: 1px solid var(--ui-border-strong);
}
.pf-draft-note__discard:hover,
.pf-draft-note__discard:focus-visible { background: var(--ui-surface-muted); color: var(--ui-heading); }

/* Seller: discount % and estimated earnings under the discounted price */
.pf-earn { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; margin-top: 6px; font-size: 12px; color: var(--ui-text-muted); }
.pf-earn__off {
    padding: 1px 8px; border-radius: 999px; font-weight: 600;
    color: var(--theme-success-500); background: color-mix(in srgb, var(--theme-success-500) 12%, transparent);
    border: 1px solid color-mix(in srgb, var(--theme-success-500) 35%, transparent);
}
.pf-earn__text strong { color: var(--ui-heading); }
:global(body.theme-dark) .pf-earn span.pf-earn__text { color: var(--ui-text-muted) !important; }
:global(body.theme-dark) .pf-earn span.pf-earn__off { color: var(--theme-success-500) !important; }

/* Variant matrix: compact strip, count left and the action right (was a full-width info alert with a floating button) */
.pf-gen-bar {
    display: flex; align-items: center; flex-wrap: wrap; gap: 8px 12px; margin: 4px 0 8px;
    padding: 8px 8px 8px 14px; border-radius: 10px;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border);
}
.pf-gen-bar__count { font-size: 13.5px; color: var(--ui-text-muted); }
.pf-gen-bar__count strong { color: var(--ui-heading, var(--ui-text)); font-size: 15px; }
.pf-gen-bar__btn { margin-inline-start: auto; display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; }

/* ---------- Form layout: single page (section list) / stepper ---------- */
.pf-layout-switch {
    display: inline-flex; padding: 3px; gap: 2px; border-radius: 10px;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border);
}
.pf-layout-switch button {
    border: 0; background: none; color: var(--ui-text-muted); font-weight: 600; font-size: 13px;
    padding: 6px 12px; border-radius: 8px; cursor: pointer; white-space: nowrap;
}
.pf-layout-switch button.on { background: var(--ui-surface); color: var(--ui-heading, var(--ui-text)); box-shadow: 0 1px 3px rgba(0, 0, 0, .12); }
body.theme-dark .pf-layout-switch button.on { background: var(--theme-primary-500); color: #fff; }
.pf-layout-switch button:not(.on):hover { color: var(--ui-text); }
.pf-section-sub { margin: 4px 0 0; font-size: 13px; color: var(--ui-text-muted); font-weight: 400; }
.pf-section { scroll-margin-top: calc(var(--pf-top, 120px) + 4px); }

.pf-nav { position: sticky; top: var(--pf-top, 120px); display: flex; flex-direction: column; gap: 2px; }
/* !important: the panel's global link colour would make every item green */
body .product-form-page .pf-nav a.pf-nav-link {
    display: flex; align-items: center; gap: 10px; padding: 9px 12px; border-radius: 10px;
    color: var(--ui-text-muted) !important; text-decoration: none; font-weight: 600; font-size: 13.5px;
}
body .product-form-page .pf-nav a.pf-nav-link:hover { background: var(--ui-surface); color: var(--ui-text) !important; }
body .product-form-page .pf-nav a.pf-nav-link.active { background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent); color: var(--theme-primary-500) !important; }
.pf-dot { width: 16px; height: 16px; flex: 0 0 16px; border-radius: 50%; border: 2px solid var(--ui-border-strong); display: grid; place-items: center; }
.pf-nav a.done .pf-dot { background: var(--theme-success-500); border-color: var(--theme-success-500); }
.pf-nav a.done .pf-dot::after { content: "✓"; color: #fff; font-size: 9px; font-weight: 800; }

.pf-stepper {
    position: sticky; top: var(--pf-top, 120px); z-index: 1020; box-shadow: 0 6px 18px rgba(0, 0, 0, .08);
    list-style: none; margin: 0 0 16px; padding: 8px; display: flex; gap: 4px; overflow-x: auto;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 12px;
}
.pf-stepper li { flex: 1 1 0; min-width: 120px; }
.pf-stepper button {
    width: 100%; display: flex; align-items: center; gap: 8px; border: 0; background: none; color: var(--ui-text-muted);
    padding: 8px 10px; border-radius: 9px; font-weight: 600; font-size: 13px; text-align: start; cursor: pointer;
}
.pf-stepper button:disabled { opacity: .55; cursor: not-allowed; }
.pf-stepper button:not(:disabled):hover { background: var(--ui-surface-muted); }
.pf-num {
    width: 26px; height: 26px; flex: 0 0 26px; border-radius: 50%; display: grid; place-items: center; font-size: 12px;
    border: 2px solid var(--ui-border-strong);
}
.pf-stepper button.done .pf-num { background: var(--theme-success-500); border-color: var(--theme-success-500); color: #fff; }
.pf-stepper button.cur { background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent); color: var(--theme-primary-500); }
.pf-stepper button.cur .pf-num { background: var(--theme-primary-500); border-color: var(--theme-primary-500); color: #fff; }

.pf-stepbar {
    position: sticky; bottom: 12px; z-index: 20; display: flex; align-items: center; gap: 12px; margin-top: 4px;
    padding: 10px 12px; background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 12px;
    box-shadow: 0 10px 28px rgba(0, 0, 0, .14);
}
.pf-stepbar__where { flex: 1; min-width: 0; display: flex; flex-direction: column; font-size: 12.5px; color: var(--ui-text-muted); }
.pf-stepbar__where b { color: var(--ui-heading, var(--ui-text)); font-size: 14px; }
.pf-stepbar__bar { display: block; height: 4px; margin-top: 6px; border-radius: 999px; background: var(--ui-border); overflow: hidden; }
.pf-stepbar__bar i { display: block; height: 100%; background: var(--theme-primary-500); transition: width .25s; }
/* In the stepper the bar above saves; the per-card save rows are for the single page. */
.pf-layout-stepper .product-form-actions { display: none !important; }
/* Divider between a variant's videos and its images (only when the video box is shown) */
.variant-videos:has(.pv-field) + .variant-images {
    border-top: 1px solid var(--ui-border);
    padding-top: 16px;
}

/* Category dropdown as a tree: bold parents, connector lines to their children */
.cat-tree { display: flex; align-items: stretch; margin-block: -7px; }
.cat-tree__guide { position: relative; flex: none; width: 20px; }
.cat-tree__guide.is-line::before,
.cat-tree__guide.is-tee::before,
.cat-tree__guide.is-end::before {
    content: '';
    position: absolute;
    top: 0;
    bottom: 0;
    inset-inline-start: 6px;
    border-inline-start: 1px solid var(--ui-border-strong);
}
.cat-tree__guide.is-end::before { bottom: 50%; }
.cat-tree__guide.is-tee::after,
.cat-tree__guide.is-end::after {
    content: '';
    position: absolute;
    top: 50%;
    inset-inline-start: 6px;
    width: 10px;
    border-top: 1px solid var(--ui-border-strong);
}
.cat-tree__name { padding-block: 7px; min-width: 0; }
.cat-tree__name.is-parent { font-weight: 700; }
@media (max-width: 767.98px) {
    .pf-stepper .pf-lbl { display: none; } .pf-stepper button.cur .pf-lbl { display: inline; }
    .pf-stepper li { min-width: 44px; flex: 0 0 auto; }
    .pf-stepbar { bottom: 0; border-radius: 12px 12px 0 0; }
    .pf-stepbar__where small { display: none; }
}

/* Quick add: "+ Category" / "+ Attribute" chips beside the Category label */
.pf-label-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; }
.pf-quick-add { display: flex; gap: 6px; flex-wrap: wrap; }
.pf-chip {
    display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px; cursor: pointer;
    border: 1px dashed var(--theme-primary-500, #f59e0b); background: var(--ui-primary-soft, transparent);
    color: var(--theme-primary-500, #f59e0b); font-size: 12.5px; font-weight: 600; line-height: 1.5;
}
.pf-chip:hover:not(:disabled) { border-style: solid; }
.pf-chip:disabled { opacity: .5; cursor: not-allowed; }
.pf-chip:focus-visible, .pf-attr-edit:focus-visible { outline: 2px solid var(--theme-primary-500, #f59e0b); outline-offset: 2px; }
.pf-chip i { font-size: 10px; }
/* Attribute name + edit pencil in the variant matrix */
.pf-attr-head { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
.pf-attr-edit {
    width: 26px; height: 26px; border-radius: 6px; display: inline-grid; place-items: center; cursor: pointer;
    border: 1px solid var(--ui-border, rgba(148,163,184,.4)); background: transparent; color: var(--ui-text-muted, #8a8f98); font-size: 11px;
}
.pf-attr-edit:hover { color: var(--theme-primary-500, #f59e0b); border-color: var(--theme-primary-500, #f59e0b); }

@import "../../../../node_modules/vue-multiselect/dist/vue-multiselect.min.css";

/* AI Generate Button Styles */
.ai-generate-btn {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: all 0.3s ease;
}

.ai-generate-btn:disabled {
    opacity: 0.9;
    cursor: not-allowed;
    background: linear-gradient(90deg, var(--theme-primary-500) 0%, var(--theme-primary-600) 100%);
    border-color: var(--theme-primary-500);
    color: var(--theme-neutral-50);
}

/* AI Spinner Animation */
.ai-spinner {
    display: inline-block;
    width: 16px;
    height: 16px;
    border: 2px solid color-mix(in srgb, var(--theme-neutral-50) 30%, transparent);
    border-radius: 50%;
    border-top-color: var(--theme-neutral-50);
    animation: ai-spin 0.8s ease-in-out infinite;
}

@keyframes ai-spin {
    to {
        transform: rotate(360deg);
    }
}

/* AI Text Animation - Pulsing effect */
.ai-text-animate {
    animation: ai-pulse 1.5s ease-in-out infinite;
}

@keyframes ai-pulse {

    0%,
    100% {
        opacity: 1;
    }

    50% {
        opacity: 0.6;
    }
}

.variant-image-preview-list {
    gap: 8px;
    margin-top: 8px;
}

.variant-image-preview-item {
    position: relative;
    width: 90px;
    cursor: grab;
}

.variant-image-preview-item:active {
    cursor: grabbing;
}

.variant-image-preview-item .custom-image {
    width: 90px;
    height: 90px;
    object-fit: cover;
}

.variant-image-preview-item .btn-remove {
    position: absolute;
    top: -7px;
    right: -7px;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    padding: 0;
    border: 2px solid var(--ui-surface);
    border-radius: 50%;
    background: var(--theme-error-500);
    color: #fff;
    font-size: 11px;
    line-height: 1;
    box-shadow: var(--ui-shadow);
    cursor: pointer;
    transition: transform 0.15s, filter 0.15s;
}

.variant-image-preview-item .btn-remove:hover,
.variant-image-preview-item .btn-remove:focus-visible {
    filter: brightness(0.9);
    transform: scale(1.1);
}

/* ===== Redesign: sectioned form (cards with header, 2-col grid, sticky actions) ===== */
.product-form-page .card {
    margin-bottom: 20px;
}

.product-form-page .card > .card-header h4 {
    font-size: 16px;
    font-weight: 700;
    color: var(--ui-heading);
    margin-bottom: 0;
}

.product-form-page .form-group > label,
.product-form-page .form-group > div > label,
.product-form-page .form-group label.control-label {
    display: inline-block;
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-text);
    margin-bottom: 6px;
}

/* Language tabs: underline style */
.product-form-page :deep(.product-lang-tabs .nav-tabs) {
    border-bottom: 1px solid var(--ui-border);
    flex-wrap: nowrap;
    overflow-x: auto;
    overflow-y: hidden;
}

.product-form-page :deep(.product-lang-tabs .nav-tabs .nav-link) {
    white-space: nowrap;
    font-size: 14px;
    font-weight: 600;
    padding: 10px 14px;
    margin-bottom: -1px;
}

.product-form-page :deep(.product-lang-tabs .nav-tabs .nav-link .text-primary) {
    color: inherit !important;
}

.product-form-page :deep(.product-lang-tabs .nav-tabs .nav-link.active .text-primary),
.product-form-page :deep(.product-lang-tabs .nav-tabs .nav-link.active) {
    color: var(--theme-primary-600) !important;
}

/* Approved / not approved toggle: shared .segmented-toggle (custom-egrocer.scss) */

/* Variants card: sub-sections and the active variant panel */
.product-form-subsection {
    padding-top: 16px;
    margin-top: 8px;
    border-top: 1px solid var(--ui-border);
}

.product-form-subsection h5 {
    font-size: 14px;
    font-weight: 700;
    color: var(--ui-heading);
}

.product-variant-panel {
    border: 1px solid var(--ui-border) !important;
    border-radius: var(--ui-radius-lg) !important;
    background: var(--ui-surface-muted);
    /* !important: a dark list-group rule removed the padding, so title and fields touched the border */
    padding: 18px 20px 6px !important;
}
.product-variant-panel > .row { margin-left: 0; margin-right: 0; }
.product-variant-panel > .row > [class*="col"] { padding-left: 8px; padding-right: 8px; }
.product-variant-panel > .row > .col-md-12:first-child strong { display: block; font-size: 15px; margin-bottom: 4px; }

.product-variants-body :deep(.btn-group-toggle .btn),
.product-form-page :deep(.btn-group-toggle .btn) {
    font-size: 13px;
    padding: 8px 14px;
}

/* Form actions: bottom-right, kept in view while scrolling a long card */
.product-form-actions {
    position: sticky;
    bottom: 0;
    z-index: 5;
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 8px;
    background: var(--ui-surface) !important;
    border-radius: 0 0 var(--ui-radius-lg) var(--ui-radius-lg) !important;
    box-shadow: 0 -6px 16px color-mix(in srgb, var(--theme-neutral-900) 6%, transparent);
}

/* The form's own action bar, a card of its own below the last section */
.product-form-actions--page {
    flex-direction: row;
    padding: 12px 20px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg) !important;
}

.product-form-actions .btn {
    min-width: 96px;
}

@media (max-width: 575.98px) {
    .product-form-actions .btn {
        flex: 1 1 0;
        min-width: 0;
    }

    .product-form-header-action .btn {
        white-space: nowrap;
    }

    .ai-generate-btn {
        width: 100%;
        justify-content: center;
        margin-right: 0 !important;
    }
}
</style>

<style>
/* Variant matrix value chips: selected = solid brand colour with a tick, unselected = neutral outline.
   (The panel's global .btn-outline-primary keeps the outline even when checked, so both looked the same.) */
.pf-value-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.pf-value-chips .form-check,
.pf-value-chips > div {
    margin: 0 !important;
    padding: 0;
}

.pf-value-chips .btn-outline-primary {
    border: 1px solid var(--ui-border-strong) !important;
    background: transparent !important;
    color: var(--ui-text) !important;
    font-weight: 500;
    border-radius: var(--ui-radius);
}

.pf-value-chips .btn-outline-primary:hover {
    border-color: var(--theme-primary-500) !important;
    color: var(--theme-primary-600, var(--theme-primary-500)) !important;
}

.pf-value-chips .btn-check:checked + .btn-outline-primary,
.pf-value-chips .btn-outline-primary.active {
    background: var(--theme-primary-500) !important;
    border-color: var(--theme-primary-500) !important;
    color: #fff !important;
    font-weight: 600;
}

.pf-value-chips .btn-check:focus-visible + .btn-outline-primary {
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-primary-500) 30%, transparent);
}

.pf-value-chip__tick {
    margin-inline-end: 6px;
    font-size: 11px;
}
</style>
