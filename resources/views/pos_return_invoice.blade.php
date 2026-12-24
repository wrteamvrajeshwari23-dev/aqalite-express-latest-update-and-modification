@php
    /*
     * POS return / refund receipt (seller Point of Sale), printed like the POS bill (pos_invoice.blade.php). Look and
     * lines come from the seller's POS return receipt settings (InvoiceSettingsService::normalize()['return']; keys
     * never saved follow the POS invoice settings). Opened through the signed link from
     * GET api/seller/pos/returns/invoice_link/{id} (SellerPosOperationsController::showReturnInvoice); also the
     * settings preview.
     */
    $cfg = $pos_cfg;
    $seller = $pos_seller;
    $logoUrl = $pos_logo_url ?? '';
    $barcode = $pos_barcode_svg ?? '';
    // The built-in title prints in the document language; a typed title prints as typed.
    $docTitle = (($cfg['title'] ?? '') === '' || $cfg['title'] === \App\Services\InvoiceSettingsService::DEFAULTS['return_title']) ? __('pos_return_refund') : $cfg['title'];
    $currency = \App\Models\Setting::get_value('currency') ?: '$';
    $money = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
    $width = (int) $cfg['width'];
    $narrow = $width <= 58;
    $fs = (float) $cfg['font_size'] - ($narrow ? 1 : 0);
    $full = $cfg['item_detail'] === 'full';
    $items = collect($ret['items'] ?? []);
    $date = \Carbon\Carbon::parse($ret['created_at'] ?? now())->format('d-m-Y h:i A');
    $billDate = !empty($ret['order_created_at']) ? \Carbon\Carbon::parse($ret['order_created_at'])->format('d-m-Y h:i A') : '';

    $lang = app()->getLocale();
    $rtl = \App\Helpers\CommonHelper::isRtlLocale($lang);
    $ltr = fn ($v) => ($rtl && !preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', (string) $v)) ? '<span dir="ltr">' . e($v) . '</span>' : e($v);
@endphp
<!DOCTYPE html>
<html dir="{{ $rtl ? 'rtl' : 'ltr' }}" lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $docTitle }} {{ $ret['return_number'] }} - {{ $seller['store_name'] }}</title>
    <style>
        @page { size: {{ !empty($cfg['page_size']) ? $cfg['page_size'] : $width . 'mm auto' }}; margin: 0; }
        * { box-sizing: border-box; }
        html { background: #eef0f3; }
        body { width: {{ $width }}mm; margin: 0 auto; padding: 3mm; background: #fff; color: #000;
               font-family: "Helvetica Neue", Arial, sans-serif; font-size: {{ $fs }}px; line-height: 1.35;
               font-weight: {{ !empty($cfg['bold_text']) ? 'bold' : 'normal' }}; overflow-wrap: anywhere; }
        .c { text-align: center; }
        .r { text-align: end; }
        .b { font-weight: bold; }
        .muted { color: #333; }
        .small { font-size: {{ round($fs * 0.88, 1) }}px; }
        .store { font-size: {{ round($fs * 1.3, 1) }}px; font-weight: bold; }
        .title { font-size: {{ round($fs * 1.15, 1) }}px; font-weight: bold; text-transform: uppercase; letter-spacing: .5px; }
        .rule { border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 2px 0; vertical-align: top; }
        th { font-size: {{ round($fs * 0.85, 1) }}px; text-transform: uppercase; text-align: start; border-bottom: 1px solid #000; }
        .grand td { font-size: {{ round($fs * 1.2, 1) }}px; font-weight: bold; padding-top: 4px; }
        .barcode { margin: 6px auto 0; text-align: center; }
        img.logo { max-width: 100%; object-fit: contain; }
        @media print { html { background: #fff; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="c">
        @if($logoUrl)
            <img class="logo" src="{{ $logoUrl }}" alt="" style="height: {{ min((int) $cfg['logo_height'], $narrow ? 32 : 120) }}px;"><br>
        @endif
        @if(!empty($cfg['show_store_name']))<div class="store">{!! $ltr($seller['store_name']) !!}</div>@endif
        @if(!empty($cfg['show_store_address']) && $seller['address'] !== '')<div class="small">{!! $ltr($seller['address']) !!}</div>@endif
        @if(!empty($cfg['show_store_phone']) && $seller['mobile'] !== '')<div class="small">{{ __('phone_short') }}: {!! $ltr($seller['mobile']) !!}</div>@endif
        @if(!empty($cfg['show_store_email']) && $seller['email'] !== '')<div class="small">{!! $ltr($seller['email']) !!}</div>@endif
        @if(!empty($cfg['show_tax_number']) && $seller['tax_number'] !== '')<div class="small">{!! $ltr($seller['tax_label']) !!}: {!! $ltr($seller['tax_number']) !!}</div>@endif
        @if(($cfg['header_note'] ?? '') !== '')<div class="small" style="margin-top: 3px;">{!! $ltr($cfg['header_note']) !!}</div>@endif
    </div>
    <div class="rule"></div>
    <div class="c title">{!! $ltr($docTitle) !!}</div>
    <div class="rule"></div>
    <table>
        @if(!empty($ret['invoice_number']))<tr><td>{{ __('return_invoice_no') }}</td><td class="r b">{!! $ltr($ret['invoice_number']) !!}</td></tr>@endif
        <tr><td>{{ __('pos_return_no') }}</td><td class="r b">{!! $ltr($ret['return_number']) !!}</td></tr>
        <tr><td>{{ __('date') }}</td><td class="r">{!! $ltr($date) !!}</td></tr>
        <tr><td>{{ __('pos_original_bill_no') }}</td><td class="r b">{!! $ltr('#' . $ret['pos_order_id']) !!}</td></tr>
        @if($billDate !== '')<tr><td>{{ __('pos_bill_date') }}</td><td class="r">{!! $ltr($billDate) !!}</td></tr>@endif
        @if(!empty($ret['processed_by']['name']))<tr><td>{{ __('pos_processed_by') }}</td><td class="r">{!! $ltr($ret['processed_by']['name']) !!}</td></tr>@endif
        @if(!empty($cfg['show_customer']) && !empty($ret['customer_name']))
            <tr><td>{{ __('customer') }}</td><td class="r">{!! $ltr($ret['customer_name']) !!}</td></tr>
            @if(!empty($ret['customer_mobile']))<tr><td>{{ __('mobile') }}</td><td class="r">{!! $ltr($ret['customer_mobile']) !!}</td></tr>@endif
        @endif
    </table>
    <div class="rule"></div>
    <table>
        <thead>
            <tr>
                <th>{{ __('item') }}</th>
                @if($full && !$narrow)<th class="r">{{ __('rate') }}</th>@endif
                <th class="r">{{ __('qty') }}</th>
                <th class="r">{{ __('amt') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td>
                        {!! $ltr($item['product_name']) !!}
                        @if($full)
                            @if(!empty($item['variant_name']))<div class="small muted">{!! $ltr($item['variant_name']) !!}</div>@endif
                            @if(!empty($item['addon_names']))<div class="small muted">+ {!! $ltr(implode(', ', (array) $item['addon_names'])) !!}</div>@endif
                            @if($narrow)<div class="small muted">{!! $ltr('@ ' . number_format((float) $item['unit_refund'], 2)) !!}</div>@endif
                        @endif
                    </td>
                    @if($full && !$narrow)<td class="r">{{ number_format((float) $item['unit_refund'], 2) }}</td>@endif
                    <td class="r">{{ (int) $item['quantity'] }}</td>
                    <td class="r">{{ number_format((float) $item['total_refund'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="rule"></div>
    <table>
        <tr><td>{{ __('total_qty') }}</td><td class="r">{{ (int) $items->sum('quantity') }}</td></tr>
        <tr><td>{{ __('pos_refund_method') }}</td><td class="r">{!! $ltr(strtoupper((string) $ret['refund_method'])) !!}</td></tr>
        @if(!empty($ret['reason']))<tr><td>{{ __('reason') }}</td><td class="r">{!! $ltr($ret['reason']) !!}</td></tr>@endif
        @if((float) ($ret['charges_refunded'] ?? 0) > 0)
            <tr><td>{{ __('pos_charges_refunded') }}</td><td class="r">{!! $ltr($money($ret['charges_refunded'])) !!}</td></tr>
        @endif
        <tr class="grand"><td>{{ mb_strtoupper(__('pos_refund_total')) }}</td><td class="r">{!! $ltr($money($ret['refund_amount'])) !!}</td></tr>
    </table>
    <div class="rule"></div>
    @if($cfg['footer_note'] !== '')<div class="c small">{!! $ltr($cfg['footer_note']) !!}</div>@endif
    @if(!empty($cfg['show_thanks']) && ($cfg['thanks_text'] ?? '') !== '')<div class="c b" style="margin-top: 4px;">{!! $ltr($cfg['thanks_text']) !!}</div>@endif
    @if($barcode)
        <div class="barcode">{!! $barcode !!}<div class="small">{!! $ltr($ret['return_number']) !!}</div></div>
    @endif
</body>
</html>
