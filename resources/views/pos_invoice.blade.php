@php
    /*
     * POS invoice (seller Point of Sale), printed from the browser on a roll of $pos_cfg['width'] mm (58 / 80 / 112 /
     * 152). Look and lines come from the POS invoice settings of the order's seller (Invoice & Receipt settings, POS
     * Invoice tab; see App\Services\InvoiceSettingsService). Used by the signed POS invoice page, the seller's thermal
     * preview and the settings preview.
     */
    $cfg = $pos_cfg ?? \App\Services\InvoiceSettingsService::forAdmin()['pos'];
    $seller = $pos_seller ?? \App\Services\InvoiceSettingsService::posSellerInfo(null, $cfg);
    $logoUrl = $pos_logo_url ?? '';
    $barcode = $pos_barcode_svg ?? '';
    $currency = \App\Models\Setting::get_value('currency') ?: '$';
    $money = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
    $width = (int) $cfg['width'];
    $narrow = $width <= 58;
    $fs = (float) $cfg['font_size'] - ($narrow ? 1 : 0);
    $full = $cfg['item_detail'] === 'full';
    $items = collect($order_items ?? []);
    $charges = collect($additional_charges ?? []);
    $subTotal = (float) $items->sum('total_price');
    // Bill discount as the sale works it out (App\Services\PosMoney::discount): amount + percentage, at most the subtotal.
    $billDiscount = \App\Services\PosMoney::discount($subTotal, $order->discount_amount ?? 0, $order->discount_percentage ?? 0);
    // Tax (migration step 27): added to the bill, or already inside "tax included" prices; older bills have none.
    $taxAdded = (float) $items->filter(fn ($i) => empty($i->tax_included))->sum(fn ($i) => (float) ($i->tax_amount ?? 0));
    $taxIncluded = (float) $items->filter(fn ($i) => !empty($i->tax_included))->sum(fn ($i) => (float) ($i->tax_amount ?? 0));
    $taxTitles = $items->filter(fn ($i) => (float) ($i->tax_amount ?? 0) > 0)
        ->map(fn ($i) => trim(($i->tax_title ?? '') . ' ' . rtrim(rtrim(number_format((float) ($i->tax_percentage ?? 0), 2), '0'), '.') . '%'))
        ->unique()->values()->implode(', ');
    // Tax summary: one row per tax part and rate (CGST 2.5%, SGST 2.5% ...) with its taxable value and tax.
    // Taxable value = the line after its share of the bill discount, without the tax inside "tax included" prices.
    $discRatio = $subTotal > 0 ? ($subTotal - $billDiscount) / $subTotal : 1;
    $pctText = fn ($p) => rtrim(rtrim(number_format((float) $p, 2), '0'), '.') . '%';
    $taxRows = [];
    foreach ($items as $i) {
        $lineTax = (float) ($i->tax_amount ?? 0);
        if ($lineTax <= 0) {
            continue;
        }
        $net = (float) $i->total_price * $discRatio;
        $taxable = !empty($i->tax_included) ? $net - $lineTax : $net;
        $parts = json_decode($i->tax_breakdown ?? '', true) ?: [];
        if (!$parts) {
            $parts = [['name' => (string) ($i->tax_title ?: __('tax')), 'percentage' => (float) $i->tax_percentage, 'amount' => $lineTax]];
        }
        foreach ($parts as $p) {
            $key = $p['name'] . '|' . $p['percentage'];
            $taxRows[$key] = $taxRows[$key] ?? ['name' => $p['name'], 'percentage' => (float) $p['percentage'], 'taxable' => 0.0, 'amount' => 0.0, 'lines' => []];
            $taxRows[$key]['amount'] += (float) $p['amount'];
            $taxRows[$key]['lines'][$i->id] = $taxable;
        }
    }
    foreach ($taxRows as &$row) {
        $row['taxable'] = array_sum($row['lines']);
    }
    unset($row);
    $date = \Carbon\Carbon::parse($order->created_at ?? now())->format('d-m-Y h:i A');

    // Direction from the document language: the browser mirrors the page for RTL; a value without Arabic / Hebrew
    // letters (amounts, phones, invoice numbers, Latin names) stays left-to-right in its own span.
    $lang = app()->getLocale();
    $rtl = \App\Helpers\CommonHelper::isRtlLocale($lang);
    $ltr = fn ($v) => ($rtl && !preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', (string) $v)) ? '<span dir="ltr">' . e($v) . '</span>' : e($v);
@endphp
<!DOCTYPE html>
<html dir="{{ $rtl ? 'rtl' : 'ltr' }}" lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('pos_invoice') }} #{{ $order->id }} - {{ $seller['store_name'] }}</title>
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
        @if(!empty($cfg['show_tax_number']) && $seller['tax_number'] !== '')<div class="small">{{ $seller['tax_label'] }}: {!! $ltr($seller['tax_number']) !!}</div>@endif
        @if($cfg['header_note'] !== '')<div class="small" style="margin-top: 3px;">{!! $ltr($cfg['header_note']) !!}</div>@endif
    </div>
    <div class="rule"></div>
    <table>
        <tr><td>{{ __('invoice_no') }}</td><td class="r b">{!! $ltr('#' . $order->id) !!}</td></tr>
        <tr><td>{{ __('date') }}</td><td class="r">{!! $ltr($date) !!}</td></tr>
        <tr><td>{{ __('payment') }}</td><td class="r">{!! $ltr(strtoupper((string) $order->payment_method)) !!}</td></tr>
        @if(!empty($cfg['show_customer']))
            <tr><td>{{ __('customer') }}</td><td class="r">{!! $ltr($order->user_name ?? __('cash_sale')) !!}</td></tr>
            @if(!empty($order->mobile))<tr><td>{{ __('mobile') }}</td><td class="r">{!! $ltr($order->mobile) !!}</td></tr>@endif
        @endif
        {{-- Company invoice: the bill's own copy, printed only when the cashier switched it on. --}}
        @if(!empty($order->business_legal_name))
            <tr><td>{{ __('company') }}</td><td class="r">{!! $ltr($order->business_legal_name) !!}</td></tr>
        @endif
        @if(!empty($order->business_tax_id))
            <tr><td>{{ \App\Services\BusinessDetailsService::taxIdLabel() }}</td><td class="r">{!! $ltr($order->business_tax_id) !!}</td></tr>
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
                @php $rate = (float) $item->unit_price + (float) ($item->addon_price ?? 0); @endphp
                <tr>
                    <td>
                        {!! $ltr($item->product_name) !!}
                        @if($full)
                            @if(!empty($item->variant_name))<div class="small muted">{!! $ltr($item->variant_name) !!}</div>@endif
                            @if(!empty($item->addon_names))<div class="small muted">+ {!! $ltr(implode(', ', (array) $item->addon_names)) !!}</div>@endif
                            @if($narrow)<div class="small muted">{!! $ltr('@ ' . number_format($rate, 2)) !!}</div>@endif
                        @endif
                    </td>
                    @if($full && !$narrow)<td class="r">{{ number_format($rate, 2) }}</td>@endif
                    <td class="r">{{ (float) $item->quantity }}</td>
                    <td class="r">{{ number_format((float) $item->total_price, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="rule"></div>
    <table>
        <tr><td>{{ __('total_qty') }}</td><td class="r">{{ (float) $items->sum('quantity') }}</td></tr>
        <tr><td>{{ __('subtotal') }}</td><td class="r">{!! $ltr($money($subTotal)) !!}</td></tr>
        @if($billDiscount > 0)
            <tr><td>{{ __('discount') }} @if((float) ($order->discount_percentage ?? 0) > 0)({!! $ltr((float) $order->discount_percentage . '%') !!})@endif</td><td class="r">{!! $ltr('- ' . $money($billDiscount)) !!}</td></tr>
        @endif
        @if($taxAdded > 0)
            <tr><td>{{ __('tax') }}@if($taxTitles !== '') <span class="small">({!! $ltr($taxTitles) !!})</span>@endif</td><td class="r">{!! $ltr($money($taxAdded)) !!}</td></tr>
        @endif
        @foreach($charges as $charge)
            <tr><td>{!! $ltr($charge->charge_name) !!}</td><td class="r">{!! $ltr($money($charge->amount)) !!}</td></tr>
        @endforeach
        <tr class="grand"><td>{{ mb_strtoupper(__('total')) }}</td><td class="r">{!! $ltr($money($order->total_amount)) !!}</td></tr>
        @if($taxIncluded > 0)
            <tr><td class="small">{{ __('pos_tax_included') }}@if($taxAdded <= 0 && $taxTitles !== '') ({!! $ltr($taxTitles) !!})@endif</td><td class="r small">{!! $ltr($money($taxIncluded)) !!}</td></tr>
        @endif
    </table>
    {{-- Older settings without the switch print it (default on). --}}
    @if(($cfg['show_tax_summary'] ?? true) && count($taxRows))
        <div class="rule"></div>
        <div class="b small">{{ __('pos_tax_summary') }}</div>
        <table class="small">
            <thead>
                <tr>
                    <th>{{ __('tax') }}</th>
                    <th class="r">{{ __('pos_taxable_value') }}</th>
                    <th class="r">{{ __('amt') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($taxRows as $row)
                    <tr>
                        <td>{!! $ltr($row['name'] . ' ' . $pctText($row['percentage'])) !!}</td>
                        <td class="r">{{ number_format($row['taxable'], 2) }}</td>
                        <td class="r">{{ number_format($row['amount'], 2) }}</td>
                    </tr>
                @endforeach
                <tr class="b">
                    <td>{{ __('pos_total_tax') }}</td>
                    <td></td>
                    <td class="r">{{ number_format(array_sum(array_column($taxRows, 'amount')), 2) }}</td>
                </tr>
            </tbody>
        </table>
    @endif
    <div class="rule"></div>
    @if($cfg['footer_note'] !== '')<div class="c small">{!! $ltr($cfg['footer_note']) !!}</div>@endif
    @if(!empty($cfg['show_thanks']) && $cfg['thanks_text'] !== '')<div class="c b" style="margin-top: 4px;">{!! $ltr($cfg['thanks_text']) !!}</div>@endif
    @if($barcode)
        <div class="barcode">{!! $barcode !!}<div class="small">{!! $ltr('#' . $order->id) !!}</div></div>
    @endif
</body>
</html>
