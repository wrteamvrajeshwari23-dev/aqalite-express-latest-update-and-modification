@php
    $appName = \App\Models\Setting::get_value('app_name');
    if($appName == "" || $appName == null){
        $appName = "eMarket";
    }

    $supportEmail = \App\Models\Setting::get_value('support_email');
    if($supportEmail == "" || $supportEmail == null){
        $supportEmail = "";
    }
    $supportNumber = \App\Models\Setting::get_value('support_number');
    if($supportNumber == "" || $supportNumber == null){
        $supportNumber = "";
    }
    $logo = \App\Models\Setting::get_value('invoice_logo') ?: \App\Models\Setting::get_value('logo');
    $currency = \App\Models\Setting::get_value('currency') ?? '$';
    // Invoice settings (admin, or the seller's own on the seller panel): title, logo and notes.
    $invoiceCfg = $invoice_cfg ?? \App\Services\InvoiceSettingsService::forAdmin()['invoice'];
    $invoiceLogoUrl = !empty($invoiceCfg['show_logo']) ? \App\Services\InvoiceSettingsService::screenUrl($invoiceCfg['logo'] ?? '') : '';
    // Tax number line ("GSTIN: ..."): in the seller block for seller settings, in the store block for admin settings.
    $taxLine = !empty($invoiceCfg['show_tax_number']) && ($invoiceCfg['tax_number'] ?? '') !== '';
    $taxOwner = $invoiceCfg['tax_owner'] ?? 'admin';
    // Direction from the document language: the browser mirrors the layout for RTL; a value without Arabic / Hebrew
    // letters (amounts, phones, e-mails, order numbers, Latin names) stays left-to-right in its own span.
    $lang = app()->getLocale();
    $rtl = \App\Helpers\CommonHelper::isRtlLocale($lang);
    $dir = $rtl ? 'rtl' : 'ltr';
    $ltr = fn ($v) => ($rtl && !preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', (string) $v)) ? '<span dir="ltr">' . e($v) . '</span>' : e($v);
@endphp

@if(\Request::route()->getName() == "customerInvoice")
<html dir="{{ $dir }}" lang="{{ $lang }}">
    <head>
        <title>{{ __('invoice_order') }} - {{ $appName }}</title>
        <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.css')}}">
        <link rel="stylesheet" href="{{ asset('assets/css/custom/common.css') }}">
        <style>
            body {
                font-family: 'Nunito', sans-serif;
            }
        </style>
    </head>
    <body>
@endif
<style>
    address {
        margin-bottom: 1px;
        font-style: normal;
        line-height: 1.42857143;
    }
    p {
        margin: 0 0 0px;
    }
    .invoice {
        position: relative;
        background: #fff;
        border: 1px solid #f4f4f4;
        padding: 20px;
        margin: 10px 25px
    }
    @media only screen and (max-width: 600px) {
        .invoice {
            padding: 0px !important;
            margin: 0px  !important;
        }
    }
</style>
<section class="invoice " id="printMe" dir="{{ $dir }}">

    <div class="d-flex justify-content-between align-items-center flex-wrap">
        <h5 class="page-header">@if($invoiceLogoUrl)<img src="{{ $invoiceLogoUrl }}" alt="" style="height: {{ min(48, (int) $invoiceCfg['logo_height']) }}px; vertical-align: middle; margin-inline-end: 8px;">@endif{!! $ltr($appName) !!}</h5>
        <h5 class="page-header">{{ __('mobile_short') }} {!! $ltr($supportNumber) !!}</h5>
    </div>
    @if(($invoiceCfg['header_note'] ?? '') !== '')<p style="margin-top: 4px;">{!! $ltr($invoiceCfg['header_note']) !!}</p>@endif
    <hr>
    <div class="d-flex justify-content-between align-items-center flex-wrap">
        <div class="invoice-col">
           <b> {{ __('from') }}</b>
            <address>
                <strong>{!! $ltr($appName) !!}</strong>
            </address>
            <address>
                {{ __('email') }}: {!! $ltr($supportEmail) !!}<br>
            </address>
            <address>
                {{ __('customer_care') }} : {!! $ltr($supportNumber) !!}
            </address>
            @if($taxLine && $taxOwner === 'admin')
            <address>
                {!! $ltr($invoiceCfg['tax_title']) !!}: {!! $ltr($invoiceCfg['tax_number']) !!}
            </address>
            @endif
        </div>
        <div class=" invoice-col">
            <b>{!! $ltr($invoiceCfg['title'] ?? __('retail_invoice')) !!}</b>
            <address>
                <b>{{ __('invoice_no_short') }} : </b>{!! $ltr(!empty($invoice_number) ? $invoice_number : '#' . $order->order_id) !!}
            </address>
            <address>
                <b>{{ __('date') }}: </b>{!! $ltr($order->orders_created_at) !!}
            </address>
        </div>
        <div class="invoice-col">
            @if($order->order_type == 'doorstep')
            <b>{{ __('shipping_address') }}</b>
            @else
            {{ __('customer_details') }}
            @endif
@php
                // Customer business details: the order's own copy only (never the profile), so an issued invoice never changes.
                $bizName = trim((string) ($order->business_legal_name ?? ''));
                $bizTaxId = trim((string) ($order->business_tax_id ?? ''));
                $bizLabel = isset($biz_label_preview) ? ($biz_label_preview !== '' ? $biz_label_preview : 'GSTIN') : \App\Services\BusinessDetailsService::taxIdLabel();
                $taxHead = isset($tax_head_preview) ? ($tax_head_preview !== '' ? $tax_head_preview : __('tax')) : \App\Services\BusinessDetailsService::taxColumnLabel();
            @endphp
            @if($bizName !== '' || $bizTaxId !== '')
            <address class="invoice-business">
                @if($bizName !== '')<strong>{!! $ltr($bizName) !!}</strong>@endif @if($bizName !== '' && $bizTaxId !== '')<br>@endif @if($bizTaxId !== ''){!! $ltr($bizLabel) !!}: <strong>{!! $ltr($bizTaxId) !!}</strong>@endif
            </address>
            @endif
            <address>
                <strong>{!! $ltr($order->user_name ?? "") !!}</strong>
            </address>
            @if($order->order_type == 'doorstep')
            <address>
                @php
                // The address text ends with "<mobile>[/<alternate>]". Those numbers are printed
                // on their own line below, so cut that exact copy off here to avoid showing them twice.
                $invoiceAddress = rtrim((string) ($order->order_address ?? ''));
                $mobileTail = implode('/', array_filter([$order->order_mobile ?? '', $order->alternate_mobile ?? '']));
                foreach (array_unique([$mobileTail, (string) ($order->order_mobile ?? '')]) as $tail) {
                    if ($tail !== '' && substr($invoiceAddress, -strlen($tail)) === $tail) {
                        $invoiceAddress = rtrim(substr($invoiceAddress, 0, -strlen($tail)));
                        break;
                    }
                }
                            @endphp
                {!! $ltr($invoiceAddress) !!}<br>
            </address>
            @endif
            <address>
                <strong>{!! $ltr(implode(' / ', array_filter([$order->order_mobile ?? '', $order->alternate_mobile ?? '']))) !!}</strong><br>
            </address>
            <address>
                <strong>{!! $ltr($order->user_email) !!}</strong><br>
            </address>
        </div>
    </div>
    <hr>
    <div>
                <div class="row"><strong>{{ __('item') }} : {{ count($order_items) }}</strong></div>
                <div class="d-flex justify-content-between align-items-center">
                    <div class="col-md-4">
                        <b>{{ __('sold_by') }} : </b>
                        <p>{{ __('name') }}: {!! $ltr($order->seller_name) !!}</p>
                        <p>{{ __('email') }}: {!! $ltr($order->seller_email) !!}</p>
                        <p>{{ __('mobile_no_dot') }} : {!! $ltr($order->seller_mobile) !!}</p>
                        @if($taxLine && $taxOwner === 'seller')<p>{!! $ltr($invoiceCfg['tax_title']) !!}: {!! $ltr($invoiceCfg['tax_number']) !!}</p>@endif
                    </div>
                    @if($order->order_type == 'doorstep')
                    <div class="col-md-3">
                        @if($order->delivery_boy_name)
                            <p>{{ __('delivery_by') }} : {!! $ltr($order->delivery_boy_name ?? "") !!}</p>
                        @else
                            <p>{{ __('delivery_by') }} : {{ __('not_assigned') }}</p>
                        @endif
                    </div>
                    @else
                    <div class="col-md-3">
                        <strong>
                            <p>{{ __('pickup_store') }}: {!! $ltr($order->seller_name ?? "") !!}</p>
                        </strong>
                        <p>{{ __('pickup_address') }}: 
                            @php
                                $pickupAddress = $order->pickup_address ?? [];
                                if (is_string($pickupAddress)) {
                                    $pickupAddress = json_decode($pickupAddress, true) ?? [];
                                }
                                if (is_array($pickupAddress) && !empty($pickupAddress['pickup_store_address'])) {
                                    echo $ltr($pickupAddress['pickup_store_address']);
                                } else {
                                    echo e(__('not_specified'));
                                }
                            @endphp
                        </p>
                        <p>{{ __('pickup_store_timings') }}: 
                            @php
                                $pickupAddress = $order->pickup_address ?? [];
                                if (is_string($pickupAddress)) {
                                    $pickupAddress = json_decode($pickupAddress, true) ?? [];
                                }
                                if (is_array($pickupAddress) && !empty($pickupAddress['opening_time']) && !empty($pickupAddress['closing_time'])) {
                                    echo $ltr($pickupAddress['opening_time'] . ' - ' . $pickupAddress['closing_time']);
                                } else {
                                    echo e(__('not_specified'));
                                }
                            @endphp
                        </p>
                    </div>
                    @endif
                </div>
                <hr>
                <div class="row">
                    <p class="h6 ">{{ __('product_details') }}:</p>
                    <div class="row">
                        <div class="col-xs-12 table-responsive">
                            <table class="table table-responsive">
                                <thead class="text-center">
                                <tr>
                                    <th>{{ __('sr_no') }}</th>
                                    <th>{{ __('name') }}</th>
                                    <th>{{ __('unit') }}</th>
                                    <th>{{ __('price') }}</th>
                                    <th>{{ $taxHead }} {{ $currency }} (%)</th>
                                    <th>{{ __('qty') }}</th>
                                    <th>{{ __('subtotal') }} ( {{ $currency }} )</th>
                                </tr>
                                </thead>
                                <tbody class="text-center">
                                @php
                                    $total_tax_amount = 0;
                                    $total_quantity = 0;
                                    $total_sub_total = 0;
                                @endphp
                                @foreach($order_items as $index => $item)
                                    <tr>
                                        <td>{{ $index+1 }}<br></td>
                                        <td>
                                            {!! $ltr($item->product_name) !!}<br>
                                            @if(!empty($item->selected_addons) && count($item->selected_addons) > 0)
                                                <small>{{ __('addons') }}: {!! $ltr(collect($item->selected_addons)->pluck('name')->implode(', ')) !!}</small>
                                            @endif
                                        </td>
                                        <td>{!! $ltr($item->variant_name) !!}<br></td>
                                        <td>
                                            @php
                                                $itemBasePrice = ($item->discounted_price != 0 && $item->discounted_price != "") ? $item->discounted_price : $item->price;
                                            @endphp
                                            @if($item->addon_price > 0)
                                                {!! $ltr($itemBasePrice . ' + ' . $item->addon_price . ' = ' . ($itemBasePrice + $item->addon_price)) !!}
                                            @else
                                                {{ $itemBasePrice }}
                                            @endif
                                        </td>
                                        <td>{!! $ltr($item->tax_amount. "  (" .$item->tax_percentage."%)") !!}<br></td>
                                        <td>{{ $item->quantity }}<br></td>
                                        <td>{{ $item->sub_total }}<br></td>
                                        @php
                                            $total_tax_amount = $total_tax_amount + $item->tax_amount;
                                            $total_quantity = $total_quantity + $item->quantity;
                                            $total_sub_total = $total_sub_total + $item->sub_total;
                                        @endphp
                                    </tr>
                                @endforeach
                                </tbody>
                                <tfoot class="text-center">
                                <tr>
                                    <th></th>
                                    <th></th>
                                    <th></th>
                                    <th>{{ __('total') }}</th>
                                    <td>{{ $total_tax_amount }}<br></td>
                                    <td>{{ $total_quantity }}<br></td>
                                    <td>{{ $total_sub_total }}<br></td>
                                </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
    </div>
    <div class="d-flex justify-content-between" style="margin-top: 20px;">
        <p><b>{{ __('payment_method') }} : </b> {!! $ltr(strtoupper($order->payment_method)) !!}</p>
        <!--accepted payments column
        <div class="col-xs-6 col-xs-offset-6">
        <p class="lead">Payment Date: </p>-->
        <div class="table-responsive">
            <table>
                <tbody>
                    <tr>
                        <th>{{ __('total_order_price') }} ({{ $currency }})</th>
                        <td>{{ $order->remaining_total }}</td>
                    </tr>
                    @if($order->order_type == 'doorstep')
                    <tr>
                        <th>{{ __('delivery_charge') }} ({{ $currency }})</th>
                        <td>{{ $order->delivery_charge }}</td>
                    </tr>
                    @endif
                    @if(!empty($order->additional_charges) && is_array($order->additional_charges) && count($order->additional_charges) > 0)
                        @foreach($order->additional_charges as $charge)
                            <tr>
                                <th>{!! $ltr($charge['title'] ?? __('invoice_additional_charge')) !!} ({{ $currency }})</th>
                                <td>{{ floatval($charge['amount'] ?? 0) }}</td>
                            </tr>
                        @endforeach
                    @endif
                    <tr>
                        <th>{{ __('discount') }} {{ $currency }} (%)</th>
                        @php
                            $discount_in_rupees = 0;
                            if ( $order->discount > 0) {
                                $discounted_amount = $order->remaining_total * $order->discount / 100;
                                $final_total = $order->remaining_total - $discounted_amount;
                                $discount_in_rupees = $order->remaining_total - $final_total;
                            }
                        @endphp
                        <td>{!! $ltr('- ' . $discount_in_rupees . ' (' . $order->discount . '%)') !!}</td>
                    </tr>
                    <tr>
                        <th>{{ __('promo') }} ({!! $ltr($order->promo_code) !!}) {{ __('discount') }} ({{ $currency }})</th>
                        <td>{!! $ltr('- ' . $order->promo_discount) !!}</td>
                    </tr>
                    <tr>
                        <th>{{ __('wallet_used') }} ({{ $currency }})</th>
                        <td>{!! $ltr('- ' . $order->wallet_balance) !!}</td>
                    </tr>
                    <tr>
                        <th>{{ __('final_total') }} ({{ $currency }})</th>
                        <td>{!! $ltr('= ' . $order->remaining_final) !!}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    @if(!empty($invoiceCfg['show_signature']))
        <div style="margin-top: 20px; text-align: end;">
            @if(!empty($invoiceCfg['signature']))<img src="{{ \App\Services\InvoiceSettingsService::screenUrl($invoiceCfg['signature']) }}" alt="" style="height: 40px;"><br>@endif
            <small>{!! $ltr($invoiceCfg['signature_label']) !!}</small>
        </div>
    @endif
    @if(($invoiceCfg['footer_note'] ?? '') !== '')<p style="margin-top: 16px;"><small>{!! $ltr($invoiceCfg['footer_note']) !!}</small></p>@endif
    @if(!empty($invoiceCfg['show_thanks']) && ($invoiceCfg['thanks_text'] ?? '') !== '')<p style="margin-top: 6px;"><b>{!! $ltr($invoiceCfg['thanks_text']) !!}</b></p>@endif
</section>
@if(\Request::route()->getName() == "customerInvoice")
    </body>
</html>
@endif
