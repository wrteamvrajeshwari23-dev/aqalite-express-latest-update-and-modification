<?php

namespace App\Services;

use App\Helpers\MediaStorage;
use App\Models\Seller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

/**
 * Invoice and delivery-receipt print settings.
 *
 * - Admin values live in the `settings` table (keys below). They print every admin-panel invoice, the customer app
 *   invoice and delivery receipts of admin (shared pool) delivery boys, and they are the defaults for sellers.
 * - Each seller has an own copy in `seller_invoice_settings.settings` (JSON, same keys), made from the admin values
 *   when the seller is created (or once by the 4.0.4 migration for existing sellers). After that the copies are
 *   independent: the seller (or the admin, from the seller page) edits them, "Reset" copies the admin values again.
 *   A key missing in a seller's copy (added in a later version) falls back to the admin value; a POS return receipt
 *   key that neither the copy nor the admin has saved follows the POS invoice value (RETURN_FROM_POS).
 * - Documents: invoice, delivery receipt, POS invoice and POS return receipt. Admin values exist for all four (the
 *   POS ones only as defaults for sellers: POS sales are seller-only).
 *
 * Images (logo, signature, receipt logo) are stored as relative paths through MediaStorage. A seller copy may point at
 * the same file as the admin value; MediaUsageService scans every JSON column, so a shared file is not deleted while
 * one of them still uses it.
 */
class InvoiceSettingsService
{
    /** Paper the invoice prints on (mPDF format + margin in mm). 'custom' takes the saved width / height. */
    public const INVOICE_SIZES = [
        'a4'         => ['format' => 'A4',      'margin' => 10, 'label' => 'A4 (210 x 297 mm)'],
        'a5'         => ['format' => 'A5',      'margin' => 8,  'label' => 'A5 (148 x 210 mm)'],
        'letter'     => ['format' => 'Letter',  'margin' => 10, 'label' => 'Letter (8.5 x 11 in)'],
        'thermal_80' => ['format' => [80, 297], 'margin' => 3,  'label' => '80 mm thermal roll'],
        'thermal_58' => ['format' => [58, 297], 'margin' => 2,  'label' => '58 mm thermal roll'],
        'custom'     => ['format' => [80, 297], 'margin' => 3,  'label' => 'Custom size'],
    ];

    /** Paper the delivery receipt prints on. Thermal rolls get a height that fits the content. */
    public const RECEIPT_SIZES = [
        'a4'         => ['format' => 'A4',       'margin' => 10, 'label' => 'A4 (210 x 297 mm)'],
        'a5'         => ['format' => 'A5',       'margin' => 8,  'label' => 'A5 (148 x 210 mm)'],
        'label'      => ['format' => [100, 150], 'margin' => 5,  'label' => '4 x 6 in shipping label'],
        'thermal_80' => ['format' => [80, 297],  'margin' => 3,  'label' => '80 mm thermal roll'],
        'thermal_58' => ['format' => [58, 297],  'margin' => 2,  'label' => '58 mm thermal roll'],
    ];

    /** Continuous rolls: single-column layout, page height fitted to the content. */
    public const NARROW_SIZES = ['thermal_80', 'thermal_58'];

    /** Every key with its default. The defaults print like eMarket did before these settings existed. */
    public const DEFAULTS = [
        'invoice_title'            => 'Retail Invoice',
        'invoice_paper_size'       => 'a4',
        'invoice_custom_width'     => 80,
        'invoice_custom_height'    => 297,
        'invoice_font_size'        => 11,
        'invoice_bold_text'        => 0,
        'invoice_color_mode'       => 'color',
        'invoice_accent_color'     => '',
        'invoice_show_logo'        => 1,
        'invoice_print_logo'       => '',
        'invoice_logo_height'      => 40,
        'invoice_header_note'      => '',
        'invoice_footer_note'      => 'This is a computer-generated invoice and does not require a signature.',
        'invoice_show_thanks'      => 1,
        'invoice_thanks_text'      => 'Thank you for shopping with us.',
        'invoice_show_tax_summary' => 1,
        'invoice_show_signature'   => 0,
        'invoice_signature'        => '',
        'invoice_signature_label'  => 'Authorised Signatory',
        // Tax number line ("<title>: <value>"). Empty title → seller's tax name → GSTIN; empty value → seller's tax number.
        'invoice_show_tax_number'  => 0,
        'invoice_tax_title'        => '',
        'invoice_tax_value'        => '',
        // Invoice numbering (App\Services\InvoiceNumbering). Off until switched on here.
        'invoice_numbering_enabled' => 0,
        'invoice_number_format'    => 'INV/{YYYY}/{SEQ}',
        'invoice_number_digits'    => 5,
        'invoice_number_start'     => 1,
        'invoice_number_reset'     => 'yearly',

        'receipt_default_size'     => 'a4',
        'receipt_font_size'        => 11,
        'receipt_bold_text'        => 0,
        'receipt_show_logo'        => 1,
        'receipt_logo'             => '',
        'receipt_logo_height'      => 30,
        'receipt_show_products'    => 1,
        'receipt_show_prices'      => 'auto',
        'receipt_show_signature'   => 0,
        'receipt_signature_label'  => 'Received by',
        'receipt_footer_note'      => '',
        'receipt_show_tax_number'  => 0,
        'receipt_tax_title'        => '',
        'receipt_tax_value'        => '',

        // POS invoice (seller Point of Sale receipt; was the seller's "Thermal print settings" page)
        'pos_paper_size'           => 'thermal_80',
        'pos_custom_width'         => 80,
        'pos_custom_height'        => 297,
        'pos_paper_width'          => 80,
        'pos_font_size'            => 12,
        'pos_bold_text'            => 0,
        'pos_show_logo'            => 1,
        'pos_logo'                 => '',
        'pos_logo_height'          => 40,
        'pos_show_store_name'      => 1,
        'pos_show_store_address'   => 1,
        'pos_store_phone_enable'     => 1,
        'pos_store_email_enable'     => 0,
        'pos_show_tax_number'      => 0,
        'pos_tax_number'           => '',
        'pos_tax_title'            => '',
        'pos_show_customer'        => 1,
        'pos_item_detail'          => 'full',
        'pos_header_note'          => '',
        'pos_footer_note'          => '',
        'pos_show_thanks'          => 1,
        'pos_thanks_text'          => 'Thank you for your purchase!',
        'pos_show_barcode'         => 1,
        'pos_show_tax_summary'     => 1,

        // POS return / refund receipt. Keys a copy has never saved follow the POS invoice values (see RETURN_FROM_POS).
        'return_title'             => 'Return / Refund',
        'return_paper_size'        => 'thermal_80',
        'return_custom_width'      => 80,
        'return_custom_height'     => 297,
        'return_font_size'         => 12,
        'return_bold_text'         => 0,
        'return_show_logo'         => 1,
        'return_logo'              => '',
        'return_logo_height'       => 40,
        'return_show_store_name'   => 1,
        'return_show_store_address' => 1,
        'return_store_phone_enable'  => 1,
        'return_store_email_enable'  => 0,
        'return_show_tax_number'   => 0,
        'return_tax_title'         => '',
        'return_tax_value'         => '',
        'return_show_customer'     => 0,
        'return_header_note'       => '',
        'return_footer_note'       => '',
        'return_show_thanks'       => 0,
        'return_thanks_text'       => 'Your refund has been processed. Thank you.',
        'return_show_barcode'      => 0,
        // Return invoice numbering (POS returns). Off until switched on here.
        'return_numbering_enabled' => 0,
        'return_number_format'     => 'RET/{YYYY}/{SEQ}',
        'return_number_digits'     => 5,
        'return_number_start'      => 1,
        'return_number_reset'      => 'yearly',
    ];

    /**
     * Return receipt keys that follow a POS invoice key until the return value is saved on its own (admin row or a
     * seller copy that has the key): the return receipt keeps printing like the POS bill, as it did before it had
     * settings of its own.
     */
    public const RETURN_FROM_POS = [
        'return_paper_size'         => 'pos_paper_size',
        'return_custom_width'       => 'pos_custom_width',
        'return_custom_height'      => 'pos_custom_height',
        'return_font_size'          => 'pos_font_size',
        'return_bold_text'          => 'pos_bold_text',
        'return_show_logo'          => 'pos_show_logo',
        'return_logo_height'        => 'pos_logo_height',
        'return_show_store_name'    => 'pos_show_store_name',
        'return_show_store_address' => 'pos_show_store_address',
        'return_store_phone_enable'   => 'pos_store_phone_enable',
        'return_show_tax_number'    => 'pos_show_tax_number',
        'return_tax_title'          => 'pos_tax_title',
        'return_tax_value'          => 'pos_tax_number',
        'return_footer_note'        => 'pos_footer_note',
    ];

    /** Paper widths (mm) the old thermal print page offered (kept for the old thermal-settings API). */
    public const POS_WIDTHS = [58, 80, 112, 152];

    /** Paper the POS invoice prints on: the thermal rolls (old widths), sheets like the invoice, or a custom size. */
    public const POS_SIZES = [
        'thermal_58'  => ['format' => [58, 297],  'margin' => 2,  'label' => '58 mm thermal roll'],
        'thermal_80'  => ['format' => [80, 297],  'margin' => 3,  'label' => '80 mm thermal roll'],
        'thermal_112' => ['format' => [112, 297], 'margin' => 3,  'label' => '112 mm thermal roll'],
        'thermal_152' => ['format' => [152, 297], 'margin' => 4,  'label' => '152 mm thermal roll'],
        'a4'          => ['format' => 'A4',       'margin' => 10, 'label' => 'A4 (210 x 297 mm)'],
        'a5'          => ['format' => 'A5',       'margin' => 8,  'label' => 'A5 (148 x 210 mm)'],
        'letter'      => ['format' => 'Letter',   'margin' => 10, 'label' => 'Letter (8.5 x 11 in)'],
        'custom'      => ['format' => [80, 297],  'margin' => 3,  'label' => 'Custom size'],
    ];

    /** POS paper size from the raw values: pos_paper_size, else the old width (58 / 80 / 112 / 152), else 80 mm roll. */
    public static function posPaperSize(array $raw): string
    {
        $size = (string) ($raw['pos_paper_size'] ?? '');
        if (isset(self::POS_SIZES[$size])) {
            return $size;
        }
        $width = (int) ($raw['pos_paper_width'] ?? 80);
        return in_array($width, self::POS_WIDTHS, true) ? 'thermal_' . $width : 'thermal_80';
    }

    /** Keys holding an uploaded image (the key is also the upload folder). */
    public const FILE_KEYS = ['invoice_print_logo', 'invoice_signature', 'receipt_logo', 'pos_logo', 'return_logo'];

    private const BOOL_KEYS = [
        'invoice_bold_text', 'invoice_show_logo', 'invoice_show_thanks', 'invoice_show_tax_summary', 'invoice_show_signature',
        'receipt_bold_text', 'receipt_show_logo', 'receipt_show_products', 'receipt_show_signature',
        'pos_bold_text', 'pos_show_logo', 'pos_show_store_name', 'pos_show_store_address', 'pos_store_phone_enable',
        'pos_store_email_enable', 'pos_show_tax_number', 'pos_show_customer', 'pos_show_thanks', 'pos_show_barcode',
        'pos_show_tax_summary', 'invoice_show_tax_number', 'receipt_show_tax_number',
        'return_bold_text', 'return_show_logo', 'return_show_store_name', 'return_show_store_address', 'return_store_phone_enable',
        'return_store_email_enable', 'return_show_tax_number', 'return_show_customer', 'return_show_thanks', 'return_show_barcode',
        'invoice_numbering_enabled', 'return_numbering_enabled',
    ];

    public const TABLE = 'seller_invoice_settings';

    // ----- reading -------------------------------------------------------------------------------------------------

    /**
     * Admin values (settings table), defaults filled in. Every document has admin values, POS invoice and POS return
     * receipt included: they are the defaults new sellers get and what a seller without an own value inherits.
     */
    public static function adminRaw(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $key => $default) {
            // No row yet → default. A blank row keeps its blank only where blank is a real choice (no footer note).
            $value = self::adminHasRow($key) ? (string) Setting::get_value($key) : null;
            $out[$key] = ($value === null || ($value === '' && !self::allowsEmpty($key))) ? $default : $value;
        }
        return self::withReturnFallback($out, array_keys(array_filter(self::DEFAULTS, fn ($v, $k) => self::adminHasRow($k), ARRAY_FILTER_USE_BOTH)));
    }

    /** The seller's own values; keys the copy lacks come from the admin values. */
    public static function sellerRaw(int $sellerId): array
    {
        $own = self::sellerStored($sellerId);
        if ($own === null) {
            return self::adminRaw();
        }
        $own = array_intersect_key($own, self::DEFAULTS);
        $raw = array_merge(self::adminRaw(), $own);
        $explicit = array_merge(array_keys($own), array_keys(array_filter(self::DEFAULTS, fn ($v, $k) => self::adminHasRow($k), ARRAY_FILTER_USE_BOTH)));
        return self::withReturnFallback($raw, $explicit);
    }

    /** Return receipt keys never saved on their own ($explicit lists the saved ones) take the POS invoice value. */
    private static function withReturnFallback(array $raw, array $explicit): array
    {
        $explicit = array_flip($explicit);
        foreach (self::RETURN_FROM_POS as $returnKey => $posKey) {
            if (isset($explicit[$returnKey])) {
                continue;
            }
            $raw[$returnKey] = $returnKey === 'return_paper_size' ? self::posPaperSize($raw) : ($raw[$posKey] ?? self::DEFAULTS[$returnKey]);
        }
        return $raw;
    }

    /** The stored JSON of a seller, or null when the seller has no own copy yet. */
    public static function sellerStored(int $sellerId): ?array
    {
        if ($sellerId <= 0 || !Schema::hasTable(self::TABLE)) {
            return null;
        }
        $json = DB::table(self::TABLE)->where('seller_id', $sellerId)->value('settings');
        if ($json === null) {
            return null;
        }
        $data = json_decode((string) $json, true);
        return is_array($data) ? $data : [];
    }

    /** Print config for admin documents. */
    public static function forAdmin(): array
    {
        return self::normalize(self::adminRaw());
    }

    /** Print config for a seller's documents. */
    public static function forSeller(int $sellerId): array
    {
        return self::normalize(self::sellerRaw($sellerId), [], $sellerId);
    }

    /**
     * Which delivery-receipt settings print an order's receipt, and why.
     *
     *  - Delivery boy assigned and in a seller's own fleet (delivery_boys.seller_id set) → that seller's settings.
     *  - Delivery boy assigned from the admin pool (seller_id null) → admin settings.
     *  - No delivery boy yet: a seller downloading their parcel with "own fleet" on → that seller; otherwise admin.
     *
     * The delivery boy is read from the items in the receipt first (multi-seller orders can have one rider per
     * seller), then from the order.
     *
     * @return array{cfg: array, owner: string, seller_id: ?int, delivery_boy_id: ?int}
     */
    public static function receiptConfigFor(int $orderId, array $itemIds = [], ?int $viewerSellerId = null): array
    {
        $boyId = null;
        if ($itemIds) {
            $boyId = DB::table('order_items')->whereIn('id', $itemIds)->where('delivery_boy_id', '>', 0)
                ->orderBy('id')->value('delivery_boy_id');
        }
        if (!$boyId) {
            $boyId = DB::table('orders')->where('id', $orderId)->value('delivery_boy_id') ?: null;
        }

        $ownerSeller = null;
        if ($boyId) {
            $ownerSeller = DB::table('delivery_boys')->where('id', $boyId)->value('seller_id') ?: null;
        } elseif ($viewerSellerId) {
            $seller = Seller::withoutGlobalScopes()->find($viewerSellerId);
            if ($seller && $seller->usesOwnFleet()) {
                $ownerSeller = (int) $seller->id;
            }
        }

        $config = $ownerSeller ? self::forSeller((int) $ownerSeller) : self::forAdmin();

        return [
            'cfg'             => $config['receipt'],
            'owner'           => $ownerSeller ? 'seller' : 'admin',
            'seller_id'       => $ownerSeller ? (int) $ownerSeller : null,
            'delivery_boy_id' => $boyId ? (int) $boyId : null,
        ];
    }

    /**
     * Normalise raw values into the arrays the templates read, with valid ranges and resolved images.
     *
     * @param array    $raw      key => value
     * @param array    $files    key => absolute path of a freshly picked upload (live preview), '' = removed
     * @param int|null $sellerId seller whose store logo is the fallback logo
     */
    public static function normalize(array $raw, array $files = [], ?int $sellerId = null): array
    {
        $get = fn (string $key) => array_key_exists($key, $raw) && $raw[$key] !== null ? $raw[$key] : self::DEFAULTS[$key];
        $bool = fn (string $key) => in_array((string) $get($key), ['1', 'true', 'on', 'yes'], true) || $get($key) === true || $get($key) === 1;
        $num = function (string $key, float $min, float $max) use ($get) {
            $v = $get($key);
            if (!is_numeric($v)) {
                return (float) self::DEFAULTS[$key];
            }
            $v = (float) $v;
            return ($v < $min || $v > $max) ? (float) self::DEFAULTS[$key] : $v;
        };
        $text = fn (string $key, int $max) => mb_substr(trim((string) $get($key)), 0, $max);

        $invoiceSize = (string) $get('invoice_paper_size');
        if (!isset(self::INVOICE_SIZES[$invoiceSize])) {
            $invoiceSize = 'a4';
        }
        $receiptSize = (string) $get('receipt_default_size');
        if (!isset(self::RECEIPT_SIZES[$receiptSize])) {
            $receiptSize = 'a4';
        }
        $prices = (string) $get('receipt_show_prices');
        if (!in_array($prices, ['auto', 'always', 'never'], true)) {
            $prices = 'auto';
        }

        $mono = $get('invoice_color_mode') === 'mono';
        $accent = trim((string) $get('invoice_accent_color'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
            $accent = Setting::get_value('light_seed_primary');
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string) $accent)) {
                $accent = '#37a279';
            }
        }
        if ($mono) {
            $accent = '#000000';
        }

        $image = function (string $key) use ($raw, $files) {
            if (array_key_exists($key, $files)) {
                return $files[$key] !== '' && is_file($files[$key]) ? $files[$key] : null;
            }
            return self::imageSource((string) ($raw[$key] ?? ''));
        };
        $fallbackLogo = self::fallbackLogo($sellerId);
        $invoiceLogo = $image('invoice_print_logo') ?? $fallbackLogo;
        $posLogo = $image('pos_logo') ?? $fallbackLogo;

        // Tax number line of the invoice / delivery receipt: typed title and value, else the seller's own tax name and
        // number (seller settings only; the admin documents have no store tax number setting), title else GSTIN.
        $taxLine = function (string $prefix) use ($text, $bool, $sellerId) {
            $title = $text($prefix . '_tax_title', 40);
            $value = $text($prefix . '_tax_value', 60);
            $show = $bool($prefix . '_show_tax_number');
            $sellerTax = ($sellerId && $show && ($title === '' || $value === '')) ? self::sellerTax($sellerId) : ['name' => '', 'number' => ''];
            return [
                'show_tax_number' => $show,
                'tax_title'       => $title !== '' ? $title : ($sellerTax['name'] !== '' ? $sellerTax['name'] : 'GSTIN'),
                'tax_number'      => $value !== '' ? $value : $sellerTax['number'],
                'tax_owner'       => $sellerId ? 'seller' : 'admin',
            ];
        };

        // Paper of the POS invoice / return receipt: thermal roll (page length fits), sheet or custom size.
        $posPaper = function (string $size, string $prefix) use ($num) {
            $w = $num($prefix . '_custom_width', 40, 400);
            return [
                'size'      => $size,
                'width'     => (int) round(self::paperWidthMm(self::POS_SIZES, $size, ['custom_width' => $w])),
                'page_size' => match (true) {
                    str_starts_with($size, 'thermal_') => null,
                    $size === 'custom' => $w . 'mm ' . $num($prefix . '_custom_height', 50, 1200) . 'mm',
                    default => strtoupper(self::POS_SIZES[$size]['format']) === 'LETTER' ? 'letter' : self::POS_SIZES[$size]['format'],
                },
            ];
        };
        $returnSize = (string) $get('return_paper_size');
        if (!isset(self::POS_SIZES[$returnSize])) {
            $returnSize = 'thermal_80';
        }

        $numbering = function (string $prefix) use ($get, $bool, $num, $sellerId) {
            $format = trim((string) $get($prefix . '_number_format'));
            $reset = (string) $get($prefix . '_number_reset');
            return [
                'enabled' => $bool($prefix . '_numbering_enabled'),
                'format' => $format !== '' && \App\Services\InvoiceNumbering::formatError($format) === null ? $format : self::DEFAULTS[$prefix . '_number_format'],
                'digits' => (int) $num($prefix . '_number_digits', 1, 10),
                'start' => (int) $num($prefix . '_number_start', 1, 999999999),
                'reset' => in_array($reset, \App\Services\InvoiceNumbering::RESETS, true) ? $reset : 'never',
                'seller_id' => $sellerId,
            ];
        };

        return [
            'invoice' => [
                'title'            => $text('invoice_title', 60) !== '' ? $text('invoice_title', 60) : self::DEFAULTS['invoice_title'],
                'size'             => $invoiceSize,
                'custom_width'     => $num('invoice_custom_width', 40, 400),
                'custom_height'    => $num('invoice_custom_height', 50, 1200),
                'font_size'        => $num('invoice_font_size', 6, 20),
                'bold_text'        => $bool('invoice_bold_text'),
                'mono'             => $mono,
                'accent'           => $accent,
                'show_logo'        => $bool('invoice_show_logo'),
                'logo'             => $invoiceLogo,
                'logo_height'      => (int) $num('invoice_logo_height', 10, 120),
                'header_note'      => $text('invoice_header_note', 160),
                'footer_note'      => $text('invoice_footer_note', 300),
                'show_thanks'      => $bool('invoice_show_thanks'),
                'thanks_text'      => $text('invoice_thanks_text', 120),
                'show_tax_summary' => $bool('invoice_show_tax_summary'),
                'show_signature'   => $bool('invoice_show_signature'),
                'signature'        => $image('invoice_signature'),
                'signature_label'  => $text('invoice_signature_label', 60),
                'numbering'        => $numbering('invoice'),
            ] + $taxLine('invoice'),
            'receipt' => [
                'size'            => $receiptSize,
                'font_size'       => $num('receipt_font_size', 6, 20),
                'bold_text'       => $bool('receipt_bold_text'),
                'accent'          => $accent,
                'show_logo'       => $bool('receipt_show_logo'),
                'logo'            => $image('receipt_logo') ?? $invoiceLogo,
                'logo_height'     => (int) $num('receipt_logo_height', 10, 120),
                'show_products'   => $bool('receipt_show_products'),
                'prices'          => $prices,
                'show_signature'  => $bool('receipt_show_signature'),
                'signature_label' => $text('receipt_signature_label', 60),
                'footer_note'     => $text('receipt_footer_note', 200),
            ] + $taxLine('receipt'),
            // Paper: a thermal roll (page length fits the receipt), a sheet (A4 / A5 / Letter) or a custom size.
            'pos' => $posPaper(self::posPaperSize(['pos_paper_size' => $get('pos_paper_size'), 'pos_paper_width' => $get('pos_paper_width')]), 'pos') + [
                'font_size'          => $num('pos_font_size', 8, 20),
                'bold_text'          => $bool('pos_bold_text'),
                'show_logo'          => $bool('pos_show_logo'),
                'logo'               => $posLogo,
                'logo_height'        => (int) $num('pos_logo_height', 10, 120),
                'show_store_name'    => $bool('pos_show_store_name'),
                'show_store_address' => $bool('pos_show_store_address'),
                'show_store_phone'   => $bool('pos_store_phone_enable'),
                'show_store_email'   => $bool('pos_store_email_enable'),
                'show_tax_number'    => $bool('pos_show_tax_number'),
                'tax_number'         => $text('pos_tax_number', 60),
                'tax_title'          => $text('pos_tax_title', 40),
                'show_customer'      => $bool('pos_show_customer'),
                'item_detail'        => $get('pos_item_detail') === 'compact' ? 'compact' : 'full',
                'header_note'        => $text('pos_header_note', 160),
                'footer_note'        => $text('pos_footer_note', 300),
                'show_thanks'        => $bool('pos_show_thanks'),
                'thanks_text'        => $text('pos_thanks_text', 120),
                'show_barcode'       => $bool('pos_show_barcode'),
                'show_tax_summary'   => $bool('pos_show_tax_summary'),
            ],
            // POS return / refund receipt: same shape as 'pos' (pos_return_invoice.blade.php), own title.
            'return' => $posPaper($returnSize, 'return') + [
                'title'              => $text('return_title', 60) !== '' ? $text('return_title', 60) : self::DEFAULTS['return_title'],
                'font_size'          => $num('return_font_size', 8, 20),
                'bold_text'          => $bool('return_bold_text'),
                'show_logo'          => $bool('return_show_logo'),
                'logo'               => $image('return_logo') ?? $posLogo,
                'logo_height'        => (int) $num('return_logo_height', 10, 120),
                'show_store_name'    => $bool('return_show_store_name'),
                'show_store_address' => $bool('return_show_store_address'),
                'show_store_phone'   => $bool('return_store_phone_enable'),
                'show_store_email'   => $bool('return_store_email_enable'),
                'show_tax_number'    => $bool('return_show_tax_number'),
                'tax_number'         => $text('return_tax_value', 60),
                'tax_title'          => $text('return_tax_title', 40),
                'show_customer'      => $bool('return_show_customer'),
                'item_detail'        => $get('pos_item_detail') === 'compact' ? 'compact' : 'full',
                'header_note'        => $text('return_header_note', 160),
                'footer_note'        => $text('return_footer_note', 300),
                'show_thanks'        => $bool('return_show_thanks'),
                'thanks_text'        => $text('return_thanks_text', 120),
                'show_barcode'       => $bool('return_show_barcode'),
                'numbering'          => $numbering('return'),
            ],
        ];
    }

    /** A seller's tax name and number (seller custom fields), cached for the request. */
    public static function sellerTax(?int $sellerId): array
    {
        static $cache = [];
        $sellerId = (int) $sellerId;
        if ($sellerId <= 0) {
            return ['name' => '', 'number' => ''];
        }
        if (!isset($cache[$sellerId])) {
            $seller = Seller::withoutGlobalScopes()->withTrashed()->find($sellerId);
            $cache[$sellerId] = [
                'name' => $seller ? trim((string) ($seller->tax_name ?? '')) : '',
                'number' => $seller ? trim((string) ($seller->tax_number ?? '')) : '',
            ];
        }
        return $cache[$sellerId];
    }

    /**
     * Where mPDF reads a stored image from: the file on this server when it is here (no HTTP round trip), else its
     * public URL (external storage). Null when the path is empty or the file is missing.
     */
    public static function imageSource(?string $path): ?string
    {
        $path = ltrim(trim((string) $path), '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        if (preg_match('#^(images|assets)/#', $path) && is_file(public_path($path))) {
            return public_path($path);
        }
        try {
            if (MediaStorage::local()->exists($path)) {
                return MediaStorage::local()->path($path);
            }
            if (MediaStorage::exists($path)) {
                return MediaStorage::url($path);
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    /** Logo used when no invoice logo is uploaded: seller store logo, Store Settings invoice logo, store logo, icon. */
    public static function fallbackLogo(?int $sellerId = null): string
    {
        if ($sellerId) {
            $sellerLogo = Seller::withoutGlobalScopes()->withTrashed()->where('id', $sellerId)->value('logo');
            if ($src = self::imageSource((string) $sellerLogo)) {
                return $src;
            }
        }
        foreach (['invoice_logo', 'logo'] as $key) {
            if ($src = self::imageSource((string) Setting::get_value($key))) {
                return $src;
            }
        }
        return public_path('images/favicon.png');
    }

    // ----- writing -------------------------------------------------------------------------------------------------

    /** Validation shared by the admin and seller forms. */
    public static function validate(Request $request): ?string
    {
        $image = 'nullable|file|mimes:jpeg,jpg,png,gif,webp|max:2048';
        $rules = [
            'invoice_title'            => 'nullable|string|max:60',
            'invoice_paper_size'       => 'nullable|in:' . implode(',', array_keys(self::INVOICE_SIZES)),
            'invoice_custom_width'     => 'nullable|numeric|min:40|max:400',
            'invoice_custom_height'    => 'nullable|numeric|min:50|max:1200',
            'invoice_font_size'        => 'nullable|numeric|min:6|max:20',
            'invoice_color_mode'       => 'nullable|in:color,mono',
            'invoice_accent_color'     => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'invoice_logo_height'      => 'nullable|numeric|min:10|max:120',
            'invoice_header_note'      => 'nullable|string|max:160',
            'invoice_footer_note'      => 'nullable|string|max:300',
            'invoice_thanks_text'      => 'nullable|string|max:120',
            'invoice_signature_label'  => 'nullable|string|max:60',
            'invoice_number_digits'    => 'nullable|integer|min:1|max:10',
            'invoice_number_start'     => 'nullable|integer|min:1|max:999999999',
            'invoice_number_reset'     => 'nullable|in:' . implode(',', \App\Services\InvoiceNumbering::RESETS),
            'return_number_digits'     => 'nullable|integer|min:1|max:10',
            'return_number_start'      => 'nullable|integer|min:1|max:999999999',
            'return_number_reset'      => 'nullable|in:' . implode(',', \App\Services\InvoiceNumbering::RESETS),
            'receipt_default_size'     => 'nullable|in:' . implode(',', array_keys(self::RECEIPT_SIZES)),
            'receipt_font_size'        => 'nullable|numeric|min:6|max:20',
            'receipt_logo_height'      => 'nullable|numeric|min:10|max:120',
            'receipt_show_prices'      => 'nullable|in:auto,always,never',
            'receipt_signature_label'  => 'nullable|string|max:60',
            'receipt_footer_note'      => 'nullable|string|max:200',
            'pos_paper_size'           => 'nullable|in:' . implode(',', array_keys(self::POS_SIZES)),
            'pos_custom_width'         => 'nullable|numeric|min:40|max:400',
            'pos_custom_height'        => 'nullable|numeric|min:50|max:1200',
            'pos_paper_width'          => 'nullable|in:' . implode(',', self::POS_WIDTHS),
            'pos_font_size'            => 'nullable|numeric|min:8|max:20',
            'pos_logo_height'          => 'nullable|numeric|min:10|max:120',
            'pos_tax_number'           => 'nullable|string|max:60',
            'pos_item_detail'          => 'nullable|in:full,compact',
            'pos_header_note'          => 'nullable|string|max:160',
            'pos_footer_note'          => 'nullable|string|max:300',
            'pos_thanks_text'          => 'nullable|string|max:120',
            'pos_tax_title'            => 'nullable|string|max:40',
            'invoice_tax_title'        => 'nullable|string|max:40',
            'invoice_tax_value'        => 'nullable|string|max:60',
            'receipt_tax_title'        => 'nullable|string|max:40',
            'receipt_tax_value'        => 'nullable|string|max:60',
            'return_title'             => 'nullable|string|max:60',
            'return_paper_size'        => 'nullable|in:' . implode(',', array_keys(self::POS_SIZES)),
            'return_custom_width'      => 'nullable|numeric|min:40|max:400',
            'return_custom_height'     => 'nullable|numeric|min:50|max:1200',
            'return_font_size'         => 'nullable|numeric|min:8|max:20',
            'return_logo_height'       => 'nullable|numeric|min:10|max:120',
            'return_tax_title'         => 'nullable|string|max:40',
            'return_tax_value'         => 'nullable|string|max:60',
            'return_header_note'       => 'nullable|string|max:160',
            'return_footer_note'       => 'nullable|string|max:300',
            'return_thanks_text'       => 'nullable|string|max:120',
        ];
        foreach (self::FILE_KEYS as $key) {
            if ($request->hasFile($key)) {
                $rules[$key] = $image;
            }
        }
        foreach (self::BOOL_KEYS as $key) {
            $rules[$key] = 'nullable|in:0,1,true,false';
        }
        $validator = Validator::make($request->all(), $rules, [], [
            'invoice_custom_width' => 'paper width', 'invoice_custom_height' => 'paper height',
            'invoice_font_size' => 'font size', 'receipt_font_size' => 'font size',
            'invoice_logo_height' => 'logo height', 'receipt_logo_height' => 'logo height',
            'invoice_accent_color' => 'accent colour',
            'invoice_print_logo' => 'invoice logo', 'invoice_signature' => 'signature image', 'receipt_logo' => 'receipt logo',
            'pos_logo' => 'POS invoice logo', 'return_logo' => 'return receipt logo',
            'invoice_tax_title' => 'tax title', 'receipt_tax_title' => 'tax title', 'pos_tax_title' => 'tax title', 'return_tax_title' => 'tax title',
            'invoice_tax_value' => 'tax number', 'receipt_tax_value' => 'tax number', 'pos_tax_number' => 'tax number', 'return_tax_value' => 'tax number',
            'pos_font_size' => 'font size', 'return_font_size' => 'font size', 'pos_logo_height' => 'logo height', 'return_logo_height' => 'logo height',
            'return_custom_width' => 'paper width', 'return_custom_height' => 'paper height', 'return_title' => 'title',
        ]);
        if ($validator->fails()) {
            return $validator->errors()->first();
        }
        // Numbering formats: at least {SEQ}, only known tokens (App\Services\InvoiceNumbering).
        foreach (['invoice_number_format', 'return_number_format'] as $key) {
            if ($request->has($key) && ($error = \App\Services\InvoiceNumbering::formatError((string) $request->input($key)))) {
                return __($error);
            }
        }
        return null;
    }

    /** Values from the request on top of $current (files uploaded, removed or kept). Returns [values, replaced files]. */
    public static function merge(Request $request, array $current, string $folderPrefix = ''): array
    {
        $values = $current;
        $replaced = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (in_array($key, self::FILE_KEYS, true)) {
                if ($request->hasFile($key)) {
                    $file = $request->file($key);
                    $name = \App\Helpers\SafeUpload::imageName($file);
                    $path = MediaStorage::disk()->putFileAs($folderPrefix . $key, $file, $name);
                    $replaced[] = (string) ($current[$key] ?? '');
                    $values[$key] = $path;
                } elseif ($request->boolean('remove_' . $key)) {
                    $replaced[] = (string) ($current[$key] ?? '');
                    $values[$key] = '';
                }
                continue;
            }
            if (!$request->has($key)) {
                continue;
            }
            $value = $request->input($key);
            if (in_array($key, self::BOOL_KEYS, true)) {
                $value = in_array((string) $value, ['1', 'true'], true) ? 1 : 0;
            } else {
                $value = trim((string) $value);
            }
            $values[$key] = $value;
        }
        return [$values, array_values(array_filter($replaced))];
    }

    public static function saveAdmin(Request $request): void
    {
        [$values, $replaced] = self::merge($request, self::adminRaw());
        foreach ($values as $key => $value) {
            // Every key gets a row, POS and return receipt included (the defaults new sellers get / inherit).
            $row = Setting::firstOrNew(['variable' => $key]);
            $row->value = (string) $value;
            $row->save();
        }
        self::flush();
        if ($replaced) {
            MediaUsageService::deleteReplaced($replaced, array_values(array_intersect_key($values, array_flip(self::FILE_KEYS))));
        }
    }

    public static function saveSeller(int $sellerId, Request $request): void
    {
        [$values, $replaced] = self::merge($request, self::sellerRaw($sellerId), 'sellers/' . $sellerId . '/');
        self::writeSeller($sellerId, $values);
        if ($replaced) {
            MediaUsageService::deleteReplaced($replaced, array_values(array_intersect_key($values, array_flip(self::FILE_KEYS))));
        }
    }

    /**
     * Give a seller the current admin values. Without $overwrite a seller that already has an own copy is left alone
     * (seller creation, migration); with it the copy is replaced ("Reset to admin defaults").
     */
    public static function copyAdminDefaultsToSeller(int $sellerId, bool $overwrite = false): bool
    {
        if ($sellerId <= 0 || !Schema::hasTable(self::TABLE) || !Schema::hasTable('settings')) {
            return false;
        }
        $exists = DB::table(self::TABLE)->where('seller_id', $sellerId)->exists();
        if ($exists && !$overwrite) {
            return false;
        }
        $old = $exists ? (self::sellerStored($sellerId) ?? []) : [];
        $admin = self::adminRaw();
        self::writeSeller($sellerId, $admin);
        if ($overwrite) {
            $oldFiles = array_values(array_filter(array_intersect_key($old, array_flip(self::FILE_KEYS))));
            if ($oldFiles) {
                MediaUsageService::deleteReplaced($oldFiles, array_values(array_intersect_key($admin, array_flip(self::FILE_KEYS))));
            }
        }
        return true;
    }

    private static function writeSeller(int $sellerId, array $values): void
    {
        $values = array_intersect_key($values, self::DEFAULTS);
        $json = json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $now = now();
        if (DB::table(self::TABLE)->where('seller_id', $sellerId)->exists()) {
            DB::table(self::TABLE)->where('seller_id', $sellerId)->update(['settings' => $json, 'updated_at' => $now]);
        } else {
            DB::table(self::TABLE)->insert(['seller_id' => $sellerId, 'settings' => $json, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    // ----- API payload ---------------------------------------------------------------------------------------------

    /** What the settings pages load: values, image URLs, paper options and the admin values (for "differs" hints). */
    public static function payload(array $raw, ?int $sellerId = null): array
    {
        $urls = [];
        foreach (self::FILE_KEYS as $key) {
            $path = (string) ($raw[$key] ?? '');
            $urls[$key] = $path !== '' ? MediaStorage::url($path) : '';
        }
        $sizes = fn (array $list) => collect($list)->map(fn ($p, $k) => ['value' => $k, 'label' => $p['label']])->values()->all();
        $fallback = self::fallbackLogo($sellerId);
        $fallbackUrl = self::screenUrl($fallback);

        $out = [
            'settings'          => $raw,
            'urls'              => $urls,
            'fallback_logo_url' => $fallbackUrl,
            'invoice_sizes'     => $sizes(self::INVOICE_SIZES),
            'receipt_sizes'     => $sizes(self::RECEIPT_SIZES),
            'pos_sizes'         => $sizes(self::POS_SIZES),
            'defaults'          => self::DEFAULTS,
            'store_color'       => preg_match('/^#[0-9a-fA-F]{6}$/', (string) Setting::get_value('light_seed_primary')) ? Setting::get_value('light_seed_primary') : '#37a279',
        ];
        if ($sellerId) {
            $out['seller_id'] = $sellerId;
            $out['has_own_copy'] = self::sellerStored($sellerId) !== null;
            $out['admin_settings'] = self::adminRaw();
        }
        return $out;
    }

    // ----- preview -------------------------------------------------------------------------------------------------

    /**
     * Config for the settings preview: the values currently in the form (saved or not) on top of the saved ones, with
     * freshly picked images read from the upload and "remove" honoured.
     */
    public static function previewConfig(Request $request, array $saved, ?int $sellerId = null): array
    {
        $raw = $saved;
        foreach (self::DEFAULTS as $key => $default) {
            if (!in_array($key, self::FILE_KEYS, true) && $request->has($key)) {
                $raw[$key] = $request->input($key);
            }
        }
        $files = [];
        foreach (self::FILE_KEYS as $key) {
            if ($request->hasFile($key) && $request->file($key)->isValid()) {
                $files[$key] = $request->file($key)->getRealPath();
            } elseif ($request->boolean('remove_' . $key)) {
                $files[$key] = '';
            }
        }
        return self::normalize($raw, $files, $sellerId);
    }

    /**
     * A made-up order in the shape of CommonHelper::getOrderDetails(), so the preview works on a shop without orders
     * and never puts a real customer's address on screen.
     */
    public static function sampleData(?int $sellerId = null): array
    {
        $seller = $sellerId ? Seller::withoutGlobalScopes()->find($sellerId) : null;
        $item = function (int $id, string $name, string $unit, int $qty, float $price, float $paid, float $rate) {
            $tax = round($paid * $rate / 100, 2);
            $half = round($tax / 2, 2);
            return (object) [
                'id' => $id, 'product_name' => $name, 'variant_name' => $unit, 'quantity' => $qty,
                'price' => round($price + $price * $rate / 100, 2), 'discounted_price' => round($paid + $tax, 2),
                'tax_amount' => $tax, 'tax_percentage' => $rate,
                'tax_breakdown' => $rate > 0 ? [
                    ['name' => 'CGST', 'amount' => $half, 'percentage' => $rate / 2],
                    ['name' => 'SGST', 'amount' => round($tax - $half, 2), 'percentage' => $rate / 2],
                ] : [],
                'sub_total' => round(($paid + $tax) * $qty, 2), 'addon_price' => 0, 'selected_addons' => collect(),
                'active_status' => 3, 'seller_id' => $seller->id ?? 0,
            ];
        };
        $items = collect([
            $item(1, 'Sample Product One', '500 g', 2, 120, 110, 5),
            $item(2, 'Sample Product Two', '1 kg', 1, 260, 240, 12),
            $item(3, 'Sample Product Three', '1 pc', 3, 40, 40, 0),
        ]);
        $itemsTotal = (float) $items->sum('sub_total');
        $delivery = 30.0;
        $promo = 20.0;
        $final = round($itemsTotal + $delivery - $promo, 2);

        $order = (object) [
            'id' => 0, 'order_id' => 1001, 'orders_created_at' => now()->format('d-m-Y h:i A'),
            'payment_method' => 'COD', 'order_type' => 'doorstep',
            'user_name' => 'Sample Customer', 'user_email' => 'customer@example.com',
            // Dummy business details (never a real customer's) so the preview shows the "Bill to" company lines.
            'business_legal_name' => 'Sample Traders Pvt Ltd', 'business_tax_id' => 'SAMPLE-TAX-0001',
            'order_address' => '221B Example Street, Sample Area, Sample City - 400001',
            'order_mobile' => '9000000000', 'alternate_mobile' => '',
            'pickup_address' => [],
            'store_name' => $seller ? ($seller->getAttributeValue('store_name') ?: 'Sample Store') : 'Sample Store',
            'seller_name' => $seller ? ($seller->getAttributeValue('name') ?: 'Sample Seller') : 'Sample Seller',
            'seller_email' => $seller->email ?? 'seller@example.com', 'seller_mobile' => $seller->mobile ?? '9000000001',
            'delivery_boy_name' => 'Sample Rider', 'delivery_boy_mobile' => '9000000002',
            'delivery_time' => 'Today 10:00 AM - 12:00 PM', 'courier_name' => null, 'tracking_number' => null,
            'remaining_total' => $itemsTotal, 'total' => $itemsTotal, 'delivery_charge' => $delivery,
            'additional_charges' => [], 'discount' => 0, 'promo_code' => 'SAVE20', 'promo_discount' => $promo,
            'wallet_balance' => 0, 'remaining_final' => $final, 'final_total' => $final,
            'order_note' => 'Please call before delivery.',
        ];
        return ['order' => $order, 'order_items' => $items, 'is_sample' => true];
    }

    /** The preview for the settings page: screen HTML (mode=html) or the real PDF. */
    /** $extra: values added to the sample data (e.g. unsaved business label / tax heading typed on the settings page). */
    public static function preview(string $doc, array $config, ?int $sellerId = null, string $mode = 'html', array $extra = [])
    {
        if ($doc === 'pos' || $doc === 'return') {
            $html = $doc === 'pos'
                ? self::posInvoiceHtml(self::samplePosData(), $config['pos'], $sellerId)
                : self::posReturnInvoiceHtml(self::samplePosReturnData(), $config['return'], $sellerId);
            if ($mode === 'pdf') {
                // POS invoice and return receipt are printed from the browser: "PDF" preview returns the print page itself.
                return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
            }
            return ['html' => $html, 'width_mm' => (float) $config[$doc]['width'], 'size' => $doc . '_' . $config[$doc]['size']];
        }
        $data = array_merge(self::sampleData($sellerId), $extra);
        if ($doc === 'receipt') {
            $data['receipt_meta'] = ['partial' => false, 'collect' => $data['order']->remaining_final];
            if ($mode === 'pdf') {
                $mpdf = \App\Helpers\CommonHelper::deliveryReceiptMpdf($data, $config['receipt']);
                return response($mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="Delivery-Receipt-Preview.pdf"',
                ]);
            }
            $html = \App\Helpers\CommonHelper::deliveryReceiptDocumentHtml($data, $config['receipt']);
            $size = $config['receipt']['size'];
            $sizes = self::RECEIPT_SIZES;
            $cfg = [];
        } else {
            if ($mode === 'pdf') {
                $mpdf = \App\Helpers\CommonHelper::invoiceMpdf($data, $config['invoice']);
                return response($mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="Invoice-Preview.pdf"',
                ]);
            }
            $html = \App\Helpers\CommonHelper::invoiceDocumentHtml($data, $config['invoice']);
            $size = $config['invoice']['size'];
            $sizes = self::INVOICE_SIZES;
            $cfg = $config['invoice'];
        }
        $width = self::paperWidthMm($sizes, $size, $cfg);
        $margin = (float) ($sizes[$size]['margin'] ?? 10);
        return [
            'html' => self::screenSheet(self::imagesForScreen($html), $width, $margin),
            'width_mm' => $width,
            'size' => $size,
        ];
    }

    public static function paperWidthMm(array $sizes, string $size, array $cfg = []): float
    {
        if ($size === 'custom') {
            return (float) ($cfg['custom_width'] ?? 80);
        }
        $format = $sizes[$size]['format'] ?? 'A4';
        if (is_array($format)) {
            return (float) $format[0];
        }
        return match (strtolower((string) $format)) {
            'a5' => 148.0,
            'letter' => 215.9,
            default => 210.0,
        };
    }

    /** Lay the print template out on a sheet as wide as the paper; the barcode tag becomes a placeholder box. */
    private static function screenSheet(string $html, float $widthMm, float $marginMm): string
    {
        $html = preg_replace('#<barcode[^>]*code="([^"]*)"[^>]*/?>#i',
            '<div style="display:inline-block;padding:6px 14px;border:1px dashed #888;font-family:monospace;letter-spacing:2px;">||| $1 |||</div>', $html);
        $style = '<style>html,body{margin:0;background:#fff;}body{box-sizing:border-box;width:' . $widthMm . 'mm;padding:' . $marginMm
            . 'mm;overflow-x:hidden;overflow-wrap:anywhere;}img{max-width:100%;}</style>';
        return str_contains($html, '</head>') ? str_replace('</head>', $style . '</head>', $html) : $style . $html;
    }

    /** Image paths on disk (what mPDF reads) become URLs, or data URIs for a temporary upload. */
    private static function imagesForScreen(string $html): string
    {
        return preg_replace_callback('#(src=")([^"]+)(")#', fn ($m) => $m[1] . self::screenUrl($m[2]) . $m[3], $html);
    }

    /** Browser URL for an image source the templates use (disk path → public URL, temp upload → data URI). */
    public static function screenUrl(?string $src): string
    {
        $src = (string) $src;
        if ($src === '' || preg_match('#^(https?:|data:)#i', $src) || !is_file($src)) {
            return $src;
        }
        $storageRoot = rtrim(MediaStorage::local()->path(''), '/\\') . DIRECTORY_SEPARATOR;
        $publicRoot = rtrim(public_path(), '/\\') . DIRECTORY_SEPARATOR;
        if (str_starts_with($src, $storageRoot)) {
            return MediaStorage::localUrl(substr($src, strlen($storageRoot)));
        }
        if (str_starts_with($src, $publicRoot)) {
            return asset(substr($src, strlen($publicRoot)));
        }
        $mime = @mime_content_type($src) ?: 'image/png';
        return 'data:' . $mime . ';base64,' . base64_encode((string) @file_get_contents($src));
    }

    // ----- POS invoice ---------------------------------------------------------------------------------------------

    /** POS print config of a POS order's seller (pos_orders.store_id). */
    public static function posConfigForSeller(int $sellerId): array
    {
        return self::forSeller($sellerId)['pos'];
    }

    /**
     * Seller details printed on the POS invoice / return receipt: store name, address, phone, email and the tax line
     * (title: the setting, else the seller's tax name, else GSTIN; number: the setting, else the seller's tax number).
     */
    public static function posSellerInfo(?int $sellerId, array $cfg): array
    {
        $seller = $sellerId ? Seller::withoutGlobalScopes()->withTrashed()->find($sellerId) : null;
        $address = $seller ? trim((string) ($seller->formatted_address ?: $seller->street)) : '';
        $tax = ($cfg['tax_number'] ?? '') !== '' ? $cfg['tax_number'] : (string) ($seller ? ($seller->tax_number ?? '') : '');
        $taxLabel = trim((string) ($cfg['tax_title'] ?? ''));
        if ($taxLabel === '') {
            $taxLabel = $seller ? trim((string) ($seller->tax_name ?? '')) : '';
        }
        return [
            'store_name' => $seller ? ($seller->getAttributeValue('store_name') ?: $seller->getAttributeValue('name')) : (Setting::get_value('app_name') ?: 'eMarket'),
            'address' => $address,
            'mobile' => $seller->mobile ?? '',
            'email' => $seller->email ?? '',
            'tax_number' => $tax,
            'tax_label' => $taxLabel !== '' ? $taxLabel : 'GSTIN',
        ];
    }

    /** The POS invoice page (also the settings preview). $data: order, order_items, additional_charges. */
    public static function posInvoiceHtml(array $data, array $cfg, ?int $sellerId): string
    {
        $data['pos_cfg'] = $cfg;
        $data['pos_seller'] = self::posSellerInfo($sellerId, $cfg);
        $data['pos_logo_url'] = !empty($cfg['show_logo']) ? self::screenUrl($cfg['logo'] ?? '') : '';
        $data['pos_barcode_svg'] = !empty($cfg['show_barcode']) ? self::barcodeSvg(str_pad((string) ($data['order']->id ?? 0), 6, '0', STR_PAD_LEFT)) : '';
        $data['additional_charges'] = $data['additional_charges'] ?? collect();
        \App\Helpers\CommonHelper::documentLocale();
        return view('pos_invoice', $data)->render();
    }

    /**
     * The POS return / refund receipt page (also the settings preview). $ret: SellerPosOperationsController::returnData
     * plus optional customer_name / customer_mobile.
     */
    public static function posReturnInvoiceHtml(array $ret, array $cfg, ?int $sellerId): string
    {
        \App\Helpers\CommonHelper::documentLocale();
        // Return invoice number (Invoice settings > Return numbering): stored per return, a preview for the sample.
        $numbering = $cfg['numbering'] ?? [];
        if (!empty($numbering['enabled'])) {
            $ret['invoice_number'] = !empty($ret['is_sample'])
                ? \App\Services\InvoiceNumbering::preview('return', $numbering, $sellerId)
                : \App\Services\InvoiceNumbering::assign('return', (int) ($ret['id'] ?? 0), $numbering, \Carbon\Carbon::parse($ret['created_at'] ?? now()), $sellerId);
        }
        return view('pos_return_invoice', [
            'ret' => $ret,
            'pos_cfg' => $cfg,
            'pos_seller' => self::posSellerInfo($sellerId, $cfg),
            'pos_logo_url' => !empty($cfg['show_logo']) ? self::screenUrl($cfg['logo'] ?? '') : '',
            'pos_barcode_svg' => !empty($cfg['show_barcode']) ? self::barcodeSvg((string) ($ret['return_number'] ?? '')) : '',
        ])->render();
    }

    /** A made-up POS return for the settings preview. */
    public static function samplePosReturnData(): array
    {
        return [
            'is_sample' => true,
            'id' => 1, 'return_number' => 'RET' . now()->format('YmdHis') . '01', 'pos_order_id' => 1001,
            'order_created_at' => now()->subHours(2), 'created_at' => now(), 'refund_amount' => 130.0,
            'refund_method' => 'cash', 'reason' => 'Damaged pack', 'restocked' => true,
            'processed_by' => ['id' => 0, 'name' => 'Sample Cashier'],
            'customer_name' => 'Sample Customer', 'customer_mobile' => '9000000000',
            'items' => [
                ['product_name' => 'Sample Product One', 'variant_name' => '500 g', 'addon_names' => [], 'quantity' => 1, 'unit_refund' => 55.0, 'total_refund' => 55.0],
                ['product_name' => 'Sample Product Three', 'variant_name' => '1 pc', 'addon_names' => [], 'quantity' => 3, 'unit_refund' => 25.0, 'total_refund' => 75.0],
            ],
        ];
    }

    /** Code 128 barcode as inline SVG (bars from mPDF's encoder, no extra package). */
    public static function barcodeSvg(string $code, int $height = 34): string
    {
        try {
            $bars = (new \Mpdf\Barcode())->getBarcodeArray($code, 'C128B');
        } catch (\Throwable $e) {
            return '';
        }
        if (empty($bars['bcode'])) {
            return '';
        }
        $x = 0;
        $rects = '';
        foreach ($bars['bcode'] as $bar) {
            $w = (float) $bar['w'];
            if (!empty($bar['t'])) {
                $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="' . $height . '"/>';
            }
            $x += $w;
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $x . ' ' . $height . '" preserveAspectRatio="none" '
            . 'style="width:100%;max-width:' . ($x * 2) . 'px;height:' . $height . 'px" role="img" aria-label="' . e($code) . '">'
            . '<g fill="#000">' . $rects . '</g></svg>';
    }

    /** A made-up POS sale for the settings preview. */
    public static function samplePosData(): array
    {
        // Dummy lines with 5% GST inside the price (CGST 2.5% + SGST 2.5%), so the preview shows the tax summary.
        $item = function ($id, $name, $unit, $qty, $price, $addons = []) {
            $total = round($qty * $price, 2);
            $tax = round($total * 5 / 105, 2);
            $half = round($tax / 2, 2);
            return (object) [
                'id' => $id, 'product_name' => $name, 'variant_name' => $unit, 'quantity' => $qty, 'unit_price' => $price,
                'addon_price' => 0, 'addon_names' => $addons, 'total_price' => $total,
                'tax_included' => 1, 'tax_title' => 'GST', 'tax_percentage' => 5, 'tax_amount' => $tax,
                'tax_breakdown' => json_encode([
                    ['name' => 'CGST', 'percentage' => 2.5, 'amount' => $half],
                    ['name' => 'SGST', 'percentage' => 2.5, 'amount' => round($tax - $half, 2)],
                ]),
            ];
        };
        $items = collect([
            $item(1, 'Sample Product One', '500 g', 2, 55.0),
            $item(2, 'Sample Product Two', '1 kg', 1, 120.0, ['Gift wrap']),
            $item(3, 'Sample Product Three', '1 pc', 3, 20.0),
        ]);
        $sub = (float) $items->sum('total_price');
        $order = (object) [
            'id' => 1001, 'created_at' => now(), 'payment_method' => 'cash',
            'discount_amount' => 10.0, 'discount_percentage' => 0, 'total_amount' => round($sub - 10 + 5, 2),
            'user_name' => 'Sample Customer', 'user_email' => 'customer@example.com', 'mobile' => '9000000000',
        ];
        return [
            'order' => $order,
            'order_items' => $items,
            'additional_charges' => collect([(object) ['charge_name' => 'Carry bag', 'amount' => 5.0]]),
        ];
    }

    // ----- helpers -------------------------------------------------------------------------------------------------

    /** Text keys that may be saved blank on purpose (e.g. no footer note). */
    private static function allowsEmpty(string $key): bool
    {
        return in_array($key, [
            'invoice_header_note', 'invoice_footer_note', 'invoice_thanks_text', 'invoice_signature_label', 'invoice_accent_color',
            'receipt_signature_label', 'receipt_footer_note',
            'pos_tax_number', 'pos_tax_title', 'pos_header_note', 'pos_footer_note', 'pos_thanks_text',
            'invoice_tax_title', 'invoice_tax_value', 'receipt_tax_title', 'receipt_tax_value',
            'return_tax_title', 'return_tax_value', 'return_header_note', 'return_footer_note', 'return_thanks_text',
        ], true) || in_array($key, self::FILE_KEYS, true);
    }

    private static ?array $adminRows = null;

    private static function adminHasRow(string $key): bool
    {
        if (self::$adminRows === null) {
            self::$adminRows = Schema::hasTable('settings')
                ? array_flip(DB::table('settings')->whereIn('variable', array_keys(self::DEFAULTS))->pluck('variable')->all())
                : [];
        }
        return isset(self::$adminRows[$key]);
    }

    /**
     * POS invoice and POS return receipt keys. They have admin values once the admin saves them (Invoice & Receipt
     * settings), but are not seeded as rows: without a row the built-in default applies, and a return receipt key
     * keeps following its POS invoice key (RETURN_FROM_POS).
     */
    public static function isPosKey(string $key): bool
    {
        return str_starts_with($key, 'pos_') || str_starts_with($key, 'return_');
    }

    /** Keys seeded as admin rows in `settings` (everything except the POS invoice / return receipt keys). */
    public static function adminKeys(): array
    {
        return array_values(array_filter(array_keys(self::DEFAULTS), fn ($k) => !self::isPosKey($k)));
    }

    /** Forget cached lookups (after a save in the same request). */
    public static function flush(): void
    {
        self::$adminRows = null;
    }
}
