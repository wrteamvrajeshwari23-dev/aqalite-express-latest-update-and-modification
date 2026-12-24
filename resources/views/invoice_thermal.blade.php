@php
    // Customer business details: the order's own copy only (never the profile), so an issued invoice never changes.
    $bizName = trim((string) ($order->business_legal_name ?? ''));
    $bizTaxId = trim((string) ($order->business_tax_id ?? ''));
    $bizLabel = isset($biz_label_preview) ? ($biz_label_preview !== '' ? $biz_label_preview : 'GSTIN') : \App\Services\BusinessDetailsService::taxIdLabel();
    $taxHead = isset($tax_head_preview) ? ($tax_head_preview !== '' ? $tax_head_preview : __('tax')) : \App\Services\BusinessDetailsService::taxColumnLabel();
@endphp
@php
    /*
     * Order invoice for a narrow roll (80 mm, 58 mm or custom paper under 100 mm wide): one column, item lines as
     * "qty x price = amount", totals underneath. Same settings as the wide invoice (invoiceMpdf.blade.php).
     */
    $cfg = $invoice_cfg ?? \App\Services\InvoiceSettingsService::forAdmin()['invoice'];
    $tiny = ($size ?? '') === 'thermal_58' || ($cfg['size'] === 'custom' && (float) $cfg['custom_width'] < 65);

    $appName = \App\Models\Setting::get_value('app_name') ?: 'eMarket';
    $supportNumber = \App\Models\Setting::get_value('support_number') ?: '';
    $currency = \App\Models\Setting::get_value('currency') ?: '$';

    $accent = $cfg['accent'];
    $base = (float) $cfg['font_size'];
    if ($tiny) { $base = max(6, $base - 2); }
    $fs = fn ($m) => round($base * $m, 2);
    $weight = !empty($cfg['bold_text']) ? 'bold' : 'normal';
    $money = fn ($v) => number_format((float) $v, 2);

    // Direction from the document language (see invoiceMpdf.blade.php): RTL mirrors the label / value columns; a value
    // without Arabic / Hebrew letters (amounts, phones, order numbers, Latin names) stays left-to-right.
    $lang = app()->getLocale();
    $rtl = \App\Helpers\CommonHelper::isRtlLocale($lang);
    $dir = $rtl ? 'rtl' : 'ltr';
    $end = $rtl ? 'left' : 'right';
    $latin = fn ($v) => !preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', (string) $v);
    $ltr = fn ($v) => ($rtl && $latin($v)) ? '<span dir="ltr">' . e($v) . '</span>' : e($v);

    $charges = collect($order->additional_charges ?? [])->map(fn ($c) => [
        'title' => data_get($c, 'title') ?: data_get($c, 'name') ?: __('invoice_additional_charge'),
        'amount' => (float) data_get($c, 'amount', 0),
    ])->filter(fn ($c) => $c['amount'] != 0)->values();

    $taxRows = [];
    foreach ($order_items as $item) {
        $qty = (float) ($item->quantity ?? 0);
        $parts = is_array($item->tax_breakdown ?? null) ? $item->tax_breakdown : [];
        if ($parts) {
            foreach ($parts as $part) {
                $key = trim((string) data_get($part, 'name', $taxHead)) . ' ' . rtrim(rtrim(number_format((float) data_get($part, 'percentage', 0), 2), '0'), '.') . '%';
                $taxRows[$key] = ($taxRows[$key] ?? 0) + (float) data_get($part, 'amount', 0) * $qty;
            }
        } elseif ((float) ($item->tax_amount ?? 0) > 0) {
            $key = $taxHead . ' ' . rtrim(rtrim(number_format((float) $item->tax_percentage, 2), '0'), '.') . '%';
            $taxRows[$key] = ($taxRows[$key] ?? 0) + (float) $item->tax_amount * $qty;
        }
    }
    $isDoorstep = ($order->order_type ?? 'doorstep') === 'doorstep';
    // Tax number line ("GSTIN: ..."): under the store name for admin settings, under "Sold by" for seller settings.
    $taxLine = !empty($cfg['show_tax_number']) && ($cfg['tax_number'] ?? '') !== '';
    $taxOwner = $cfg['tax_owner'] ?? 'admin';
@endphp
<html dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('invoice') }} #{{ $order->order_id }} - {{ $appName }}</title>
    <style>
        body { font-family: sans-serif; color: #000; font-size: {{ $fs(1) }}px; font-weight: {{ $weight }}; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .c { text-align: center; }
        .r { text-align: {{ $end }}; }
        .b { font-weight: bold; }
        .brand { font-size: {{ $fs(1.35) }}px; font-weight: bold; color: {{ $accent }}; }
        .title { font-size: {{ $fs(1.2) }}px; font-weight: bold; letter-spacing: .5px; }
        .small { font-size: {{ $fs(0.85) }}px; }
        .rule { border-top: 1px dashed #000; font-size: 0; line-height: 0; margin: 4px 0; }
        td { padding: 1px 0; vertical-align: top; }
        .grand td { font-size: {{ $fs(1.2) }}px; font-weight: bold; padding-top: 3px; }
    </style>
</head>
<body dir="{{ $dir }}">
<div class="c">
    @if(!empty($cfg['show_logo']) && !empty($cfg['logo']))
        <img src="{{ $cfg['logo'] }}" height="{{ (int) min($cfg['logo_height'], $tiny ? 30 : 45) }}"><br>
    @endif
    <span class="brand">{!! $ltr($appName) !!}</span><br>
    @if($supportNumber)<span class="small">{!! $ltr($supportNumber) !!}</span><br>@endif
    @if($taxLine && $taxOwner === 'admin')<span class="small">{!! $ltr($cfg['tax_title']) !!}: {!! $ltr($cfg['tax_number']) !!}</span><br>@endif
    <span class="title">{!! $ltr($cfg['title']) !!}</span>
    @if($cfg['header_note'] !== '')<br><span class="small">{!! $ltr($cfg['header_note']) !!}</span>@endif
</div>
<div class="rule"></div>
<table>
    @if(!empty($invoice_number))<tr><td>{{ __('invoice_no') }}</td><td class="r b">{!! $ltr($invoice_number) !!}</td></tr>@endif
    <tr><td>{{ __('order_no') }}</td><td class="r b">{!! $ltr('#' . $order->order_id) !!}</td></tr>
    <tr><td>{{ __('date') }}</td><td class="r">{!! $ltr($order->orders_created_at) !!}</td></tr>
    <tr><td>{{ __('payment') }}</td><td class="r">{!! $ltr(strtoupper((string) $order->payment_method)) !!}</td></tr>
    @if($order->store_name)<tr><td>{{ __('sold_by_lower') }}</td><td class="r">{!! $ltr($order->store_name) !!}</td></tr>@endif
    @if($taxLine && $taxOwner === 'seller')<tr><td>{!! $ltr($cfg['tax_title']) !!}</td><td class="r">{!! $ltr($cfg['tax_number']) !!}</td></tr>@endif
</table>
<div class="rule"></div>
@if($bizName !== '' || $bizTaxId !== '')@if($bizName !== '')<span class="b">{!! $ltr($bizName) !!}</span><br>@endif @if($bizTaxId !== '')<span class="small">{!! $ltr($bizLabel) !!}: {!! $ltr($bizTaxId) !!}</span><br>@endif @endif
<span class="b">{!! $ltr($order->user_name ?? '') !!}</span><br>
@if($isDoorstep && !empty($order->order_address))<span class="small">{!! $ltr($order->order_address) !!}</span><br>@endif
<div class="rule"></div>
<table>
    @foreach($order_items as $item)
        @php $unit = (float) ($item->quantity ?? 0) > 0 ? (float) $item->sub_total / (float) $item->quantity : (float) $item->sub_total; @endphp
        <tr><td colspan="2" class="b"@if($rtl && $latin($item->product_name . $item->variant_name)) dir="ltr" style="text-align: right;"@endif>{{ $item->product_name }}@if($item->variant_name) <span class="small">({{ $item->variant_name }})</span>@endif</td></tr>
        @if(!empty($item->selected_addons) && count($item->selected_addons) > 0)
            <tr><td colspan="2" class="small">+ {!! $ltr(collect($item->selected_addons)->pluck('name')->implode(', ')) !!}</td></tr>
        @endif
        <tr><td class="small">{!! $ltr((float) $item->quantity . ' x ' . $money($unit)) !!}</td><td class="r">{{ $money($item->sub_total) }}</td></tr>
    @endforeach
</table>
<div class="rule"></div>
<table>
    <tr><td>{{ __('items_total') }}</td><td class="r">{{ $money($order->remaining_total) }}</td></tr>
    @if($isDoorstep && (float) $order->delivery_charge > 0)<tr><td>{{ __('delivery') }}</td><td class="r">{{ $money($order->delivery_charge) }}</td></tr>@endif
    @foreach($charges as $charge)<tr><td>{!! $ltr($charge['title']) !!}</td><td class="r">{{ $money($charge['amount']) }}</td></tr>@endforeach
    @if($order->discount > 0)<tr><td>{{ __('discount') }} ({!! $ltr((float) $order->discount . '%') !!})</td><td class="r">{!! $ltr('- ' . $money($order->remaining_total * $order->discount / 100)) !!}</td></tr>@endif
    @if((float) $order->promo_discount > 0)<tr><td>{{ __('promo') }}</td><td class="r">{!! $ltr('- ' . $money($order->promo_discount)) !!}</td></tr>@endif
    @if((float) $order->wallet_balance > 0)<tr><td>{{ __('wallet') }}</td><td class="r">{!! $ltr('- ' . $money($order->wallet_balance)) !!}</td></tr>@endif
    <tr class="grand"><td>{{ mb_strtoupper(__('total')) }} ({{ $currency }})</td><td class="r">{{ $money($order->remaining_final) }}</td></tr>
</table>
@if(!empty($cfg['show_tax_summary']) && count($taxRows))
    <div class="rule"></div>
    <table class="small">
        @foreach($taxRows as $name => $amount)<tr><td>{!! $ltr($name) !!}</td><td class="r">{{ $money($amount) }}</td></tr>@endforeach
    </table>
@endif
@if(!empty($cfg['show_signature']))
    <div style="margin-top: 10px;" class="c">
        @if(!empty($cfg['signature']))<img src="{{ $cfg['signature'] }}" height="28"><br>@else<br><br>@endif
        <div class="rule"></div><span class="small">{!! $ltr($cfg['signature_label']) !!}</span>
    </div>
@endif
<div class="rule"></div>
@if($cfg['footer_note'] !== '')<div class="c small">{!! $ltr($cfg['footer_note']) !!}</div>@endif
@if(!empty($cfg['show_thanks']) && $cfg['thanks_text'] !== '')<div class="c b" style="margin-top: 3px;">{!! $ltr($cfg['thanks_text']) !!}</div>@endif
</body>
</html>
