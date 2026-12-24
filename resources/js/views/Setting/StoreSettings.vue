<template>
    <div @submit.capture="onFormSubmit" class="store-settings">
        <div class="page-heading">
            <div class="page-title">
                <div class="settings-page-head">
                    <div class="settings-page-head__main">
                        <router-link to="/system_settings" class="settings-back-link">
                            <i class="fas fa-arrow-left settings-back-link__icon" aria-hidden="true"></i>
                            <span>{{ __('settings') }}</span>
                        </router-link>
                        <h3>{{ activeTab }}</h3>
                    </div>
                    <nav :aria-label="__('breadcrumb', 'Breadcrumb')" class="breadcrumb-header">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item">
                                <router-link to="/dashboard">{{ __('dashboard') }}</router-link>
                            </li>
                            <li class="breadcrumb-item">
                                <router-link to="/system_settings">{{ __('settings') }}</router-link>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page">{{ activeTab }}</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section" :aria-label="__('update_system_settings')">
            <form-draft-banner :draft="formDraft" @restore="restoreFormDraft" @discard="discardFormDraft" />
            <!-- No section switcher: each section is opened from its card on the Settings page (/system_settings);
                 the breadcrumb and the section heading show which one is open. -->
            <div class="settings-panel">
                <!-- ===================== STORE ===================== -->
                <div v-if="activeTab === __('store_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('store_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('store_setting_desc', 'Store name, support contacts, logos and copyright text.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveStoreBasicSetting" method="post" enctype="multipart/form-data"
                                @submit.prevent="saveStoreBasicSetting" novalidate>

                                <b-tabs v-model:index="activeLanguageTab" content-class="mt-3" :lazy="false">
                                    <b-tab v-for="language in languages" :key="language.id">
                                        <template #title>
                                            <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                                {{ language.name }}
                                            </span>
                                        </template>

                                        <!-- Translate buttons (Store setting) -->
                                        <div class="settings-translate-bar" v-if="language.is_default && languages.length > 1">
                                            <b-button size="sm" variant="outline-primary"
                                                @click="translateEmptyStoreSetting(language)"
                                                v-b-tooltip.hover :title="__('only_empty_fields_will_be_translated', 'Only empty fields will be translated.')"
                                                :disabled="loadingEmpty || loadingOverwrite">
                                                <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>
                                            <b-button size="sm" variant="outline-danger"
                                                @click="translateOverwriteStoreSetting(language)"
                                                v-b-tooltip.hover :title="__('all_fields_will_be_translated_and_overwritten', 'All fields will be translated and overwritten.')"
                                                :disabled="loadingEmpty || loadingOverwrite">
                                                <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>
                                            <div v-if="translateSuccessMessage" class="text-success font-weight-bold w-100">{{
                                                translateSuccessMessage }}</div>
                                        </div>

                                        <template v-if="language.is_default">
                                            <input type="hidden" v-model="store_settings.system_configurations">
                                            <input type="hidden" v-model="store_settings.system_timezone_gmt">
                                            <input type="hidden" v-model="store_settings.system_configurations_id">
                                        </template>

                                        <div class="settings-group">
                                            <h6 class="settings-group-title">{{ tr('settings_sub_store_details', 'Store details') }}</h6>
                                            <div class="row">
                                                <div class="form-group col-12 col-md-6" v-if="language.is_default">
                                                    <label for="app_name">{{ __('app_name') }}</label>
                                                    <input type="text" class="form-control" required name="app_name" id="app_name"
                                                        v-model="store_settings.app_name"
                                                        :placeholder="__('app_name_placeholder', 'Name of the App - used in whole system')" />
                                                </div>

                                                <div class="form-group col-12 col-md-6" v-if="language.is_default">
                                                    <label for="support_number">{{ __('support_number') }}</label>
                                                    <phone-number-input id="support_number" v-model="store_settings.support_number"
                                                        :default-code="store_settings.country_code || ''" placeholder="6359302924"
                                                        @update:model-value="validateMobileNumber" />
                                                    <small class="settings-help">{{ tr('support_number_help', 'Pick the country code, then type the number. Saved and sent to the apps as +<code><number>, e.g. +916359302924.') }}</small>
                                                    <span v-if="mobilevalidationError" class="error">
                                                        {{ mobilevalidationError }}
                                                    </span>
                                                </div>

                                                <div class="form-group col-12 col-md-6" v-if="language.is_default">
                                                    <label>{{ __('support_email') }}</label>
                                                    <input type="email" class="form-control" v-model="store_settings.support_email" />
                                                </div>

                                                <div class="form-group col-12 col-md-6">
                                                    <label :for="'copyright_' + language.code">{{ __('copyright_details') }}</label>
                                                    <!-- Variable chips above the field; the variable text is bound from script (yearVariable) so Vue does not read it as a template tag -->
                                                    <div class="copyright-chips" role="group" :aria-label="tr('insert_variable', 'Insert variable')">
                                                        <span class="copyright-chips__label">{{ tr('insert_variable', 'Insert variable') }}:</span>
                                                        <button type="button" class="copyright-chip" @click="insertCurrentYear(language.code)"
                                                            v-b-tooltip.hover :title="tr('copyright_year_help', 'Replaced with the current year in the panel, website and apps.')">
                                                            <i class="far fa-calendar-alt" aria-hidden="true"></i>
                                                            <span>{{ tr('current_year', 'Current year') }}</span>
                                                            <code v-text="yearVariable"></code>
                                                            <i class="fas fa-plus copyright-chip__add" aria-hidden="true"></i>
                                                        </button>
                                                    </div>
                                                    <textarea class="form-control" rows="3" :ref="'copyright_' + language.code" :id="'copyright_' + language.code"
                                                        v-model="storeTranslations.copyright_details[language.code]"
                                                        :placeholder="__('enter_copyright_details_here')"></textarea>
                                                    <small class="settings-help d-block">{{ tr('copyright_year_help', 'Replaced with the current year in the panel, website and apps.') }}</small>
                                                    <small class="settings-help d-block" v-if="hasYearVariable(language.code)">
                                                        {{ tr('preview', 'Preview') }}: <span v-text="copyrightPreview(language.code)"></span>
                                                    </small>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="settings-group" v-if="language.is_default">
                                            <h6 class="settings-group-title">{{ tr('settings_sub_logos_images', 'Logos & images') }}</h6>
                                            <div class="row">
                                                <!-- LOGO -->
                                                <div class="form-group col-12 col-md-6 col-xl-4 settings-upload">
                                                    <label>{{ __('logo') }}</label>
                                                    <file-drop-zone :id="`logo_${language.code}`" accept="image/*"
                                                        @change="onLogoUpload" />
                                                    <img v-if="logo_url" :src="logo_url" class="img-fluid store-settings-img-preview" />
                                                </div>

                                                <!-- DARK LOGO -->
                                                <div class="form-group col-12 col-md-6 col-xl-4 settings-upload">
                                                    <label>{{ __('dark_logo') }}</label>
                                                    <file-drop-zone :id="`dark_logo_${language.code}`" accept="image/*"
                                                        @change="onDarkLogoUpload" />
                                                    <img v-if="dark_logo_url" :src="dark_logo_url" class="img-fluid store-settings-img-preview" />
                                                </div>

                                                <!-- INVOICE LOGO -->
                                                <div class="form-group col-12 col-md-6 col-xl-4 settings-upload">
                                                    <label>{{ __('invoice_logo') }}</label>
                                                    <file-drop-zone :id="`invoice_logo_${language.code}`" accept="image/*"
                                                        @change="onInvoiceLogoUpload" />
                                                    <img v-if="invoice_logo_url" :src="invoice_logo_url" class="img-fluid store-settings-img-preview" />
                                                </div>

                                                <!-- PANEL LOGIN BACKGROUND -->
                                                <div class="form-group col-12 col-md-6 col-xl-4 settings-upload">
                                                    <label>{{ __('panel_login_background_img') }}</label>
                                                    <file-drop-zone :id="`panelLoginBgImg_${language.code}`" accept="image/*"
                                                        @change="onPanelLoginBgUpload" />
                                                    <img v-if="panel_login_background_img_url" :src="panel_login_background_img_url"
                                                        class="img-fluid store-settings-img-preview" />
                                                </div>

                                                <!-- PLACEHOLDER IMAGE: shown wherever an image is missing (panel, apps, website) -->
                                                <div class="form-group col-12 col-md-6 col-xl-4 settings-upload">
                                                    <label>{{ tr('placeholder_image', 'Placeholder Image') }}</label>
                                                    <file-drop-zone :id="`placeholderImg_${language.code}`" ref="placeholderZone" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp,image/svg+xml"
                                                        @change="onPlaceholderUpload" />
                                                    <small class="text-muted d-block mt-1">{{ tr('placeholder_image_hint', 'Shown wherever an image is missing.') }}</small>
                                                    <img v-if="placeholder_image_url" :src="placeholder_image_url"
                                                        class="img-fluid store-settings-img-preview" />
                                                </div>
                                            </div>
                                        </div>
                                    </b-tab>
                                </b-tabs>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveStoreBasicSetting')"
                                        v-if="$can('manage_store_settings')">
                                        {{ __('update') }}
                                        <b-spinner v-if="isSaving('saveStoreBasicSetting')" small></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== ADDRESS ===================== -->
                <div v-if="activeTab === __('address_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('store_address_settings') }}</h4>
                            <p class="settings-card-desc">{{ tr('store_address_settings_desc', 'Store address and map location shown to customers and on invoices.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveAddressSetting" method="post" enctype="multipart/form-data" @submit.prevent="saveAddressSetting">

                                <b-tabs v-model:index="activeLanguageTab" content-class="mt-3" :lazy="false">
                                    <b-tab v-for="language in languages" :key="language.id">
                                        <template #title>
                                            <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                                {{ language.name }}
                                            </span>
                                        </template>

                                        <!-- Translate buttons (Store address) -->
                                        <div class="settings-translate-bar" v-if="language.is_default && languages.length > 1">
                                            <b-button size="sm" variant="outline-primary"
                                                @click="translateEmptyAddressSetting(language)"
                                                v-b-tooltip.hover :title="__('only_empty_fields_will_be_translated', 'Only empty fields will be translated.')"
                                                :disabled="loadingEmpty || loadingOverwrite">
                                                <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>
                                            <b-button size="sm" variant="outline-danger"
                                                @click="translateOverwriteAddressSetting(language)"
                                                v-b-tooltip.hover :title="__('all_fields_will_be_translated_and_overwritten', 'All fields will be translated and overwritten.')"
                                                :disabled="loadingEmpty || loadingOverwrite">
                                                <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>
                                            <div v-if="translateSuccessMessage" class="text-success font-weight-bold w-100">{{
                                                translateSuccessMessage }}</div>
                                        </div>

                                        <div class="settings-group">
                                            <h6 class="settings-group-title">{{ tr('settings_sub_address_location', 'Address & location') }}</h6>
                                            <div class="row">
                                                <div class="form-group col-12 col-md-6">
                                                    <label for="store_address">{{ __('address') }}</label>
                                                    <textarea class="form-control" name="store_address" id="store_address" rows="2"
                                                        v-model="addressTranslations.store_address[language.code]"></textarea>
                                                </div>
                                                <div class="form-group col-12 col-md-6" v-if="language.is_default">
                                                    <label for="city_name">{{ __('default_city') }}</label>
                                                    <AppSelect id="city_name" v-model="cityId" :options="cities" label-key="name" track-by="id"
                                                        :placeholder="__('select_and_search_city', 'Select & Search City')">
                                                        <template #option="{ option }">
                                                            <span class="option__title">{{ option.formatted_address || option.name }}</span>
                                                        </template>
                                                    </AppSelect>
                                                    <p v-if="cities.length === 0" class="settings-help">
                                                        {{ __('city_not_found') }}. <router-link target="_blank" to="/cities/create"
                                                            v-if="$can('city_create')">{{ __('add_new_city_here', 'Add new city here.') }}</router-link>
                                                    </p>
                                                </div>
                                                <div class="form-group col-12 col-md-6" v-if="language.is_default">
                                                    <label for="map_latitude">{{ __('latitude') }}</label>
                                                    <input type="text" class="form-control" required name="map_latitude"
                                                        id="map_latitude" v-model="store_settings.map_latitude"
                                                        :placeholder='__("latitude")' />
                                                </div>
                                                <div class="form-group col-12 col-md-6" v-if="language.is_default">
                                                    <label for="map_longitude">{{ __('longitude') }}</label>
                                                    <input type="text" class="form-control" required name="map_longitude"
                                                        id="map_longitude" v-model="store_settings.map_longitude"
                                                        :placeholder="__('longitude')" />
                                                </div>
                                            </div>
                                        </div>

                                    </b-tab>
                                </b-tabs>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveAddressSetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveAddressSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Map provider (saved through the third-party API endpoint, keys encrypted the same way) -->
                    <div class="card settings-section-card settings-section-card--stacked">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ tr('map_provider_settings', 'Map Provider') }}</h4>
                            <p class="settings-card-desc">{{ tr('map_provider_settings_desc', 'Map service and API keys used for address search, delivery zones and live tracking.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="map_api" method="post" @submit.prevent="saveThirdPartyApiSetting(mapApiFields)">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_maps', 'Maps') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="map_provider">{{ __('map_provider') }}</label>
                                            <AppSelect id="map_provider" v-model="store_settings.map_provider" :allow-empty="false"
                                                :options="[{ id: 'google', name: __('google_maps_paid') }, { id: 'osm', name: __('openstreetmap_free') }]" />
                                        </div>
                                    </div>
                                    <div v-if="store_settings.map_provider !== 'osm'" class="map-billing-warning" role="alert">
                                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                                        <span>{{ tr('google_maps_billing_warning', 'Google Maps is paid: map views, address search and live route tracking are billed to your Google account. With live tracking, a new route can be requested every 10 seconds for each open map. To avoid these charges, choose OpenStreetMap (free).') }}</span>
                                    </div>
                                    <div class="row" v-if="store_settings.map_provider !== 'osm'">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="google_place_api_key">{{ __('place_api_key') }}</label>
                                            <input type="text" class="form-control" name="google_place_api_key" id="google_place_api_key"
                                                :value="shouldHideThirdPartyValues ? '' : store_settings.google_place_api_key"
                                                @input="!shouldHideThirdPartyValues && (store_settings.google_place_api_key = $event.target.value)"
                                                :placeholder="shouldHideThirdPartyValues ? __('demo_mode') : __('google_place_api_key_placeholder', 'Google Place Api Key')"
                                                :readonly="shouldHideThirdPartyValues">
                                            <input type="hidden" class="form-control" name="apiKey" id="apiKey"
                                                v-model="store_settings.apiKey" placeholder="apiKey">
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="google_map_api_key">{{ __('map_api_key') }}</label>
                                            <input type="text" class="form-control" name="google_map_api_key" id="google_map_api_key"
                                                :value="shouldHideThirdPartyValues ? '' : store_settings.google_map_api_key"
                                                @input="!shouldHideThirdPartyValues && (store_settings.google_map_api_key = $event.target.value)"
                                                :placeholder="shouldHideThirdPartyValues ? __('demo_mode') : __('google_map_api_key_placeholder', 'Google Map Api Key')"
                                                :readonly="shouldHideThirdPartyValues">
                                            <input type="hidden" class="form-control" name="googleMapApiKey" id="googleMapApiKey"
                                                v-model="store_settings.googleMapApiKey" placeholder="googleMapApiKey">
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary"
                                        :disabled="isSaving('map_api') || shouldHideThirdPartyValues"
                                        v-if="$can('manage_store_settings') && ($isDemo != 1 || (login_user && login_user.id === 1))">{{
                                        __('update') }}
                                        <b-spinner v-if="isSaving('map_api')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== CURRENCY ===================== -->
                <div v-if="activeTab === __('currency_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('currency_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('currency_setting_desc', 'Currency symbol, currency code and the decimal places used for every price.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveCurrencySetting" method="post" @submit.prevent="saveCurrencySetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_store_currency', 'Store currency') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="currency">{{ __('store_currency') }} <i class="text-danger">*</i></label>
                                            <input type="text" class="form-control" required maxlength="10" name="currency" id="currency"
                                                v-model="store_settings.currency"
                                                :placeholder="__('currency_symbol_placeholder', 'Either symbol or code, e.g. $ or USD')" />
                                            <small class="settings-help">{{ tr('store_currency_help', 'Symbol or code shown next to prices, e.g. $ or USD.') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="currency_code">{{ __('currency_code') }} <i class="text-danger">*</i></label>
                                            <AppSelect id="currency_code" v-model="store_settings.currency_code" :options="currencyCodeOptions"
                                                :placeholder="tr('select_currency_code', 'Select currency code')" />
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="decimal_point">{{ tr('decimal_places', 'Decimal Places') }} <i class="text-danger">*</i></label>
                                            <!-- Whole, non-negative numbers only: ".", ",", "-", "+" and "e" are blocked while typing and pasting -->
                                            <input type="number" class="form-control" :class="{ 'is-invalid': decimalPointError }"
                                                required name="decimal_point" id="decimal_point"
                                                min="0" :max="maxDecimalPlaces" step="1" inputmode="numeric" pattern="[0-9]*"
                                                v-model="store_settings.decimal_point" placeholder="2"
                                                @keydown="blockNonDigitKeys" @paste="onDecimalPointPaste" @input="onDecimalPointInput" />
                                            <div class="invalid-feedback d-block" v-if="decimalPointError">{{ decimalPointError }}</div>
                                            <small class="settings-help" v-else>{{ tr('decimal_places_help', 'Digits shown after the decimal point in prices (2 shows 10.50). Whole number from 0 to 6.') }}</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveCurrencySetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveCurrencySetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== DATE, TIME & REGION ===================== -->
                <div v-if="activeTab === __('regional_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('regional_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('regional_setting_desc', 'Time zone, date and time formats, and the default country code for phone numbers.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveRegionalSetting" method="post" @submit.prevent="saveRegionalSetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_time_date', 'Time & date') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label class="system_timezone" for="system_timezone">{{ __('system_timezone') }}</label>
                                            <!-- Searchable: type a city, region or offset (e.g. "kolkata", "new york", "+05:30") -->
                                            <AppSelect id="system_timezone" v-model="store_settings.system_timezone"
                                                :options="timezoneSelectOptions" :allow-empty="false"
                                                :placeholder="tr('search_timezone', 'Search time zone')" />
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="date_format">{{ __('date_format') }}</label>
                                            <AppSelect id="date_format" v-model="store_settings.date_format" :allow-empty="false"
                                                :options="dateFormatOptions" label-key="label" track-by="value" />
                                            <small class="settings-help">{{ __('date_displayed_everywhere_in_this_format') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="time_format">{{ __('time_format') }}</label>
                                            <AppSelect id="time_format" v-model="store_settings.time_format" :allow-empty="false"
                                                :options="timeFormatOptions" label-key="label" track-by="value" />
                                            <small class="settings-help">{{ __('time_displayed_everywhere_in_this_format') }}</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_phone_numbers', 'Phone numbers') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="country_code">{{ __('country_code') }}</label>
                                            <AppSelect id="country_code" v-model="store_settings.nation_code" :options="countryCodeSelectOptions"
                                                :placeholder="__('select')" @update:model-value="onCountryCodeChange" />
                                            <small class="settings-help">{{ __('it_will_used_as_default_country_code_for_phone_numbers') }}</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveRegionalSetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveRegionalSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== PRODUCTS & STOCK ===================== -->
                <div v-if="activeTab === __('product_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('product_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('product_setting_desc', 'Low stock alerts, category levels and product ratings.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveProductSetting" method="post" @submit.prevent="saveProductSetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_stock_alerts', 'Stock alerts') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="low_stock_limit">{{ __('low_stock_limit') }}</label>
                                            <input type="number" class="form-control" required name="low_stock_limit"
                                                id="low_stock_limit" v-model="store_settings.low_stock_limit"
                                                :placeholder="__('product_low_stock_limit', 'Product low stock limit')" />
                                            <small class="settings-help">{{ __('product_will_be_considered_as_low_stock_if_stock_goes_below_this_limit') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="few_quantity_left_alert">{{ __('few_quantity_left_alert') }}</label>
                                            <input type="number" class="form-control" name="few_quantity_left_alert"
                                                id="few_quantity_left_alert" v-model="store_settings.few_quantity_left_alert"
                                                :placeholder="__('few_quantity_left_alert', 'Few Quantity Left Alert')" min='1' />
                                            <small class="settings-help">{{ __('will_show_few_quantity_left_in_product_cart') }}</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_catalog_rules', 'Catalog rules') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="allow_all_category_level">{{ __("allow_all_category_level") }}</label>
                                                <p class="setting-row__desc">{{ __('when_off_products_can_only_be_assigned_to_an_end_level_category') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="allow_all_category_level"
                                                    v-model="store_settings.allow_all_category_level" :true-value="1" :false-value="0">
                                                <label class="form-check-label" for="allow_all_category_level">
                                                    {{ store_settings.allow_all_category_level ? __('yes') : __('no') }}
                                                </label>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="rating">{{ __('product_rating') }}</label>
                                                <p class="setting-row__desc">{{ __('enable_and_disable_product_rating_system') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="rating" id="rating" v-model="store_settings.product_rating">
                                                <label class="form-check-label" for="rating">{{ onOff(store_settings.product_rating) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveProductSetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveProductSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== ANNOUNCEMENT BANNER ===================== -->
                <div v-if="activeTab === __('announcement_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('announcement_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('announcement_setting_desc', 'The scrolling notice at the top of the admin and seller panels.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveAnnouncementSetting" method="post" @submit.prevent="saveAnnouncementSetting" novalidate>
                                <div class="settings-group">
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="panel_announcement_enabled">{{ tr('show_announcement_banner', 'Show announcement banner') }}</label>
                                                <p class="setting-row__desc">{{ tr('show_announcement_banner_desc', 'When on, every admin and seller sees this message at the top of the panel.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="panel_announcement_enabled"
                                                    v-model="announcementEnabled" @change="announcementError = null">
                                                <label class="form-check-label" for="panel_announcement_enabled">{{ onOff(announcementEnabled ? 1 : 0) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Message: only while the banner is on; required in the default language -->
                                <div class="settings-group" v-if="announcementEnabled">
                                    <h6 class="settings-group-title">{{ tr('announcement_message', 'Message') }}</h6>
                                    <b-tabs v-model:index="announcementLanguageTab" content-class="mt-3" :lazy="false">
                                        <b-tab v-for="language in languages" :key="language.id">
                                            <template #title>
                                                <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                                    {{ language.name }}<span v-if="language.is_default" class="text-danger"> *</span>
                                                </span>
                                            </template>
                                            <div class="settings-translate-bar" v-if="language.is_default && languages.length > 1">
                                                <b-button size="sm" variant="outline-primary" @click="translateAnnouncement(true)"
                                                    v-b-tooltip.hover :title="__('only_empty_fields_will_be_translated', 'Only empty fields will be translated.')" :disabled="loadingEmpty || loadingOverwrite">
                                                    <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span><b-spinner v-else small></b-spinner>
                                                </b-button>
                                                <b-button size="sm" variant="outline-danger" @click="translateAnnouncement(false)"
                                                    v-b-tooltip.hover :title="__('all_fields_will_be_translated_and_overwritten', 'All fields will be translated and overwritten.')" :disabled="loadingEmpty || loadingOverwrite">
                                                    <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span><b-spinner v-else small></b-spinner>
                                                </b-button>
                                            </div>
                                            <div class="form-group mb-0">
                                                <label :for="'announcement_' + language.code">
                                                    {{ tr('announcement_message', 'Message') }} ({{ language.name }})
                                                    <i class="text-danger" v-if="language.is_default">*</i>
                                                </label>
                                                <textarea class="form-control" rows="3" maxlength="500" :id="'announcement_' + language.code"
                                                    :class="{ 'is-invalid': announcementError && language.is_default }"
                                                    v-model="announcementTranslations.message[language.code]" @input="announcementError = null"
                                                    :placeholder="language.is_default
                                                        ? tr('announcement_message_placeholder', 'e.g. Scheduled maintenance on Sunday 2–4 AM.')
                                                        : tr('announcement_translation_placeholder', 'Leave empty to show the default-language message')"></textarea>
                                                <div class="invalid-feedback d-block" v-if="announcementError && language.is_default">{{ announcementError }}</div>
                                                <small class="settings-help d-flex justify-content-between" v-else>
                                                    <span>{{ language.is_default
                                                        ? tr('announcement_message_help', 'Required while the banner is on. Up to 500 characters.')
                                                        : tr('announcement_translation_help', 'Optional. Empty languages show the default-language message.') }}</span>
                                                    <span>{{ (announcementTranslations.message[language.code] || '').length }}/500</span>
                                                </small>
                                            </div>
                                        </b-tab>
                                    </b-tabs>

                                    <!-- Live preview -->
                                    <div class="announcement-preview" v-if="announcementPreview">
                                        <span class="announcement-preview__label">{{ tr('preview', 'Preview') }}</span>
                                        <div class="announcement-preview__bar">
                                            <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
                                            <span>{{ announcementPreview }}</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveAnnouncementSetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveAnnouncementSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== DELIVERY BOY ===================== -->
                <div v-if="activeTab === __('delivery_boy_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('delivery_boy_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('delivery_boy_setting_desc', 'How delivery boys earn bonuses and confirm deliveries.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveDeliveryBoySetting" method="post" enctype="multipart/form-data" @submit.prevent="saveDeliveryBoySetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_bonus', 'Bonus') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="delivery_boy_bonus_settings">{{ __('bonus_settings') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="delivery_boy_bonus_settings" id="delivery_boy_bonus_settings"
                                                    v-model="store_settings.delivery_boy_bonus_settings">
                                                <label class="form-check-label" for="delivery_boy_bonus_settings">{{ onOff(store_settings.delivery_boy_bonus_settings) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row settings-group-fields" v-if="store_settings.delivery_boy_bonus_settings == 1">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="delivery_boy_bonus_type">{{ __('bonus_type') }}</label>
                                            <AppSelect id="delivery_boy_bonus_type" v-model="store_settings.delivery_boy_bonus_type"
                                                :placeholder="__('select')"
                                                :options="[{ id: '1', name: __('commission') }, { id: '0', name: __('fixed') + '/' + __('salaried') }]" />
                                        </div>
                                        <div v-if="store_settings.delivery_boy_bonus_settings == 1 && store_settings.delivery_boy_bonus_type == 1"
                                            class="form-group col-12 col-md-6">
                                            <label for="delivery_boy_bonus_percentage">{{ __('delivery_boy_bonus_percentage') }}(%)</label>
                                            <input type="number" min="0.1" max="100" step="0.1" class="form-control"
                                                name="delivery_boy_bonus_percentage" id="delivery_boy_bonus_percentage"
                                                v-model="store_settings.delivery_boy_bonus_percentage" :placeholder="__('delivery_boy_bonus_placeholder', 'Delivery Boy Bonus')" />
                                        </div>
                                        <div v-if="store_settings.delivery_boy_bonus_settings == 1 && store_settings.delivery_boy_bonus_type == 1"
                                            class="form-group col-12 col-md-6">
                                            <label for="delivery_boy_bonus_min_amount">{{ __('minimum_bonus_amount') }}</label>
                                            <input type="number" min="0" step="0.1" required class="form-control"
                                                name="delivery_boy_bonus_min_amount" id="delivery_boy_bonus_min_amount"
                                                v-model="store_settings.delivery_boy_bonus_min_amount" :placeholder="__('minimum_bonus_amount', 'Minimum bonus amount')" />
                                            <small class="settings-help">{{ __('set_0_if_you_want_to_remove_limit') }}.</small>
                                        </div>
                                        <div v-if="store_settings.delivery_boy_bonus_settings == 1 && store_settings.delivery_boy_bonus_type == 1"
                                            class="form-group col-12 col-md-6">
                                            <label for="delivery_boy_bonus_max_amount">{{ __('maximum_bonus_amount') }}</label>
                                            <input type="number" min="0" step="0.1" required class="form-control"
                                                name="delivery_boy_bonus_max_amount" id="delivery_boy_bonus_max_amount"
                                                v-model="store_settings.delivery_boy_bonus_max_amount" :placeholder="__('maximum_bonus_amount', 'Maximum bonus amount')" />
                                            <small class="settings-help">{{ __('set_0_if_you_want_to_remove_limit') }}.</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_delivery_confirmation', 'Delivery confirmation') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="generate_otp">{{ __('Order Delivery OTP System') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="generate_otp" id="generate_otp" v-model="store_settings.generate_otp">
                                                <label class="form-check-label" for="generate_otp">{{ onOff(store_settings.generate_otp) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveDeliveryBoySetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveDeliveryBoySetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== APP ===================== -->
                <div v-if="activeTab === __('app_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('app_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('app_setting_desc', 'App store links and version control for the customer, seller and delivery boy apps.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveAppSetting" method="post" enctype="multipart/form-data" @submit.prevent="saveAppSetting">
                                <b-tabs v-model:index="activeLanguageTab" content-class="mt-3" :lazy="false">
                                    <b-tab v-for="language in languages" :key="language.id">
                                        <template #title>
                                            <span :class="{ 'text-primary font-weight-bold': language.is_default }">
                                                {{ language.name }}
                                            </span>
                                        </template>

                                        <!-- Translate buttons (App setting) -->
                                        <div class="settings-translate-bar" v-if="language.is_default && languages.length > 1">
                                            <b-button size="sm" variant="outline-primary"
                                                @click="translateEmptyAppSetting(language)"
                                                v-b-tooltip.hover :title="__('only_empty_fields_will_be_translated', 'Only empty fields will be translated.')"
                                                :disabled="loadingEmpty || loadingOverwrite">
                                                <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>
                                            <b-button size="sm" variant="outline-danger"
                                                @click="translateOverwriteAppSetting(language)"
                                                v-b-tooltip.hover :title="__('all_fields_will_be_translated_and_overwritten', 'All fields will be translated and overwritten.')"
                                                :disabled="loadingEmpty || loadingOverwrite">
                                                <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span>
                                                <b-spinner v-else small></b-spinner>
                                            </b-button>
                                            <div v-if="translateSuccessMessage" class="text-success font-weight-bold w-100">{{
                                                translateSuccessMessage }}</div>
                                        </div>

                                        <div class="settings-group">
                                            <h6 class="settings-group-title">{{ tr('settings_sub_app_availability', 'App availability') }}</h6>
                                            <p class="settings-help settings-group-help">{{
                                                __('in_this_mode_you_can_set_your_app_in_maitenance_and_that_application_will_not_work_till_not_disabled_from_here')
                                            }}</p>
                                            <div class="setting-rows">
                                                <div class="setting-row setting-row--expandable">
                                                    <div class="setting-row__text">
                                                        <label class="setting-row__label" for="app_mode_customer">{{ __('customer_app') }}</label>
                                                    </div>
                                                    <div class="setting-row__control form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                            name="app_mode_customer" id="app_mode_customer"
                                                            v-model="store_settings.app_mode_customer">
                                                        <label class="form-check-label" for="app_mode_customer">{{ onOff(store_settings.app_mode_customer) }}</label>
                                                    </div>
                                                    <div class="setting-row__extra form-floating" v-if="store_settings.app_mode_customer == 1">
                                                        <textarea name="message" id="app_mode_customer_remark"
                                                            v-model="appTranslations.app_mode_customer_remark[language.code]"
                                                            class="form-control" :placeholder="__('enter_notification_message_here', 'Enter Notification Message Here!')"></textarea>
                                                        <label for="app_mode_customer_remark">{{ __('customer_app_remark') }}</label>
                                                    </div>
                                                </div>
                                                <div class="setting-row setting-row--expandable">
                                                    <div class="setting-row__text">
                                                        <label class="setting-row__label" for="app_mode_seller">{{ __('seller_app') }}</label>
                                                    </div>
                                                    <div class="setting-row__control form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                            name="app_mode_seller" id="app_mode_seller"
                                                            v-model="store_settings.app_mode_seller">
                                                        <label class="form-check-label" for="app_mode_seller">{{ onOff(store_settings.app_mode_seller) }}</label>
                                                    </div>
                                                    <div class="setting-row__extra form-floating" v-if="store_settings.app_mode_seller == 1">
                                                        <textarea name="message" id="app_mode_seller_remark"
                                                            v-model="appTranslations.app_mode_seller_remark[language.code]"
                                                            class="form-control" :placeholder="__('enter_notification_message_here', 'Enter Notification Message Here!')"></textarea>
                                                        <label for="app_mode_seller_remark">{{ __('seller_app_remark') }}</label>
                                                    </div>
                                                </div>
                                                <div class="setting-row setting-row--expandable">
                                                    <div class="setting-row__text">
                                                        <label class="setting-row__label" for="app_mode_delivery_boy">{{ __('delivery_boy_app') }}</label>
                                                    </div>
                                                    <div class="setting-row__control form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                            name="app_mode_delivery_boy" id="app_mode_delivery_boy"
                                                            v-model="store_settings.app_mode_delivery_boy">
                                                        <label class="form-check-label" for="app_mode_delivery_boy">{{ onOff(store_settings.app_mode_delivery_boy) }}</label>
                                                    </div>
                                                    <div class="setting-row__extra form-floating" v-if="store_settings.app_mode_delivery_boy == 1">
                                                        <textarea name="message" id="app_mode_delivery_boy_remark"
                                                            v-model="appTranslations.app_mode_delivery_boy_remark[language.code]"
                                                            class="form-control" :placeholder="__('enter_notification_message_here', 'Enter Notification Message Here!')"></textarea>
                                                        <label for="app_mode_delivery_boy_remark">{{ __('delivery_boy_app_remark') }}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="settings-group" v-if="language.is_default">
                                            <h6 class="settings-group-title">{{ tr('settings_sub_store_links', 'Store links') }}</h6>
                                            <div class="row">
                                                <div class="form-group col-12 col-md-6">
                                                    <label for="playstore_url">{{ __('playstore_url') }}</label>
                                                    <input type="url" class="form-control" name="playstore_url" id="playstore_url"
                                                        v-model="store_settings.playstore_url" :placeholder='__("playstore_url")' />
                                                </div>
                                                <div class="form-group col-12 col-md-6">
                                                    <label for="appstore_url">{{ __('appstore_url') }}</label>
                                                    <input type="url" class="form-control" name="appstore_url" id="appstore_url"
                                                        v-model="store_settings.appstore_url" :placeholder='__("appstore_url")' />
                                                </div>
                                            </div>
                                        </div>

                                        <div class="settings-group" v-if="language.is_default">
                                            <h6 class="settings-group-title">{{ tr('settings_sub_android_versions', 'Android version control') }}</h6>
                                            <div class="setting-rows">
                                                <div class="setting-row">
                                                    <div class="setting-row__text">
                                                        <label class="setting-row__label" for="is_version_system_on">{{ __('android_version_system_status') }}</label>
                                                    </div>
                                                    <div class="setting-row__control form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                            name="is_version_system_on" id="is_version_system_on"
                                                            v-model="store_settings.is_version_system_on">
                                                        <label class="form-check-label" for="is_version_system_on">{{ onOff(store_settings.is_version_system_on) }}</label>
                                                    </div>
                                                </div>
                                                <div class="setting-row" v-if="store_settings.is_version_system_on == 1">
                                                    <div class="setting-row__text">
                                                        <label class="setting-row__label" for="required_force_update">{{ __('android_required_force_update') }}</label>
                                                    </div>
                                                    <div class="setting-row__control form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                            name="required_force_update" id="required_force_update"
                                                            v-model="store_settings.required_force_update">
                                                        <label class="form-check-label" for="required_force_update">{{ onOff(store_settings.required_force_update) }}</label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row settings-group-fields" v-if="store_settings.is_version_system_on == 1">
                                                <div class="form-group col-12 col-md-6">
                                                    <label for="current_version">{{ __('android_current_version_of_app') }}</label>
                                                    <input type="text" class="form-control" required name="current_version"
                                                        id="current_version" v-model="store_settings.current_version"
                                                        :placeholder="__('current_version_placeholder', 'Current Version')" />
                                                </div>
                                            </div>
                                        </div>

                                        <div class="settings-group" v-if="language.is_default">
                                            <h6 class="settings-group-title">{{ tr('settings_sub_ios_versions', 'iOS version control') }}</h6>
                                            <div class="setting-rows">
                                                <div class="setting-row">
                                                    <div class="setting-row__text">
                                                        <label class="setting-row__label" for="ios_is_version_system_on">{{ __('ios_version_system_status') }}</label>
                                                    </div>
                                                    <div class="setting-row__control form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                            name="ios_is_version_system_on" id="ios_is_version_system_on"
                                                            v-model="store_settings.ios_is_version_system_on">
                                                        <label class="form-check-label" for="ios_is_version_system_on">{{ onOff(store_settings.ios_is_version_system_on) }}</label>
                                                    </div>
                                                </div>
                                                <div class="setting-row" v-if="store_settings.ios_is_version_system_on == 1">
                                                    <div class="setting-row__text">
                                                        <label class="setting-row__label" for="ios_required_force_update">{{ __('ios_required_force_update') }}</label>
                                                    </div>
                                                    <div class="setting-row__control form-check form-switch">
                                                        <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                            name="ios_required_force_update" id="ios_required_force_update"
                                                            v-model="store_settings.ios_required_force_update">
                                                        <label class="form-check-label" for="ios_required_force_update">{{ onOff(store_settings.ios_required_force_update) }}</label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row settings-group-fields" v-if="store_settings.ios_is_version_system_on == 1">
                                                <div class="form-group col-12 col-md-6">
                                                    <label for="ios_current_version">{{ __('ios_current_version_of_app') }}</label>
                                                    <input type="text" class="form-control" required name="ios_current_version"
                                                        id="ios_current_version" v-model="store_settings.ios_current_version"
                                                        :placeholder="__('ios_current_version_placeholder', 'IOS Current Version')" />
                                                </div>
                                            </div>
                                        </div>

                                        <div class="settings-actions">
                                            <b-button type="submit" variant="primary" :disabled="isSaving('saveAppSetting')"
                                                v-if="$can('manage_store_settings')">{{ __('update') }}
                                                <b-spinner v-if="isSaving('saveAppSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                            </b-button>
                                        </div>
                                    </b-tab>
                                </b-tabs>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== FRONTEND HOME ===================== -->
                <div v-if="activeTab === __('smtp_mail_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('smtp_mail_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('smtp_mail_setting_desc', 'Mail server used to send emails, plus a test email.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveSmtpMailSetting" method="post" enctype="multipart/form-data" @submit.prevent="saveSmtpMailSetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_mail_server', 'Mail server') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="mailer">{{ __('mailer') }}</label>
                                            <AppSelect id="mailer" v-model="store_settings.mailer" :allow-empty="false"
                                                :options="[{ id: 'smtp', name: 'SMTP' }, { id: 'sendmail', name: 'Sendmail' }]" />
                                            <small class="settings-help">{{ __('select_mail_driver') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="smtp_from_mail">{{ __('from_email_id') }}</label>
                                            <input type="text" class="form-control" required name="smtp_from_mail"
                                                id="smtp_from_mail" v-model="store_settings.smtp_from_mail"
                                                :placeholder="__('from_smtp_email_id', 'From SMTP Email ID')" />
                                            <small class="settings-help">{{ __('this_email_id_will_be_used_in_smtp_mail_system') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="smtp_reply_to">{{ __('reply_to_email_id') }}</label>
                                            <input type="email" class="form-control" required name="smtp_reply_to"
                                                id="smtp_reply_to" v-model="store_settings.smtp_reply_to"
                                                :placeholder="__('from_smtp_email_id', 'From SMTP Email ID')" />
                                            <small class="settings-help">{{ __('this_email_id_will_be_used_in_smtp_mail_system') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <!-- Secret: never sent to the page; blank keeps the saved password (required only until one is saved). -->
                                            <label for="smtp_email_password">{{ __('smtp_email_password') }}</label>
                                            <input type="password" autocomplete="new-password" class="form-control" :required="!smtpPasswordIsSet" name="smtp_email_password"
                                                id="smtp_email_password" v-model="store_settings.smtp_email_password"
                                                :placeholder="smtpPasswordIsSet ? tr('saved_leave_blank_to_keep', 'Saved (hidden). Leave blank to keep it') : __('enter_your_smtp_email_password', 'Enter your SMTP email password')" />
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="smtp_host">{{ __('smtp_host') }}</label>
                                            <input type="text" class="form-control" required name="smtp_host" id="smtp_host"
                                                v-model="store_settings.smtp_host" :placeholder="__('smtp_host_address', 'SMTP Host address')" />
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="smtp_port">{{ __('smtp_port') }}</label>
                                            <input type="text" class="form-control" required name="smtp_port" id="smtp_port"
                                                v-model="store_settings.smtp_port" :placeholder="__('smtp_port', 'SMTP Port')" />
                                            <small class="settings-help"><b>TLS:</b> 587 &middot; <b>SSL:</b> 465</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="smtp_content_type">{{ __('smtp_email_content_type') }}</label>
                                            <AppSelect id="smtp_content_type" v-model="store_settings.smtp_content_type"
                                                :placeholder="__('select_smtp_email_content_tpe')"
                                                :options="[{ id: 'html', name: __('html') }, { id: 'text', name: __('text') }]" />
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="smtp_encryption_type">{{ __('smtp_encryption') }}</label>
                                            <AppSelect id="smtp_encryption_type" v-model="store_settings.smtp_encryption_type"
                                                :placeholder="__('select_smtp_encryption_type')"
                                                :options="[{ id: 'tls', name: __('tls') }, { id: 'ssl', name: __('ssl') }]" />
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('email_test') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <div class="d-flex settings-inline-field">
                                                <input type="text" class="form-control" name="test_email"
                                                    v-model="store_settings.test_email" :placeholder="__('enter_email_address_for_test', 'Enter Email Address for Test')">
                                                <b-button type="button" class="m-0 text-nowrap" variant="outline-primary"
                                                    @click="testMail" :disabled="isSendingTestEmail">
                                                    {{ __('test_mail') }}
                                                    <b-spinner v-if="isSendingTestEmail" small :label="__('spinning', 'Spinning')"></b-spinner>
                                                </b-button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveSmtpMailSetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveSmtpMailSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== THIRD PARTY API ===================== -->
                <div v-if="activeTab === __('third_party_api_credentials')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('third_party_api_credentials') }}</h4>
                            <p class="settings-card-desc">{{ tr('third_party_api_credentials_desc', 'AI service and model used for chat replies, blog writing, product descriptions and translations.') }}</p>
                        </div>
                        <div class="card-body">
                            <!-- AI providers (Gemini, OpenAI, Claude, Groq, ...): same list as Settings > AI Settings -->
                            <ai-providers v-if="$can('ai_settings')" :readonly="shouldHideThirdPartyValues" :can-edit="$can('ai_settings')" />
                            <p v-else class="text-muted mb-0">{{ tr('ai_settings_no_permission', 'AI providers are managed in Settings > AI Settings (permission: AI Settings).') }}</p>
                        </div>
                    </div>
                </div>

                <!-- ===================== SELLER ===================== -->
                <div v-if="activeTab === __('seller_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('seller_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('seller_setting_desc', 'One-seller cart, self pickup and Shiprocket.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveSellerSetting" method="post" enctype="multipart/form-data" @submit.prevent="saveSellerSetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_cart_pickup', 'Cart & pickup') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="one_seller_cart">{{ __('one_seller_cart') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="one_seller_cart" id="one_seller_cart" v-model="store_settings.one_seller_cart">
                                                <label class="form-check-label" for="one_seller_cart">{{ onOff(store_settings.one_seller_cart) }}</label>
                                            </div>
                                        </div>
                                        <!-- Needs One Seller Cart: always shown, switched off and greyed out while it is off -->
                                        <div class="setting-row" :class="{ 'is-disabled': store_settings.one_seller_cart != 1 }">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="self_pickup_mode">{{ __('self_pickup_mode') }}</label>
                                                <p class="setting-row__desc">{{ __('self_pickup_mode_description', "Customers can collect their order at the seller's store instead of home delivery. Works with One Seller Cart and only for sellers who offer self pickup.") }}</p>
                                                <p v-if="store_settings.one_seller_cart != 1" class="setting-row__desc setting-row__needs">
                                                    <i class="bi bi-info-circle" aria-hidden="true"></i> {{ tr('needs_one_seller_cart', 'Turn on One Seller Cart to use this.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="self_pickup_mode" id="self_pickup_mode" v-model="store_settings.self_pickup_mode"
                                                    :disabled="store_settings.one_seller_cart != 1">
                                                <label class="form-check-label" for="self_pickup_mode">{{ onOff(store_settings.self_pickup_mode) }}</label>
                                            </div>
                                        </div>
                                        <!-- Only without One Seller Cart (a cart can hold several sellers): switched off and greyed out while it is on -->
                                        <div class="setting-row" :class="{ 'is-disabled': store_settings.one_seller_cart == 1 }">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="seller_wise_invoice">{{ tr('seller_wise_invoice', 'Seller-wise invoice') }}</label>
                                                <p class="setting-row__desc">{{ tr('seller_wise_invoice_description', 'An order with items from several sellers gets one invoice per seller, numbered -1, -2, -3. Promo discount, delivery charge, wallet, extra charges and cashback are shared by each seller\'s items total; tax stays as per each item. Applies to new orders only. Off: one invoice per order, as now.') }}</p>
                                                <p v-if="store_settings.one_seller_cart == 1" class="setting-row__desc setting-row__needs">
                                                    <i class="bi bi-info-circle" aria-hidden="true"></i> {{ tr('needs_one_seller_cart_off', 'Turn off One Seller Cart to use this.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="seller_wise_invoice" id="seller_wise_invoice" v-model="store_settings.seller_wise_invoice"
                                                    :disabled="store_settings.one_seller_cart == 1">
                                                <label class="form-check-label" for="seller_wise_invoice">{{ onOff(store_settings.seller_wise_invoice) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Shiprocket configuration (Shiprocket add-on): off, the admin's account, or each seller's own -->
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('shiprocket_configuration', 'Shiprocket configuration') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" id="shiprocket_mode_label">{{ tr('shiprocket_shipping', 'Shiprocket shipping') }}</label>
                                                <p class="setting-row__desc">{{ tr('shiprocket_mode_desc', 'Book courier shipments for orders with Shiprocket: rates, waybills, labels, pickups and tracking. Order statuses follow the courier.') }}</p>
                                                <p class="setting-row__desc setting-row__needs" v-if="!shiprocket.addon_ready">
                                                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                                                    <span>{{ shiprocket.addon_installed ? tr('shiprocket_addon_not_running', 'The Shiprocket add-on is installed but not running (switched off or licence not valid).') : tr('shiprocket_addon_not_installed', 'Install the Shiprocket add-on to use these options.') }}
                                                        <a v-if="!shiprocket.addon_installed && safeBuyUrl" :href="safeBuyUrl" target="_blank" rel="noopener noreferrer" class="shiprocket-buy"><i class="bi bi-bag me-1" aria-hidden="true"></i>{{ tr('buy_now', 'Buy now') }}</a>
                                                        <router-link v-if="$can('manage_plugins')" to="/plugins">{{ tr('plugin_addons', 'Add-ons') }}</router-link></span>
                                                </p>
                                                <p class="setting-row__desc setting-row__needs" v-else-if="store_settings.one_seller_cart != 1">
                                                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                                                    <span>{{ tr('shiprocket_seller_mode_needs_one_seller_cart_hint', "Seller own account needs One Seller Cart (one seller per order). Turn on One Seller Cart to choose it.") }}</span>
                                                </p>
                                                <p class="setting-row__desc" v-if="shiprocket.addon_ready && store_settings.shiprocket_mode === 'admin'">
                                                    {{ tr('shiprocket_admin_mode_hint', "Every seller's parcels ship with your Shiprocket account. Each seller's pickup address is registered on it (seller panel > Shiprocket, or from the order page).") }}
                                                    <a v-if="$can('manage_plugins')" href="#shiprocket-account" @click.prevent="scrollToShiprocketAccount">{{ tr('shiprocket_enter_login_below', 'Enter your Shiprocket login below.') }}</a>
                                                </p>
                                                <p class="setting-row__desc" v-else-if="shiprocket.addon_ready && store_settings.shiprocket_mode === 'seller'">
                                                    {{ tr('shiprocket_seller_mode_hint', 'Each seller connects their own Shiprocket account in the seller panel (Settings > Shiprocket) and ships their orders with it.') }}
                                                </p>
                                            </div>
                                            <div class="setting-row__control shiprocket-mode-control">
                                                <segmented-control v-model="store_settings.shiprocket_mode" labelledby="shiprocket_mode_label" :options="shiprocketModeOptions" />
                                            </div>
                                        </div>
                                    </div>

                                    <!-- The admin's own Shiprocket login ("Admin own Shiprocket"), in the same group. Saved on its own
                                         with its Update button (add-on settings API, permission manage_plugins), not with this form. -->
                                    <div class="shiprocket-account" id="shiprocket-account"
                                        v-if="shiprocket.addon_ready && store_settings.shiprocket_mode === 'admin'">
                                        <div class="shiprocket-account__head">
                                            <span class="setting-row__label">{{ tr('shiprocket_account', 'Shiprocket account') }}</span>
                                            <p class="setting-row__desc mb-0">{{ tr('shiprocket_admin_setup_note', "Enter the login of a Shiprocket API user (Shiprocket: Settings → API → Configure). Sellers' pickup addresses are registered on this account from the seller panel or the order page.") }}</p>
                                            <p v-if="shiprocket.mode !== 'admin'" class="setting-row__desc setting-row__needs mb-0">
                                                <i class="bi bi-info-circle" aria-hidden="true"></i>
                                                <span>{{ tr('shiprocket_save_mode_first_below', 'Click Update at the bottom of this page to switch Shiprocket to Admin own Shiprocket. You can save the login now.') }}</span>
                                            </p>
                                        </div>
                                        <div v-if="!$can('manage_plugins')" class="text-muted small">{{ tr('shiprocket_account_needs_manage_plugins', 'Only roles that can manage add-ons can change the Shiprocket login.') }}</div>
                                        <div v-else-if="!srAccount" class="text-muted small"><b-spinner small /> {{ __('loading') }}</div>
                                        <shipping-account-form v-else embedded :schema="srAccount" :busy="srAccountBusy" @save="saveShiprocketAccount" />
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_new_sellers', 'New sellers') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" id="seller_default_category_access_label">{{ tr('seller_default_category_access', 'Default category access') }}</label>
                                                <p class="setting-row__desc">{{ tr('seller_default_category_access_help', 'What new sellers start with (Add Seller and seller registration). All categories: every category of the module, including categories added later. Selected categories: only the categories chosen for the seller, with their sub-categories. You can change it per seller.') }}</p>
                                            </div>
                                            <div class="setting-row__control seller-default-access-control">
                                                <segmented-control v-model="store_settings.seller_default_category_access"
                                                    labelledby="seller_default_category_access_label" :options="categoryAccessOptions" />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveSellerSetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveSellerSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== LOGIN ===================== -->
                <div v-if="activeTab === __('login_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('login_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('login_setting_desc', 'Sign-in methods available to customers.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveRecordLoginSetting" method="post" enctype="multipart/form-data" @submit.prevent="saveRecordLoginSetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_sign_in_methods', 'Sign-in methods') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="phone_login">{{ __('phone_login') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="phone_login" id="phone_login" v-model="login_settings.phone_login">
                                                <label class="form-check-label" for="phone_login">{{ onOff(login_settings.phone_login) }}</label>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="google_login">{{ __('google_login') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="google_login" id="google_login" v-model="login_settings.google_login">
                                                <label class="form-check-label" for="google_login">{{ onOff(login_settings.google_login) }}</label>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="apple_login">{{ __('apple_login') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="apple_login" id="apple_login" v-model="login_settings.apple_login">
                                                <label class="form-check-label" for="apple_login">{{ onOff(login_settings.apple_login) }}</label>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="email_login">{{ __('email_login') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="email_login" id="email_login" v-model="login_settings.email_login">
                                                <label class="form-check-label" for="email_login">{{ onOff(login_settings.email_login) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group" v-if="login_settings.phone_login == '1'">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_phone_auth', 'Phone authentication') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="phone_auth_otp">{{ __('phone_auth_otp') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input class='form-check-input' id="phone_auth_otp" type='checkbox' true-value="1"
                                                    false-value="0" v-model="login_settings.phone_auth_otp">
                                                <label class="form-check-label" for="phone_auth_otp">{{ onOff(login_settings.phone_auth_otp) }}</label>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="phone_auth_password">{{ __('phone_auth_password') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input class='form-check-input' id="phone_auth_password" type='checkbox' true-value="1"
                                                    false-value="0" v-model="login_settings.phone_auth_password">
                                                <label class="form-check-label" for="phone_auth_password">{{ onOff(login_settings.phone_auth_password) }}</label>
                                            </div>
                                        </div>
                                        <div class="setting-row"
                                            v-if="login_settings.phone_auth_otp == '1' || login_settings.phone_auth_password == '1'">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="firebase_authentication">{{ __('firebase_authentication') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input class='form-check-input' id="firebase_authentication" type='checkbox'
                                                    true-value="1" false-value="0" v-model="login_settings.firebase_authentication">
                                                <label class="form-check-label" for="firebase_authentication">{{ onOff(login_settings.firebase_authentication) }}</label>
                                            </div>
                                        </div>
                                        <div class="setting-row"
                                            v-if="login_settings.phone_auth_otp == '1' || login_settings.phone_auth_password == '1'">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="custom_sms_gateway_otp_based">{{ __('custom_sms_gateway_otp_based') }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input class='form-check-input' id="custom_sms_gateway_otp_based" type='checkbox'
                                                    true-value="1" false-value="0" v-model="login_settings.custom_sms_gateway_otp_based">
                                                <label class="form-check-label" for="custom_sms_gateway_otp_based">{{ onOff(login_settings.custom_sms_gateway_otp_based) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('require_login_proof', 'Require login proof') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="require_login_proof">{{ tr('require_login_proof', 'Require login proof') }}</label>
                                                <p class="setting-row__desc">{{ tr('require_login_proof_desc', 'Customer apps must prove the phone number or Google / Apple account on login and sign-up. On by default. Turn it off only while your published customer app does not send the proof yet; while it is off, anyone who knows a number can sign in as that customer.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="require_login_proof" id="require_login_proof" v-model="login_settings.require_login_proof">
                                                <label class="form-check-label" for="require_login_proof">{{ onOff(login_settings.require_login_proof) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_panel_login_page', 'Panel login page') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="show_seller_login_tab">{{ tr('show_seller_login_tab', 'Seller tab') }}</label>
                                                <p class="setting-row__desc">{{ tr('show_seller_login_tab_desc', 'Show the Seller tab on the panel login page. The seller login page itself stays available.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="show_seller_login_tab" id="show_seller_login_tab" v-model="login_settings.show_seller_login_tab">
                                                <label class="form-check-label" for="show_seller_login_tab">{{ onOff(login_settings.show_seller_login_tab) }}</label>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="show_delivery_boy_login_tab">{{ tr('show_delivery_boy_login_tab', 'Delivery Boy tab') }}</label>
                                                <p class="setting-row__desc">{{ tr('show_delivery_boy_login_tab_desc', 'Show the Delivery tab on the panel login page. With both tabs off, the tab bar is hidden.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="show_delivery_boy_login_tab" id="show_delivery_boy_login_tab" v-model="login_settings.show_delivery_boy_login_tab">
                                                <label class="form-check-label" for="show_delivery_boy_login_tab">{{ onOff(login_settings.show_delivery_boy_login_tab) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('demo_mode') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="is_demo_mode_on">{{ __('demo_mode') }}</label>
                                                <p class="setting-row__desc">{{ __('demo_mode_prefill_help', 'Apps pre-fill the default login credentials when this is on. Keep it off on live.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="is_demo_mode_on" id="is_demo_mode_on" v-model="login_settings.is_demo_mode_on"
                                                    :disabled="!login_user || Number(login_user.id) !== 1">
                                                <label class="form-check-label" for="is_demo_mode_on">{{ onOff(login_settings.is_demo_mode_on) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveRecordLoginSetting')"
                                        v-if="$can('manage_store_settings')">
                                        {{ __('update') }}
                                        <b-spinner v-if="isSaving('saveRecordLoginSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== CART ===================== -->
                <div v-if="activeTab === __('cart_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('cart_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('cart_setting_desc', 'Cart limits, minimum order amount, refunds and abandoned-cart reminders.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveCartSetting" method="post" enctype="multipart/form-data" @submit.prevent="saveCartSetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_cart_limits', 'Cart limits') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="max_cart_items_count">{{ __('maximum_items_allowed_in_cart') }}
                                                <i class="text-danger">*</i></label>
                                            <input type="number" required class="form-control" name="max_cart_items_count"
                                                id="max_cart_items_count" v-model="store_settings.max_cart_items_count"
                                                :placeholder="__('maximum_items_allowed_in_cart', 'Maximum Items Allowed In Cart')" min='1' />
                                            <small class="settings-help">{{ __('maximum_items_user_can_add_to_cart_at_once') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="min_order_amount">{{ __('minimum_order_amount') }}</label>
                                            <input type="number" class="form-control" name="min_order_amount"
                                                id="min_order_amount" v-model="store_settings.min_order_amount"
                                                :placeholder='__("minimum_order_amount")' min="0" />
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_refunds', 'Refunds') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="is_delivery_charge_refundable">{{ __("is_delivery_charge_refundable") }}</label>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="is_delivery_charge_refundable"
                                                    v-model="store_settings.is_delivery_charge_refundable" :true-value="1" :false-value="0">
                                                <label class="form-check-label" for="is_delivery_charge_refundable">
                                                    {{ store_settings.is_delivery_charge_refundable ? __('yes') : __('no') }}
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_cart_reminders', 'Cart reminders') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="cart_notification">{{ __('cart_notification') }}
                                                    <i class="fa fa-question-circle text-secondary" v-b-tooltip.hover
                                                        :title="__('product_will_be_add_incart_without_login')"></i></label>
                                                <p class="setting-row__desc">{{ __('product_will_be_add_incart_without_login') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input type="checkbox" true-value="1" false-value="0" class="form-check-input"
                                                    name="cart_notification" id="cart_notification" v-model="store_settings.cart_notification">
                                                <label class="form-check-label" for="cart_notification">{{ onOff(store_settings.cart_notification) }}</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row settings-group-fields" v-if="store_settings.cart_notification == 1">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="notification_delay_after_cart_addition">{{ __('notification_delay_after_cart_addition') }}
                                                <i class="text-danger">*</i>
                                                <i class="fa fa-question-circle text-secondary" v-b-tooltip.hover
                                                    :title="__('notification_delay_after_cart_addition_tooltip')"></i></label>
                                            <div class="input-group">
                                                <div class="input-group-text myDivClass">
                                                        <span class="mySpanClass">{{ __('minutes') }}</span>
                                                    </div>
                                                <input type="number" class="form-control" name="notification_delay_after_cart_addition"
                                                    id="notification_delay_after_cart_addition" min="0"
                                                    v-model="store_settings.notification_delay_after_cart_addition">
                                            </div>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="notification_interval">{{ __('notification_interval') }}
                                                <i class="text-danger">*</i>
                                                <i class="fa fa-question-circle text-secondary" v-b-tooltip.hover
                                                    :title="__('notification_delay_after_cart_addition_tooltip')"></i></label>
                                            <div class="input-group">
                                                <div class="input-group-text myDivClass">
                                                        <span class="mySpanClass">{{ __('minutes') }}</span>
                                                    </div>
                                                <input type="number" class="form-control" name="notification_interval"
                                                    id="notification_interval" min="0" v-model="store_settings.notification_interval">
                                            </div>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="notification_stop_time">{{ __('notification_stop_time') }}
                                                <i class="text-danger">*</i>
                                                <i class="fa fa-question-circle text-secondary" v-b-tooltip.hover
                                                    :title="__('notification_stop_time_tooltip')"></i></label>
                                            <div class="input-group">
                                                <div class="input-group-text myDivClass">
                                                        <span class="mySpanClass">{{ __('minutes') }}</span>
                                                    </div>
                                                <input type="number" class="form-control" name="notification_stop_time"
                                                    id="notification_stop_time" min="0" v-model="store_settings.notification_stop_time">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveCartSetting')"
                                        v-if="$can('manage_store_settings')">{{ __('update') }}
                                        <b-spinner v-if="isSaving('saveCartSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ===================== REFER & EARN ===================== -->
                <div v-if="activeTab === __('refer_earn_setting')">
                    <div class="card settings-section-card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('refer_earn_setting') }}</h4>
                            <p class="settings-card-desc">{{ tr('refer_earn_setting_desc', 'Referral rewards for customers who invite new users.') }}</p>
                        </div>
                        <div class="card-body">
                            <form data-save-key="saveReferEarnSetting" method="post" enctype="multipart/form-data" @submit.prevent="saveReferEarnSetting">
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ tr('settings_sub_referral_rewards', 'Referral rewards') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="referral_min_order_amount">{{ __('minimum_order_for_referral') }}</label>
                                            <input type="number" class="form-control" name="referral_min_order_amount"
                                                id="referral_min_order_amount" v-model="refer_earn_settings.referral_min_order_amount"
                                                :placeholder='__("minimum_order_for_referral")' />
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="referral_credit_first_order">{{ __('referral_credit_first_order') }}</label>
                                            <input type="number" class="form-control" name="referral_credit_first_order"
                                                id="referral_credit_first_order" v-model="refer_earn_settings.referral_credit_first_order"
                                                :placeholder='__("referral_credit_first_order")' />
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-actions">
                                    <b-button type="submit" variant="primary" :disabled="isSaving('saveReferEarnSetting')"
                                        v-if="$can('manage_store_settings')">
                                        {{ __('update') }}
                                        <b-spinner v-if="isSaving('saveReferEarnSetting')" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    </b-button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
<script>
import axios from "axios";
import Auth from '../../Auth.js';
import Select2 from "vue3-select2-component";
import CryptoJS from "crypto-js";
import countryData from '../../../../config/Country.json';
import SegmentedControl from '../../components/SegmentedControl.vue';
import AiProviders from '../../components/AiProviders.vue';
import ShippingAccountForm from '../../components/ShippingAccountForm.vue';
import PhoneNumberInput from '../../components/PhoneNumberInput.vue';
import FormDraft from '../../utils/formDraft.js';
import FormDraftBanner from '../../components/FormDraftBanner.vue';

// Store settings kept in the unsaved draft (utils/formDraft.js). Keys, passwords and files are never stored.
const DRAFT_OBJECTS = ['store_settings', 'login_settings', 'refer_earn_settings'];
const DRAFT_TRANSLATIONS = ['storeTranslations', 'addressTranslations', 'appTranslations'];


export default {

    mixins: [FormDraft],
    components: {
        AiProviders,
        ShippingAccountForm,
        SegmentedControl,
        FormDraftBanner,
        PhoneNumberInput,
    },
    data: function () {
        return {
            // Copyright: this variable shows as the current year in every output (CommonHelper::resolveCopyrightYear)
            yearVariable: '{{current_year}}',
            // Announcement banner (top of the admin + seller panels)
            announcementEnabled: true,
            announcementTranslations: { message: {} },
            // Shiprocket add-on state (GET shiprocket/status) for the Shiprocket configuration options
            shiprocket: { addon_installed: false, addon_ready: false },
            // The admin's Shiprocket login form (GET plugins/settings?slug=shiprocket), shown in "Admin own Shiprocket"
            srAccount: null,
            srAccountBusy: false,
            announcementLanguageTab: 0,
            announcementError: null,
            addressTranslations: {
                store_address: {}
            },


            storeTranslations: {
                app_name: {},
                copyright_details: {}
            },

            activeTab: 'store_setting',
            appTranslations: {
                app_mode_customer_remark: {},
                app_mode_seller_remark: {},
                app_mode_delivery_boy_remark: {}
            },

            isLoadingLanguages: false,

            languages: [],
            defaultLanguageId: null,
            activeLanguageTab: 0,
            translations: {},

            login_user: Auth.user,
            isLoading: false,
            savingForm: null, // data-save-key of the form being saved: only its Update button spins
            translateSuccessMessage: '',
            loadingEmpty: false,
            loadingOverwrite: false,
            city: "",
            cities: [],
            store_settings: {},
            storeDraftStarted: false,
            countryCodeOptions: countryData.map(c => ({
                value: c.dial_code,
                label: `${c.name} (${c.dial_code})`,
                code: c.code
            })),
            login_settings: {
                phone_login: 0,
                phone_auth_otp: 0,
                phone_auth_password: 0,
                firebase_authentication: 0,
                custom_sms_gateway_otp_based: 0,
                is_demo_mode_on: 0,
                require_login_proof: 1,
                show_seller_login_tab: 1,
                show_delivery_boy_login_tab: 1
            },
            refer_earn_settings: {},
            record: null,
            smtpPasswordIsSet: false,
            timezone_options: null,
            currency_codes: null,
            logo_url: "",
            dark_logo_url: "",
            invoice_logo_url: "",
            panel_login_background_img_url: "",
            placeholder_image_url: "",
            placeholder_image_file: null,
            isSendingTestEmail: false,
            validationCategoryError: null,
            validationBrandError: null,
            validationSellerError: null,
            validationCountryError: null,
            mobilevalidationError: null,
            // Decimal places: whole numbers from 0 to maxDecimalPlaces (also enforced by the API)
            decimalPointError: null,
            maxDecimalPlaces: 6,
            // Map provider fields (shown in Address, saved through the third-party API endpoint)
            mapApiFields: ['map_provider', 'google_place_api_key', 'google_map_api_key', 'apiKey', 'googleMapApiKey'],
            // Old ?section= keys from before the regroup still open the right section
            legacySectionKeys: { other_setting: 'product_setting' },
            // Icons for the settings nav (same order as `tabs`; presentation only)
            settingsNavIcons: ['fa-store', 'fa-map-marker-alt', 'fa-coins', 'fa-globe', 'fa-boxes', 'fa-motorcycle', 'fa-mobile-alt', 'fa-envelope', 'fa-key', 'fa-user-tie', 'fa-sign-in-alt', 'fa-shopping-cart', 'fa-gift', 'fa-bullhorn'],
            tabs: [__('store_setting'), __('address_setting'), __('currency_setting'), __('regional_setting'), __('product_setting'), __('delivery_boy_setting'), __('app_setting'), __('smtp_mail_setting'), __('third_party_api_credentials'), __('seller_setting'), __('login_setting'), __('cart_setting'), __('refer_earn_setting'), __('announcement_setting')],
            activeTab: __('store_setting'),
            // URL keys of the sections (same order as `tabs`) - /store_settings?section=<key>
            tabKeys: ['store_setting', 'address_setting', 'currency_setting', 'regional_setting', 'product_setting', 'delivery_boy_setting', 'app_setting', 'smtp_mail_setting', 'third_party_api_credentials', 'seller_setting', 'login_setting', 'cart_setting', 'refer_earn_setting', 'announcement_setting'],

            // Base format definitions (value = PHP Carbon format, labelPrefix = before current date)
            dateFormatDefs: [
                { value: 'd-m-Y', labelPrefix: 'DD-MM-YYYY' },
                { value: 'm-d-Y', labelPrefix: 'MM-DD-YYYY' },
                { value: 'Y-m-d', labelPrefix: 'YYYY-MM-DD' },
                { value: 'd/m/Y', labelPrefix: 'DD/MM/YYYY' },
                { value: 'm/d/Y', labelPrefix: 'MM/DD/YYYY' },
                { value: 'd M Y', labelPrefix: 'DD Mon YYYY' },
                { value: 'M d, Y', labelPrefix: 'Mon DD, YYYY' }
            ],
            timeFormatDefs: [
                { value: 'H:i', labelPrefix: __('hour_24', '24-hour') },
                { value: 'h:i A', labelPrefix: __('hour_12', '12-hour') },
                { value: 'h:i a', labelPrefix: __('hour_12', '12-hour') },
                { value: 'H:i:s', labelPrefix: __('hour_24_with_seconds', '24-hour with seconds') },
                { value: 'h:i:s A', labelPrefix: __('hour_12_with_seconds', '12-hour with seconds') }
            ]
        }
    },

    computed: {
        // Shiprocket "Buy now" link (web links only).
        safeBuyUrl() { const u = (this.shiprocket && this.shiprocket.buy_url) || ''; return /^https?:\/\//i.test(u) ? u : ''; },
        // Shiprocket configuration: Seller own account only with One Seller Cart; both accounts need the add-on running.
        shiprocketModeOptions() {
            const ready = !!this.shiprocket.addon_ready;
            const noAddon = this.tr('shiprocket_addon_not_installed', 'Install the Shiprocket add-on to use these options.');
            return [
                { value: 'disabled', label: this.tr('disable', 'Disable'), icon: 'bi bi-slash-circle' },
                { value: 'admin', label: this.tr('shiprocket_admin_account', 'Admin own Shiprocket'), icon: 'bi bi-building', disabled: !ready && this.store_settings.shiprocket_mode !== 'admin', hint: noAddon },
                { value: 'seller', label: this.tr('shiprocket_seller_account', 'Seller own Shiprocket'), icon: 'bi bi-shop',
                    disabled: this.store_settings.one_seller_cart != 1 || (!ready && this.store_settings.shiprocket_mode !== 'seller'),
                    hint: this.store_settings.one_seller_cart != 1 ? this.tr('shiprocket_seller_mode_needs_one_seller_cart_hint', 'Seller own account needs One Seller Cart (one seller per order). Turn on One Seller Cart to choose it.') : noAddon },
            ];
        },
        categoryAccessOptions() {
            return [
                { value: 'all', label: this.tr('all_categories', 'All categories'), icon: 'bi bi-grid-3x3-gap' },
                { value: 'selected', label: this.tr('selected_categories', 'Selected categories'), icon: 'bi bi-ui-checks-grid' },
            ];
        },
        // Default city picker works with the city id; `city` (object) stays the source used by setCityId().
        cityId: {
            get() { return this.city && this.city.id != null ? this.city.id : ''; },
            set(id) {
                this.city = this.cities.find(c => String(c.id) === String(id)) || null;
                this.setCityId();
            },
        },
        // Currency codes for the searchable picker: one option per code, e.g. "EUR - Austria, Belgium, Germany +17".
        currencyCodeOptions() {
            const byCode = {};
            (this.currency_codes || []).forEach(c => {
                if (!c.currencyCode) return;
                (byCode[c.currencyCode] = byCode[c.currencyCode] || []).push(c.countryName);
            });
            return Object.keys(byCode).sort().map(code => {
                const names = byCode[code];
                const more = names.length > 3 ? ' +' + (names.length - 3) : '';
                return { id: code, name: code + ' - ' + names.slice(0, 3).join(', ') + more };
            });
        },
        // Phone country picker keyed by ISO code (dial codes repeat: +1 is US and Canada).
        countryCodeSelectOptions() {
            return this.countryCodeOptions.map(o => ({ id: o.code, name: o.label }));
        },
        // Time zones for the searchable picker: "Asia/Kolkata — GMT +05:30 (14:09 pm)".
        // Underscores read as spaces so "new york" finds America/New_York; the value stays the zone id.
        timezoneSelectOptions() {
            return (this.timezone_options || []).map(tz => ({
                id: tz[2],
                name: `${String(tz[2]).replace(/_/g, ' ')} — GMT ${tz[1]} (${tz[0]})`,
            }));
        },
        // Banner text as this admin will see it (their language, else the default one).
        announcementPreview() {
            const m = this.announcementTranslations.message || {};
            const def = (this.languages.find(l => l.is_default) || {}).code;
            return (m[localStorage.getItem('language')] || m[def] || '').trim();
        },
        // Hide third party credential values in demo mode, except for auth user id 1
        shouldHideThirdPartyValues() {
            return this.$isDemo == 1 && (!this.login_user || this.login_user.id !== 1);
        },
        // Date format options with current date preview
        dateFormatOptions() {
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const d = pad(now.getDate());
            const m = pad(now.getMonth() + 1);
            const Y = now.getFullYear();
            const M = months[now.getMonth()];
            const formatters = {
                'd-m-Y': `${d}-${m}-${Y}`,
                'm-d-Y': `${m}-${d}-${Y}`,
                'Y-m-d': `${Y}-${m}-${d}`,
                'd/m/Y': `${d}/${m}/${Y}`,
                'm/d/Y': `${m}/${d}/${Y}`,
                'd M Y': `${d} ${M} ${Y}`,
                'M d, Y': `${M} ${d}, ${Y}`
            };
            return this.dateFormatDefs.map(opt => ({
                value: opt.value,
                label: `${opt.labelPrefix} (${formatters[opt.value]})`
            }));
        },
        // Time format options with current time preview
        timeFormatOptions() {
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            const h24 = now.getHours();
            const h12 = h24 % 12 || 12;
            const i = pad(now.getMinutes());
            const s = pad(now.getSeconds());
            const A = h24 >= 12 ? 'PM' : 'AM';
            const a = h24 >= 12 ? 'pm' : 'am';
            const formatters = {
                'H:i': `${pad(h24)}:${i}`,
                'h:i A': `${pad(h12)}:${i} ${A}`,
                'h:i a': `${pad(h12)}:${i} ${a}`,
                'H:i:s': `${pad(h24)}:${i}:${s}`,
                'h:i:s A': `${pad(h12)}:${i}:${s} ${A}`
            };
            return this.timeFormatDefs.map(opt => ({
                value: opt.value,
                label: `${opt.labelPrefix} (${formatters[opt.value]})`
            }));
        }
    },

    watch: {
        // Keep ?section= in the URL in sync with the open section (deep links from the Settings hub)
        activeTab(tab) {
            const key = this.tabKeys[this.tabs.indexOf(tab)];
            if (key && this.$route.query.section !== key) {
                this.$router.replace({ query: { ...this.$route.query, section: key } }).catch(() => { });
            }
            this.$nextTick(this.scrollActivePillIntoView);
        },
        '$route.query.section'() {
            this.openSectionFromRoute();
        },
        'login_settings.phone_auth_otp': function (newValue) {
            if (newValue == 1) {
                this.login_settings.phone_auth_password = 0;
                this.login_settings.phone_auth_otp = 1;
            }
        },
        'login_settings.phone_auth_password': function (newValue) {
            if (newValue == 1) {
                this.login_settings.phone_auth_otp = 0;
                this.login_settings.phone_auth_password = 1;
            }
        },
        'login_settings.firebase_authentication': function (newValue) {
            if (newValue == 1) {
                this.login_settings.custom_sms_gateway_otp_based = 0;
                this.login_settings.firebase_authentication = 1;
            }
        },
        'login_settings.custom_sms_gateway_otp_based': function (newValue) {
            if (newValue == 1) {
                this.login_settings.firebase_authentication = 0;
                this.login_settings.custom_sms_gateway_otp_based = 1;
            }
        },
        'store_settings.google_place_api_key'(newValue) {
            this.store_settings.apiKey = newValue;
        },
        'store_settings.google_map_api_key'(newValue) {
            this.store_settings.googleMapApiKey = newValue;
        },
        'store_settings.one_seller_cart'(newValue) {
            if (newValue == 0) {
                this.store_settings.self_pickup_mode = 0;
                // Sellers' own Shiprocket accounts need One Seller Cart.
                if (this.store_settings.shiprocket_mode === 'seller') this.store_settings.shiprocket_mode = 'disabled';
            } else {
                // Seller-wise invoices split multi-seller orders: not possible with One Seller Cart.
                this.store_settings.seller_wise_invoice = 0;
            }
        }
    },
    created() {
        this.openSectionFromRoute();
        this.bootstrap();
    },

    methods: {
        // Unsaved draft of the whole page (utils/formDraft.js). Every section's Update reloads the settings
        // (getStoreSetting), which clears the draft and starts a new one.
        formDraftKey() {
            return 'store_settings';
        },
        formDraftValues() {
            const v = {};
            DRAFT_OBJECTS.concat(DRAFT_TRANSLATIONS).forEach(k => { v[k] = this[k]; });
            return v;
        },
        applyFormDraft(v) {
            DRAFT_OBJECTS.forEach(k => {
                if (v[k] && typeof v[k] === 'object') this[k] = { ...this[k], ...v[k] };
            });
            DRAFT_TRANSLATIONS.forEach(k => {
                if (!v[k] || typeof v[k] !== 'object' || !this[k]) return;
                Object.keys(v[k]).forEach(field => {
                    if (v[k][field] && typeof v[k][field] === 'object') {
                        this[k][field] = { ...(this[k][field] || {}), ...v[k][field] };
                    }
                });
            });
            const id = parseInt(this.store_settings.default_city_id, 10);
            this.city = (this.cities || []).find(c => c.id === id) || this.city;
        },

        // Each section form has data-save-key; remember which one was submitted so only that
        // form's Update button shows the spinner (isLoading stays the shared request flag).
        onFormSubmit(event) {
            const form = event.target && event.target.closest ? event.target.closest('form') : null;
            this.savingForm = form ? form.getAttribute('data-save-key') : null;
        },
        isSaving(key) {
            return this.isLoading && this.savingForm === key;
        },
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        // State text shown next to a switch
        onOff(value) {
            return value == 1 ? this.tr('enabled', 'Enabled') : this.tr('disabled', 'Disabled');
        },
        loadShiprocketAccount() {
            if (!this.shiprocket.addon_ready || !this.$can('manage_plugins')) return;
            axios.get(this.$apiUrl + '/plugins/settings', { params: { slug: 'shiprocket' } })
                .then(r => { if (r.data && r.data.status === 1) this.srAccount = r.data.data; })
                .catch(() => {});
        },
        saveShiprocketAccount(values) {
            this.srAccountBusy = true;
            axios.post(this.$apiUrl + '/plugins/settings/save', { slug: 'shiprocket', settings: values })
                .then(r => {
                    if (r.data.status === 1) { this.srAccount = r.data.data; this.showMessage('success', r.data.message); }
                    else this.showError(r.data.message);
                })
                .catch(() => this.showError(__('something_went_wrong')))
                .finally(() => { this.srAccountBusy = false; });
        },
        scrollToShiprocketAccount() {
            const el = document.getElementById('shiprocket-account');
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },
        // Open the section named in ?section= (unknown / missing keys keep the current section)
        openSectionFromRoute() {
            const section = this.legacySectionKeys[this.$route.query.section] || this.$route.query.section;
            const index = this.tabKeys.indexOf(section);
            if (index !== -1 && this.activeTab !== this.tabs[index]) {
                this.activeTab = this.tabs[index];
            }
        },
        // Scroll the pill switcher (not the page) so the active pill is visible
        scrollActivePillIntoView() {
            const bar = this.$refs.settingsPills;
            const pill = bar && bar.querySelector('.settings-pill.active');
            if (!bar || !pill) return;
            const barRect = bar.getBoundingClientRect();
            const pillRect = pill.getBoundingClientRect();
            if (pillRect.left < barRect.left || pillRect.right > barRect.right) {
                bar.scrollLeft += (pillRect.left + pillRect.width / 2) - (barRect.left + barRect.width / 2);
            }
        },
        // The picker selects a country (ISO code); store its dial code as country_code.
        onCountryCodeChange() {
            const selected = this.countryCodeOptions.find(opt => opt.code === this.store_settings.nation_code);
            this.store_settings.country_code = selected ? selected.value : '';
        },
        onLogoUpload(file) {
            if (!file) return;
            this.logo_file = file;
            this.logo_url = URL.createObjectURL(file);
        },

        onDarkLogoUpload(file) {
            if (!file) return;
            this.dark_logo_file = file;
            this.dark_logo_url = URL.createObjectURL(file);
        },

        onInvoiceLogoUpload(file) {
            if (!file) return;
            this.invoice_logo_file = file;
            this.invoice_logo_url = URL.createObjectURL(file);
        },

        // Logo boxes: <file-drop-zone> shows the picked name and any error. Placeholder Image is limited to
        // JPEG/PNG/JPG/GIF/WEBP/SVG by its accept list.
        onPlaceholderUpload(file) {
            if (!file) return;
            this.placeholder_image_file = file;
            this.placeholder_image_url = URL.createObjectURL(file);
        },

        onPanelLoginBgUpload(file) {
            if (!file) return;
            this.panel_login_background_img_file = file;
            this.panel_login_background_img_url = URL.createObjectURL(file);
        },

        async bootstrap() {
            try {
                this.isLoading = true;
                await this.fetchActiveLanguages();
                await this.getCities();
                await this.getStoreSetting();
                axios.get(this.$apiUrl + '/shiprocket/status').then(r => {
                    if (r.data && r.data.status === 1) this.shiprocket = r.data.data;
                    this.loadShiprocketAccount();
                }).catch(() => {});

            } finally {
                this.isLoading = false;
            }
        },

        safeJson(value) {
            if (!value) return null;

            try {
                const parsed = JSON.parse(value);
                return typeof parsed === 'object' ? parsed : null;
            } catch (e) {
                return null; // not JSON
            }
        },

        validateInput() {
            const count_category_section_in_homepage = this.store_settings.count_category_section_in_homepage;
            if (count_category_section_in_homepage < 1) {
                this.validationCategoryError = __('category_count_must_be_greater_than_0', 'Category count must be greater than 0.');
            } else {
                this.validationCategoryError = null;
            }
            const count_brand_section_in_homepage = this.store_settings.count_brand_section_in_homepage;
            if (count_brand_section_in_homepage < 1) {
                this.validationBrandError = __('brand_count_must_be_greater_than_0', 'Brand count must be greater than 0.');
            } else {
                this.validationBrandError = null;
            }
            const count_seller_section_in_homepage = this.store_settings.count_seller_section_in_homepage;
            if (count_seller_section_in_homepage < 1) {
                this.validationSellerError = __('seller_count_must_be_greater_than_0', 'Seller count must be greater than 0.');
            } else {
                this.validationSellerError = null;
            }
            const count_country_section_in_homepage = this.store_settings.count_country_section_in_homepage;
            if (count_country_section_in_homepage < 1) {
                this.validationCountryError = __('country_count_must_be_greater_than_0', 'Country count must be greater than 0.');
            } else {
                this.validationCountryError = null;
            }
        },
        validateMobileNumber() {
            // +<country code><number>: 7 to 15 digits in all (the international limit; the server checks the same).
            const digits = String(this.store_settings.support_number || '').replace(/\D/g, '');
            if (digits && (digits.length < 7 || digits.length > 15)) {
                this.mobilevalidationError = this.tr('support_number_digits', 'Support number must have 7 to 15 digits with its country code.');
            } else {
                this.mobilevalidationError = null;
            }
        },
        getCities() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/cities')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.cities = data.data.cities || []

                    if (this.deliveryBoys && this.deliveryBoys.id && this.record) {
                        this.city = this.cities.filter((item) => {
                            return item.id === this.record.city_id;
                        });
                    }
                }).catch(error => {
                    this.isLoading = false;
                    if ((error.request && error.request.statusText) || error.message) {
                        this.showError((error.request && error.request.statusText) || error.message);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    }
                })
        },
        // Get selected city id: city can be object (from multiselect) or array (from getStoreSetting filter)
        setCityId() {
            const c = Array.isArray(this.city) ? this.city[0] : this.city;
            this.store_settings.default_city_id = (c && c.id != null) ? c.id : 0;
        },

        getStoreSetting() {
            let url = this.$apiUrl + '/store_settings';
            let vm = this;
            axios.get(url).then((response) => {
                this.store_settings = response.data.data.store_settingsObject;

                this.timezone_options = response.data.data.timezone_options;
                this.currency_codes = response.data.data.currency_code.country;

                this.record = response.data.data.store_settings;
                this.smtpPasswordIsSet = response.data.data.smtp_email_password_is_set === true;
                this.record.map((item, index) => {

                    if (item.value === '0' || item.value === '1') {
                        this.store_settings[item.variable] = (item.value === '0') ? 0 : 1;
                    } else {
                        this.store_settings[item.variable] = item.value;
                    }
                });

                // Sync nation_code from country_code on load
                if (this.store_settings.country_code && !this.store_settings.nation_code) {
                    const matched = this.countryCodeOptions.find(opt => opt.value === this.store_settings.country_code);
                    if (matched) {
                        this.store_settings.nation_code = matched.code;
                    }
                }

                this.login_record = response.data.data.login_settings;
                // Guard: login_record must be an array before mapping
                if (Array.isArray(this.login_record)) {
                    this.login_record.map((item, index) => {

                        if (item.value === '0' || item.value === '1') {
                            this.login_settings[item.variable] = (item.value === '0') ? 0 : 1;
                        } else {
                            this.login_settings[item.variable] = item.value;
                        }
                    });
                }

                this.refer_earn_record = response.data.data.refer_earn_settings;
                // Guard: refer_earn_record must be an array before mapping
                if (Array.isArray(this.refer_earn_record)) {
                    this.refer_earn_record.map((item, index) => {

                        if (item.value === '0' || item.value === '1') {
                            this.refer_earn_settings[item.variable] = (item.value === '0') ? 0 : 1;
                        } else {
                            this.refer_earn_settings[item.variable] = item.value;
                        }
                    });
                }

                // Single object for multiselect; filter() returned array and broke setCityId (array.id is undefined)
                const matched = this.cities.find((item) => item.id === parseInt(this.store_settings.default_city_id, 10));
                this.city = matched || null;

                if (this.store_settings.logo != "") {
                    this.logo_url = this.$storageUrl + this.store_settings.logo;
                } else {
                    this.logo_url = this.$baseUrl + '/images/logo.png';
                }
                if (this.store_settings.dark_logo != "") {
                    this.dark_logo_url = this.$storageUrl + this.store_settings.dark_logo;
                } else {
                    this.dark_logo_url = this.$baseUrl + '/images/dark_logo.png';
                }
                if (this.store_settings.invoice_logo != "") {
                    this.invoice_logo_url = this.$storageUrl + this.store_settings.invoice_logo;
                } else {
                    this.invoice_logo_url = this.$baseUrl + '/images/favicon.png';
                }
                if (this.store_settings.panel_login_background_img != "") {
                    this.panel_login_background_img_url = this.$storageUrl + this.store_settings.panel_login_background_img;
                } else {
                    this.panel_login_background_img_url = this.$baseUrl + '/images/panel_login_background_img.jpg';
                }
                // Placeholder: the saved one, else the bundled default (same fallback the whole panel uses)
                this.placeholder_image_url = this.store_settings.placeholder_image
                    ? this.$storageUrl + this.store_settings.placeholder_image
                    : this.$baseUrl + '/images/placeholder.png';
                // Apply it across the open panel straight away ($placeholderImage / window.placeholderImage are read
                // by every image fallback); a page load picks it up from the server anyway.
                if (this.store_settings.placeholder_image) {
                    this.$.appContext.config.globalProperties.$placeholderImage = this.placeholder_image_url;
                    window.placeholderImage = this.placeholder_image_url;
                }
                // Guard against null/undefined before replace — a crash here aborts the whole callback
                const copyrightRaw = this.store_settings.copyright_details
                    ? this.store_settings.copyright_details.replace(/<br\s*\/?>/g, '\n')
                    : '';

                const secretKey = "ewgrrtoecaemr";

                // Decrypt google_place_api_key (wrap in try/catch — throws if not valid AES encrypted)
                try {
                    if (this.store_settings.google_place_api_key) {
                        const bytes = CryptoJS.AES.decrypt(this.store_settings.google_place_api_key, secretKey);
                        const decrypted = bytes.toString(CryptoJS.enc.Utf8);
                        if (decrypted) this.store_settings.google_place_api_key = decrypted;
                    }
                } catch (e) { console.warn('google_place_api_key decrypt failed:', e); }

                // Decrypt google_map_api_key
                try {
                    if (this.store_settings.google_map_api_key) {
                        const mapBytes = CryptoJS.AES.decrypt(this.store_settings.google_map_api_key, secretKey);
                        const decryptedMap = mapBytes.toString(CryptoJS.enc.Utf8);
                        if (decryptedMap) this.store_settings.google_map_api_key = decryptedMap;
                    }
                } catch (e) { console.warn('google_map_api_key decrypt failed:', e); }

                const copyrightJson = this.safeJson(copyrightRaw);

                if (Array.isArray(this.languages) && this.languages.length) {

                    this.languages.forEach(lang => {

                        if (copyrightJson) {
                            // Apply br-replace per language value (safe — applied to text, not raw JSON)
                            const val = (copyrightJson[lang.code] || '').replace(/<br\s*\/?>/g, '\n');
                            this.storeTranslations.copyright_details[lang.code] = val;
                        } else {
                            this.storeTranslations.copyright_details[lang.code] = lang.is_default ? (copyrightRaw || '') : '';
                        }

                    });
                }

                this.loadAnnouncementSetting();

                this.addressTranslations.store_address = {};

                const storeAddressRaw = this.store_settings.store_address || '';
                const storeAddressJson = this.safeJson(storeAddressRaw);

                if (Array.isArray(this.languages) && this.languages.length) {

                    this.languages.forEach(lang => {

                        if (storeAddressJson) {
                            this.addressTranslations.store_address[lang.code] = storeAddressJson[lang.code] || '';
                        } else {
                            this.addressTranslations.store_address[lang.code] = lang.is_default ? (storeAddressRaw || '') : '';
                        }

                    });

                }

                const remarkFields = [
                    'app_mode_customer_remark',
                    'app_mode_seller_remark',
                    'app_mode_delivery_boy_remark'
                ];

                if (Array.isArray(this.languages) && this.languages.length) {

                    remarkFields.forEach(field => {

                        // Always initialize object
                        if (!this.appTranslations[field]) {
                            this.appTranslations[field] = {};
                        }

                        const rawValue = this.store_settings[field] || '';
                        const jsonValue = this.safeJson(rawValue);

                        this.languages.forEach(lang => {

                            if (jsonValue) {

                                this.appTranslations[field][lang.code] = jsonValue[lang.code] || '';
                            } else {

                                this.appTranslations[field][lang.code] = lang.is_default ? (rawValue || '') : '';
                            }

                        });

                    });

                }

                // A reload comes after a section was saved: start the draft again from the saved values.
                if (this.storeDraftStarted) this.clearFormDraft();
                this.storeDraftStarted = true;
                this.$nextTick(() => this.startFormDraft());
            });
        },

        saveAppSetting() {
            this.isLoading = true;

            const formData = new FormData();

            // Normal fields
            const normalFields = [
                'app_mode_customer', 'app_mode_seller', 'app_mode_delivery_boy',
                'playstore_url', 'appstore_url',
                'is_version_system_on', 'required_force_update', 'current_version',
                'ios_is_version_system_on', 'ios_required_force_update', 'ios_current_version'
            ];

            normalFields.forEach(field => {
                if (this.store_settings[field] !== undefined) {
                    formData.append(field, this.store_settings[field]);
                }
            });

            // Default language required check
            const defaultLang = this.languages.find(lang => lang.is_default);

            // Remark is only required when its corresponding toggle is ON
            const conditionalRequiredFields = [
                { key: 'app_mode_customer_remark', label: __('customer_remark', 'Customer Remark'), toggle: 'app_mode_customer' },
                { key: 'app_mode_seller_remark', label: __('seller_remark', 'Seller Remark'), toggle: 'app_mode_seller' },
                { key: 'app_mode_delivery_boy_remark', label: __('delivery_boy_remark', 'Delivery Boy Remark'), toggle: 'app_mode_delivery_boy' },
            ];

            for (let field of conditionalRequiredFields) {
                // Skip validation if the toggle is off
                if (this.store_settings[field.toggle] != 1) continue;
                const value = this.appTranslations[field.key]?.[defaultLang.code];
                if (!value || !value.trim()) {
                    this.showError(__('field_default_language_required', { field: field.label }));
                    this.isLoading = false;
                    return;
                }
            }

            // Helper to clean multilingual content (default required, others optional)
            const cleanLangObject = (obj = {}) => {
                const cleaned = {};
                Object.keys(obj).forEach(lang => {
                    let value = obj[lang];
                    if (typeof value === 'string') {
                        value = value.replace(/\r?\n|\r/g, ' ').replace(/\s+/g, ' ').trim();
                    }
                    // Default language must exist, others can be empty
                    cleaned[lang] = value || '';
                });
                return cleaned;
            };

            // Append multilingual fields
            formData.append(
                'app_mode_customer_remark',
                JSON.stringify(cleanLangObject(this.appTranslations.app_mode_customer_remark))
            );

            formData.append(
                'app_mode_seller_remark',
                JSON.stringify(cleanLangObject(this.appTranslations.app_mode_seller_remark))
            );

            formData.append(
                'app_mode_delivery_boy_remark',
                JSON.stringify(cleanLangObject(this.appTranslations.app_mode_delivery_boy_remark))
            );


            axios.post(this.$apiUrl + '/store_settings/save_app_setting', formData)
                .then(res => {
                    if (res.data.status === 1) {
                        this.showMessage('success', res.data.message);
                        this.getStoreSetting();

                        this.isLoading = false; // stay on this section
                    } else {
                        this.showError(res.data.message);
                        this.isLoading = false;
                    }
                })
                .catch(error => {
                    this.isLoading = false;
                    if (error?.response?.data?.message) {
                        this.showError(error.response.data.message);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong'));
                    }
                });
        },

        // Post the given store_settings fields to a store_settings save endpoint
        saveSettingFields(endpoint, fields) {
            this.isLoading = true;
            const formData = new FormData();
            fields.forEach(field => {
                if (this.store_settings[field] !== undefined && this.store_settings[field] !== null) {
                    formData.append(field, this.store_settings[field]);
                }
            });
            return axios.post(this.$apiUrl + '/store_settings/' + endpoint, formData)
                .then(res => {
                    if (res.data.status === 1) {
                        this.showMessage('success', res.data.message);
                        this.getStoreSetting();
                    } else {
                        this.showError(res.data.message);
                    }
                })
                .catch(err => {
                    this.showError(err?.response?.data?.message || err.message || __('something_went_wrong'));
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        // ---- Decimal places: whole, non-negative numbers only ----
        validateDecimalPoint(value) {
            const text = String(value ?? '').trim();
            if (text === '') {
                return this.tr('decimal_places_required', 'Enter the number of decimal places.');
            }
            if (!/^\d+$/.test(text)) {
                return this.tr('decimal_places_whole_number', 'Decimal places must be a whole number of 0 or more, without decimals or a minus sign.');
            }
            if (Number(text) > this.maxDecimalPlaces) {
                return this.tr('decimal_places_max', 'Decimal places can be at most 6.');
            }
            return null;
        },
        blockNonDigitKeys(event) {
            if (['.', ',', '-', '+', 'e', 'E'].includes(event.key)) {
                event.preventDefault();
            }
        },
        onDecimalPointPaste(event) {
            const text = (event.clipboardData || window.clipboardData).getData('text').trim();
            if (!/^\d+$/.test(text)) {
                event.preventDefault();
                this.decimalPointError = this.validateDecimalPoint(text);
            }
        },
        onDecimalPointInput() {
            this.decimalPointError = this.validateDecimalPoint(this.store_settings.decimal_point);
        },

        saveCurrencySetting() {
            this.decimalPointError = this.validateDecimalPoint(this.store_settings.decimal_point);
            if (this.decimalPointError) {
                return;
            }
            this.store_settings.decimal_point = String(parseInt(this.store_settings.decimal_point, 10));
            this.saveSettingFields('save_currency_setting', ['currency', 'currency_code', 'decimal_point']);
        },

        saveRegionalSetting() {
            this.saveSettingFields('save_regional_setting', ['system_timezone', 'date_format', 'time_format', 'country_code', 'nation_code']);
        },

        // ---- Copyright current-year variable ----
        hasYearVariable(code) {
            return /\{\{\s*current_year\s*\}\}/i.test(this.storeTranslations.copyright_details[code] || '');
        },
        copyrightPreview(code) {
            return (this.storeTranslations.copyright_details[code] || '').replace(/\{\{\s*current_year\s*\}\}/gi, String(new Date().getFullYear()));
        },
        // Insert {{current_year}} at the cursor (or at the end) of that language's copyright text.
        insertCurrentYear(code) {
            const ref = this.$refs['copyright_' + code];
            const el = Array.isArray(ref) ? ref[0] : ref;
            const text = this.storeTranslations.copyright_details[code] || '';
            const start = el && typeof el.selectionStart === 'number' ? el.selectionStart : text.length;
            const end = el && typeof el.selectionEnd === 'number' ? el.selectionEnd : text.length;
            this.storeTranslations.copyright_details[code] = text.slice(0, start) + this.yearVariable + text.slice(end);
            this.$nextTick(() => {
                if (!el) return;
                el.focus();
                const pos = start + this.yearVariable.length;
                el.setSelectionRange(pos, pos);
            });
        },

        // ---- Announcement banner ----
        // Never saved = the banner is off with an empty message; the text is always typed by the admin.
        loadAnnouncementSetting() {
            const enabledRaw = this.store_settings.panel_announcement_enabled;
            const configured = enabledRaw !== '' && enabledRaw !== null && enabledRaw !== undefined;
            const saved = configured ? (this.safeJson(this.store_settings.panel_announcement_message) || {}) : null;
            this.announcementEnabled = configured ? String(enabledRaw) === '1' : false;
            const message = {};
            (this.languages || []).forEach(lang => {
                message[lang.code] = saved ? (saved[lang.code] || '') : '';
            });
            this.announcementTranslations.message = message;
        },
        translateAnnouncement(emptyOnly) {
            const code = (this.languages.find(l => l.is_default) || {}).code;
            if (!code) return;
            const source = { message: this.announcementTranslations.message[code] || '' };
            this._translateCodeKeyed(source, { message: this.announcementTranslations.message }, ['message'], emptyOnly);
        },
        saveAnnouncementSetting() {
            const defaultIndex = Math.max(0, this.languages.findIndex(l => l.is_default));
            const defaultCode = (this.languages[defaultIndex] || {}).code;
            const messages = {};
            Object.entries(this.announcementTranslations.message || {}).forEach(([code, text]) => {
                const clean = String(text || '').replace(/\s+/g, ' ').trim();
                if (clean) messages[code] = clean;
            });
            if (this.announcementEnabled && !messages[defaultCode]) {
                this.announcementError = this.tr('announcement_message_required', 'Enter the message in the default language, or turn the banner off.');
                this.announcementLanguageTab = defaultIndex;
                return;
            }
            this.isLoading = true;
            const formData = new FormData();
            formData.append('panel_announcement_enabled', this.announcementEnabled ? '1' : '0');
            formData.append('panel_announcement_message', JSON.stringify(messages));
            axios.post(this.$apiUrl + '/store_settings/save_announcement_setting', formData)
                .then(res => {
                    if (res.data.status === 1) {
                        this.showMessage('success', res.data.message);
                        // Update the banner at the top of this panel right away.
                        window.dispatchEvent(new CustomEvent('panel-announcement-updated', { detail: res.data.data }));
                        this.getStoreSetting();
                    } else {
                        this.announcementError = res.data.message;
                        this.showError(res.data.message);
                    }
                })
                .catch(err => this.showError(err?.response?.data?.message || err.message || __('something_went_wrong')))
                .finally(() => { this.isLoading = false; });
        },

        saveProductSetting() {
            this.saveSettingFields('save_product_setting', ['low_stock_limit', 'few_quantity_left_alert', 'allow_all_category_level', 'product_rating']);
        },

        // Save delivery boy settings
        saveDeliveryBoySetting: function () {
            this.isLoading = true;

            let formData = new FormData();

            // Add only delivery boy settings
            const deliveryBoyFields = [
                'delivery_boy_bonus_settings', 'delivery_boy_bonus_type',
                'delivery_boy_bonus_percentage', 'delivery_boy_bonus_min_amount',
                'delivery_boy_bonus_max_amount', 'generate_otp'
            ];

            deliveryBoyFields.forEach(field => {
                if (this.store_settings[field] !== undefined) {
                    formData.append(field, this.store_settings[field]);
                }
            });

            let url = this.$apiUrl + '/store_settings/save_delivery_boy_setting';
            let vm = this;
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.getStoreSetting();
                    vm.isLoading = false; // stay on this section
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                if ((error.request && error.request.statusText) || error.message) {
                    this.showError((error.request && error.request.statusText) || error.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
                vm.isLoading = false;
            });
        },

        // Save app settings
        saveStoreBasicSetting() {
            this.isLoading = true;

            const formData = new FormData();

            // Normal fields (default only)
            const normalFields = [
                'app_name',
                'system_configurations', 'system_timezone_gmt', 'system_configurations_id',
                'support_number', 'support_email'
            ];

            normalFields.forEach(field => {
                if (this.store_settings[field] !== undefined) {
                    formData.append(field, this.store_settings[field]);
                }
            });

            // Default language required check
            const defaultLang = this.languages.find(lang => lang.is_default);

            if (!this.storeTranslations.copyright_details[defaultLang.code]) {
                this.showError(__('Copyright Details (default language) are required!'));
                this.isLoading = false;
                return;
            }

            // Multilingual fields
            const cleanLangObject = (obj = {}) => {
                const cleaned = {};
                Object.keys(obj).forEach(lang => {
                    let value = obj[lang];
                    if (typeof value === 'string') {
                        value = value.replace(/\r?\n|\r/g, ' ').replace(/\s+/g, ' ').trim();
                    }
                    cleaned[lang] = value || '';
                });
                return cleaned;
            };

            //   formData.append('app_name', JSON.stringify(cleanLangObject(this.storeTranslations.app_name)));
            formData.append('copyright_details', JSON.stringify(cleanLangObject(this.storeTranslations.copyright_details)));

            // Files (default language only)
            if (this.logo_file) formData.append('logo', this.logo_file);
            if (this.dark_logo_file) formData.append('dark_logo', this.dark_logo_file);
            if (this.invoice_logo_file) formData.append('invoice_logo', this.invoice_logo_file);
            if (this.panel_login_background_img_file) formData.append('panel_login_background_img', this.panel_login_background_img_file);
            if (this.placeholder_image_file) formData.append('placeholder_image', this.placeholder_image_file);

            axios.post(this.$apiUrl + '/store_settings/save_store_basic_setting', formData)
                .then(res => {
                    if (res.data.status === 1) {
                        this.placeholder_image_file = null;
                        [].concat(this.$refs.placeholderZone || []).forEach(zone => zone && zone.clear());
                        this.showMessage('success', res.data.message);
                        this.getStoreSetting();
                    } else {
                        this.showError(res.data.message);
                    }
                    this.isLoading = false;
                })
                .catch(err => {
                    this.isLoading = false;
                    this.showError(err?.response?.data?.message || err.message || __('something_went_wrong'));
                });
        },

        // Save address settings (store address, map, currency, timezone, default city)
        saveAddressSetting() {
            this.isLoading = true;
            const vm = this;

            // Ensure default_city_id is set from multiselect before submit
            this.setCityId();

            const formData = new FormData();

            // Translatable: store_address as JSON
            const cleanLangObject = (obj = {}) => {
                const cleaned = {};
                Object.keys(obj).forEach(lang => {
                    let value = obj[lang];
                    if (typeof value === 'string') {
                        value = value.replace(/\r?\n|\r/g, ' ').replace(/\s+/g, ' ').trim();
                    }
                    cleaned[lang] = value || '';
                });
                return cleaned;
            };
            formData.append('store_address', JSON.stringify(cleanLangObject(this.addressTranslations.store_address)));

            // Non-translatable address fields
            const addressFields = ['map_latitude', 'map_longitude', 'default_city_id'];
            addressFields.forEach(field => {
                if (this.store_settings[field] !== undefined) {
                    formData.append(field, this.store_settings[field]);
                }
            });

            axios.post(this.$apiUrl + '/store_settings/save_address_setting', formData)
                .then(res => {
                    if (res.data.status === 1) {
                        this.showMessage('success', res.data.message);
                        this.getStoreSetting();
                    } else {
                        this.showError(res.data.message);
                    }
                    vm.isLoading = false;
                })
                .catch(err => {
                    vm.isLoading = false;
                    this.showError(err?.response?.data?.message || err.message || __('something_went_wrong'));
                });
        },

        saveSmtpMailSetting: function () {
            this.isLoading = true;

            let formData = new FormData();

            // Add only SMTP mail settings
            const smtpFields = [
                'mailer', 'smtp_from_mail', 'smtp_reply_to', 'smtp_email_password', 'smtp_host',
                'smtp_port', 'smtp_content_type', 'smtp_encryption_type'
            ];

            smtpFields.forEach(field => {
                if (this.store_settings[field] !== undefined) {
                    formData.append(field, this.store_settings[field]);
                }
            });

            let url = this.$apiUrl + '/store_settings/save_smtp_mail_setting';
            let vm = this;
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.getStoreSetting();
                    vm.isLoading = false; // stay on this section
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                if ((error.request && error.request.statusText) || error.message) {
                    this.showError((error.request && error.request.statusText) || error.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
                vm.isLoading = false;
            });
        },

        // Save third party API settings
        // fields: the third-party keys to save (map keys from the Address section, the AI key from its own section)
        saveThirdPartyApiSetting: function (fields) {
            this.isLoading = true;

            let formData = new FormData();

            const apiFields = Array.isArray(fields) ? fields
                : ['map_provider', 'google_place_api_key', 'google_map_api_key', 'apiKey', 'googleMapApiKey', 'text_gen_key'];

            apiFields.forEach(field => {
                if (this.store_settings[field] !== undefined) {
                    let value = this.store_settings[field];

                    // Only encrypt google_place_api_key and google_map_api_key
                    // apiKey and googleMapApiKey should remain unencrypted (original values)
                    if ((field === "google_place_api_key" || field === "google_map_api_key") && value) {
                        const secretKey = "ewgrrtoecaemr";
                        value = CryptoJS.AES.encrypt(value, secretKey).toString();
                    }

                    formData.append(field, value);
                }
            });

            let url = this.$apiUrl + '/store_settings/save_third_party_api_setting';
            let vm = this;
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.getStoreSetting();
                    vm.isLoading = false; // stay on this section
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                if ((error.request && error.request.statusText) || error.message) {
                    this.showError((error.request && error.request.statusText) || error.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
                vm.isLoading = false;
            });
        },

        // Save seller settings
        saveSellerSetting: function () {
            this.isLoading = true;

            let formData = new FormData();

            // Add only seller settings
            const sellerFields = ['one_seller_cart', 'self_pickup_mode', 'seller_default_category_access', 'shiprocket_mode', 'seller_wise_invoice'];

            sellerFields.forEach(field => {
                if (this.store_settings[field] !== undefined) {
                    formData.append(field, this.store_settings[field]);
                }
            });

            let url = this.$apiUrl + '/store_settings/save_seller_setting';
            let vm = this;
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.getStoreSetting();
                    // saved Shiprocket mode (the account card's "click Update" note)
                    axios.get(this.$apiUrl + '/shiprocket/status').then(r => {
                        if (r.data && r.data.status === 1) { this.shiprocket = r.data.data; if (!this.srAccount) this.loadShiprocketAccount(); }
                    }).catch(() => {});
                    vm.isLoading = false; // stay on this section
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                if ((error.request && error.request.statusText) || error.message) {
                    this.showError((error.request && error.request.statusText) || error.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
                vm.isLoading = false;
            });
        },

        // Save cart settings
        saveCartSetting: function () {
            this.isLoading = true;

            let formData = new FormData();

            // Add only cart settings
            const cartFields = [
                'max_cart_items_count', 'min_order_amount', 'is_delivery_charge_refundable',
                'cart_notification', 'notification_delay_after_cart_addition',
                'notification_interval', 'notification_stop_time'
            ];

            cartFields.forEach(field => {
                if (this.store_settings[field] !== undefined) {
                    formData.append(field, this.store_settings[field]);
                }
            });

            let url = this.$apiUrl + '/store_settings/save_cart_setting';
            let vm = this;
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.getStoreSetting();
                    vm.isLoading = false; // stay on this section
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                if ((error.request && error.request.statusText) || error.message) {
                    this.showError((error.request && error.request.statusText) || error.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
                vm.isLoading = false;
            });
        },

        saveRecordLoginSetting: function () {
            this.isLoading = true;

            let login_settingsObject = this.login_settings;
            let formData = new FormData();
            for (let key in login_settingsObject) {
                formData.append(key, login_settingsObject[key]);
            }

            let url = this.$apiUrl + '/store_settings/save_login_setting';
            let vm = this;
            // Demo Mode is read once when the panel loads (window.isDemo), so only a change to it
            // needs a reload; every other login setting applies straight away.
            const demoChanged = String(Number(login_settingsObject.is_demo_mode_on) === 1 ? 1 : 0) !== String(Number(window.isDemo) === 1 ? 1 : 0);
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    vm.isLoading = false;
                    this.showMessage("success", data.message);
                    if (demoChanged) {
                        setTimeout(() => window.location.reload(), 1500);
                    } else {
                        this.getStoreSetting();
                    }
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                if ((error.request && error.request.statusText) || error.message) {
                    this.showError((error.request && error.request.statusText) || error.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
                vm.isLoading = false;
            });
        },
        saveReferEarnSetting: function () {
            this.isLoading = true;

            let refer_earn_settingsObject = this.refer_earn_settings;
            let formData = new FormData();
            for (let key in refer_earn_settingsObject) {
                formData.append(key, refer_earn_settingsObject[key]);
            }

            let url = this.$apiUrl + '/store_settings/save_refer_earn_setting';
            let vm = this;
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    vm.isLoading = false; // stay on this section, no page reload
                    this.showMessage("success", data.message);
                    this.getStoreSetting();
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                if ((error.request && error.request.statusText) || error.message) {
                    this.showError((error.request && error.request.statusText) || error.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
                vm.isLoading = false;
            });
        },

        // Test mail uses smtp_from_mail as SMTP username. For Gmail that must be your Gmail address; for SendGrid use host smtp.sendgrid.net and username "apikey".
        testMail: function () {

            let data = {
                'mailer': this.store_settings.mailer,
                'email': this.store_settings.test_email,
                'host': this.store_settings.smtp_host,
                'username': this.store_settings.smtp_from_mail,
                'password': this.store_settings.smtp_email_password,
                'port': this.store_settings.smtp_port,
                'encryption': this.store_settings.smtp_encryption_type,
                'support_email': this.store_settings.support_email,
                'app_name': this.store_settings.app_name,
            };

            let url = this.$apiUrl + '/store_settings/test_mail';
            let vm = this;
            vm.isSendingTestEmail = true;
            axios.post(url, data).then(res => {
                vm.isSendingTestEmail = false;
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isSendingTestEmail = false;
                if ((error.request && error.request.statusText) || error.message) {
                    this.showError((error.request && error.request.statusText) || error.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            })
        },

        fetchActiveLanguages() {
            if (this.languages.length) {
                return Promise.resolve(this.languages);
            }

            this.isLoadingLanguages = true;

            return axios.get(this.$apiUrl + '/active_languages')
                .then(res => {
                    this.languages = res.data.data || [];

                    const def = this.languages.find(l => l.is_default == 1);
                    this.defaultLanguageId = def ? def.id : null;

                    // init empty translation shells ONCE
                    this.initTranslationShells();

                    return this.languages;
                })
                .finally(() => {
                    this.isLoadingLanguages = false;
                });
        },
        initTranslationShells() {
            this.languages.forEach(lang => {
                this.storeTranslations.app_name[lang.code] = '';
                this.storeTranslations.copyright_details[lang.code] = '';

                this.appTranslations.app_mode_customer_remark[lang.code] = '';
                this.appTranslations.app_mode_seller_remark[lang.code] = '';
                this.appTranslations.app_mode_delivery_boy_remark[lang.code] = '';
            });
        },

        _translateCodeKeyed(sourceData, applyTo, fields, emptyOnly) {
            const defaultLang = this.languages.find(l => l.is_default);
            if (!defaultLang || !defaultLang.code) {
                this.showError(__('default_language_data_missing', 'Default language not found'));
                return Promise.reject();
            }
            if (Object.keys(sourceData).length === 0) {
                this.showError(__('default_language_data_missing', 'No content in default language to translate'));
                return Promise.reject();
            }

            if (emptyOnly) {
                let hasEmptyField = false;
                for (const field of fields) {
                    const targetObj = applyTo[field];
                    if (!targetObj || typeof targetObj !== 'object') continue;

                    for (const lang of this.languages) {
                        if (lang.is_default) continue;
                        const val = targetObj[lang.code];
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
            return axios.post(this.$apiUrl + '/' + (emptyOnly ? 'languages/translate-empty' : 'languages/translate-overwrite'), {
                target_language: defaultLang.code,
                data: sourceData
            })
                .then(res => {
                    const allTranslations = res.data.data || {};
                    this.languages.forEach(lang => {
                        if (lang.is_default) return;
                        const translated = allTranslations[lang.code];
                        if (!translated) return;
                        fields.forEach(field => {
                            const val = translated[field];
                            if (val == null) return;
                            if (applyTo[field] && typeof applyTo[field] === 'object') {
                                if (emptyOnly && applyTo[field][lang.code]) return;
                                applyTo[field][lang.code] = val;
                            }
                        });
                    });
                    this.translateSuccessMessage = emptyOnly
                        ? (__('translation_completed_successfully', 'Translation completed successfully'))
                        : (__('translation_overwritten_successfully', 'Translation overwritten successfully'));
                    setTimeout(() => { this.translateSuccessMessage = ''; }, 5000);
                })
                .catch(err => {
                    const msg = err.response?.data?.message || err.message || __('something_went_wrong');
                    this.showError(msg);
                    throw err;
                })
                .finally(() => {
                    if (emptyOnly) this.loadingEmpty = false; else this.loadingOverwrite = false;
                });
        },

        translateEmptyStoreSetting(language) {
            if (!language || !language.is_default) return;
            const code = this.languages.find(l => l.is_default)?.code;
            if (!code) return;
            const source = { copyright_details: this.storeTranslations.copyright_details[code] || '' };
            const applyTo = { copyright_details: this.storeTranslations.copyright_details };
            this._translateCodeKeyed(source, applyTo, ['copyright_details'], true);
        },
        translateOverwriteStoreSetting(language) {
            if (!language || !language.is_default) return;
            const code = this.languages.find(l => l.is_default)?.code;
            if (!code) return;
            const source = { copyright_details: this.storeTranslations.copyright_details[code] || '' };
            const applyTo = { copyright_details: this.storeTranslations.copyright_details };
            this._translateCodeKeyed(source, applyTo, ['copyright_details'], false);
        },

        translateEmptyAddressSetting(language) {
            if (!language || !language.is_default) return;
            const code = this.languages.find(l => l.is_default)?.code;
            if (!code) return;
            const source = { store_address: this.addressTranslations.store_address[code] || '' };
            const applyTo = { store_address: this.addressTranslations.store_address };
            this._translateCodeKeyed(source, applyTo, ['store_address'], true);
        },
        translateOverwriteAddressSetting(language) {
            if (!language || !language.is_default) return;
            const code = this.languages.find(l => l.is_default)?.code;
            if (!code) return;
            const source = { store_address: this.addressTranslations.store_address[code] || '' };
            const applyTo = { store_address: this.addressTranslations.store_address };
            this._translateCodeKeyed(source, applyTo, ['store_address'], false);
        },

        translateEmptyAppSetting(language) {
            if (!language || !language.is_default) return;
            const code = this.languages.find(l => l.is_default)?.code;
            if (!code) return;
            const source = {
                app_mode_customer_remark: this.appTranslations.app_mode_customer_remark[code] || '',
                app_mode_seller_remark: this.appTranslations.app_mode_seller_remark[code] || '',
                app_mode_delivery_boy_remark: this.appTranslations.app_mode_delivery_boy_remark[code] || ''
            };
            const applyTo = this.appTranslations;
            this._translateCodeKeyed(source, applyTo, ['app_mode_customer_remark', 'app_mode_seller_remark', 'app_mode_delivery_boy_remark'], true);
        },
        translateOverwriteAppSetting(language) {
            if (!language || !language.is_default) return;
            const code = this.languages.find(l => l.is_default)?.code;
            if (!code) return;
            const source = {
                app_mode_customer_remark: this.appTranslations.app_mode_customer_remark[code] || '',
                app_mode_seller_remark: this.appTranslations.app_mode_seller_remark[code] || '',
                app_mode_delivery_boy_remark: this.appTranslations.app_mode_delivery_boy_remark[code] || ''
            };
            const applyTo = this.appTranslations;
            this._translateCodeKeyed(source, applyTo, ['app_mode_customer_remark', 'app_mode_seller_remark', 'app_mode_delivery_boy_remark'], false);
        },

    },

    mounted() {
        this.$nextTick(this.scrollActivePillIntoView);
    }

}
</script>
<style scoped>
@import "../../../../node_modules/vue-multiselect/dist/vue-multiselect.min.css";

/* Default category access (Seller Setting): the segmented control needs room for both labels. */
.seller-default-access-control { flex: 0 0 auto; width: 340px; max-width: 100%; }
.shiprocket-mode-control { flex: 0 0 auto; width: auto; min-width: 480px; max-width: 100%; }
/* Long labels ("Seller own Shiprocket"): each option as wide as its text, with room either side */
.shiprocket-mode-control :deep(.ui-segmented) { height: 42px; gap: 4px; }
.shiprocket-mode-control :deep(.ui-segmented__option) { flex: 1 0 auto; padding: 0 16px; gap: 8px; }
.shiprocket-buy { margin-inline: 6px 8px; font-weight: 600; }
/* Admin's Shiprocket login, inside the Shiprocket configuration group */
.shiprocket-account { margin-top: 12px; padding: 14px 16px 16px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius); background: var(--ui-surface); }
.shiprocket-account__head { display: grid; gap: 4px; padding-bottom: 4px; border-bottom: 1px solid var(--ui-border); }
.setting-row__needs a { color: var(--theme-primary-500); text-decoration: none; }
.setting-row__needs a:hover { text-decoration: underline; }
.setting-row__needs a { margin-inline-start: 4px; }
@media (max-width: 991.98px) { .shiprocket-mode-control { width: 100%; min-width: 0; } }
@media (max-width: 575.98px) { .shiprocket-mode-control :deep(.ui-segmented) { height: auto; flex-wrap: wrap; } .shiprocket-mode-control :deep(.ui-segmented__option) { min-height: 34px; } }
@media (max-width: 575.98px) { .seller-default-access-control { width: 100%; } }

/* Limit Store Setting tab image preview size (Logo, Panel login background) */
.store-settings-img-preview {
    max-width: 200px;
    max-height: 150px;
    object-fit: contain;
    display: block;
    margin-top: 0.5rem;
}

/* Settings page layout (header with back link, pill switcher, section card, setting rows, sticky
   action bar) lives in custom-egrocer.scss under "Settings hub & settings pages". */
.settings-inline-field {
    gap: 8px;
}
@media (max-width: 575.98px) {
    .settings-inline-field {
        flex-direction: column;
        align-items: stretch;
    }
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
/* Copyright: variable chips above the field (click to insert at the cursor) */
.copyright-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 8px; }
.copyright-chips__label { font-size: 12px; color: var(--ui-text-muted); }
.copyright-chip {
    display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; cursor: pointer;
    border: 1px dashed var(--theme-primary-500, #f59e0b); background: var(--ui-primary-soft); color: var(--ui-heading);
    font-size: 12.5px; line-height: 1.4; transition: background .15s, border-color .15s;
}
.copyright-chip:hover { border-style: solid; }
.copyright-chip:focus-visible { outline: 2px solid var(--theme-primary-500, #f59e0b); outline-offset: 2px; }
.copyright-chip code { font-size: 11.5px; color: var(--theme-primary-500, #f59e0b); background: transparent; padding: 0; }
.copyright-chip > i { color: var(--theme-primary-500, #f59e0b); font-size: 12px; }
.copyright-chip__add { font-size: 10px !important; opacity: .8; }

/* Announcement banner preview (same look as the banner at the top of the panel) */
.announcement-preview { margin-top: 16px; }
.announcement-preview__label { display: block; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--ui-text-muted); margin-bottom: 6px; }
.announcement-preview__bar {
    display: flex; align-items: center; gap: 10px; padding: 9px 14px; border-radius: var(--ui-radius, 8px);
    background: color-mix(in srgb, #f59e0b 18%, var(--ui-surface)); color: var(--ui-heading); font-size: 13.5px;
}
.announcement-preview__bar i { color: #f59e0b; }

/* A second card inside the same section (e.g. Map Provider under Store Address) */
.settings-section-card--stacked {
    margin-top: 1.5rem;
}

.map-billing-warning { display: flex; gap: .65rem; margin-bottom: 1rem; padding: .75rem 1rem; border: 1px solid var(--theme-warn-500); border-radius: var(--ui-radius); background: color-mix(in srgb, var(--theme-warn-500) 12%, var(--ui-surface)); color: var(--ui-text); font-size: .875rem; }
.map-billing-warning i { color: var(--theme-warn-500); }
</style>
