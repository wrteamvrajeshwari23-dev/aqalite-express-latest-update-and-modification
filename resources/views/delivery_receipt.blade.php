@php
    /*
     * Delivery receipt / parcel label (A4, A5, 4x6 in label, 80 mm and 58 mm rolls).
     * Settings ($receipt_cfg): the admin's for admin (shared pool) delivery boys, the seller's for a seller's own fleet
     * (see App\Services\InvoiceSettingsService::receiptConfigFor). $receipt_meta: amount to collect and whether the
     * receipt covers only part of the order (one seller's parcel).
     */
    $rcfg = $receipt_cfg ?? \App\Services\InvoiceSettingsService::forAdmin()['receipt'];
    $meta = $receipt_meta ?? [];
    $size = $size ?? $rcfg['size'];
    $narrow = in_array($size, ['thermal_80', 'thermal_58'], true);
    $tiny = $size === 'thermal_58';
    $label = $size === 'label';

    $appName = \App\Models\Setting::get_value('app_name') ?: 'eMarket';
    $supportEmail = \App\Models\Setting::get_value('support_email') ?: '';
    $supportNumber = \App\Models\Setting::get_value('support_number') ?: '';
    $currency = \App\Models\Setting::get_value('currency') ?: '$';
    $money = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
    $accent = $rcfg['accent'];

    $isPickup = ($order->order_type ?? 'doorstep') === 'selfpickup';
    $docTitle = $isPickup ? __('pickup_slip') : __('delivery_receipt');
    $isCod = strtolower((string) ($order->payment_method ?? '')) === 'cod';
    $collect = (float) ($meta['collect'] ?? ($order->remaining_final ?? $order->final_total ?? 0));
    $partial = !empty($meta['partial']);

    $showMoney = match ($rcfg['prices']) {
        'always' => true,
        'never' => false,
        default => $isCod && !$narrow,
    };
    $items = collect($order_items ?? []);
    $totalQty = (int) $items->sum('quantity');

    $shipName = $order->user_name ?? '';
    $shipLine = rtrim((string) ($order->order_address ?? ''));
    $mobiles = implode(' / ', array_filter([$order->order_mobile ?? '', $order->alternate_mobile ?? '']));
    $mobileTail = implode('/', array_filter([$order->order_mobile ?? '', $order->alternate_mobile ?? '']));
    foreach (array_unique([$mobileTail, (string) ($order->order_mobile ?? '')]) as $tail) {
        if ($tail !== '' && substr($shipLine, -strlen($tail)) === $tail) {
            $shipLine = rtrim(substr($shipLine, 0, -strlen($tail)));
            break;
        }
    }
    $pickup = $order->pickup_address ?? [];
    if (is_string($pickup)) { $pickup = json_decode($pickup, true) ?? []; }

    // Code128C packs digits in pairs: an odd-length id gets a leading zero (still the same number when scanned).
    // Seller-wise slip of a split order: "#<order>-2" (the barcode keeps the plain order id).
    $orderNo = $order->order_id . ($receipt_suffix ?? '');
    $scanCode = (string) $order->order_id;
    if (strlen($scanCode) % 2 === 1) { $scanCode = '0' . $scanCode; }

    $rk = ((float) $rcfg['font_size']) / 11;
    $sc = fn ($px) => round(((float) $px) * $rk, 2);
    $fs = $sc($tiny ? 8 : ($narrow ? 9 : 10.5));
    $pad = $narrow ? '4px 5px' : '7px 9px';
    $weight = !empty($rcfg['bold_text']) ? 'bold' : 'normal';
    $logoHeight = (int) ($narrow ? min($rcfg['logo_height'], $tiny ? 24 : 32) : $rcfg['logo_height']);

    // Direction from the document language (see invoiceMpdf.blade.php): RTL mirrors the columns (mPDF reverses table
    // cells); a value without Arabic / Hebrew letters (amounts, phones, order numbers, Latin names) stays left-to-right.
    $rtl = \App\Helpers\CommonHelper::isRtlLocale(app()->getLocale());
    $dir = $rtl ? 'rtl' : 'ltr';
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $ltr = fn ($v) => ($rtl && !preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', (string) $v)) ? '<span dir="ltr">' . e($v) . '</span>' : e($v);
    // Tax number line ("GSTIN: ..."), a row under order / date / seller.
    $taxLine = !empty($rcfg['show_tax_number']) && ($rcfg['tax_number'] ?? '') !== '';
@endphp
<html dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <title>{{ $docTitle }} #{{ $orderNo }} - {{ $appName }}</title>
    <style>
        body { font-family: sans-serif; color: #12161f; font-size: {{ $fs }}px; margin: 0; font-weight: {{ $weight }}; }
        .rule { border-top: 1px solid #d9dfea; font-size: 0; line-height: 0; }
        .cap { font-size: {{ $sc($tiny ? 6.5 : 7.5) }}px; text-transform: uppercase; letter-spacing: .6px; color: #12161f; }
        .doc { font-size: {{ $sc($narrow ? 12 : 17) }}px; font-weight: bold; letter-spacing: .5px; }
        .brand { font-size: {{ $sc($narrow ? 10 : 13) }}px; font-weight: bold; color: {{ $accent }}; }
        .box td.cell { border: 1px solid #cfd6e2; padding: {{ $pad }}; }
        .shipname { font-size: {{ $sc($tiny ? 10 : ($narrow ? 12 : 14)) }}px; font-weight: bold; }
        .shipline { font-size: {{ $sc($tiny ? 8.5 : ($narrow ? 10 : 12)) }}px; line-height: 1.5; }
        .phone { font-size: {{ $sc($tiny ? 9 : ($narrow ? 11 : 12.5)) }}px; font-weight: bold; }
        table { border-collapse: collapse; width: 100%; }
        table.kv td { padding: 1.5px 0; vertical-align: top; }
        table.kv .k { width: {{ $narrow ? '32%' : '22%' }}; }
        table.kv .v { font-weight: bold; }
        table.split td { vertical-align: top; padding: 0; }
        table.items th { background: {{ $accent }}; color: #fff; text-align: {{ $start }}; padding: {{ $narrow ? '3px 4px' : '5px 6px' }};
                         font-size: {{ $sc($tiny ? 6.5 : 8) }}px; text-transform: uppercase; letter-spacing: .5px; }
        table.items td { padding: {{ $narrow ? '4px' : '6px' }}; border-bottom: 1px solid #e9edf4; vertical-align: top; }
        .num { text-align: {{ $end }}; }
        .pay { padding: {{ $narrow ? '5px 6px' : '9px 12px' }}; text-align: center; font-weight: bold; }
        .pay-cod { background: #fff4e5; border: 1.5px solid #b3261e; color: #b3261e; }
        .pay-paid { background: #eaf7ee; border: 1.5px solid #1e7c39; color: #1e7c39; }
        .pay-amt { font-size: {{ $sc($tiny ? 12 : ($narrow ? 15 : 20)) }}px; }
        .foot { font-size: {{ $sc($tiny ? 6.5 : 8) }}px; }
    </style>
</head>
<body dir="{{ $dir }}">

<table class="split">
    <tr>
        <td style="width: {{ $narrow ? '100%' : '60%' }}; {{ $narrow ? 'text-align: center;' : '' }}">
            @if(!empty($rcfg['show_logo']) && !empty($rcfg['logo']))
                <img src="{{ $rcfg['logo'] }}" style="height: {{ $logoHeight }}px;"><br>
            @else
                <span class="brand">{!! $ltr($appName) !!}</span><br>
            @endif
        </td>
        @if(!$narrow)
            <td style="width: 40%; text-align: {{ $end }}; vertical-align: middle;"><span class="doc">{{ mb_strtoupper($docTitle) }}</span></td>
        @endif
    </tr>
</table>

@if($narrow)
    <div style="text-align: center; margin-top: 4px;"><span class="doc">{{ mb_strtoupper($docTitle) }}</span></div>
    <table class="kv" style="margin-top: 4px;">
        <tr><td class="k">{{ __('order') }}</td><td class="v">{!! $ltr('#' . $orderNo) !!}</td></tr>
        <tr><td class="k">{{ __('date') }}</td><td class="v">{!! $ltr($order->orders_created_at) !!}</td></tr>
        @if($taxLine)<tr><td class="k">{!! $ltr($rcfg['tax_title']) !!}</td><td class="v">{!! $ltr($rcfg['tax_number']) !!}</td></tr>@endif
    </table>
@else
    <table class="split" style="margin-top: 8px;">
        <tr>
            <td style="width: 46%; vertical-align: middle;">
                <table class="kv">
                    <tr><td class="k">{{ __('order') }}</td><td class="v">{!! $ltr('#' . $orderNo) !!}</td></tr>
                    <tr><td class="k">{{ __('date') }}</td><td class="v">{!! $ltr($order->orders_created_at) !!}</td></tr>
                    @if($order->store_name)<tr><td class="k">{{ __('seller') }}</td><td class="v">{!! $ltr($order->store_name) !!}</td></tr>@endif
                    @if($taxLine)<tr><td class="k">{!! $ltr($rcfg['tax_title']) !!}</td><td class="v">{!! $ltr($rcfg['tax_number']) !!}</td></tr>@endif
                </table>
            </td>
            <td style="width: 54%; text-align: {{ $end }}; vertical-align: middle;">
@endif
<div style="text-align: center; margin: {{ $narrow ? '6px 0' : '0' }};">
    <barcode code="{{ $scanCode }}" type="C128C" size="{{ $narrow ? 2 : ($label ? 1.8 : 1.4) }}" height="{{ $narrow ? 0.55 : 1 }}" />
    <div class="cap" style="margin-top: 4px; letter-spacing: 1px;">{{ __('order') }} {!! $ltr($orderNo) !!}</div>
</div>
@if(!$narrow)
            </td>
        </tr>
    </table>
@endif

<div class="rule" style="margin: {{ $narrow ? '5px 0' : '10px 0' }};"></div>

<table class="split">
    <tr>
        <td style="width: {{ $narrow || $label ? '100%' : '58%' }}; padding-{{ $end }}: {{ $narrow ? 0 : '10px' }};">
            @if($isPickup)
                <span class="cap">{{ __('pickup_from') }}</span>
                <table class="kv" style="margin-top: 3px;">
                    <tr><td class="k">{{ __('store') }}</td><td class="v shipname">{!! $ltr($order->store_name ?: ($order->seller_name ?? '')) !!}</td></tr>
                    <tr><td class="k">{{ __('address') }}</td><td class="v shipline">{!! $ltr($pickup['pickup_store_address'] ?? '') !!}</td></tr>
                    <tr><td class="k">{{ __('customer') }}</td><td class="v">{!! $ltr($shipName) !!}</td></tr>
                    <tr><td class="k">{{ __('mobile') }}</td><td class="v phone">{!! $ltr($mobiles) !!}</td></tr>
                </table>
            @else
                <span class="cap">{{ __('ship_to') }}</span>
                <table class="kv" style="margin-top: 3px;">
                    <tr><td class="k">{{ __('name') }}</td><td class="v shipname">{!! $ltr($shipName) !!}</td></tr>
                    <tr><td class="k">{{ __('address') }}</td><td class="v shipline">{!! $ltr($shipLine) !!}</td></tr>
                    <tr><td class="k">{{ __('mobile') }}</td><td class="v phone">{!! $ltr($mobiles) !!}</td></tr>
                </table>
            @endif
        </td>
        @if(!$narrow && !$label)
            <td style="width: 42%;">
                <table class="box"><tr><td class="cell">
                    <table class="kv">
                        <tr><td class="k" style="width: 45%;">{{ __('delivery_boy_lower') }}</td><td class="v">{!! $order->delivery_boy_name ? $ltr($order->delivery_boy_name) : e(__('not_assigned_lower')) !!}</td></tr>
                        @if(!empty($order->delivery_boy_mobile))<tr><td class="k">{{ __('mobile') }}</td><td class="v">{!! $ltr($order->delivery_boy_mobile) !!}</td></tr>@endif
                        @if(!empty($order->delivery_time))<tr><td class="k">{{ __('slot') }}</td><td class="v">{!! $ltr($order->delivery_time) !!}</td></tr>@endif
                        @if(!empty($order->courier_name))<tr><td class="k">{{ __('courier') }}</td><td class="v">{!! $ltr($order->courier_name) !!}</td></tr>@endif
                        @if(!empty($order->tracking_number))<tr><td class="k">{{ __('tracking') }}</td><td class="v">{!! $ltr($order->tracking_number) !!}</td></tr>@endif
                    </table>
                </td></tr></table>
            </td>
        @endif
    </tr>
</table>

@if($narrow || $label)
    <table class="box" style="margin-top: {{ $narrow ? '4px' : '8px' }};"><tr><td class="cell">
        <table class="kv">
            <tr><td class="k">{{ __('rider') }}</td><td class="v">{!! $order->delivery_boy_name ? $ltr($order->delivery_boy_name) : e(__('not_assigned_lower')) !!}</td></tr>
            @if(!empty($order->delivery_time))<tr><td class="k">{{ __('slot') }}</td><td class="v">{!! $ltr($order->delivery_time) !!}</td></tr>@endif
            @if(!empty($order->tracking_number))<tr><td class="k">{{ __('tracking') }}</td><td class="v">{!! $ltr($order->tracking_number) !!}</td></tr>@endif
        </table>
    </td></tr></table>
@endif

<div class="pay {{ $isCod ? 'pay-cod' : 'pay-paid' }}" style="margin: {{ $narrow ? '5px 0' : '9px 0' }};">
    @if($isCod)
        {{ $partial ? __('cash_on_delivery_parcel_value') : __('cash_on_delivery_amount_to_collect') }}<br>
        <span class="pay-amt">{!! $ltr($money($collect)) !!}</span>
    @else
        <span class="pay-amt">{{ __('prepaid') }}</span><br>
        {{ __('do_not_collect_cash') }}
    @endif
</div>

@if(!empty($rcfg['show_products']))
    <table class="items">
        <thead>
            <tr>
                <th style="width: {{ $narrow ? '8%' : '6%' }};">#</th>
                <th>{{ __('product') }}</th>
                @if($showMoney)<th class="num" style="width: 22%;">{{ __('total') }}</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach($items->values() as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>
                        <b>{!! $ltr((float) $item->quantity . ' × ' . $item->product_name) !!}</b>
                        @if($item->variant_name)<br>{!! $ltr($item->variant_name) !!}@endif
                        @if(!empty($item->selected_addons) && count($item->selected_addons) > 0)
                            <br>{{ __('addons') }}: {!! $ltr(collect($item->selected_addons)->pluck('name')->implode(', ')) !!}
                        @endif
                    </td>
                    @if($showMoney)<td class="num">{!! $ltr($money($item->sub_total ?? 0)) !!}</td>@endif
                </tr>
            @endforeach
        </tbody>
        @php
            // How the amount to collect is made up, when it is not just the items: delivery, extra charges, promo and
            // wallet (a seller's slip: that seller's share). An "Adjustment" row takes any rest, so the rows always add up.
            $itemsSum = round((float) $items->sum('sub_total'), 2);
            $breakdown = [];
            if ($showMoney && $isCod && !$partial && abs($collect - $itemsSum) >= 0.01) {
                $breakdown[] = [__('items_total'), $itemsSum];
                if ((float) ($order->delivery_charge ?? 0) != 0) { $breakdown[] = [__('delivery_charge'), (float) $order->delivery_charge]; }
                $rcCharges = $order->additional_charges ?? [];
                for ($d = 0; $d < 2 && is_string($rcCharges); $d++) { $rcCharges = json_decode($rcCharges, true) ?? []; }
                foreach ((array) $rcCharges as $c) {
                    $amt = (float) data_get($c, 'amount', 0);
                    if ($amt != 0) { $breakdown[] = [data_get($c, 'title') ?: __('invoice_additional_charge'), $amt]; }
                }
                if ((float) ($order->promo_discount ?? 0) > 0) { $breakdown[] = [__('promo_discount'), -(float) $order->promo_discount]; }
                if ((float) ($order->wallet_balance ?? 0) > 0) { $breakdown[] = [__('wallet_used'), -(float) $order->wallet_balance]; }
                $rest = round($collect - array_sum(array_column($breakdown, 1)), 2);
                if (abs($rest) >= 0.01) { $breakdown[] = [__('adjustment'), $rest]; }
            }
        @endphp
        @if($breakdown)
            <tfoot>
                @foreach($breakdown as [$label, $amount])
                    <tr><td></td><td>{!! $ltr($label) !!}</td><td class="num">{!! $ltr(($amount < 0 ? '- ' : '') . $money(abs($amount))) !!}</td></tr>
                @endforeach
                <tr><td></td><td><b>{{ __('amount_to_collect') }}</b></td><td class="num"><b>{!! $ltr($money($collect)) !!}</b></td></tr>
            </tfoot>
        @endif
    </table>
@else
    <table class="box" style="margin-top: {{ $narrow ? '4px' : '8px' }};"><tr><td class="cell">
        <span class="cap">{{ __('total_quantity') }}</span>
        <span class="shipname" style="float: {{ $end }};">{{ $totalQty }}</span>
    </td></tr></table>
@endif

@if(!empty($order->order_note))
    <table class="box" style="margin-top: {{ $narrow ? '4px' : '8px' }};"><tr><td class="cell">
        <span class="cap">{{ __('order_note_label') }}</span><br><span class="shipline">{!! $ltr($order->order_note) !!}</span>
    </td></tr></table>
@endif

@if(!empty($rcfg['show_signature']))
    <table style="margin-top: {{ $narrow ? '8px' : '14px' }};">
        <tr>
            <td style="width: {{ $narrow ? '100%' : '55%' }};"><br><br><div class="rule"></div><span class="cap">{!! $ltr($rcfg['signature_label']) !!}</span></td>
            @if(!$narrow)<td style="width: 45%;"></td>@endif
        </tr>
    </table>
@endif

<div class="rule" style="margin: {{ $narrow ? '4px 0' : '9px 0' }};"></div>
@if($rcfg['footer_note'] !== '')<div class="foot" style="text-align: center;">{!! $ltr($rcfg['footer_note']) !!}</div>@endif
<div class="foot" style="text-align: center;">
    {!! $ltr($appName) !!}@if($supportEmail) · {!! $ltr($supportEmail) !!}@endif @if($supportNumber) · {!! $ltr($supportNumber) !!}@endif
</div>
</body>
</html>
