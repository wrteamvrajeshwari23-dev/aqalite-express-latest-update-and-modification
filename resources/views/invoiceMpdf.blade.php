@php
    // Customer business details: the order's own copy only (never the profile), so an issued invoice never changes.
    $bizName = trim((string) ($order->business_legal_name ?? ''));
    $bizTaxId = trim((string) ($order->business_tax_id ?? ''));
    $bizLabel = isset($biz_label_preview) ? ($biz_label_preview !== '' ? $biz_label_preview : 'GSTIN') : \App\Services\BusinessDetailsService::taxIdLabel();
    $taxHead = isset($tax_head_preview) ? ($tax_head_preview !== '' ? $tax_head_preview : __('tax')) : \App\Services\BusinessDetailsService::taxColumnLabel();
@endphp
@php
    /*
     * Order invoice PDF (A4 / A5 / Letter / wide custom paper). Narrow rolls use invoice_thermal.blade.php.
     * Look and texts come from the invoice settings ($invoice_cfg): admin settings for the admin panel and the
     * customer app, the seller's own settings for the seller panel (see App\Services\InvoiceSettingsService).
     */
    $cfg = $invoice_cfg ?? \App\Services\InvoiceSettingsService::forAdmin()['invoice'];

    $appName = \App\Models\Setting::get_value('app_name') ?: 'eMarket';
    $supportEmail = \App\Models\Setting::get_value('support_email') ?: '';
    $supportNumber = \App\Models\Setting::get_value('support_number') ?: '';
    $currency = \App\Models\Setting::get_value('currency') ?: '$';

    $accent = $cfg['accent'];
    $k = ((float) $cfg['font_size']) / 11;
    $fs = fn ($px) => round($px * $k, 2);
    $weight = !empty($cfg['bold_text']) ? 'bold' : 'normal';
    $money = fn ($v) => number_format((float) $v, 2);

    // Direction from the document language: RTL mirrors the layout (mPDF reverses table columns). In an RTL document
    // a value without Arabic / Hebrew letters (amounts, phones, e-mails, order numbers, Latin names) stays left-to-right.
    // No lang attribute on <html>: mPDF would print the Latin text in the Arabic font too (autoScriptToLang marks each run).
    $lang = app()->getLocale();
    $rtl = \App\Helpers\CommonHelper::isRtlLocale($lang);
    $dir = $rtl ? 'rtl' : 'ltr';
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $ltr = fn ($v) => ($rtl && !preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', (string) $v)) ? '<span dir="ltr">' . e($v) . '</span>' : e($v);

    $charges = collect($order->additional_charges ?? [])->map(fn ($c) => [
        'title' => data_get($c, 'title') ?: data_get($c, 'name') ?: __('invoice_additional_charge'),
        'amount' => (float) data_get($c, 'amount', 0),
    ])->filter(fn ($c) => $c['amount'] != 0)->values();

    // The address text ends with "<mobile>[/<alternate>]"; those numbers print on their own line below.
    $invoiceAddress = rtrim((string) ($order->order_address ?? ''));
    $mobileTail = implode('/', array_filter([$order->order_mobile ?? '', $order->alternate_mobile ?? '']));
    foreach (array_unique([$mobileTail, (string) ($order->order_mobile ?? '')]) as $tail) {
        if ($tail !== '' && substr($invoiceAddress, -strlen($tail)) === $tail) {
            $invoiceAddress = rtrim(substr($invoiceAddress, 0, -strlen($tail)));
            break;
        }
    }

    $pickup = $order->pickup_address ?? [];
    if (is_string($pickup)) { $pickup = json_decode($pickup, true) ?? []; }
    $isDoorstep = ($order->order_type ?? 'doorstep') === 'doorstep';
    // Tax number line ("GSTIN: ..."): in the "Sold by" box for seller settings, in the "From" box for admin settings.
    $taxLine = !empty($cfg['show_tax_number']) && ($cfg['tax_number'] ?? '') !== '';
    $taxOwner = $cfg['tax_owner'] ?? 'admin';

    // Tax summary: one row per tax component and rate (CGST 2.5%, SGST 2.5% ...), else per rate.
    $taxRows = [];
    foreach ($order_items as $item) {
        $qty = (float) ($item->quantity ?? 0);
        $parts = is_array($item->tax_breakdown ?? null) ? $item->tax_breakdown : [];
        if ($parts) {
            foreach ($parts as $part) {
                $name = trim((string) data_get($part, 'name', $taxHead));
                $rate = (float) data_get($part, 'percentage', 0);
                $key = $name . '|' . $rate;
                $taxRows[$key] = ($taxRows[$key] ?? ['name' => $name, 'rate' => $rate, 'amount' => 0]);
                $taxRows[$key]['amount'] += (float) data_get($part, 'amount', 0) * $qty;
            }
        } elseif ((float) ($item->tax_amount ?? 0) > 0) {
            $rate = (float) ($item->tax_percentage ?? 0);
            $key = 'Tax|' . $rate;
            $taxRows[$key] = ($taxRows[$key] ?? ['name' => $taxHead, 'rate' => $rate, 'amount' => 0]);
            $taxRows[$key]['amount'] += (float) $item->tax_amount * $qty;
        }
    }
@endphp
<html dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('invoice_order') }} - {{ $appName }}</title>
    <style>
        body { font-family: sans-serif; color: #1f2328; font-size: {{ $fs(11) }}px; font-weight: {{ $weight }}; }
        table { border-collapse: collapse; }
        .topbar { height: 5px; background: {{ $accent }}; font-size: 0; line-height: 0; }
        .brand { font-size: {{ $fs(18) }}px; font-weight: bold; color: {{ $accent }}; }
        .doc-title { font-size: {{ $fs(18) }}px; font-weight: bold; letter-spacing: .5px; }
        .doc-sub { font-size: {{ $fs(9.5) }}px; color: #555; }
        .label { font-size: {{ $fs(8.5) }}px; font-weight: bold; color: {{ $accent }}; text-transform: uppercase; letter-spacing: .6px; }
        .muted { color: #555; }
        .card td.cell { border: 1px solid #dde1e6; padding: 8px 10px; vertical-align: top; }
        table.items th { background: {{ $accent }}; color: #fff; padding: 6px; font-size: {{ $fs(9) }}px; text-transform: uppercase; }
        table.items td { padding: 6px; border-bottom: 1px solid #e6e9ed; vertical-align: top; }
        table.items tfoot td { font-weight: bold; background: #f4f5f7; border-bottom: 0; }
        .num { text-align: {{ $end }}; }
        table.totals td { padding: 4px 6px; border-bottom: 1px solid #eceef1; }
        table.totals tr.grand td { background: {{ $accent }}; color: #fff; font-weight: bold; font-size: {{ $fs(12.5) }}px; border-bottom: 0; }
        table.tax th { background: #f4f5f7; color: #333; padding: 4px 6px; font-size: {{ $fs(8.5) }}px; text-align: {{ $start }}; border-bottom: 1px solid #dde1e6; }
        table.tax td { padding: 4px 6px; border-bottom: 1px solid #eceef1; }
        .note { font-size: {{ $fs(9) }}px; color: #555; }
        .thanks { background: {{ $accent }}; color: #fff; text-align: center; font-weight: bold; padding: 7px; font-size: {{ $fs(11) }}px; }
    </style>
</head>
<body dir="{{ $dir }}">
<div class="topbar"></div>
<table width="100%" style="margin-top: 10px;">
    <tr>
        <td width="55%" style="vertical-align: middle;">
            @if(!empty($cfg['show_logo']) && !empty($cfg['logo']))
                <img src="{{ $cfg['logo'] }}" height="{{ (int) $cfg['logo_height'] }}" style="vertical-align: middle;">
            @else
                <span class="brand">{!! $ltr($appName) !!}</span>
            @endif
        </td>
        <td width="45%" style="text-align: {{ $end }}; vertical-align: middle;">
            <div class="doc-title">{!! $ltr($cfg['title']) !!}</div>
            @if($cfg['header_note'] !== '')<div class="doc-sub">{!! $ltr($cfg['header_note']) !!}</div>@endif
        </td>
    </tr>
</table>
<br>
<table width="100%" class="card">
    <tr>
        <td width="33%" class="cell">
            <span class="label">{{ __('from') }}</span><br>
            <strong>{!! $ltr($appName) !!}</strong><br>
            @if($supportEmail)<span class="muted">{{ __('email') }}:</span> {!! $ltr($supportEmail) !!}<br>@endif
            @if($supportNumber)<span class="muted">{{ __('customer_care') }}:</span> {!! $ltr($supportNumber) !!}@endif
            @if($taxLine && $taxOwner === 'admin')<br><span class="muted">{!! $ltr($cfg['tax_title']) !!}:</span> <strong>{!! $ltr($cfg['tax_number']) !!}</strong>@endif
        </td>
        <td width="34%" class="cell">
            <span class="label">{{ $isDoorstep ? __('shipping_address') : __('customer_details') }}</span><br>
            @if($bizName !== '' || $bizTaxId !== '')@if($bizName !== '')<strong>{!! $ltr($bizName) !!}</strong><br>@endif @if($bizTaxId !== '')<span class="muted">{!! $ltr($bizLabel) !!}:</span> <strong>{!! $ltr($bizTaxId) !!}</strong><br>@endif @endif
            <strong>{!! $ltr($order->user_name ?? '') !!}</strong><br>
            @if($isDoorstep && $invoiceAddress !== ''){!! $ltr($invoiceAddress) !!}<br>@endif
            {!! $ltr(implode(' / ', array_filter([$order->order_mobile ?? '', $order->alternate_mobile ?? '']))) !!}<br>
            {!! $ltr($order->user_email ?? '') !!}
        </td>
        <td width="33%" class="cell">
            <span class="label">{{ __('invoice_details') }}</span><br>
            @if(!empty($invoice_number))<span class="muted">{{ __('invoice_no') }}:</span> <strong>{!! $ltr($invoice_number) !!}</strong><br>@endif
            <span class="muted">{{ __('order_no') }}:</span> <strong>{!! $ltr('#' . $order->order_id) !!}</strong><br>
            <span class="muted">{{ __('date') }}:</span> {!! $ltr($order->orders_created_at) !!}<br>
            <span class="muted">{{ __('payment') }}:</span> {!! $ltr(strtoupper((string) $order->payment_method)) !!}
        </td>
    </tr>
</table>
<br>
<table width="100%" class="card">
    <tr>
        <td width="50%" class="cell">
            <span class="label">{{ __('sold_by') }}</span><br>
            <strong>{!! $ltr($order->store_name) !!}</strong><br>
            @if($order->seller_name)<span class="muted">{{ __('name') }}:</span> {!! $ltr($order->seller_name) !!}<br>@endif
            @if($order->seller_email)<span class="muted">{{ __('email') }}:</span> {!! $ltr($order->seller_email) !!}<br>@endif
            @if($order->seller_mobile)<span class="muted">{{ __('mobile_no_dot') }}:</span> {!! $ltr($order->seller_mobile) !!}@endif
            @if($taxLine && $taxOwner === 'seller')<br><span class="muted">{!! $ltr($cfg['tax_title']) !!}:</span> <strong>{!! $ltr($cfg['tax_number']) !!}</strong>@endif
        </td>
        <td width="50%" class="cell">
            @if($isDoorstep)
                <span class="label">{{ __('delivery') }}</span><br>
                <span class="muted">{{ __('delivery_by') }}:</span> {!! $order->delivery_boy_name ? $ltr($order->delivery_boy_name) : e(__('not_assigned')) !!}
            @else
                <span class="label">{{ __('pickup') }}</span><br>
                <span class="muted">{{ __('pickup_store') }}:</span> {!! $ltr($order->seller_name ?? '') !!}<br>
                <span class="muted">{{ __('pickup_address') }}:</span> {!! !empty($pickup['pickup_store_address']) ? $ltr($pickup['pickup_store_address']) : e(__('not_specified')) !!}<br>
                <span class="muted">{{ __('pickup_store_timings') }}:</span>
                @if(!empty($pickup['opening_time']) && !empty($pickup['closing_time'])){!! $ltr($pickup['opening_time'] . ' - ' . $pickup['closing_time']) !!}@else{{ __('not_specified') }}@endif
            @endif
        </td>
    </tr>
</table>
<br>
<table width="100%" class="items">
    <thead>
        <tr>
            <th width="5%">#</th>
            <th width="35%" style="text-align: {{ $start }};">{{ __('product') }}</th>
            <th width="10%">{{ __('unit') }}</th>
            <th width="12%" class="num">{{ __('price') }}</th>
            <th width="15%" class="num">{{ $taxHead }} {{ $currency }} (%)</th>
            <th width="8%" class="num">{{ __('qty') }}</th>
            <th width="15%" class="num">{{ __('subtotal') }} ({{ $currency }})</th>
        </tr>
    </thead>
    <tbody>
    @php $totalTax = 0; $totalQty = 0; $totalSub = 0; @endphp
    @foreach($order_items as $index => $item)
        @php
            $base = ($item->discounted_price != 0 && $item->discounted_price != '') ? $item->discounted_price : $item->price;
            $totalTax += (float) $item->tax_amount;
            $totalQty += (float) $item->quantity;
            $totalSub += (float) $item->sub_total;
        @endphp
        <tr>
            <td style="text-align: center;">{{ $index + 1 }}</td>
            <td>
                {!! $ltr($item->product_name) !!}
                @if(!empty($item->selected_addons) && count($item->selected_addons) > 0)
                    <br><span class="note">{{ __('addons') }}: {!! $ltr(collect($item->selected_addons)->pluck('name')->implode(', ')) !!}</span>
                @endif
            </td>
            <td style="text-align: center;">{!! $ltr($item->variant_name) !!}</td>
            <td class="num">
                @if($item->addon_price > 0)
                    {!! $ltr($money($base) . ' + ' . $money($item->addon_price)) !!}
                @else
                    {{ $money($base) }}
                @endif
            </td>
            <td class="num">{!! $ltr($money($item->tax_amount) . ' (' . (float) $item->tax_percentage . '%)') !!}</td>
            <td class="num">{{ (float) $item->quantity }}</td>
            <td class="num">{{ $money($item->sub_total) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="4" style="text-align: center;">{{ __('total') }}</td>
            <td class="num">{{ $money($totalTax) }}</td>
            <td class="num">{{ $totalQty }}</td>
            <td class="num">{{ $money($totalSub) }}</td>
        </tr>
    </tfoot>
</table>
<br>
<table width="100%">
    <tr>
        <td width="52%" style="vertical-align: top; padding-{{ $end }}: 14px;">
            @if(!empty($cfg['show_tax_summary']) && count($taxRows))
                <span class="label">{{ __('tax_summary') }}</span>
                <table width="100%" class="tax" style="margin-top: 4px;">
                    <tr><th>{{ $taxHead }}</th><th class="num">{{ __('rate') }}</th><th class="num">{{ __('amount') }} ({{ $currency }})</th></tr>
                    @foreach($taxRows as $row)
                        <tr><td>{!! $ltr($row['name']) !!}</td><td class="num">{!! $ltr(rtrim(rtrim(number_format($row['rate'], 2), '0'), '.') . '%') !!}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
                    @endforeach
                    <tr><td colspan="2"><strong>{{ __('total_tax') }}</strong></td><td class="num"><strong>{{ $money(collect($taxRows)->sum('amount')) }}</strong></td></tr>
                </table>
            @endif
        </td>
        <td width="48%" style="vertical-align: top;">
            <table width="100%" class="totals">
                <tr><td>{{ __('total_order_price') }} ({{ $currency }})</td><td class="num">{{ $money($order->remaining_total) }}</td></tr>
                @if($isDoorstep)
                    <tr><td>{{ __('delivery_charge') }} ({{ $currency }})</td><td class="num">{{ $money($order->delivery_charge) }}</td></tr>
                @endif
                @foreach($charges as $charge)
                    <tr><td>{!! $ltr($charge['title']) !!} ({{ $currency }})</td><td class="num">{{ $money($charge['amount']) }}</td></tr>
                @endforeach
                @php
                    $discountAmount = $order->discount > 0 ? $order->remaining_total * $order->discount / 100 : 0;
                @endphp
                @if($order->discount > 0)
                    <tr><td>{{ __('discount') }} ({!! $ltr((float) $order->discount . '%') !!})</td><td class="num">{!! $ltr('- ' . $money($discountAmount)) !!}</td></tr>
                @endif
                @if((float) $order->promo_discount > 0)
                    <tr><td>{{ __('promo') }}{!! $order->promo_code ? ' (' . $ltr($order->promo_code) . ')' : '' !!} {{ __('discount') }}</td><td class="num">{!! $ltr('- ' . $money($order->promo_discount)) !!}</td></tr>
                @endif
                @if((float) $order->wallet_balance > 0)
                    <tr><td>{{ __('wallet_used') }}</td><td class="num">{!! $ltr('- ' . $money($order->wallet_balance)) !!}</td></tr>
                @endif
                <tr class="grand"><td>{{ __('final_total') }} ({{ $currency }})</td><td class="num">{{ $money($order->remaining_final) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

@if(!empty($cfg['show_signature']))
    <table width="100%" style="margin-top: 22px;">
        <tr>
            <td width="60%"></td>
            <td width="40%" style="text-align: center;">
                @if(!empty($cfg['signature']))
                    <img src="{{ $cfg['signature'] }}" height="{{ (int) round(40 * $k) }}"><br>
                @else
                    <br><br><br>
                @endif
                <div style="border-top: 1px solid #999; padding-top: 3px;" class="note">{!! $ltr($cfg['signature_label']) !!}</div>
            </td>
        </tr>
    </table>
@endif

@if($cfg['footer_note'] !== '')
    <p class="note" style="margin-top: 18px;">{!! $ltr($cfg['footer_note']) !!}</p>
@endif
@if(!empty($cfg['show_thanks']) && $cfg['thanks_text'] !== '')
    <div class="thanks" style="margin-top: 10px;">{!! $ltr($cfg['thanks_text']) !!}</div>
@endif
</body>
</html>
