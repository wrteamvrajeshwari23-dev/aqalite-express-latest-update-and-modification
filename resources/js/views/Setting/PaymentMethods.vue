<template>
    <div class="payment-methods-page">
        <div class="page-heading">
            <div class="page-title">
                <div class="settings-page-head">
                    <div class="settings-page-head__main">
                        <router-link to="/system_settings" class="settings-back-link">
                            <i class="fas fa-arrow-left settings-back-link__icon" aria-hidden="true"></i>
                            <span>{{ __('settings') }}</span>
                        </router-link>
                        <h3>{{ __('payment_methods') }}</h3>
                    </div>
                    <nav :aria-label="__('breadcrumb', 'Breadcrumb')" class="breadcrumb-header">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><router-link to="/dashboard">{{ __('dashboard') }}</router-link></li>
                            <li class="breadcrumb-item"><router-link to="/system_settings">{{ __('settings') }}</router-link></li>
                            <li class="breadcrumb-item active" aria-current="page">{{ __('payment_methods') }}</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>

        <section class="section">
            <form id="payment_method_settings_form" novalidate @submit.prevent="saveRecord">
                <div class="row g-4">
                    <!-- ================= Gateway list ================= -->
                    <div class="col-12 col-lg-4 col-xxl-3">
                        <div class="card pm-list-card">
                            <div class="pm-summary">
                                <div class="pm-summary__count">
                                    <strong>{{ enabledCount }}</strong> / {{ gateways.length }}
                                </div>
                                <div class="pm-summary__text">
                                    {{ tr('payment_methods_enabled', 'payment methods turned on') }}
                                    <div class="pm-summary__bar"><span :style="{ width: (enabledCount / gateways.length * 100) + '%' }"></span></div>
                                </div>
                            </div>

                            <div class="pm-filter">
                                <div class="pm-tabs" role="tablist">
                                    <button v-for="f in filters" :key="f.key" type="button" role="tab" class="pm-tab"
                                        :class="{ active: filter === f.key }" :aria-selected="filter === f.key" @click="filter = f.key">
                                        {{ f.label }} <span class="pm-tab__count">{{ f.count }}</span>
                                    </button>
                                </div>
                                <div class="figma-search-container pm-search">
                                    <i class="fa fa-search" aria-hidden="true"></i>
                                    <input type="search" class="figma-search-input" v-model.trim="search"
                                        :placeholder="tr('search_payment_methods', 'Search gateways…')" />
                                </div>
                            </div>

                            <ul class="pm-list" role="listbox">
                                <li v-for="g in visibleGateways" :key="g.key">
                                    <button type="button" class="pm-item" role="option" :aria-selected="selected === g.key"
                                        :class="{ active: selected === g.key }" @click="select(g.key)">
                                        <span class="pm-icon" :style="{ '--pm-color': g.color }"><i :class="g.icon" aria-hidden="true"></i></span>
                                        <span class="pm-item__text">
                                            <span class="pm-item__name">{{ g.name }}</span>
                                            <span class="pm-item__meta">{{ g.tagline }}</span>
                                        </span>
                                        <span class="pm-item__status">
                                            <span v-if="isOn(g) && missingFields(g).length" class="pm-dot pm-dot--warn"
                                                v-b-tooltip.hover :title="tr('payment_method_needs_setup', 'Needs setup')"></span>
                                            <span v-else class="pm-dot" :class="isOn(g) ? 'pm-dot--on' : 'pm-dot--off'"></span>
                                            <span class="pm-mode-badge" v-if="isOn(g) && modeOf(g)">{{ modeOf(g) === 'production' ? tr('live', 'Live') : tr('test', 'Test') }}</span>
                                        </span>
                                    </button>
                                </li>
                                <li v-if="visibleGateways.length === 0" class="pm-empty">{{ tr('no_payment_methods_found', 'No payment methods match.') }}</li>
                            </ul>
                        </div>
                    </div>

                    <!-- ================= Selected gateway ================= -->
                    <div class="col-12 col-lg-8 col-xxl-9" v-if="current">
                        <div class="card pm-detail" :class="{ 'pm-detail--off': !isOn(current) }">
                            <div class="pm-detail__head">
                                <span class="pm-icon pm-icon--lg" :style="{ '--pm-color': current.color }"><i :class="current.icon" aria-hidden="true"></i></span>
                                <div class="pm-detail__title">
                                    <h4>{{ current.name }}</h4>
                                    <p>{{ current.desc }}</p>
                                </div>
                                <label class="pm-switch" :for="current.flag">
                                    <span class="pm-switch__label">{{ isOn(current) ? tr('enabled', 'Enabled') : tr('disabled', 'Disabled') }}</span>
                                    <span class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" :id="current.flag" role="switch"
                                            true-value="1" false-value="0" v-model="payment_method[current.flag]">
                                    </span>
                                </label>
                            </div>

                            <div class="pm-detail__body">
                                <!-- Needs-setup checklist (only for gateways that are on) -->
                                <div class="pm-alert pm-alert--warn" v-if="isOn(current) && missingFields(current).length">
                                    <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                                    <div>
                                        <strong>{{ tr('payment_method_needs_setup', 'Needs setup') }}</strong>
                                        <div>{{ tr('payment_method_fill_required', 'Fill in these fields before saving:') }}
                                            {{ missingFields(current).map(f => f.label).join(', ') }}</div>
                                    </div>
                                </div>
                                <div class="pm-alert" v-else-if="!isOn(current)">
                                    <i class="fas fa-info-circle" aria-hidden="true"></i>
                                    <div>{{ tr('payment_method_off_hint', 'Customers can’t use this payment method. You can still fill in the details now and turn it on later.') }}</div>
                                </div>

                                <!-- Mode -->
                                <div class="pm-section" v-if="current.mode">
                                    <h6 class="pm-section__title">{{ tr('payment_mode', 'Mode') }} <i class="text-danger" v-if="isOn(current)">*</i></h6>
                                    <div class="pm-segment" role="radiogroup">
                                        <button type="button" role="radio" class="pm-segment__btn" v-for="m in modes" :key="m.value"
                                            :class="{ active: payment_method[current.mode] === m.value, invalid: showErrors && isMissing(current, current.mode) }"
                                            :aria-checked="payment_method[current.mode] === m.value" @click="payment_method[current.mode] = m.value">
                                            <i :class="m.icon" aria-hidden="true"></i>
                                            <span><strong>{{ m.label }}</strong><small>{{ m.hint }}</small></span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Fields -->
                                <div class="pm-section" v-if="current.fields.length">
                                    <h6 class="pm-section__title">{{ current.key === 'cod' ? tr('cod_settings', 'Cash on delivery') : tr('credentials', 'Credentials') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12" :class="f.wide ? '' : 'col-md-6'" v-for="f in current.fields" :key="f.model">
                                            <label :for="f.model">{{ f.label }} <i class="text-danger" v-if="f.required && isOn(current)">*</i></label>

                                            <AppSelect v-if="f.type === 'select'" :id="f.model" v-model="payment_method[f.model]"
                                                :class="{ 'is-invalid': showErrors && isMissing(current, f.model) }" :allow-empty="false"
                                                :options="f.options" label-key="label" track-by="value" />

                                            <AppSelect v-else-if="f.type === 'currency'" :id="f.model" v-model="payment_method[f.model]"
                                                :class="{ 'is-invalid': showErrors && isMissing(current, f.model) }"
                                                :placeholder="__('select_currency_code')"
                                                :options="(gatewayCurrencies[current.key] || []).map(o => ({ id: o.value, name: gatewayCurrencyLabel(o, tr) }))" />

                                            <div v-else-if="f.type === 'secret'" class="input-group">
                                                <input :id="f.model" :type="revealed[f.model] ? 'text' : 'password'" class="form-control"
                                                    :class="{ 'is-invalid': showErrors && isMissing(current, f.model) }"
                                                    v-model="payment_method[f.model]" autocomplete="off" :placeholder="f.label">
                                                <button type="button" class="btn btn-outline-secondary" @click="revealed[f.model] = !revealed[f.model]"
                                                    :aria-label="revealed[f.model] ? tr('hide', 'Hide') : tr('show', 'Show')">
                                                    <i :class="revealed[f.model] ? 'fas fa-eye-slash' : 'fas fa-eye'" aria-hidden="true"></i>
                                                </button>
                                            </div>

                                            <input v-else :id="f.model" :type="f.type || 'text'" class="form-control"
                                                :class="{ 'is-invalid': showErrors && isMissing(current, f.model) }"
                                                v-model="payment_method[f.model]" :placeholder="f.placeholder || f.label" autocomplete="off">

                                            <small class="pm-help" v-if="f.help">
                                                {{ f.help }}
                                                <a v-if="f.link" :href="f.link" target="_blank" rel="noopener">{{ tr('learn_more', 'Learn more') }} <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
                                            </small>
                                        </div>
                                    </div>
                                </div>

                                <!-- Callback / webhook URLs -->
                                <div class="pm-section" v-if="current.urls && current.urls.length">
                                    <h6 class="pm-section__title">{{ tr('webhook_urls', 'Webhook & callback URLs') }}</h6>
                                    <p class="pm-help mb-3">{{ tr('webhook_urls_desc', 'Copy these into your gateway dashboard so it can tell this store when a payment succeeds.') }}</p>
                                    <div class="pm-url" v-for="u in current.urls" :key="u.model">
                                        <label :for="u.model">{{ u.label }}</label>
                                        <div class="input-group">
                                            <input :id="u.model" type="text" class="form-control pm-url__input" v-model="payment_method[u.model]" :readonly="!u.editable">
                                            <button type="button" class="btn btn-outline-primary" @click="copy(payment_method[u.model], u.model)">
                                                <i :class="copied === u.model ? 'fas fa-check' : 'far fa-copy'" aria-hidden="true"></i>
                                                {{ copied === u.model ? tr('copied', 'Copied') : tr('copy', 'Copy') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ================= Sticky save bar ================= -->
                <div class="pm-savebar" v-if="$can('manage_payment_methods')">
                    <span class="pm-savebar__state" :class="{ dirty: isDirty }">
                        <i :class="isDirty ? 'fas fa-circle' : 'fas fa-check-circle'" aria-hidden="true"></i>
                        {{ isDirty ? tr('unsaved_changes', 'Unsaved changes') : tr('all_changes_saved', 'All changes saved') }}
                    </span>
                    <div class="pm-savebar__actions">
                        <b-button type="button" variant="outline-secondary" :disabled="!isDirty || isLoading" @click="discard">{{ tr('discard', 'Discard') }}</b-button>
                        <b-button type="submit" variant="primary" :disabled="isLoading">
                            {{ __('update') }} <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                        </b-button>
                    </div>
                </div>
            </form>
        </section>
    </div>
</template>

<script>
import axios from "axios";
import { GATEWAY_CURRENCIES, gatewayCurrencyLabel } from '../../utils/gatewayCurrencies.js';
import UnsavedChanges from '../../mixins/UnsavedChanges';

export default {
    // Leaving with unsaved gateway changes asks first (Save changes / Leave without saving / Stay).
    mixins: [UnsavedChanges],
    data: function () {
        return {
            isLoading: false,
            payment_method: {
                payment_method_settings: 0,
                cod_payment_method: 0,
                cod_mode: "",

                paypal_payment_method: 0,
                paypal_mode: "",
                paypal_currency_code: "",
                paypal_business_email: "",
                paypal_notification_url: this.$baseUrl + "/customer/ipn",

                razorpay_payment_method: 0,
                razorpay_key: "",
                razorpay_secret_key: "",
                razorpay_webhook_secret_key: "",
                razorpay_webhook_url: this.$baseUrl + "/webhook/razorpay",
                paystack_payment_method: 0,
                paystack_public_key: "",
                paystack_secret_key: "",
                paystack_currency_code: "",
                flutterwave_payment_method: 0,
                flutterwave_public_key: "",
                flutterwave_secret_key: "",
                flutterwave_encryption_key: "",
                flutterwave_currency_code: "",

                stripe_payment_method: 0,
                stripe_publishable_key: "",
                stripe_secret_key: "",
                stripe_webhook_secret_key: "",
                stripe_webhook_url: this.$baseUrl + "/webhook/stripe",
                stripe_currency_code: "",
                stripe_mode: "",

                direct_bank_transfer: 0,
                account_name: "",
                account_number: "",
                bank_name: "",
                bank_code: "",
                notes: "",

                midtrans_payment_method: 0,
                midtrans_mode: "",
                midtrans_server_key: "",
                midtrans_notification_url: this.$baseUrl + "/midtrans/callback",
                midtrans_return_url: this.$websiteUrl + "/web-payment-status",

                phonepay_payment_method: 0,
                phonepay_mode: "",
                phonepay_merchant_id: "",
                phonepay_client_id: "",
                phonepay_client_version: "",
                phonepay_client_secret: "",
                phonepay_payment_endpoint_url: this.$baseUrl + "/phonepe/callback",

                cashfree_payment_method: 0,
                cashfree_mode: "",
                cashfree_app_id: "",
                cashfree_secret_key: "",
                cashfree_notification_url: this.$baseUrl + "/cashfree/callback",

                paytabs_payment_method: 0,
                paytabs_mode: "",
                paytabs_profile_id: "",
                paytabs_secret_key: "",
                paytabs_notification_url: this.$baseUrl + "/paytabs/callback",

                dpo_payment_method: 0,
                dpo_mode: "",
                dpo_company_token: "",
                dpo_service_type: "",
                dpo_currency_code: "",
                dpo_notification_url: this.$baseUrl + "/dpo/callback",
                echopay_payment_method: 0,
                echopay_mode: "",
                echopay_api_key: "",
                echopay_base_url: "",
                echopay_link_type: "",
            },
            record: null,
            savedSnapshot: '',
            selected: 'cod',
            filter: 'all',
            search: '',
            showErrors: false,
            revealed: {},
            copied: null,
            gatewayCurrencies: GATEWAY_CURRENCIES,
        }
    },
    computed: {
        // Every gateway: on/off flag, mode field, fields (with required ones) and callback URLs.
        gateways() {
            const t = this.tr, l = (k, fb) => t(k, fb);
            return [
                {
                    key: 'cod', name: t('cash_on_delivery', 'Cash on Delivery'), flag: 'cod_payment_method', icon: 'fas fa-money-bill-wave', color: '#16a34a',
                    tagline: l('cod_tagline', 'Pay in cash on delivery'), desc: t('cod_payments_desc', 'Let customers pay in cash when the order is delivered.'),
                    fields: [{ model: 'cod_mode', type: 'select', label: l('cod_mode', 'COD mode'), help: t('cod_mode_help', 'Global: COD for every product. Product wise: only for products that allow COD.'),
                        options: [{ value: 'global', label: l('global', 'Global') }, { value: 'product', label: l('product_wise', 'Product wise') }] }],
                },
                {
                    key: 'paypal', name: 'PayPal', flag: 'paypal_payment_method', mode: 'paypal_mode', icon: 'fab fa-paypal', color: '#003087',
                    tagline: l('paypal_tagline', 'PayPal balance & cards'), desc: t('paypal_payments_desc', 'Accept PayPal payments using your business account.'),
                    fields: [
                        { model: 'paypal_business_email', type: 'email', label: l('paypal_business_email', 'PayPal business email'), required: true },
                        { model: 'paypal_currency_code', type: 'currency', label: l('currency_code', 'Currency code'), required: true,
                            help: t('paypal_supported', 'PayPal supported currencies.'), link: 'https://developer.paypal.com/docs/api/reference/currency-codes/' },
                    ],
                    urls: [{ model: 'paypal_notification_url', label: l('notification_url', 'Notification URL') + ' (IPN)' }],
                },
                {
                    key: 'razorpay', name: 'Razorpay', flag: 'razorpay_payment_method', icon: 'fas fa-bolt', color: '#0c63e4',
                    tagline: l('razorpay_tagline', 'Cards, UPI, wallets (India)'), desc: t('razorpay_payments_desc', 'Accept cards, UPI and wallets through Razorpay.'),
                    fields: [
                        { model: 'razorpay_key', label: l('razorpay_key_id', 'Key ID') },
                        { model: 'razorpay_secret_key', type: 'secret', label: l('secret_key', 'Secret key') },
                        { model: 'razorpay_webhook_secret_key', type: 'secret', label: l('razorpay_webhook_secret_key', 'Webhook secret key'),
                            help: t('razorpay_webhook_help', 'Add the URL below as a webhook in the Razorpay dashboard with the events payment.captured and order.paid, and enter the same secret here.') },
                    ],
                    urls: [{ model: 'razorpay_webhook_url', label: l('notification_url', 'Notification URL') }],
                },
                {
                    key: 'paystack', name: 'Paystack', flag: 'paystack_payment_method', icon: 'fas fa-layer-group', color: '#00a8e8',
                    tagline: l('paystack_tagline', 'Cards & mobile money (Africa)'), desc: t('paystack_payments_desc', 'Accept card and mobile money payments through Paystack.'),
                    fields: [
                        { model: 'paystack_public_key', label: l('paystack_public_key', 'Public key'), required: true },
                        { model: 'paystack_secret_key', type: 'secret', label: l('paystack_secret_key', 'Secret key'), required: true },
                        { model: 'paystack_currency_code', type: 'currency', label: l('currency_code', 'Currency code'), required: true,
                            help: t('paystack_supported', 'Paystack supported currencies.'), link: 'https://support.paystack.com/hc/en-us/articles/360009973779-What-currency-is-available-to-my-business-' },
                    ],
                },
                {
                    key: 'stripe', name: 'Stripe', flag: 'stripe_payment_method', mode: 'stripe_mode', icon: 'fab fa-stripe-s', color: '#635bff',
                    tagline: l('stripe_tagline', 'Cards worldwide'), desc: t('stripe_payments_desc', 'Accept card payments worldwide through Stripe.'),
                    fields: [
                        { model: 'stripe_publishable_key', label: l('stripe_publishable_key', 'Publishable key') },
                        { model: 'stripe_secret_key', type: 'secret', label: l('stripe_secret_key', 'Secret key') },
                        { model: 'stripe_webhook_secret_key', type: 'secret', label: l('stripe_webhook_secret_key', 'Webhook secret key') },
                        { model: 'stripe_currency_code', type: 'currency', label: l('currency_code', 'Currency code'), required: true,
                            help: t('stripe_supported', 'Stripe supported currencies.'), link: 'https://stripe.com/docs/currencies' },
                    ],
                    urls: [{ model: 'stripe_webhook_url', label: l('payment_endpoint_url', 'Payment endpoint URL') }],
                },
                {
                    key: 'midtrans', name: 'Midtrans', flag: 'midtrans_payment_method', mode: 'midtrans_mode', icon: 'fas fa-wallet', color: '#0f2f6b',
                    tagline: l('midtrans_tagline', 'Indonesia'), desc: t('midtrans_payments_desc', 'Accept payments in Indonesia through Midtrans.'),
                    fields: [{ model: 'midtrans_server_key', type: 'secret', label: l('server_key', 'Server key') }],
                    urls: [
                        { model: 'midtrans_notification_url', label: l('notification_url', 'Notification URL') },
                        { model: 'midtrans_return_url', label: l('return_url', 'Return URL') },
                    ],
                },
                {
                    key: 'phonepay', name: 'PhonePe', flag: 'phonepay_payment_method', mode: 'phonepay_mode', icon: 'fas fa-mobile-alt', color: '#5f259f',
                    tagline: l('phonepay_tagline', 'UPI & cards (India)'), desc: t('phonepay_payments_desc', 'Accept UPI and card payments through PhonePe.'),
                    fields: [
                        { model: 'phonepay_merchant_id', label: l('merchant_id', 'Merchant ID') },
                        { model: 'phonepay_client_id', label: l('client_id', 'Client ID') },
                        { model: 'phonepay_client_version', label: l('client_version', 'Client version') },
                        { model: 'phonepay_client_secret', type: 'secret', label: l('client_secret', 'Client secret') },
                    ],
                    urls: [{ model: 'phonepay_payment_endpoint_url', label: l('payment_endpoint_url', 'Payment endpoint URL'), editable: true }],
                },
                {
                    key: 'cashfree', name: 'Cashfree', flag: 'cashfree_payment_method', mode: 'cashfree_mode', icon: 'fas fa-rupee-sign', color: '#6d28d9',
                    tagline: l('cashfree_tagline', 'Cards, UPI, net banking'), desc: t('cashfree_payments_desc', 'Accept cards, UPI and net banking through Cashfree.'),
                    fields: [
                        { model: 'cashfree_app_id', label: l('app_id', 'App ID') },
                        { model: 'cashfree_secret_key', type: 'secret', label: l('secret_key', 'Secret key') },
                    ],
                    urls: [{ model: 'cashfree_notification_url', label: l('notification_url', 'Notification URL') }],
                },
                {
                    key: 'paytabs', name: 'PayTabs', flag: 'paytabs_payment_method', mode: 'paytabs_mode', icon: 'fas fa-credit-card', color: '#e85d04',
                    tagline: l('paytabs_tagline', 'Cards (MENA)'), desc: t('paytabs_payments_desc', 'Accept card payments through PayTabs.'),
                    fields: [
                        { model: 'paytabs_profile_id', label: l('profile_id', 'Profile ID') },
                        { model: 'paytabs_secret_key', type: 'secret', label: l('secret_key', 'Secret key') },
                    ],
                    urls: [{ model: 'paytabs_notification_url', label: l('notification_url', 'Notification URL') }],
                },
                {
                    key: 'dpo', name: 'DPO Pay', flag: 'dpo_payment_method', mode: 'dpo_mode', icon: 'fas fa-globe-africa', color: '#0d9488',
                    tagline: l('dpo_tagline', 'Cards & mobile money (Africa)'), desc: t('dpo_payments_desc', 'Accept card and mobile money payments through DPO Pay.'),
                    fields: [
                        { model: 'dpo_company_token', type: 'secret', label: l('dpo_company_token', 'Company token') },
                        { model: 'dpo_service_type', label: l('dpo_service_type', 'Service type'), placeholder: t('e_g', 'e.g.') + ' 3854' },
                        { model: 'dpo_currency_code', type: 'currency', label: l('currency_code', 'Currency code'), required: true,
                            help: t('dpo_supported', 'DPO supported currencies.'), link: 'https://docs.directpay.online/' },
                    ],
                    urls: [{ model: 'dpo_notification_url', label: l('notification_url', 'Notification URL') }],
                },
                {
                    key: 'echopay', name: 'EchoPay', flag: 'echopay_payment_method', mode: 'echopay_mode', icon: 'fas fa-university', color: '#2563eb',
                    tagline: l('echopay_tagline', 'Open Banking & cards (UK)'), desc: t('echopay_payments_desc', 'Accept bank and card payments in GBP through EchoPay.'),
                    fields: [
                        { model: 'echopay_api_key', type: 'secret', label: l('api_key', 'API key') },
                        { model: 'echopay_base_url', label: l('echopay_base_url', 'API base URL'), placeholder: 'https://dev.cloud.echopay.co.uk' },
                        { model: 'echopay_link_type', label: l('echopay_link_type', 'Link type'), placeholder: 'echopay-card' },
                    ],
                    urls: [],
                },
            ];
        },
        modes() {
            return [
                { value: 'sandbox', label: this.tr('sandbox', 'Sandbox'), hint: this.tr('mode_sandbox_hint', 'Test payments, no real money'), icon: 'fas fa-flask' },
                { value: 'production', label: this.tr('live', 'Live'), hint: this.tr('mode_live_hint', 'Real payments from customers'), icon: 'fas fa-bolt' },
            ];
        },
        current() {
            return this.gateways.find(g => g.key === this.selected) || this.gateways[0];
        },
        enabledCount() {
            return this.gateways.filter(g => this.isOn(g)).length;
        },
        filters() {
            return [
                { key: 'all', label: this.tr('all', 'All'), count: this.gateways.length },
                { key: 'on', label: this.tr('on', 'On'), count: this.enabledCount },
                { key: 'off', label: this.tr('off', 'Off'), count: this.gateways.length - this.enabledCount },
            ];
        },
        visibleGateways() {
            const q = this.search.toLowerCase();
            return this.gateways.filter(g =>
                (this.filter === 'all' || (this.filter === 'on') === this.isOn(g))
                && (!q || (g.name + ' ' + g.tagline).toLowerCase().includes(q)));
        },
        isDirty() {
            return this.savedSnapshot !== '' && JSON.stringify(this.payment_method) !== this.savedSnapshot;
        },
        // UnsavedChanges guard reads this (the page keeps its own saved snapshot)
        isFormDirty() {
            return this.isDirty;
        },
    },
    created: function () {
        this.getPaymentMethods()
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        // "Save changes" in the leave dialog: true when saved
        submitForm() {
            return this.saveRecord();
        },
        gatewayCurrencyLabel,
        isOn(g) {
            return String(this.payment_method[g.flag]) === '1';
        },
        modeOf(g) {
            return g.mode ? this.payment_method[g.mode] : '';
        },
        // Required = the mode (if the gateway has one) plus fields marked required.
        requiredFields(g) {
            const list = g.fields.filter(f => f.required);
            if (g.mode) list.unshift({ model: g.mode, label: this.tr('payment_mode', 'Mode') });
            return list;
        },
        isMissing(g, model) {
            if (!this.isOn(g)) return false;
            const value = String(this.payment_method[model] ?? '').trim();
            // A mode only counts when it is one of the two real choices (old rows can hold "undefined").
            if (model === g.mode) return !this.modes.some(m => m.value === value);
            const field = this.requiredFields(g).find(f => f.model === model);
            return !!field && (value === '' || value === 'undefined' || value === 'null');
        },
        missingFields(g) {
            return this.isOn(g) ? this.requiredFields(g).filter(f => this.isMissing(g, f.model)) : [];
        },
        select(key) {
            this.selected = key;
        },
        copy(text, key) {
            const done = () => { this.copied = key; setTimeout(() => { if (this.copied === key) this.copied = null; }, 1500); };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text || '').then(done);
            } else {
                const el = document.getElementById(key);
                if (el) { el.select(); document.execCommand('copy'); done(); }
            }
        },
        discard() {
            if (this.savedSnapshot) {
                Object.assign(this.payment_method, JSON.parse(this.savedSnapshot));
                this.showErrors = false;
            }
        },
        getPaymentMethods() {
            axios.get(this.$apiUrl + '/payment_methods').then((response) => {
                if (response.data.data) {
                    this.record = response.data.data;
                    const r = this.record;
                    const pm = this.payment_method;

                    pm.payment_method_settings = r.payment_method_settings ?? 0;
                    pm.cod_payment_method = r.cod_payment_method ?? 0;
                    pm.cod_mode = r.cod_mode ?? "";
                    pm.paypal_payment_method = r.paypal_payment_method;
                    pm.paypal_mode = r.paypal_mode ?? "";
                    pm.paypal_currency_code = r.paypal_currency_code ?? "";
                    pm.paypal_business_email = r.paypal_business_email;
                    pm.paypal_notification_url = r.paypal_notification_url ?? "";

                    pm.razorpay_payment_method = r.razorpay_payment_method;
                    pm.razorpay_key = r.razorpay_key;
                    pm.razorpay_secret_key = r.razorpay_secret_key;
                    pm.razorpay_webhook_secret_key = r.razorpay_webhook_secret_key;
                    pm.paystack_payment_method = r.paystack_payment_method;
                    pm.paystack_public_key = r.paystack_public_key;
                    pm.paystack_secret_key = r.paystack_secret_key;
                    pm.paystack_currency_code = r.paystack_currency_code ?? "";

                    pm.flutterwave_payment_method = r.flutterwave_payment_method;
                    pm.flutterwave_public_key = r.flutterwave_public_key;
                    pm.flutterwave_secret_key = r.flutterwave_secret_key;
                    pm.flutterwave_encryption_key = r.flutterwave_encryption_key;
                    pm.flutterwave_currency_code = r.flutterwave_currency_code ?? "";

                    pm.stripe_payment_method = r.stripe_payment_method;
                    pm.stripe_publishable_key = r.stripe_publishable_key;
                    pm.stripe_secret_key = r.stripe_secret_key;
                    pm.stripe_webhook_secret_key = r.stripe_webhook_secret_key;
                    pm.stripe_webhook_url = r.stripe_webhook_url ?? "";
                    pm.stripe_currency_code = r.stripe_currency_code;
                    pm.stripe_mode = r.stripe_mode;

                    pm.direct_bank_transfer = r.direct_bank_transfer;
                    pm.account_name = r.account_name;
                    pm.account_number = r.account_number;
                    pm.bank_name = r.bank_name;
                    pm.bank_code = r.bank_code;
                    pm.notes = r.notes;

                    pm.midtrans_payment_method = r.midtrans_payment_method;
                    pm.midtrans_mode = r.midtrans_mode;
                    pm.midtrans_server_key = r.midtrans_server_key;

                    pm.phonepay_payment_method = r.phonepay_payment_method;
                    pm.phonepay_mode = r.phonepay_mode;
                    pm.phonepay_merchant_id = r.phonepay_merchant_id;
                    pm.phonepay_client_id = r.phonepay_client_id;
                    pm.phonepay_client_version = r.phonepay_client_version;
                    pm.phonepay_client_secret = r.phonepay_client_secret;
                    pm.phonepay_payment_endpoint_url = r.phonepay_payment_endpoint_url;

                    pm.cashfree_payment_method = r.cashfree_payment_method;
                    pm.cashfree_mode = r.cashfree_mode;
                    pm.cashfree_app_id = r.cashfree_app_id;
                    pm.cashfree_secret_key = r.cashfree_secret_key;

                    pm.paytabs_payment_method = r.paytabs_payment_method;
                    pm.paytabs_mode = r.paytabs_mode;
                    pm.paytabs_profile_id = r.paytabs_profile_id;
                    pm.paytabs_secret_key = r.paytabs_secret_key;

                    pm.dpo_payment_method = r.dpo_payment_method;
                    pm.dpo_mode = r.dpo_mode;
                    pm.dpo_company_token = r.dpo_company_token;
                    pm.dpo_service_type = r.dpo_service_type;
                    pm.dpo_currency_code = r.dpo_currency_code ?? "";

                    pm.echopay_payment_method = r.echopay_payment_method;
                    pm.echopay_mode = r.echopay_mode;
                    pm.echopay_api_key = r.echopay_api_key;
                    pm.echopay_base_url = r.echopay_base_url;
                    pm.echopay_link_type = r.echopay_link_type;

                    this.savedSnapshot = JSON.stringify(pm);
                }
            });
        },
        saveRecord: function () {
            const vm = this;

            if (this.enabledCount === 0) {
                this.showMessage("error", this.tr('enable_at_least_one_payment_method', 'Turn on at least one payment method.'));
                return Promise.resolve(false);
            }
            // Required fields of enabled gateways: open the first gateway that needs setup.
            const incomplete = this.gateways.find(g => this.missingFields(g).length);
            if (incomplete) {
                this.showErrors = true;
                this.selected = incomplete.key;
                this.showError(incomplete.name + ': ' + this.tr('payment_method_fill_required', 'Fill in these fields before saving:') + ' '
                    + this.missingFields(incomplete).map(f => f.label).join(', '));
                return Promise.resolve(false);
            }

            this.isLoading = true;
            const formData = new FormData();
            for (let key in this.payment_method) {
                const value = this.payment_method[key];
                // Strict checks: a cleared text field ('' == false) used to be saved as "0".
                if (value === false) {
                    formData.append(key, 0);
                } else if (value === true) {
                    formData.append(key, 1);
                } else {
                    formData.append(key, value ?? '');
                }
            }

            return axios.post(this.$apiUrl + '/payment_methods/save', formData).then(res => {
                const data = res.data;
                if (data.status === 1) {
                    vm.showMessage("success", data.message);
                    vm.showErrors = false;
                    vm.savedSnapshot = JSON.stringify(vm.payment_method); // clean at once (the reload below refreshes it)
                    vm.getPaymentMethods();
                    return true;
                }
                vm.showError(data.message);
                return false;
            }).catch(error => {
                vm.showError((error.response && error.response.data && error.response.data.message)
                    || (error.request && error.request.statusText) || error.message || __('something_went_wrong'));
                return false;
            }).finally(() => {
                vm.isLoading = false;
            });
        },
    },
}
</script>

<style scoped>
/* Invalid dropdowns get the same red border as invalid inputs. */
:deep(.app-select.is-invalid .multiselect__tags) {
    border-color: var(--theme-error-500) !important;
}

/* ---------- gateway list ---------- */
.pm-list-card { overflow: hidden; }
.pm-summary { display: flex; align-items: center; gap: 14px; padding: 18px 18px 14px; border-bottom: 1px solid var(--ui-border); }
.pm-summary__count { font-size: 15px; color: var(--ui-text-muted); white-space: nowrap; }
.pm-summary__count strong { font-size: 26px; color: var(--ui-heading); }
.pm-summary__text { flex: 1; font-size: 13px; color: var(--ui-text-muted); }
.pm-summary__bar { height: 6px; border-radius: 99px; background: var(--ui-surface-muted); margin-top: 6px; overflow: hidden; }
.pm-summary__bar span { display: block; height: 100%; border-radius: 99px; background: var(--bs-primary, #f59e0b); transition: width .25s; }

.pm-filter { padding: 12px 14px; display: flex; flex-direction: column; gap: 10px; border-bottom: 1px solid var(--ui-border); }
.pm-tabs { display: flex; gap: 4px; background: var(--ui-surface-muted); border-radius: var(--ui-radius, 8px); padding: 3px; }
.pm-tab { flex: 1; border: 0; background: transparent; color: var(--ui-text-muted); padding: 6px 8px; border-radius: calc(var(--ui-radius, 8px) - 2px); font-size: 13px; cursor: pointer; }
.pm-tab.active { background: var(--ui-surface); color: var(--ui-heading); font-weight: 600; box-shadow: var(--ui-shadow); }
.pm-tab__count { font-size: 11px; opacity: .75; margin-left: 2px; }
.pm-search { width: 100%; max-width: none; }
.pm-search .figma-search-input { width: 100%; }

.pm-list { list-style: none; margin: 0; padding: 8px; max-height: calc(100vh - 360px); min-height: 200px; overflow: auto; }
.pm-item {
    width: 100%; display: flex; align-items: center; gap: 12px; padding: 10px; border-radius: var(--ui-radius, 8px);
    border: 1px solid transparent; background: transparent; color: var(--ui-text); text-align: start; cursor: pointer;
}
.pm-item:hover { background: var(--ui-surface-muted); }
.pm-item.active { background: var(--ui-primary-soft); border-color: var(--bs-primary, #f59e0b); }
.pm-item__text { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.pm-item__name { font-weight: 600; color: var(--ui-heading); }
.pm-item__meta { font-size: 12px; color: var(--ui-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pm-item__status { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.pm-dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }
.pm-dot--on { background: #22c55e; box-shadow: 0 0 0 3px rgba(34, 197, 94, .18); }
.pm-dot--off { background: var(--ui-border-strong); }
.pm-dot--warn { background: #f59e0b; box-shadow: 0 0 0 3px rgba(245, 158, 11, .2); }
.pm-mode-badge { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--ui-text-muted); }
.pm-empty { padding: 24px 8px; text-align: center; color: var(--ui-text-muted); }

.pm-icon {
    --pm-color: #64748b;
    width: 38px; height: 38px; flex: none; border-radius: 10px; display: grid; place-items: center; font-size: 17px;
    color: var(--pm-color); background: color-mix(in srgb, var(--pm-color) 14%, transparent);
}
body.theme-dark .pm-icon { color: color-mix(in srgb, var(--pm-color) 55%, #fff); background: color-mix(in srgb, var(--pm-color) 28%, transparent); }
.pm-icon--lg { width: 52px; height: 52px; font-size: 22px; border-radius: 14px; }

/* ---------- selected gateway ---------- */
.pm-detail { overflow: hidden; }
.pm-detail__head { display: flex; align-items: center; gap: 16px; padding: 22px 24px; border-bottom: 1px solid var(--ui-border); flex-wrap: wrap; }
.pm-detail__title { flex: 1; min-width: 200px; }
.pm-detail__title h4 { margin: 0 0 2px; font-size: 19px; color: var(--ui-heading); }
.pm-detail__title p { margin: 0; color: var(--ui-text-muted); font-size: 13.5px; }
.pm-switch { display: flex; align-items: center; gap: 10px; padding: 8px 14px; border: 1px solid var(--ui-border); border-radius: 99px; cursor: pointer; margin: 0; }
.pm-switch__label { font-weight: 600; font-size: 13.5px; color: var(--ui-heading); }
.pm-switch .form-check-input { width: 2.6em; height: 1.4em; margin: 0; cursor: pointer; }
.pm-detail__body { padding: 20px 24px 8px; }
.pm-detail--off .pm-section { opacity: .78; }

.pm-alert { display: flex; gap: 12px; align-items: flex-start; padding: 12px 14px; border-radius: var(--ui-radius, 8px); background: var(--ui-surface-muted); color: var(--ui-text); font-size: 13.5px; margin-bottom: 20px; }
.pm-alert > i { margin-top: 3px; color: var(--ui-text-muted); }
.pm-alert--warn { background: rgba(245, 158, 11, .12); }
.pm-alert--warn > i { color: #d97706; }

.pm-section { padding-bottom: 18px; margin-bottom: 18px; border-bottom: 1px dashed var(--ui-border); }
.pm-section:last-child { border-bottom: 0; margin-bottom: 0; }
.pm-section__title { font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ui-text-muted); margin: 0 0 12px; }
body.theme-dark .pm-section__title { color: var(--ui-text-muted) !important; }

.pm-segment { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; max-width: 560px; }
.pm-segment__btn {
    display: flex; align-items: center; gap: 12px; padding: 12px 14px; text-align: start; cursor: pointer;
    border: 1.5px solid var(--ui-border); border-radius: var(--ui-radius, 8px); background: var(--ui-surface); color: var(--ui-text);
}
.pm-segment__btn > i { font-size: 16px; color: var(--ui-text-muted); }
.pm-segment__btn span { display: flex; flex-direction: column; }
.pm-segment__btn small { color: var(--ui-text-muted); font-size: 12px; }
.pm-segment__btn.active { border-color: var(--bs-primary, #f59e0b); background: var(--ui-primary-soft); }
.pm-segment__btn.active > i { color: var(--bs-primary, #f59e0b); }
.pm-segment__btn.invalid { border-color: #dc3545; }

.pm-help { display: block; margin-top: 6px; font-size: 12.5px; color: var(--ui-text-muted); }
.pm-help a { white-space: nowrap; }
.pm-url { margin-bottom: 12px; }
.pm-url label { font-size: 13px; margin-bottom: 4px; }
.pm-url__input { font-family: ui-monospace, Menlo, monospace; font-size: 12.5px; }
.pm-url__input[readonly] { background: var(--ui-surface-muted); }

/* ---------- sticky save bar ---------- */
.pm-savebar {
    position: sticky; bottom: 0; z-index: 5; margin-top: 20px; padding: 12px 16px;
    display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg, 12px); box-shadow: var(--ui-shadow-lg);
}
.pm-savebar__state { display: inline-flex; align-items: center; gap: 8px; font-size: 13.5px; color: var(--ui-text-muted); }
.pm-savebar__state i { color: var(--theme-success-500); }
.pm-savebar__state.dirty { color: var(--ui-heading); font-weight: 600; }
.pm-savebar__state.dirty i { color: var(--theme-warn-500); font-size: 9px; }
.pm-savebar__actions { display: flex; gap: 8px; }

@media (max-width: 991.98px) {
    .pm-list { max-height: 320px; }
}
@media (max-width: 575.98px) {
    .pm-segment { grid-template-columns: 1fr; }
    .pm-detail__head, .pm-detail__body { padding-left: 16px; padding-right: 16px; }
}
</style>
