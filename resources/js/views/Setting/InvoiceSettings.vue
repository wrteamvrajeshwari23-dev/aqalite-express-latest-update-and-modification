<template>
    <div class="invoice-settings-page">
        <page-header :title="pageTitle" :crumbs="crumbs" :home-to="scope === 'seller' ? '/seller/dashboard' : '/dashboard'" />

        <div v-if="scope !== 'admin' && loaded" class="inv-scope-note mb-3">
            <i class="bi bi-info-circle"></i>
            <span v-if="scope === 'seller_admin'">
                {{ __('seller_invoice_settings_admin_note_v3', 'These are this seller\'s own invoice, delivery receipt, POS invoice and POS return invoice settings. They started as a copy of the admin defaults and stay independent; changing the admin defaults later does not change them.') }}
            </span>
            <span v-else>
                {{ __('seller_invoice_settings_note_v3', 'Your invoices, the delivery receipts of your own delivery boys, your POS receipts and POS return receipts use these settings. They started as a copy of the store defaults; "Reset to defaults" copies the current store defaults again.') }}
            </span>
        </div>

        <section class="section">
            <div class="row g-3">
                <div class="col-12 col-xxl-7">
                    <form novalidate @submit.prevent="save">
                        <div class="card settings-section-card inv-form-card">
                            <div class="card-header">
                                <h4 class="card-title float-none">{{ __('invoice_and_receipt_settings', 'Invoice & Delivery Receipt') }}</h4>
                                <p class="settings-card-desc">{{ scopeDescription }}</p>
                            </div>
                            <underline-tabs v-model="doc" id-prefix="inv-doc" :tabs="docTabs" :label="__('document', 'Document')" />

                            <div class="card-body" v-if="!loaded">
                                <div class="text-center py-5"><b-spinner></b-spinner></div>
                            </div>

                            <!-- ============================== INVOICE ============================== -->
                            <div class="card-body inv-panel" v-else-if="doc === 'invoice'" id="inv-doc-panel-invoice" role="tabpanel" aria-labelledby="inv-doc-tab-invoice">
                                <p class="settings-help settings-group-help mt-0">{{ invoiceWhereHelp }}</p>
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('paper_and_text', 'Paper & text') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="inv_paper">{{ __('paper_size', 'Paper size') }}</label>
                                            <AppSelect id="inv_paper" v-model="f.invoice_paper_size" :options="invoiceSizes" :allow-empty="false" />
                                            <small class="settings-help">{{ __('invoice_paper_size_help', 'A4 / A5 / Letter print the full layout. Thermal rolls print a one-column receipt-style invoice whose length fits the order.') }}</small>
                                        </div>
                                        <div class="form-group col-6 col-md-3">
                                            <label for="inv_font">{{ __('font_size', 'Font size') }} (px)</label>
                                            <input id="inv_font" type="number" min="6" max="20" step="0.5" class="form-control" v-model="f.invoice_font_size">
                                            <small class="settings-help">6 - 20</small>
                                        </div>
                                        <template v-if="f.invoice_paper_size === 'custom'">
                                            <div class="form-group col-6 col-md-3">
                                                <label for="inv_w">{{ __('paper_width', 'Paper width') }} (mm)</label>
                                                <input id="inv_w" type="number" min="40" max="400" class="form-control" v-model="f.invoice_custom_width">
                                            </div>
                                            <div class="form-group col-6 col-md-3">
                                                <label for="inv_h">{{ __('paper_height', 'Paper height') }} (mm)</label>
                                                <input id="inv_h" type="number" min="50" max="1200" class="form-control" v-model="f.invoice_custom_height">
                                            </div>
                                            <div class="col-12"><small class="settings-help mt-0 mb-3">{{ __('custom_paper_help', 'Under 100 mm wide prints the one-column roll layout.') }}</small></div>
                                        </template>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="inv_bold">{{ __('bold_text', 'Bold text') }}</label>
                                                <p class="setting-row__desc">{{ __('bold_text_help', 'Prints all text in bold. Helps faint thermal printers.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="inv_bold" class="form-check-input" type="checkbox" role="switch" v-model="f.invoice_bold_text" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('branding', 'Branding') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label id="inv_colours_label">{{ __('colours', 'Colours') }}</label>
                                            <segmented-control v-model="f.invoice_color_mode" labelledby="inv_colours_label" :options="colourModes" />
                                            <small class="settings-help">{{ __('invoice_colour_mode_help', 'Black & white prints headings and table headers in black: best for thermal and mono laser printers. Also used by the delivery receipt.') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6" v-if="f.invoice_color_mode === 'color'">
                                            <label for="inv_accent">{{ __('accent_colour', 'Accent colour') }}</label>
                                            <div class="d-flex align-items-center gap-2">
                                                <input id="inv_accent" type="color" class="inv-color" :value="f.invoice_accent_color || storeColor"
                                                    @input="f.invoice_accent_color = $event.target.value">
                                                <span class="inv-color-code">{{ f.invoice_accent_color || storeColor }}</span>
                                                <button v-if="f.invoice_accent_color" type="button" class="btn btn-ui-secondary ms-auto"
                                                    @click="f.invoice_accent_color = ''"><i class="bi bi-arrow-counterclockwise"></i> {{ __('use_store_colour', 'Use store colour') }}</button>
                                            </div>
                                            <small class="settings-help">{{ f.invoice_accent_color ? __('accent_colour_custom_help', 'Custom colour for the top bar, headings and table headers.') : __('accent_colour_store_help', 'Follows the store\'s primary colour (Theme settings).') }}</small>
                                        </div>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="inv_show_logo">{{ __('show_logo', 'Show logo') }}</label>
                                                <p class="setting-row__desc">{{ __('invoice_show_logo_help', 'Off: the store name is printed instead.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="inv_show_logo" class="form-check-input" type="checkbox" role="switch" v-model="f.invoice_show_logo" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.invoice_show_logo) === 1">
                                                <div class="row">
                                                    <div class="col-12 col-md-8">
                                                        <file-drop-zone ref="drop_invoice_print_logo" accept=".png,.jpg,.jpeg,.webp,.gif" :max-size="2" compact
                                                            :hint="__('logo_upload_hint', 'PNG, JPG, WEBP or GIF, up to 2 MB. A wide logo on a transparent background prints best.')"
                                                            @change="pick('invoice_print_logo', $event)" />
                                                    </div>
                                                    <div class="col-6 col-md-4">
                                                        <label for="inv_logo_h">{{ __('logo_height', 'Logo height') }} (px)</label>
                                                        <input id="inv_logo_h" type="number" min="10" max="120" class="form-control" v-model="f.invoice_logo_height">
                                                    </div>
                                                </div>
                                                <div class="inv-image-preview mt-2">
                                                    <img :src="imageUrl('invoice_print_logo') || fallbackLogoUrl" alt="" :style="{ height: Math.min(80, Number(f.invoice_logo_height) || 40) + 'px' }">
                                                    <div class="inv-image-meta">
                                                        <span v-if="imageUrl('invoice_print_logo')">{{ files.invoice_print_logo ? __('new_logo_not_saved', 'New logo (not saved yet)') : __('invoice_logo', 'Invoice logo') }}</span>
                                                        <span v-else>{{ scope === 'admin' ? __('default_logo_used_admin', 'No invoice logo uploaded: the Store Settings invoice logo (or store logo) is used.') : __('default_logo_used_seller', 'No invoice logo uploaded: the store logo is used.') }}</span>
                                                        <button v-if="imageUrl('invoice_print_logo')" type="button" class="btn btn-ui-secondary is-danger" @click="removeImage('invoice_print_logo')"><i class="bi bi-trash"></i> {{ __('remove', 'Remove') }}</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('content', 'Content') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="inv_title">{{ __('invoice_title', 'Invoice title') }}</label>
                                            <input id="inv_title" type="text" maxlength="60" class="form-control" v-model="f.invoice_title" :placeholder="defaults.invoice_title">
                                            <small class="settings-help">{{ __('invoice_title_help', 'e.g. Retail Invoice, Tax Invoice, Bill of Supply.') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="inv_header">{{ __('header_note', 'Header note') }}</label>
                                            <input id="inv_header" type="text" maxlength="160" class="form-control" v-model="f.invoice_header_note"
                                                :placeholder="__('header_note_placeholder', 'e.g. GSTIN 27ABCDE1234F1Z5')">
                                            <small class="settings-help">{{ __('header_note_help', 'Printed under the title: tax number, licence number or a short tagline.') }}</small>
                                        </div>
                                        <div class="form-group col-12">
                                            <label for="inv_footer">{{ __('footer_note', 'Footer note') }}</label>
                                            <textarea id="inv_footer" rows="2" maxlength="300" class="form-control" v-model="f.invoice_footer_note"></textarea>
                                            <small class="settings-help">{{ __('invoice_footer_note_help', 'Small print at the bottom: terms, return policy or a legal line. Leave empty to print nothing.') }} ({{ (f.invoice_footer_note || '').length }}/300)</small>
                                        </div>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="inv_taxno">{{ __('tax_number', 'Tax number') }}</label>
                                                <p class="setting-row__desc">{{ taxLineHelp }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="inv_taxno" class="form-check-input" type="checkbox" role="switch" v-model="f.invoice_show_tax_number" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.invoice_show_tax_number) === 1">
                                                <div class="row g-2">
                                                    <div class="col-12 col-md-5">
                                                        <label for="inv_tax_title">{{ __('tax_title', 'Tax title') }}</label>
                                                        <input id="inv_tax_title" type="text" maxlength="40" class="form-control" v-model="f.invoice_tax_title" :placeholder="taxTitlePlaceholder">
                                                    </div>
                                                    <div class="col-12 col-md-7">
                                                        <label for="inv_tax_value">{{ __('tax_value', 'Tax value') }}</label>
                                                        <input id="inv_tax_value" type="text" maxlength="60" class="form-control" v-model="f.invoice_tax_value" :placeholder="taxValuePlaceholder">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="inv_numbering">{{ __('invoice_numbering', 'Invoice numbering') }}</label>
                                                <p class="setting-row__desc">{{ __('numbering_help', 'Give every document its own running number in your format. Off: the order / return number is shown as before.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="inv_numbering" class="form-check-input" type="checkbox" role="switch" v-model="f.invoice_numbering_enabled" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.invoice_numbering_enabled) === 1">
                                                <div class="row g-2">
                                                    <div class="col-12">
                                                        <label for="inv_num_format">{{ __('number_format', 'Number format') }}</label>
                                                        <input id="inv_num_format" type="text" maxlength="60" class="form-control" v-model="f.invoice_number_format" :placeholder="defaults.invoice_number_format">
                                                        <div class="num-tokens">
                                                            <button v-for="t in numberTokens" :key="t" type="button" class="num-token" @click="addToken('invoice', t)">{{ t }}</button>
                                                        </div>
                                                        <small class="settings-help">{{ __('number_format_help', 'Any mix of D, M and Y in braces is the document date: {DD} 05, {MM} 03, {MMM} Mar, {MMMM} March, {YY} 26, {YYYY} 2026, {DDMMYY} 050326, {DD-MMMM-YYYY} 05-March-2026. {SEQ} is the running number (required), {ORDER} the order / return id, {SELLER} the seller id.') }}</small>
                                                    </div>
                                                    <div class="col-6 col-md-4">
                                                        <label for="inv_num_digits">{{ __('number_digits', 'Digits') }}</label>
                                                        <input id="inv_num_digits" type="number" min="1" max="10" class="form-control" v-model.number="f.invoice_number_digits">
                                                    </div>
                                                    <div class="col-6 col-md-4">
                                                        <label for="inv_num_start">{{ __('number_start', 'Start at') }}</label>
                                                        <input id="inv_num_start" type="number" min="1" class="form-control" v-model.number="f.invoice_number_start">
                                                    </div>
                                                    <div class="col-12 col-md-4">
                                                        <label for="inv_num_reset">{{ __('number_reset', 'Restart counter') }}</label>
                                                        <select id="inv_num_reset" class="form-select" v-model="f.invoice_number_reset">
                                                            <option value="never">{{ __('never', 'Never') }}</option>
                                                            <option value="yearly">{{ __('every_year', 'Every year') }}</option>
                                                            <option value="monthly">{{ __('every_month', 'Every month') }}</option>
                                                            <option value="daily">{{ __('every_day', 'Every day') }}</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="num-preview">{{ __('example', 'Example') }}: <strong dir="ltr">{{ numberExample('invoice') }}</strong></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="inv_tax">{{ __('show_tax_summary', 'Tax summary') }}</label>
                                                <p class="setting-row__desc">{{ __('tax_summary_help', 'A table of tax per component and rate (e.g. CGST 2.5%, SGST 2.5%). Printed only when the order has tax.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="inv_tax" class="form-check-input" type="checkbox" role="switch" v-model="f.invoice_show_tax_summary" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="inv_thanks">{{ __('thank_you_note', 'Thank-you note') }}</label>
                                                <p class="setting-row__desc">{{ __('thank_you_note_help', 'A highlighted line at the very end of the invoice.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="inv_thanks" class="form-check-input" type="checkbox" role="switch" v-model="f.invoice_show_thanks" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.invoice_show_thanks) === 1">
                                                <input type="text" maxlength="120" class="form-control" v-model="f.invoice_thanks_text"
                                                    :aria-label="__('thank_you_note', 'Thank-you note')" :placeholder="defaults.invoice_thanks_text">
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="inv_sign">{{ __('signature_block', 'Signature') }}</label>
                                                <p class="setting-row__desc">{{ __('invoice_signature_help', 'An authorised signature (uploaded image or a blank line) with a label.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="inv_sign" class="form-check-input" type="checkbox" role="switch" v-model="f.invoice_show_signature" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.invoice_show_signature) === 1">
                                                <div class="row">
                                                    <div class="col-12 col-md-7">
                                                        <file-drop-zone ref="drop_invoice_signature" accept=".png,.jpg,.jpeg,.webp,.gif" :max-size="2" compact
                                                            :hint="__('signature_upload_hint', 'Optional. A scanned signature or stamp, PNG with transparent background, up to 2 MB.')"
                                                            @change="pick('invoice_signature', $event)" />
                                                        <div v-if="imageUrl('invoice_signature')" class="inv-image-preview mt-2">
                                                            <img :src="imageUrl('invoice_signature')" alt="" style="height: 40px;">
                                                            <div class="inv-image-meta">
                                                                <button type="button" class="btn btn-ui-secondary is-danger" @click="removeImage('invoice_signature')"><i class="bi bi-trash"></i> {{ __('remove', 'Remove') }}</button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-12 col-md-5">
                                                        <label for="inv_sign_label">{{ __('signature_label', 'Signature label') }}</label>
                                                        <input id="inv_sign_label" type="text" maxlength="60" class="form-control" v-model="f.invoice_signature_label" :placeholder="defaults.invoice_signature_label">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ========================== DELIVERY RECEIPT ========================== -->
                            <div class="card-body inv-panel" v-else-if="doc === 'receipt'" id="inv-doc-panel-receipt" role="tabpanel" aria-labelledby="inv-doc-tab-receipt">
                                <p class="settings-help settings-group-help mt-0">{{ receiptWhereHelp }}</p>
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('paper_and_text', 'Paper & text') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="rc_paper">{{ __('paper_size', 'Paper size') }}</label>
                                            <AppSelect id="rc_paper" v-model="f.receipt_default_size" :options="receiptSizes" :allow-empty="false" />
                                            <small class="settings-help">{{ __('receipt_paper_size_help', 'Default paper for the receipt. 4 x 6 in fits shipping label printers.') }}</small>
                                        </div>
                                        <div class="form-group col-6 col-md-3">
                                            <label for="rc_font">{{ __('font_size', 'Font size') }} (px)</label>
                                            <input id="rc_font" type="number" min="6" max="20" step="0.5" class="form-control" v-model="f.receipt_font_size">
                                            <small class="settings-help">6 - 20</small>
                                        </div>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="rc_bold">{{ __('bold_text', 'Bold text') }}</label>
                                                <p class="setting-row__desc">{{ __('bold_text_help', 'Prints all text in bold. Helps faint thermal printers.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="rc_bold" class="form-check-input" type="checkbox" role="switch" v-model="f.receipt_bold_text" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('logo', 'Logo') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="rc_show_logo">{{ __('show_logo', 'Show logo') }}</label>
                                                <p class="setting-row__desc">{{ __('receipt_show_logo_help', 'Off: the store name is printed instead. Without a receipt logo the invoice logo is used.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="rc_show_logo" class="form-check-input" type="checkbox" role="switch" v-model="f.receipt_show_logo" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.receipt_show_logo) === 1">
                                                <div class="row">
                                                    <div class="col-12 col-md-8">
                                                        <file-drop-zone ref="drop_receipt_logo" accept=".png,.jpg,.jpeg,.webp,.gif" :max-size="2" compact
                                                            :hint="__('receipt_logo_upload_hint', 'Optional, PNG, JPG, WEBP or GIF up to 2 MB. A simple black logo prints best on thermal paper.')"
                                                            @change="pick('receipt_logo', $event)" />
                                                    </div>
                                                    <div class="col-6 col-md-4">
                                                        <label for="rc_logo_h">{{ __('logo_height', 'Logo height') }} (px)</label>
                                                        <input id="rc_logo_h" type="number" min="10" max="120" class="form-control" v-model="f.receipt_logo_height">
                                                    </div>
                                                </div>
                                                <div class="inv-image-preview mt-2">
                                                    <img :src="imageUrl('receipt_logo') || imageUrl('invoice_print_logo') || fallbackLogoUrl" alt=""
                                                        :style="{ height: Math.min(80, Number(f.receipt_logo_height) || 30) + 'px' }">
                                                    <div class="inv-image-meta">
                                                        <span v-if="!imageUrl('receipt_logo')">{{ __('receipt_uses_invoice_logo', 'No receipt logo uploaded: the invoice logo is used.') }}</span>
                                                        <span v-else-if="files.receipt_logo">{{ __('new_logo_not_saved', 'New logo (not saved yet)') }}</span>
                                                        <button v-if="imageUrl('receipt_logo')" type="button" class="btn btn-ui-secondary is-danger" @click="removeImage('receipt_logo')"><i class="bi bi-trash"></i> {{ __('remove', 'Remove') }}</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('content', 'Content') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label id="rc_prices_label">{{ __('show_prices', 'Show prices') }}</label>
                                            <segmented-control v-model="f.receipt_show_prices" labelledby="rc_prices_label" :options="priceModes" />
                                            <small class="settings-help">{{ __('receipt_show_prices_help', 'Automatic: line prices only on cash-on-delivery orders printed on wide paper (the rider collects money). The amount to collect is always shown for cash orders.') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="rc_footer">{{ __('footer_note', 'Footer note') }}</label>
                                            <input id="rc_footer" type="text" maxlength="200" class="form-control" v-model="f.receipt_footer_note"
                                                :placeholder="__('receipt_footer_placeholder', 'e.g. Check the parcel before signing.')">
                                        </div>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="rc_taxno">{{ __('tax_number', 'Tax number') }}</label>
                                                <p class="setting-row__desc">{{ taxLineHelp }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="rc_taxno" class="form-check-input" type="checkbox" role="switch" v-model="f.receipt_show_tax_number" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.receipt_show_tax_number) === 1">
                                                <div class="row g-2">
                                                    <div class="col-12 col-md-5">
                                                        <label for="rc_tax_title">{{ __('tax_title', 'Tax title') }}</label>
                                                        <input id="rc_tax_title" type="text" maxlength="40" class="form-control" v-model="f.receipt_tax_title" :placeholder="taxTitlePlaceholder">
                                                    </div>
                                                    <div class="col-12 col-md-7">
                                                        <label for="rc_tax_value">{{ __('tax_value', 'Tax value') }}</label>
                                                        <input id="rc_tax_value" type="text" maxlength="60" class="form-control" v-model="f.receipt_tax_value" :placeholder="taxValuePlaceholder">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="rc_products">{{ __('show_products', 'Product list') }}</label>
                                                <p class="setting-row__desc">{{ __('receipt_show_products_help', 'Off: only the total quantity is printed (parcel label style).') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="rc_products" class="form-check-input" type="checkbox" role="switch" v-model="f.receipt_show_products" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="rc_sign">{{ __('signature_line', 'Signature line') }}</label>
                                                <p class="setting-row__desc">{{ __('receipt_signature_help', 'A line for the customer to sign on delivery.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="rc_sign" class="form-check-input" type="checkbox" role="switch" v-model="f.receipt_show_signature" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.receipt_show_signature) === 1">
                                                <label for="rc_sign_label">{{ __('signature_label', 'Signature label') }}</label>
                                                <input id="rc_sign_label" type="text" maxlength="60" class="form-control" v-model="f.receipt_signature_label" :placeholder="defaults.receipt_signature_label">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ============================= POS INVOICE ============================= -->
                            <div class="card-body inv-panel" v-else-if="doc === 'pos'" id="inv-doc-panel-pos" role="tabpanel" aria-labelledby="inv-doc-tab-pos">
                                <p class="settings-help settings-group-help mt-0">{{ posWhereHelp }}</p>
                                <!-- Cash register (open / close counter): the seller's choice, saved on change. -->
                                <div v-if="scope === 'seller' && posRegisterEnabled !== null" class="settings-group">
                                    <h6 class="settings-group-title">{{ __('pos_cash_register', 'Cash register') }}</h6>
                                    <div class="setting-row">
                                        <div class="setting-row__text">
                                            <label class="setting-row__label" for="pos_register_enabled">{{ __('pos_use_register', 'Use open / close register') }}</label>
                                            <p class="setting-row__desc">{{ __('pos_use_register_help', 'On: the POS asks for the opening cash before the first sale of a shift, and the shift is closed with the counted cash. Off: sales are taken without a cash register.') }}</p>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input id="pos_register_enabled" class="form-check-input" type="checkbox" role="switch" :checked="posRegisterEnabled"
                                                :disabled="posRegisterSaving" @change="savePosRegisterSetting($event.target.checked)">
                                        </div>
                                    </div>
                                </div>
                                <!-- Company invoice: the seller's choice, saved on change. -->
                                <div v-if="scope === 'seller' && posCompanyInvoice !== null" class="settings-group">
                                    <h6 class="settings-group-title">{{ __('company_invoice', 'Company invoice') }}</h6>
                                    <div class="setting-row">
                                        <div class="setting-row__text">
                                            <label class="setting-row__label" for="pos_company_invoice">{{ __('pos_use_company_invoice', 'Company invoice at the POS') }}</label>
                                            <p class="setting-row__desc">{{ __('pos_use_company_invoice_help', 'On: the payment window has a Company invoice switch for the company name and tax ID, printed on that bill. Off: the switch is not shown.') }}</p>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input id="pos_company_invoice" class="form-check-input" type="checkbox" role="switch" :checked="posCompanyInvoice"
                                                :disabled="posRegisterSaving" @change="savePosCompanyInvoice($event.target.checked)">
                                        </div>
                                    </div>
                                </div>
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('paper_and_text', 'Paper & text') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-8">
                                            <label for="pos_paper">{{ __('paper_size', 'Paper size') }}</label>
                                            <AppSelect id="pos_paper" v-model="f.pos_paper_size" :options="posSizes" :allow-empty="false" />
                                            <small class="settings-help">{{ __('pos_paper_size_help', 'Thermal rolls print a receipt whose length fits the sale. Pick A4 / A5 / Letter for a sheet printer, or Custom for any other paper.') }}</small>
                                        </div>
                                        <template v-if="f.pos_paper_size === 'custom'">
                                            <div class="form-group col-6 col-md-3">
                                                <label for="pos_w">{{ __('paper_width', 'Paper width') }} (mm)</label>
                                                <input id="pos_w" type="number" min="40" max="400" class="form-control" v-model="f.pos_custom_width">
                                            </div>
                                            <div class="form-group col-6 col-md-3">
                                                <label for="pos_h">{{ __('paper_height', 'Paper height') }} (mm)</label>
                                                <input id="pos_h" type="number" min="50" max="1200" class="form-control" v-model="f.pos_custom_height">
                                            </div>
                                        </template>
                                        <div class="form-group col-6 col-md-4">
                                            <label for="pos_font">{{ __('font_size', 'Font size') }} (px)</label>
                                            <input id="pos_font" type="number" min="8" max="20" step="0.5" class="form-control" v-model="f.pos_font_size">
                                            <small class="settings-help">8 - 20</small>
                                        </div>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="pos_bold">{{ __('bold_text', 'Bold text') }}</label>
                                                <p class="setting-row__desc">{{ __('bold_text_help', 'Prints all text in bold. Helps faint thermal printers.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="pos_bold" class="form-check-input" type="checkbox" role="switch" v-model="f.pos_bold_text" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('logo', 'Logo') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="pos_show_logo">{{ __('show_logo', 'Show logo') }}</label>
                                                <p class="setting-row__desc">{{ __('pos_show_logo_help', 'Thermal invoice logo. Without one, the store logo is used.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="pos_show_logo" class="form-check-input" type="checkbox" role="switch" v-model="f.pos_show_logo" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.pos_show_logo) === 1">
                                                <div class="row">
                                                    <div class="col-12 col-md-8">
                                                        <file-drop-zone ref="drop_pos_logo" accept=".png,.jpg,.jpeg,.webp,.gif" :max-size="2" compact
                                                            :hint="__('receipt_logo_upload_hint', 'Optional, PNG, JPG, WEBP or GIF up to 2 MB. A simple black logo prints best on thermal paper.')"
                                                            @change="pick('pos_logo', $event)" />
                                                    </div>
                                                    <div class="col-6 col-md-4">
                                                        <label for="pos_logo_h">{{ __('logo_height', 'Logo height') }} (px)</label>
                                                        <input id="pos_logo_h" type="number" min="10" max="120" class="form-control" v-model="f.pos_logo_height">
                                                    </div>
                                                </div>
                                                <div class="inv-image-preview mt-2">
                                                    <img :src="imageUrl('pos_logo') || fallbackLogoUrl" alt="" :style="{ height: Math.min(80, Number(f.pos_logo_height) || 40) + 'px' }">
                                                    <div class="inv-image-meta">
                                                        <span v-if="!imageUrl('pos_logo')">{{ __('pos_uses_store_logo', 'No thermal invoice logo uploaded: the store logo is used.') }}</span>
                                                        <span v-else-if="files.pos_logo">{{ __('new_logo_not_saved', 'New logo (not saved yet)') }}</span>
                                                        <span v-else>{{ __('thermal_invoice_logo', 'Thermal invoice logo') }}</span>
                                                        <button v-if="imageUrl('pos_logo')" type="button" class="btn btn-ui-secondary is-danger" @click="removeImage('pos_logo')"><i class="bi bi-trash"></i> {{ __('remove', 'Remove') }}</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('store_details', 'Store details') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row" v-for="row in posStoreRows" :key="row.key">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" :for="'pos_' + row.key">{{ row.label }}</label>
                                                <p class="setting-row__desc">{{ row.desc }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input :id="'pos_' + row.key" class="form-check-input" type="checkbox" role="switch" v-model="f[row.key]" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="row.key === 'pos_show_tax_number' && Number(f.pos_show_tax_number) === 1">
                                                <div class="row g-2">
                                                    <div class="col-12 col-md-5">
                                                        <label for="pos_tax_title">{{ __('tax_title', 'Tax title') }}</label>
                                                        <input id="pos_tax_title" type="text" maxlength="40" class="form-control" v-model="f.pos_tax_title" :placeholder="posTaxTitlePlaceholder">
                                                    </div>
                                                    <div class="col-12 col-md-7">
                                                        <label for="pos_tax_number">{{ __('tax_value', 'Tax value') }}</label>
                                                        <input id="pos_tax_number" type="text" maxlength="60" class="form-control" v-model="f.pos_tax_number"
                                                            :placeholder="__('pos_tax_number_placeholder', 'Empty = the seller\'s own tax number')">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('content', 'Content') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label id="pos_detail_label">{{ __('item_details', 'Item details') }}</label>
                                            <segmented-control v-model="f.pos_item_detail" labelledby="pos_detail_label" :options="posItemModes" />
                                            <small class="settings-help">{{ __('pos_item_detail_help', 'Detailed: unit, add-ons and rate per line. Compact: name, quantity and amount only.') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="pos_header">{{ __('header_note', 'Header note') }}</label>
                                            <input id="pos_header" type="text" maxlength="160" class="form-control" v-model="f.pos_header_note"
                                                :placeholder="__('pos_header_placeholder', 'e.g. Open daily 8 AM - 10 PM')">
                                        </div>
                                        <div class="form-group col-12">
                                            <label for="pos_footer">{{ __('footer_note', 'Footer note') }}</label>
                                            <textarea id="pos_footer" rows="2" maxlength="300" class="form-control" v-model="f.pos_footer_note"
                                                :placeholder="__('pos_footer_placeholder', 'e.g. No exchange without this receipt.')"></textarea>
                                        </div>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="pos_customer">{{ __('customer_details', 'Customer details') }}</label>
                                                <p class="setting-row__desc">{{ __('pos_customer_help', 'Customer name and mobile (Cash Sale for walk-in customers).') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="pos_customer" class="form-check-input" type="checkbox" role="switch" v-model="f.pos_show_customer" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="pos_thanks">{{ __('thank_you_note', 'Thank-you note') }}</label>
                                                <p class="setting-row__desc">{{ __('thank_you_note_help', 'A highlighted line at the very end of the invoice.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="pos_thanks" class="form-check-input" type="checkbox" role="switch" v-model="f.pos_show_thanks" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.pos_show_thanks) === 1">
                                                <input type="text" maxlength="120" class="form-control" v-model="f.pos_thanks_text"
                                                    :aria-label="__('thank_you_note', 'Thank-you note')" :placeholder="defaults.pos_thanks_text">
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="pos_barcode">{{ __('order_barcode', 'Order barcode') }}</label>
                                                <p class="setting-row__desc">{{ __('pos_barcode_help', 'A barcode of the invoice number at the bottom, for quick look-up at the counter.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="pos_barcode" class="form-check-input" type="checkbox" role="switch" v-model="f.pos_show_barcode" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="pos_tax_summary">{{ __('show_tax_summary', 'Tax summary') }}</label>
                                                <p class="setting-row__desc">{{ __('pos_tax_summary_help', 'A table of tax per component and rate (e.g. CGST 2.5%, SGST 2.5%) with the taxable value. Printed only when the sale has tax.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="pos_tax_summary" class="form-check-input" type="checkbox" role="switch" v-model="f.pos_show_tax_summary" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ========================== POS RETURN INVOICE ========================== -->
                            <div class="card-body inv-panel" v-else id="inv-doc-panel-return" role="tabpanel" aria-labelledby="inv-doc-tab-return">
                                <p class="settings-help settings-group-help mt-0">{{ returnWhereHelp }}</p>
                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('paper_and_text', 'Paper & text') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-8">
                                            <label for="ret_paper">{{ __('paper_size', 'Paper size') }}</label>
                                            <AppSelect id="ret_paper" v-model="f.return_paper_size" :options="posSizes" :allow-empty="false" />
                                            <small class="settings-help">{{ __('pos_paper_size_help', 'Thermal rolls print a receipt whose length fits the sale. Pick A4 / A5 / Letter for a sheet printer, or Custom for any other paper.') }}</small>
                                        </div>
                                        <template v-if="f.return_paper_size === 'custom'">
                                            <div class="form-group col-6 col-md-3">
                                                <label for="ret_w">{{ __('paper_width', 'Paper width') }} (mm)</label>
                                                <input id="ret_w" type="number" min="40" max="400" class="form-control" v-model="f.return_custom_width">
                                            </div>
                                            <div class="form-group col-6 col-md-3">
                                                <label for="ret_h">{{ __('paper_height', 'Paper height') }} (mm)</label>
                                                <input id="ret_h" type="number" min="50" max="1200" class="form-control" v-model="f.return_custom_height">
                                            </div>
                                        </template>
                                        <div class="form-group col-6 col-md-4">
                                            <label for="ret_font">{{ __('font_size', 'Font size') }} (px)</label>
                                            <input id="ret_font" type="number" min="8" max="20" step="0.5" class="form-control" v-model="f.return_font_size">
                                            <small class="settings-help">8 - 20</small>
                                        </div>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="ret_bold">{{ __('bold_text', 'Bold text') }}</label>
                                                <p class="setting-row__desc">{{ __('bold_text_help', 'Prints all text in bold. Helps faint thermal printers.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="ret_bold" class="form-check-input" type="checkbox" role="switch" v-model="f.return_bold_text" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('logo', 'Logo') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="ret_show_logo">{{ __('show_logo', 'Show logo') }}</label>
                                                <p class="setting-row__desc">{{ __('return_show_logo_help', 'Without a return receipt logo, the POS invoice logo (else the store logo) is used.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="ret_show_logo" class="form-check-input" type="checkbox" role="switch" v-model="f.return_show_logo" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.return_show_logo) === 1">
                                                <div class="row">
                                                    <div class="col-12 col-md-8">
                                                        <file-drop-zone ref="drop_return_logo" accept=".png,.jpg,.jpeg,.webp,.gif" :max-size="2" compact
                                                            :hint="__('receipt_logo_upload_hint', 'Optional, PNG, JPG, WEBP or GIF up to 2 MB. A simple black logo prints best on thermal paper.')"
                                                            @change="pick('return_logo', $event)" />
                                                    </div>
                                                    <div class="col-6 col-md-4">
                                                        <label for="ret_logo_h">{{ __('logo_height', 'Logo height') }} (px)</label>
                                                        <input id="ret_logo_h" type="number" min="10" max="120" class="form-control" v-model="f.return_logo_height">
                                                    </div>
                                                </div>
                                                <div class="inv-image-preview mt-2">
                                                    <img :src="imageUrl('return_logo') || imageUrl('pos_logo') || fallbackLogoUrl" alt="" :style="{ height: Math.min(80, Number(f.return_logo_height) || 40) + 'px' }">
                                                    <div class="inv-image-meta">
                                                        <span v-if="!imageUrl('return_logo')">{{ __('return_uses_pos_logo', 'No return receipt logo uploaded: the POS invoice logo (else the store logo) is used.') }}</span>
                                                        <span v-else-if="files.return_logo">{{ __('new_logo_not_saved', 'New logo (not saved yet)') }}</span>
                                                        <span v-else>{{ __('return_receipt_logo', 'Return receipt logo') }}</span>
                                                        <button v-if="imageUrl('return_logo')" type="button" class="btn btn-ui-secondary is-danger" @click="removeImage('return_logo')"><i class="bi bi-trash"></i> {{ __('remove', 'Remove') }}</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('store_details', 'Store details') }}</h6>
                                    <div class="setting-rows">
                                        <div class="setting-row" v-for="row in returnStoreRows" :key="row.key">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" :for="'ret_' + row.key">{{ row.label }}</label>
                                                <p class="setting-row__desc">{{ row.desc }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input :id="'ret_' + row.key" class="form-check-input" type="checkbox" role="switch" v-model="f[row.key]" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="row.key === 'return_show_tax_number' && Number(f.return_show_tax_number) === 1">
                                                <div class="row g-2">
                                                    <div class="col-12 col-md-5">
                                                        <label for="ret_tax_title">{{ __('tax_title', 'Tax title') }}</label>
                                                        <input id="ret_tax_title" type="text" maxlength="40" class="form-control" v-model="f.return_tax_title" :placeholder="posTaxTitlePlaceholder">
                                                    </div>
                                                    <div class="col-12 col-md-7">
                                                        <label for="ret_tax_value">{{ __('tax_value', 'Tax value') }}</label>
                                                        <input id="ret_tax_value" type="text" maxlength="60" class="form-control" v-model="f.return_tax_value"
                                                            :placeholder="__('pos_tax_number_placeholder', 'Empty = the seller\'s own tax number')">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-group">
                                    <h6 class="settings-group-title">{{ __('content', 'Content') }}</h6>
                                    <div class="row">
                                        <div class="form-group col-12 col-md-6">
                                            <label for="ret_title">{{ __('return_receipt_title', 'Receipt title') }}</label>
                                            <input id="ret_title" type="text" maxlength="60" class="form-control" v-model="f.return_title" :placeholder="defaults.return_title">
                                            <small class="settings-help">{{ __('return_receipt_title_help', 'e.g. Return / Refund, Credit Note. The default title prints in the receipt language.') }}</small>
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="ret_header">{{ __('header_note', 'Header note') }}</label>
                                            <input id="ret_header" type="text" maxlength="160" class="form-control" v-model="f.return_header_note"
                                                :placeholder="__('pos_header_placeholder', 'e.g. Open daily 8 AM - 10 PM')">
                                        </div>
                                        <div class="form-group col-12">
                                            <label for="ret_footer">{{ __('footer_note', 'Footer note') }}</label>
                                            <textarea id="ret_footer" rows="2" maxlength="300" class="form-control" v-model="f.return_footer_note"
                                                :placeholder="__('return_footer_placeholder', 'e.g. Refunds are made to the original payment method.')"></textarea>
                                        </div>
                                    </div>
                                    <div class="setting-rows">
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="ret_customer">{{ __('customer_details', 'Customer details') }}</label>
                                                <p class="setting-row__desc">{{ __('return_customer_help', 'Name and mobile of the bill\'s customer (Cash Sale for walk-in customers).') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="ret_customer" class="form-check-input" type="checkbox" role="switch" v-model="f.return_show_customer" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="ret_thanks">{{ __('thank_you_note', 'Thank-you note') }}</label>
                                                <p class="setting-row__desc">{{ __('return_thanks_help', 'A highlighted line at the very end of the receipt.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="ret_thanks" class="form-check-input" type="checkbox" role="switch" v-model="f.return_show_thanks" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.return_show_thanks) === 1">
                                                <input type="text" maxlength="120" class="form-control" v-model="f.return_thanks_text"
                                                    :aria-label="__('thank_you_note', 'Thank-you note')" :placeholder="defaults.return_thanks_text">
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="ret_numbering">{{ __('return_numbering', 'Return invoice numbering') }}</label>
                                                <p class="setting-row__desc">{{ __('numbering_help', 'Give every document its own running number in your format. Off: the order / return number is shown as before.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="ret_numbering" class="form-check-input" type="checkbox" role="switch" v-model="f.return_numbering_enabled" :true-value="1" :false-value="0">
                                            </div>
                                            <div class="setting-row__extra" v-if="Number(f.return_numbering_enabled) === 1">
                                                <div class="row g-2">
                                                    <div class="col-12">
                                                        <label for="ret_num_format">{{ __('number_format', 'Number format') }}</label>
                                                        <input id="ret_num_format" type="text" maxlength="60" class="form-control" v-model="f.return_number_format" :placeholder="defaults.return_number_format">
                                                        <div class="num-tokens">
                                                            <button v-for="t in numberTokens" :key="t" type="button" class="num-token" @click="addToken('return', t)">{{ t }}</button>
                                                        </div>
                                                        <small class="settings-help">{{ __('number_format_help', 'Any mix of D, M and Y in braces is the document date: {DD} 05, {MM} 03, {MMM} Mar, {MMMM} March, {YY} 26, {YYYY} 2026, {DDMMYY} 050326, {DD-MMMM-YYYY} 05-March-2026. {SEQ} is the running number (required), {ORDER} the order / return id, {SELLER} the seller id.') }}</small>
                                                    </div>
                                                    <div class="col-6 col-md-4">
                                                        <label for="ret_num_digits">{{ __('number_digits', 'Digits') }}</label>
                                                        <input id="ret_num_digits" type="number" min="1" max="10" class="form-control" v-model.number="f.return_number_digits">
                                                    </div>
                                                    <div class="col-6 col-md-4">
                                                        <label for="ret_num_start">{{ __('number_start', 'Start at') }}</label>
                                                        <input id="ret_num_start" type="number" min="1" class="form-control" v-model.number="f.return_number_start">
                                                    </div>
                                                    <div class="col-12 col-md-4">
                                                        <label for="ret_num_reset">{{ __('number_reset', 'Restart counter') }}</label>
                                                        <select id="ret_num_reset" class="form-select" v-model="f.return_number_reset">
                                                            <option value="never">{{ __('never', 'Never') }}</option>
                                                            <option value="yearly">{{ __('every_year', 'Every year') }}</option>
                                                            <option value="monthly">{{ __('every_month', 'Every month') }}</option>
                                                            <option value="daily">{{ __('every_day', 'Every day') }}</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="num-preview">{{ __('example', 'Example') }}: <strong dir="ltr">{{ numberExample('return') }}</strong></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="setting-row">
                                            <div class="setting-row__text">
                                                <label class="setting-row__label" for="ret_barcode">{{ __('return_barcode', 'Return number barcode') }}</label>
                                                <p class="setting-row__desc">{{ __('return_barcode_help', 'A barcode of the return number at the bottom.') }}</p>
                                            </div>
                                            <div class="setting-row__control form-check form-switch">
                                                <input id="ret_barcode" class="form-check-input" type="checkbox" role="switch" v-model="f.return_show_barcode" :true-value="1" :false-value="0">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="settings-actions inv-actions" v-if="loaded">
                                <button v-if="scope !== 'admin' && canEdit" type="button" class="btn btn-ui-secondary me-auto"
                                    :disabled="isResetting" @click="confirmReset">
                                    <b-spinner v-if="isResetting" small></b-spinner><i v-else class="bi bi-arrow-counterclockwise"></i>
                                    {{ __('reset_to_defaults', 'Reset to defaults') }}
                                </button>
                                <b-button v-if="canEdit" type="submit" variant="primary" class="inv-save-btn" :disabled="isSaving">
                                    <b-spinner v-if="isSaving" small></b-spinner><i v-else class="bi bi-check2"></i>
                                    {{ __('save_changes', 'Save changes') }}
                                </b-button>
                            </div>
                        </div>
                    </form>
                    <!-- Global (admin only): customer legal name / tax ID on invoices, tax ID label, tax column heading. -->
                    <BusinessInvoiceSettingsCard v-if="scope === 'admin'" class="mt-3" :can-edit="canEdit" @preview="onBusinessPreview" />
                </div>

                <!-- ============================ LIVE PREVIEW ============================ -->
                <div class="col-12 col-xxl-5">
                    <div class="card inv-preview-card">
                        <div class="card-header inv-preview-head">
                            <div class="min-w-0">
                                <h4 class="card-title mb-0 float-none">{{ __('live_preview', 'Live preview') }}
                                    <b-spinner v-if="previewLoading" small class="ms-1"></b-spinner></h4>
                                <p class="settings-help mt-1 mb-0">{{ docLabel }} · {{ Math.round(previewWidthMm) }} mm</p>
                            </div>
                            <button type="button" class="btn btn-ui-secondary" :disabled="pdfLoading || !loaded" @click="openPdf">
                                <b-spinner v-if="pdfLoading" small></b-spinner>
                                <i v-else :class="isPrintPage ? 'bi bi-eye' : 'fas fa-file-pdf'"></i>
                                {{ isPrintPage ? __('open_print_view', 'Open print view') : __('preview_pdf', 'Preview PDF') }}
                            </button>
                        </div>
                        <div class="card-body">
                            <p class="settings-help mt-0 mb-2">{{ doc === 'return' ? __('preview_sample_note_return', 'Sample POS return, unsaved changes included. "Open print view" shows the page that is printed.') : doc === 'pos' ? __('preview_sample_note_pos', 'Sample POS sale, unsaved changes included. "Open print view" shows the page that is printed.') : __('preview_sample_note', 'Sample order, unsaved changes included. The PDF is exactly what prints.') }}</p>
                            <div ref="paperWrap" class="inv-paper-wrap" :style="{ height: wrapHeight + 'px' }">
                                <div v-if="previewError" class="inv-preview-error">{{ previewError }}</div>
                                <iframe v-else ref="paperFrame" class="inv-paper-frame" :title="__('live_preview', 'Live preview')"
                                    sandbox="allow-same-origin" :srcdoc="previewHtml" :style="frameStyle" @load="onFrameLoad"></iframe>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<script>
import axios from 'axios';
import UnsavedChanges from '../../mixins/UnsavedChanges.js';
import SegmentedControl from '../../components/SegmentedControl.vue';
import UnderlineTabs from '../../components/UnderlineTabs.vue';
import BusinessInvoiceSettingsCard from '../../components/BusinessInvoiceSettingsCard.vue';

const FILE_KEYS = ['invoice_print_logo', 'invoice_signature', 'receipt_logo', 'pos_logo', 'return_logo'];
const BOOL_KEYS = ['invoice_bold_text', 'invoice_show_logo', 'invoice_show_thanks', 'invoice_show_tax_summary', 'invoice_show_signature',
    'receipt_bold_text', 'receipt_show_logo', 'receipt_show_products', 'receipt_show_signature',
    'pos_bold_text', 'pos_show_logo', 'pos_show_store_name', 'pos_show_store_address', 'pos_store_phone_enable',
    'pos_store_email_enable', 'pos_show_tax_number', 'pos_show_customer', 'pos_show_thanks', 'pos_show_barcode', 'pos_show_tax_summary',
    'invoice_show_tax_number', 'receipt_show_tax_number',
    'return_bold_text', 'return_show_logo', 'return_show_store_name', 'return_show_store_address', 'return_store_phone_enable',
    'return_store_email_enable', 'return_show_tax_number', 'return_show_customer', 'return_show_thanks', 'return_show_barcode',
    'invoice_numbering_enabled', 'return_numbering_enabled'];
const DOCS = ['invoice', 'receipt', 'pos', 'return'];

const MM_TO_PX = 96 / 25.4;

/**
 * Invoice + delivery receipt settings, used for three scopes (route meta.invoiceScope):
 *  - admin:        Settings > Invoice & Receipt (admin defaults; admin invoices, customer app, admin delivery boys)
 *  - seller_admin: Sellers > View > Invoice settings (one seller's own copy, edited by the admin)
 *  - seller:       seller panel Settings > Invoice & Receipt (the logged-in seller's own copy)
 */
export default {
    name: 'InvoiceSettings',
    mixins: [UnsavedChanges],
    components: { SegmentedControl, UnderlineTabs, BusinessInvoiceSettingsCard },
    data() {
        return {
            loaded: false,
            isSaving: false,
            numberTokens: ['{SEQ}', '{DD}', '{MM}', '{MMM}', '{YY}', '{YYYY}', '{DDMMYY}', '{ORDER}', '{SELLER}', '/', '-'],
            isResetting: false,
            // ?tab=invoice|receipt|pos|return (all four on every scope; the admin POS tabs are the sellers' defaults).
            doc: DOCS.includes(this.$route.query.tab) ? this.$route.query.tab : 'invoice',
            f: {},
            defaults: {},
            urls: {},
            files: {},
            removed: {},
            objectUrls: {},
            fallbackLogoUrl: '',
            storeColor: '#37a279',
            invoiceSizesRaw: [],
            receiptSizesRaw: [],
            posSizesRaw: [],
            seller: null,
            posCompanyInvoice: null,    // seller POS setting "Company invoice" (null = not loaded / not shown)
            posRegisterEnabled: null,   // seller POS setting (null = not loaded / not shown)
            posRegisterSaving: false,
            previewHtml: '',
            previewWidthMm: 210,
            previewLoading: false,
            previewError: '',
            previewTimer: null,
            businessPreview: null,   // admin: business tax ID label / tax heading typed in the card (live preview)
            previewSeq: 0,
            frameHeight: 600,
            wrapWidth: 400,
            pdfLoading: false,
            resizeObserver: null,
        };
    },
    computed: {
        scope() {
            return this.$route.meta.invoiceScope || 'admin';
        },
        sellerId() {
            return this.scope === 'seller_admin' ? Number(this.$route.params.id) : null;
        },
        base() {
            if (this.scope === 'seller') return this.$sellerApiUrl + '/invoice_settings';
            if (this.scope === 'seller_admin') return this.$apiUrl + '/sellers/invoice_settings';
            return this.$apiUrl + '/store_settings/invoice_settings';
        },
        canEdit() {
            if (this.scope === 'seller') return true;
            if (this.scope === 'seller_admin') return this.$can('seller_update');
            return this.$can('manage_store_settings');
        },
        pageTitle() {
            if (this.scope === 'seller_admin') {
                const name = this.seller ? (this.seller.store_name || this.seller.name) : '';
                return this.__('invoice_settings', 'Invoice & Receipt Settings') + (name ? ' - ' + name : '');
            }
            return this.__('invoice_settings', 'Invoice & Receipt Settings');
        },
        crumbs() {
            if (this.scope === 'seller_admin') {
                return [{ label: this.__('sellers', 'Sellers'), to: '/sellers' },
                    { label: this.__('seller_details', 'Seller Details'), to: '/sellers/view/' + this.sellerId }];
            }
            if (this.scope === 'seller') return [];
            return [{ label: this.__('settings', 'Settings'), to: '/system_settings' }];
        },
        scopeDescription() {
            if (this.scope === 'admin') {
                return this.__('invoice_settings_admin_desc', 'Defaults for the whole store: admin panel invoices, the customer app invoice and delivery receipts of admin delivery boys. New sellers get a copy of these settings.');
            }
            return this.__('invoice_settings_seller_desc', 'Seller invoices (seller panel) and delivery receipts printed for this seller\'s own delivery boys.');
        },
        receiptWhereHelp() {
            return this.scope === 'admin'
                ? this.__('receipt_where_admin', 'Used for orders delivered by admin (shared pool) delivery boys. A seller\'s own delivery boys use that seller\'s receipt settings.')
                : this.__('receipt_where_seller', 'Used for orders delivered by this seller\'s own delivery boys. Admin delivery boys use the admin receipt settings.');
        },
        invoiceSizes() {
            return this.invoiceSizesRaw.map(s => ({ id: s.value, name: s.label }));
        },
        receiptSizes() {
            return this.receiptSizesRaw.map(s => ({ id: s.value, name: s.label }));
        },
        priceModes() {
            return [
                { value: 'auto', label: this.__('prices_auto_short', 'Automatic') },
                { value: 'always', label: this.__('prices_always', 'Always') },
                { value: 'never', label: this.__('prices_never', 'Never') },
            ];
        },
        docTabs() {
            const tabs = [
                { key: 'invoice', label: this.__('invoice', 'Invoice'), icon: 'bi bi-receipt' },
                { key: 'receipt', label: this.__('delivery_receipt', 'Delivery Receipt'), icon: 'bi bi-truck' },
            ];
            // POS sales are seller-only: on the admin page these two tabs hold the defaults sellers get / inherit.
            tabs.push({ key: 'pos', label: this.__('pos_invoice', 'POS Invoice'), icon: 'bi bi-printer' });
            tabs.push({ key: 'return', label: this.__('pos_return_invoice', 'POS Return Invoice'), icon: 'bi bi-arrow-return-left' });
            return tabs;
        },
        /** POS invoice and return receipt are printed from the browser (no PDF). */
        isPrintPage() {
            return this.doc === 'pos' || this.doc === 'return';
        },
        taxLineHelp() {
            return this.scope === 'admin'
                ? this.__('tax_line_help_admin', 'Prints "title: value" with the store details. Type the store\'s tax number: admin documents have no seller to take it from.')
                : this.__('tax_line_help_seller', 'Prints "title: value" with the seller details. Empty title: the seller\'s tax name, else GSTIN. Empty value: the seller\'s own tax number.');
        },
        taxTitlePlaceholder() {
            return this.scope === 'admin' ? 'GSTIN' : this.__('tax_title_placeholder_seller', 'Empty = seller\'s tax name or GSTIN');
        },
        taxValuePlaceholder() {
            return this.scope === 'admin' ? this.__('tax_value_placeholder_admin', 'e.g. 27ABCDE1234F1Z5') : this.__('pos_tax_number_placeholder', 'Empty = the seller\'s own tax number');
        },
        posTaxTitlePlaceholder() {
            return this.__('tax_title_placeholder_seller', 'Empty = seller\'s tax name or GSTIN');
        },
        returnStoreRows() {
            return [
                { key: 'return_show_store_name', label: this.__('store_name', 'Store name'), desc: this.__('pos_store_name_help', 'The seller\'s store name under the logo.') },
                { key: 'return_show_store_address', label: this.__('store_address', 'Store address'), desc: this.__('pos_store_address_help', 'The seller\'s address from the seller profile.') },
                { key: 'return_store_phone_enable', label: this.__('store_phone', 'Store phone'), desc: this.__('pos_store_phone_help', 'The seller\'s mobile number.') },
                { key: 'return_store_email_enable', label: this.__('store_email', 'Store email'), desc: this.__('pos_store_email_help', 'The seller\'s email address.') },
                { key: 'return_show_tax_number', label: this.__('tax_number', 'Tax number'), desc: this.__('pos_tax_line_help', 'Prints "title: value". Empty title: the seller\'s tax name, else GSTIN. Empty value: the seller\'s own tax number.') },
            ];
        },
        returnWhereHelp() {
            return this.scope === 'admin'
                ? this.__('return_where_admin', 'Defaults for the receipt printed when a Point of Sale bill is returned. Each seller prints returns with their own copy of these settings.')
                : this.__('return_where_seller', 'The receipt printed when one of this seller\'s Point of Sale bills is returned. Until saved here it follows the POS Invoice settings.');
        },
        docLabel() {
            const t = this.docTabs.find(x => x.key === this.doc);
            return t ? t.label : '';
        },
        colourModes() {
            return [
                { value: 'color', label: this.__('in_colour', 'Colour'), icon: 'bi bi-palette' },
                { value: 'mono', label: this.__('black_and_white', 'Black & white'), icon: 'bi bi-circle-half' },
            ];
        },
        posSizes() {
            return this.posSizesRaw.map(s => ({ id: s.value, name: s.label }));
        },
        posItemModes() {
            return [
                { value: 'full', label: this.__('item_details_full', 'Detailed') },
                { value: 'compact', label: this.__('item_details_compact', 'Compact') },
            ];
        },
        posStoreRows() {
            return [
                { key: 'pos_show_store_name', label: this.__('store_name', 'Store name'), desc: this.__('pos_store_name_help', 'The seller\'s store name under the logo.') },
                { key: 'pos_show_store_address', label: this.__('store_address', 'Store address'), desc: this.__('pos_store_address_help', 'The seller\'s address from the seller profile.') },
                { key: 'pos_store_phone_enable', label: this.__('store_phone', 'Store phone'), desc: this.__('pos_store_phone_help', 'The seller\'s mobile number.') },
                { key: 'pos_store_email_enable', label: this.__('store_email', 'Store email'), desc: this.__('pos_store_email_help', 'The seller\'s email address.') },
                { key: 'pos_show_tax_number', label: this.__('tax_number', 'Tax number'), desc: this.__('pos_tax_line_help', 'Prints "title: value". Empty title: the seller\'s tax name, else GSTIN. Empty value: the seller\'s own tax number.') },
            ];
        },
        invoiceWhereHelp() {
            return this.scope === 'admin'
                ? this.__('invoice_where_admin', 'Used for admin panel invoices and the invoice customers download in the app.')
                : this.__('invoice_where_seller', 'Used for this seller\'s invoices in the seller panel.');
        },
        posWhereHelp() {
            return this.scope === 'admin'
                ? this.__('pos_where_admin', 'Defaults for the Point of Sale receipt. Each seller prints POS sales with their own copy of these settings.')
                : this.__('pos_where_seller', 'The receipt printed for this seller\'s Point of Sale orders (thermal print and POS invoice).');
        },
        scale() {
            const paperPx = this.previewWidthMm * MM_TO_PX;
            return paperPx > 0 ? Math.min(1, this.wrapWidth / paperPx) : 1;
        },
        frameStyle() {
            return {
                width: (this.previewWidthMm * MM_TO_PX) + 'px',
                height: this.frameHeight + 'px',
                transform: 'scale(' + this.scale + ')',
            };
        },
        wrapHeight() {
            return Math.max(220, Math.ceil(this.frameHeight * this.scale) + 2);
        },
    },
    watch: {
        f: { deep: true, handler() { if (this.loaded) this.schedulePreview(); } },
        doc(value) {
            if (this.$route.query.tab !== value) {
                this.$router.replace({ query: { ...this.$route.query, tab: value } }).catch(() => {});
            }
            if (this.loaded) this.schedulePreview(0);
        },
        '$route.path'() { this.load(); },
    },
    mounted() {
        this.load();
        this.loadPosRegisterSetting();
        if (window.ResizeObserver && this.$refs.paperWrap) {
            this.resizeObserver = new ResizeObserver(() => this.measureWrap());
            this.resizeObserver.observe(this.$refs.paperWrap);
        }
        this.measureWrap();
    },
    beforeUnmount() {
        clearTimeout(this.previewTimer);
        if (this.resizeObserver) this.resizeObserver.disconnect();
        Object.values(this.objectUrls).forEach(u => u && URL.revokeObjectURL(u));
    },
    methods: {
        /** Adds a token to the number format at the end. */
        addToken(prefix, token) {
            const key = prefix + '_number_format';
            this.f[key] = (this.f[key] || '') + token;
        },
        /** Example of the next number for the format (same rules as App\\Services\\InvoiceNumbering::format). */
        numberExample(prefix) {
            const fmt = String(this.f[prefix + '_number_format'] || this.defaults[prefix + '_number_format'] || '{SEQ}');
            const digits = Math.min(Math.max(parseInt(this.f[prefix + '_number_digits'], 10) || 5, 1), 10);
            const seq = Math.max(parseInt(this.f[prefix + '_number_start'], 10) || 1, 1);
            const d = new Date();
            const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            const pad = (n, l = 2) => String(n).padStart(l, '0');
            const date = (p) => p.replace(/D+|M+|Y+/gi, (run) => {
                const r = run.toUpperCase(), n = r.length;
                if (r[0] === 'D') return n >= 2 ? pad(d.getDate()) : String(d.getDate());
                if (r[0] === 'M') return n >= 4 ? months[d.getMonth()] : n === 3 ? months[d.getMonth()].slice(0, 3) : n === 2 ? pad(d.getMonth() + 1) : String(d.getMonth() + 1);
                return n >= 3 ? String(d.getFullYear()) : String(d.getFullYear()).slice(-2);
            });
            return fmt.replace(/\{([^{}]{1,30})\}/g, (m, tok) => {
                const u = tok.trim().toUpperCase();
                if (u === 'SEQ') return String(seq).padStart(digits, '0');
                if (u === 'ORDER' || u === 'RETURN') return '1001';
                if (u === 'SELLER') return '7';
                return /^[DMYdmy\-\/. _]+$/.test(tok) ? date(tok) : m;
            });
        },
        loadPosRegisterSetting() {
            if (this.scope !== 'seller') return;
            axios.get('/api/seller/pos/settings').then(({ data }) => {
                this.posRegisterEnabled = data && data.status && data.data ? !!data.data.register_enabled : null;
                this.posCompanyInvoice = data && data.status && data.data && data.data.company_invoice !== undefined ? !!data.data.company_invoice : null;
            }).catch(() => { this.posRegisterEnabled = null; this.posCompanyInvoice = null; });
        },
        savePosCompanyInvoice(on) {
            this.posRegisterSaving = true;
            axios.post('/api/seller/pos/settings', { company_invoice: on ? 1 : 0 }).then(({ data }) => {
                if (data && data.status) {
                    this.posCompanyInvoice = on;
                    toastr.success(data.message || this.__('settings_saved', 'Settings saved'));
                } else {
                    toastr.error((data && data.message) || this.__('something_went_wrong', 'Something went wrong'));
                    this.loadPosRegisterSetting();
                }
            }).catch(() => this.loadPosRegisterSetting()).finally(() => { this.posRegisterSaving = false; });
        },
        savePosRegisterSetting(on) {
            this.posRegisterSaving = true;
            axios.post('/api/seller/pos/settings', { register_enabled: on ? 1 : 0 }).then(({ data }) => {
                if (data && data.status) {
                    this.posRegisterEnabled = on;
                    toastr.success(data.message || this.__('settings_saved', 'Settings saved'));
                } else {
                    toastr.error((data && data.message) || this.__('something_went_wrong', 'Something went wrong'));
                    this.loadPosRegisterSetting();
                }
            }).catch(() => this.loadPosRegisterSetting()).finally(() => { this.posRegisterSaving = false; });
        },
        formState() {
            return { f: this.f, files: Object.keys(this.files), removed: Object.keys(this.removed) };
        },
        async submitForm() {
            return await this.save();
        },
        showUrl() {
            return this.scope === 'seller_admin' ? this.base + '/' + this.sellerId : this.base;
        },
        applyPayload(data) {
            this.defaults = data.defaults || {};
            const s = { ...(data.settings || {}) };
            BOOL_KEYS.forEach(k => { s[k] = Number(s[k]) === 1 ? 1 : 0; });
            if (s.pos_paper_width !== undefined) s.pos_paper_width = Number(s.pos_paper_width) || 80;
            // Older copies have only the width: pick the matching roll.
            if (s.pos_paper_size === undefined || s.pos_paper_size === '') s.pos_paper_size = [58, 112, 152].includes(Number(s.pos_paper_width)) ? 'thermal_' + Number(s.pos_paper_width) : 'thermal_80';
            if (s.return_paper_size === undefined || s.return_paper_size === '') s.return_paper_size = s.pos_paper_size;
            this.f = s;
            this.urls = data.urls || {};
            this.fallbackLogoUrl = data.fallback_logo_url || '';
            this.storeColor = data.store_color || this.storeColor;
            this.invoiceSizesRaw = data.invoice_sizes || [];
            this.receiptSizesRaw = data.receipt_sizes || [];
            this.posSizesRaw = data.pos_sizes || [];
            this.seller = data.seller || null;
            this.files = {};
            this.removed = {};
            FILE_KEYS.map(k => 'drop_' + k).forEach(r => this.$refs[r] && this.$refs[r].clear && this.$refs[r].clear());
        },
        load() {
            this.loaded = false;
            axios.get(this.showUrl()).then(res => {
                if (res.data.status) {
                    this.applyPayload(res.data.data || {});
                    this.loaded = true;
                    this.$nextTick(() => {
                        this.captureFormBaseline();
                        this.measureWrap();
                        this.schedulePreview(0);
                    });
                } else {
                    this.showError(res.data.message);
                }
            }).catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong!')));
        },
        pick(key, file) {
            if (!file) return;
            if (this.objectUrls[key]) URL.revokeObjectURL(this.objectUrls[key]);
            this.objectUrls[key] = URL.createObjectURL(file);
            this.files = { ...this.files, [key]: file };
            const removed = { ...this.removed };
            delete removed[key];
            this.removed = removed;
            this.schedulePreview(0);
        },
        removeImage(key) {
            const files = { ...this.files };
            delete files[key];
            this.files = files;
            this.removed = { ...this.removed, [key]: true };
            const ref = this.$refs['drop_' + key];
            if (ref && ref.clear) ref.clear();
            this.schedulePreview(0);
        },
        imageUrl(key) {
            if (this.files[key]) return this.objectUrls[key];
            if (this.removed[key]) return '';
            return this.urls[key] || '';
        },
        formData() {
            const fd = new FormData();
            Object.keys(this.f).forEach(k => {
                if (FILE_KEYS.includes(k)) return;
                const v = this.f[k];
                fd.append(k, v === null || v === undefined ? '' : v);
            });
            Object.keys(this.files).forEach(k => fd.append(k, this.files[k]));
            Object.keys(this.removed).forEach(k => fd.append('remove_' + k, 1));
            if (this.scope === 'seller_admin') fd.append('seller_id', this.sellerId);
            return fd;
        },
        save() {
            if (!this.canEdit) return Promise.resolve(false);
            this.isSaving = true;
            const url = this.scope === 'seller_admin' ? this.base + '/update' : this.base + '/save';
            return axios.post(url, this.formData()).then(res => {
                this.isSaving = false;
                if (res.data.status) {
                    this.showMessage('success', res.data.message);
                    this.applyPayload(res.data.data || {});
                    this.$nextTick(() => { this.captureFormBaseline(); this.schedulePreview(0); });
                    return true;
                }
                this.showError(res.data.message);
                return false;
            }).catch(() => {
                this.isSaving = false;
                this.showError(this.__('something_went_wrong', 'Something went wrong!'));
                return false;
            });
        },
        confirmReset() {
            this.$swal.fire({
                title: this.__('reset_to_defaults', 'Reset to defaults'),
                text: this.__('reset_invoice_settings_confirm_v3', 'All four tabs (Invoice, Delivery Receipt, POS Invoice and POS Return Invoice) get a copy of the current admin defaults. Logos and texts set here will be lost.'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: this.__('reset', 'Reset'),
                cancelButtonText: this.__('cancel', 'Cancel'),
            }).then(result => {
                if (!result.isConfirmed) return;
                this.isResetting = true;
                const payload = this.scope === 'seller_admin' ? { seller_id: this.sellerId } : {};
                axios.post(this.base + '/reset', payload).then(res => {
                    this.isResetting = false;
                    if (res.data.status) {
                        this.showMessage('success', res.data.message);
                        this.applyPayload(res.data.data || {});
                        this.$nextTick(() => { this.captureFormBaseline(); this.schedulePreview(0); });
                    } else {
                        this.showError(res.data.message);
                    }
                }).catch(() => {
                    this.isResetting = false;
                    this.showError(this.__('something_went_wrong', 'Something went wrong!'));
                });
            });
        },
        onBusinessPreview(values) {
            this.businessPreview = values;
            if (this.loaded && this.doc === 'invoice') this.schedulePreview();
        },
        schedulePreview(delay = 450) {
            clearTimeout(this.previewTimer);
            this.previewTimer = setTimeout(() => this.loadPreview(), delay);
        },
        loadPreview() {
            const seq = ++this.previewSeq;
            const fd = this.formData();
            fd.append('doc', this.doc);
            fd.append('mode', 'html');
            if (this.businessPreview) {
                Object.entries(this.businessPreview).forEach(([k, v]) => fd.append(k, v || ''));
            }
            this.previewLoading = true;
            axios.post(this.base + '/preview', fd).then(res => {
                if (seq !== this.previewSeq) return;
                this.previewLoading = false;
                if (res.data.status && res.data.data) {
                    this.previewError = '';
                    this.previewWidthMm = Number(res.data.data.width_mm) || 210;
                    this.previewHtml = res.data.data.html || '';
                } else {
                    this.previewError = res.data.message || this.__('preview_not_available', 'Preview not available.');
                }
            }).catch(() => {
                if (seq !== this.previewSeq) return;
                this.previewLoading = false;
                this.previewError = this.__('preview_not_available', 'Preview not available.');
            });
        },
        onFrameLoad() {
            const frame = this.$refs.paperFrame;
            try {
                const d = frame && frame.contentDocument;
                if (d && d.body) {
                    this.frameHeight = Math.max(200, Math.ceil(Math.max(d.body.scrollHeight, d.documentElement.scrollHeight)));
                }
            } catch (e) {
                this.frameHeight = 900;
            }
        },
        measureWrap() {
            const w = this.$refs.paperWrap;
            if (w && w.clientWidth) this.wrapWidth = w.clientWidth - 2;
        },
        openPdf() {
            const fd = this.formData();
            fd.append('doc', this.doc);
            fd.append('mode', 'pdf');
            if (this.businessPreview) {
                Object.entries(this.businessPreview).forEach(([k, v]) => fd.append(k, v || ''));
            }
            this.pdfLoading = true;
            axios.post(this.base + '/preview', fd, { responseType: 'blob' }).then(res => {
                this.pdfLoading = false;
                const type = (res.headers && res.headers['content-type']) || '';
                const isPos = this.isPrintPage;
                if (!type.includes(isPos ? 'html' : 'pdf')) {
                    this.showError(this.__('preview_not_available', 'Preview not available.'));
                    return;
                }
                const url = URL.createObjectURL(new Blob([res.data], { type: isPos ? 'text/html' : 'application/pdf' }));
                window.open(url, '_blank', 'noopener');
                setTimeout(() => URL.revokeObjectURL(url), 60000);
            }).catch(() => {
                this.pdfLoading = false;
                this.showError(this.__('preview_not_available', 'Preview not available.'));
            });
        },
    },
};
</script>

<style scoped>
.inv-scope-note {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    padding: 12px 16px;
    font-size: 13px;
    line-height: 1.5;
    color: var(--ui-text);
    background: color-mix(in srgb, var(--theme-info-500) 10%, transparent);
    border: 1px solid color-mix(in srgb, var(--theme-info-500) 35%, transparent);
    border-radius: var(--ui-radius);
}

.inv-scope-note i {
    color: var(--theme-info-500);
    margin-top: 2px;
}

/* Tab bar sits flush under the card header; the panel below gets its own breathing room. */
.inv-form-card > .card-header {
    border-bottom: 0;
    padding-bottom: 8px;
}

.inv-form-card .inv-panel {
    padding-top: 20px;
}

.ui-segmented + .settings-help {
    margin-top: 8px;
}

/* Action bar: footer of the form card (Reset on the left, Save on the right). Not sticky: it floated over the
   business details card below and hid that card's Save button. */
.inv-form-card > .settings-actions.inv-actions {
    position: static !important;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    margin: 0;
    padding: 12px 20px;
    background: var(--ui-surface);
    border-top: 1px solid var(--ui-border);
    border-radius: 0 0 var(--ui-radius-lg) var(--ui-radius-lg);
}

.inv-save-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 40px;
    padding: 0 20px;
    font-weight: 600;
}

.inv-preview-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
}

@media (max-width: 575.98px) {
    .inv-form-card > .settings-actions.inv-actions > .btn {
        flex: 1 1 100%;
        justify-content: center;
    }

    .inv-form-card > .settings-actions.inv-actions .me-auto {
        margin-right: 0 !important;
    }

    .inv-preview-head .btn-ui-secondary {
        width: 100%;
    }
}

.inv-color {
    width: 44px;
    height: 38px;
    padding: 2px;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border-strong);
    border-radius: var(--ui-radius-sm);
    cursor: pointer;
}

.inv-color-code {
    font-family: monospace;
    font-size: 13px;
    color: var(--ui-text);
}

.inv-image-preview {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
}

/* The logo is shown on a white chip: it prints on white paper. */
.inv-image-preview img {
    max-width: 220px;
    object-fit: contain;
    padding: 4px;
    background: #fff;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
}

.inv-image-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: var(--ui-text-muted);
}

.inv-preview-card {
    /* Global card rules set position: relative, which would turn top into an offset. */
    position: sticky !important;
    top: 84px;
    border: 1px solid var(--ui-border);
}

.inv-preview-card .card-header {
    border-bottom: 1px solid var(--ui-border);
}

.inv-paper-wrap {
    position: relative;
    overflow: hidden;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
}

.inv-paper-frame {
    display: block;
    border: 0;
    background: #fff;
    transform-origin: top left;
    box-shadow: var(--ui-shadow);
}

/* RTL: the over-wide paper starts at the right edge of its box, so shrink it toward that corner (it slid out of view) */
.rtl .inv-paper-frame,
[dir="rtl"] .inv-paper-frame {
    transform-origin: top right;
}

.inv-preview-error {
    padding: 48px 16px;
    text-align: center;
    color: var(--ui-text-muted);
}

@media (max-width: 1399.98px) {
    .inv-preview-card {
        position: relative !important;
        top: auto;
    }
}
.num-tokens { display: flex; flex-wrap: wrap; gap: 6px; margin: 6px 0 4px; }
.num-token { border: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text); border-radius: 6px; padding: 1px 8px; font-size: 0.8rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; cursor: pointer; }
.num-token:hover { border-color: var(--ui-border-strong); }
.num-preview { padding: 8px 10px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm); background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.875rem; }
.num-preview strong { color: var(--ui-heading); }
</style>
