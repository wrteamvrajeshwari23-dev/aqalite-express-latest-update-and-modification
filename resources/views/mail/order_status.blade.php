
<h1 style="line-height: 24px; margin-bottom:15px; font-size: 20px;" >{{ ucwords($subject) }}  </h1>

@php
    $currency = \App\Models\Setting::get_value('currency') ?? '$';
@endphp

@if(isset($assign) && $assign == true)

    @if(isset($seller) && !empty($seller))

        <p style="line-height: 24px; margin-bottom:15px;">
            {{ __('mail_dear_comma_name', ['name' => $seller->name]) }}
        </p>

        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_order_assigned_delivery_boy', ['order_id' => $order->id]) }}
        </p>

        <h1 style="line-height: 24px; margin-bottom:15px; font-size: 20px;"> {{ __('delivery_boy_details_mail') }} </h1>

        <table border="1" width="100%" cellpadding="0" cellspacing="0" bgcolor="ffffff">
            <tr>
                <td align="left"> {{ __('name') }} </td>
                <td align="left"> {{$deliveryBoy->name}} </td>

                <td align="left"> {{ __('date_of_birth_lower') }} </td>
                <td align="left"> {{$deliveryBoy->dob}} </td>
            </tr>
            <tr>
                <td align="left"> {{ __('email') }} </td>
                <td align="left"> {{$deliveryBoy->email}} </td>

                <td align="left"> {{ __('mobile') }} </td>
                <td align="left"> {{$deliveryBoy->mobile}} </td>
            </tr>
        </table><br>
    @else
        <p style="line-height: 24px; margin-bottom:15px;">
            {{ __('mail_dear_comma_name', ['name' => $deliveryBoy->name]) }}
        </p>
        <p style="line-height: 24px; margin-bottom: 15px;">
          {{ __('mail_you_have_been_assigned_new_order_dot', ['order_id' => $order->id]) }}
        </p>
    @endif

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_estimated_delivery_time_is', ['time' => $order->delivery_time]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        <strong>
            {{ __('mail_delivery_address_label') }}
        </strong><br>
        {{ $order->address }}
    </p>

    <a href="{{ $redirect_url }}" style="color: #ffffff; text-decoration: none;">
        <table border="0" align="center" width="180" cellpadding="0" cellspacing="0" bgcolor="#37a279" style="margin-bottom:20px;">
            <tr>
                <td height="10" style="font-size: 10px; line-height: 10px;">&nbsp;</td>
            </tr>
            <tr>
                <td align="center" style="color: #ffffff; font-size: 14px; font-family: 'Work Sans', Calibri, sans-serif; line-height: 22px; letter-spacing: 2px;">
                    <!-- main section button -->
                    <div style="line-height: 22px;">
                        {{ __('check_it_out') }}
                    </div>
                </td>
            </tr>
            <tr>
                <td height="10" style="font-size: 10px; line-height: 10px;">&nbsp;</td>
            </tr>
        </table>
    </a>

@else
    @if($user_type == 0)
        {{--here customer mail--}}

        @if($order->active_status == \App\Models\OrderStatusList::$received)

            <p style="line-height: 24px; margin-bottom:15px;">
                {{ __('mail_dear_comma_name', ['name' => $user->name]) }}
            </p>

            <p style="line-height: 24px; margin-bottom: 15px;">
                {{ __('mail_your_order_has_been_received') }}
            </p>
            <p style="line-height: 24px;margin-bottom:15px;">
                {{ __('mail_order_reminder_text', ['date' => $order->created_at, 'app_name' => $app_name]) }}
                {{ __('mail_order_reminder_recognise_charge') }}
            </p>

            {{-- Product details table: scrollable wrapper for small screens, inline styles for email clients --}}
            <p style="font-size: 16px; font-weight: 600; margin: 0 0 10px 0;">{{ __('product_details') }}:</p>
            <div style="max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch;">
                <table style="width: 100%; max-width: 100%; min-width: 320px; border-collapse: collapse; border: 1px solid #ddd; font-size: 14px;">
                    <thead>
                    <tr style="background-color: #f5f5f5;">
                        <th style="padding: 10px 8px; text-align: center; border: 1px solid #ddd;">{{ __('sr_no') }}</th>
                        <th style="padding: 10px 8px; text-align: center; border: 1px solid #ddd;">{{ __('name') }}</th>
                        <th style="padding: 10px 8px; text-align: center; border: 1px solid #ddd;">{{ __('unit') }}</th>
                        <th style="padding: 10px 8px; text-align: center; border: 1px solid #ddd;">{{ __('price') }}</th>
                        <th style="padding: 10px 8px; text-align: center; border: 1px solid #ddd;">{{ __('tax') }} {{ $currency }} (%)</th>
                        <th style="padding: 10px 8px; text-align: center; border: 1px solid #ddd;">{{ __('qty') }}</th>
                        <th style="padding: 10px 8px; text-align: center; border: 1px solid #ddd;">{{ __('subtotal') }} ( {{ $currency }} )</th>
                    </tr>
                    </thead>
                    <tbody>
                    @php
                        $total_tax_amount = 0;
                        $total_quantity = 0;
                        $total_sub_total = 0;
                        $order_items = $order->items;
                    @endphp
                    @foreach($order_items as $index => $item)
                        <tr style="background-color: #fff;">
                            <td style="padding: 8px; text-align: center; border: 1px solid #ddd;">{{ $index+1 }}</td>
                            <td style="padding: 8px; text-align: center; border: 1px solid #ddd; word-break: break-word;">{{ $item->product_name }}</td>
                            <td style="padding: 8px; text-align: center; border: 1px solid #ddd; word-break: break-word;">{{ $item->variant_name }}</td>
                            <td style="padding: 8px; text-align: center; border: 1px solid #ddd;">{{ $item->discounted_price > 0 ? $item->discounted_price : $item->price }}</td>
                            <td style="padding: 8px; text-align: center; border: 1px solid #ddd;">{{ $item->tax_amount. "  (" .$item->tax_percentage."%)" }}</td>
                            <td style="padding: 8px; text-align: center; border: 1px solid #ddd;">{{ $item->quantity }}</td>
                            <td style="padding: 8px; text-align: center; border: 1px solid #ddd;">{{ $item->sub_total }}</td>
                            @php
                                $total_tax_amount = $total_tax_amount + $item->quantity;
                                $total_quantity = $total_quantity + $item->quantity;
                                $total_sub_total = $total_sub_total + $item->sub_total;
                            @endphp
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr style="background-color: #f5f5f5; font-weight: 600;">
                        <td style="padding: 8px; text-align: center; border: 1px solid #ddd;"></td>
                        <td style="padding: 8px; text-align: center; border: 1px solid #ddd;"></td>
                        <td style="padding: 8px; text-align: center; border: 1px solid #ddd;"></td>
                        <td style="padding: 8px; text-align: center; border: 1px solid #ddd;"></td>
                        <td style="padding: 8px; text-align: center; border: 1px solid #ddd;">{{ __('total') }}</td>
                        <td style="padding: 8px; text-align: center; border: 1px solid #ddd;">{{ $total_quantity }}</td>
                        <td style="padding: 8px; text-align: center; border: 1px solid #ddd;">{{ $total_sub_total }}</td>
                    </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Order summary table: full width, responsive --}}
            <p style="margin: 20px 0 8px 0;"><b>{{ __('payment_method') }} : </b> {{ strtoupper($order->payment_method) }}</p>
            <table style="width: 100%; max-width: 100%; border-collapse: collapse; border: 1px solid #ddd; font-size: 14px;">
                <tbody>
                <tr style="background-color: #fff;">
                    <th style="padding: 10px 8px; text-align: left; border: 1px solid #ddd; width: 60%;">{{ __('total_order_price') }} ({{ $currency }})</th>
                    <td style="padding: 10px 8px; text-align: right; border: 1px solid #ddd;">{{ $order->remaining_total }}</td>
                </tr>
                <tr style="background-color: #f9f9f9;">
                    <th style="padding: 10px 8px; text-align: left; border: 1px solid #ddd;">{{ __('delivery_charge') }} ({{ $currency }})</th>
                    <td style="padding: 10px 8px; text-align: right; border: 1px solid #ddd;">{{ $order->delivery_charge }}</td>
                </tr>
                <tr style="background-color: #fff;">
                    <th style="padding: 10px 8px; text-align: left; border: 1px solid #ddd;">{{ __('discount') }} {{ $currency }} (%)</th>
                    @php
                        $discount_in_rupees = 0;
                        if ( $order->discount > 0) {
                            $discounted_amount = $order->remaining_total * $order->discount / 100;
                            $final_total = $order->remaining_total - $discounted_amount;
                            $discount_in_rupees = $order->remaining_total - $final_total;
                        }
                    @endphp
                    <td style="padding: 10px 8px; text-align: right; border: 1px solid #ddd;">{{ '- ' . $discount_in_rupees . ' (' . $order->discount . '%)'}}</td>
                </tr>
                <tr style="background-color: #f9f9f9;">
                    <th style="padding: 10px 8px; text-align: left; border: 1px solid #ddd;">{{ __('promo') }} ({{ $order->promo_code }}) {{ __('discount') }} ({{ $currency }})</th>
                    <td style="padding: 10px 8px; text-align: right; border: 1px solid #ddd;">{{ '- ' . $order->promo_discount }}</td>
                </tr>
                <tr style="background-color: #fff;">
                    <th style="padding: 10px 8px; text-align: left; border: 1px solid #ddd;">{{ __('wallet_used') }} ({{ $currency }})</th>
                    <td style="padding: 10px 8px; text-align: right; border: 1px solid #ddd;">{{ '- ' . $order->wallet_balance }}</td>
                </tr>
                <tr style="background-color: #f0f0f0; font-weight: 600;">
                    <th style="padding: 10px 8px; text-align: left; border: 1px solid #ddd;">{{ __('final_total') }} ({{ $currency }})</th>
                    <td style="padding: 10px 8px; text-align: right; border: 1px solid #ddd;">{{ '= ' . ceil($order->remaining_final)}}</td>
                </tr>
                </tbody>
            </table>

            <p style="line-height: 24px; margin-bottom: 15px;">
                {{ __('mail_thank_you_for_your_business') }}
            </p>
        @elseif(in_array($order->active_status, array(
                                                \App\Models\OrderStatusList::$processed,
                                                \App\Models\OrderStatusList::$shipped,
                                                \App\Models\OrderStatusList::$outForDelivery
                                             )
                        )
            )
            <p style="line-height: 24px; margin-bottom:15px;">
                {{ __('mail_dear_comma_name', ['name' => $user->name]) }}
            </p>

            <p style="line-height: 24px; margin-bottom: 15px;">
                {{ __('mail_your_order_has_been_status', ['status' => $status_name]) }}
            </p>

            <p style="line-height: 24px; margin-bottom: 15px;">
                {{ __('mail_order_reminder_text', ['date' => $order->created_at, 'app_name' => $app_name]) }}
                {{ __('mail_order_reminder_recognise_charge') }}
            </p>
            <p style="line-height: 24px; margin-bottom: 15px;">
                {{ __('mail_order_summary_final_total', ['order_id' => $order->id, 'currency' => $currency, 'amount' => $order->remaining_final]) }}
                {{ __('mail_thank_you_for_your_business') }}
            </p>
        @elseif($order->active_status == \App\Models\OrderStatusList::$delivered)
            <p style="line-height: 24px; margin-bottom:15px;">
                {{ __('mail_dear_comma_name', ['name' => $user->name]) }}
            </p>

            <p style="line-height: 24px; margin-bottom: 15px;">
                {{ __('mail_your_order_has_been_status', ['status' => $status_name]) }}
            </p>

            <p style="line-height: 24px; margin-bottom: 15px;">
                {{ __('mail_order_reminder_text', ['date' => $order->created_at, 'app_name' => $app_name]) }}
            </p>

            {{--@include('invoice')--}}

        @elseif(in_array($order->active_status, array(
                                                \App\Models\OrderStatusList::$cancelled,
                                                \App\Models\OrderStatusList::$returned,
                                             )
                        )
        )
            @php
                $isReturned = ($order->active_status == \App\Models\OrderStatusList::$returned);
                $isCancelledCod = ($order->active_status == \App\Models\OrderStatusList::$cancelled && strtoupper($order->payment_method ?? '') == 'COD');
                $showRefundAmount = $isReturned || ($order->active_status == \App\Models\OrderStatusList::$cancelled && !$isCancelledCod);
            @endphp

            <p style="line-height: 24px; margin-bottom:15px;">
                {{ __('mail_dear_comma_name', ['name' => $user->name]) }}
            </p>

            <p style="line-height: 24px; margin-bottom: 15px;">
                {{ __('mail_sorry_order_status', ['order_id' => $order->id, 'name' => $user->name, 'status' => $status_name]) }} @if($showRefundAmount) {{ __('mail_prepaid_refund_note') }} @endif
            </p>
        @endif
    @else
        {{--here customer mail--}}
        @if($role == \App\Models\Role::$roleSeller)

            <p style="line-height: 24px; margin-bottom:15px;">
                {{ __('mail_dear_comma_name', ['name' => $seller->name]) }}
            </p>

            @if($order->active_status == \App\Models\OrderStatusList::$received)
                <p style="line-height: 24px; margin-bottom:15px;">
                    {{ __('mail_you_have_received_new_order', ['order_id' => $order->id]) }}
                </p>
            @else
                <p style="line-height: 24px; margin-bottom:15px;">
                    {{ $subject }}
                </p>
            @endif

            @php
                $redirect_url = (isset($order->id)) ? url('/seller/orders/view/'.$order->id): url('/seller/orders');
            @endphp
        @elseif($role == \App\Models\Role::$roleDeliveryBoy)

            <p style="line-height: 24px; margin-bottom:15px;">
                {{ __('mail_dear_comma_name', ['name' => $deliveryBoy->name]) }}
            </p>

            <p style="line-height: 24px; margin-bottom:15px;">
                {{ __('mail_you_have_been_assigned_new_order', ['order_id' => $order->id]) }}
            </p>

            <p style="line-height: 24px; margin-bottom:15px;">

                {{ __('mail_estimated_delivery_time_is', ['time' => $order->delivery_time]) }}
            </p>

            <p style="line-height: 24px; margin-bottom:15px;">
                {{ $subject }}
            </p>

            @php
                $redirect_url = (isset($order->id)) ? url('/delivery_boy/orders/view/'.$order->id): url('/delivery_boy/orders');
            @endphp
        @else

            <p style="line-height: 24px; margin-bottom:15px;">
                {{ __('mail_dear_comma_name', ['name' => $admin->name]) }}
            </p>

            @if($order->active_status == \App\Models\OrderStatusList::$received)
                <p style="line-height: 24px; margin-bottom:15px;">
                    {{ __('mail_you_have_received_new_order', ['order_id' => $order->id]) }}
                </p>
            @else
                <p style="line-height: 24px; margin-bottom:15px;">
                    {{ $subject }}
                </p>
            @endif
            @php
                $redirect_url = (isset($order->id)) ? url('/orders/view/'.$order->id): url('/orders');
            @endphp
        @endif

        <a href="{{ $redirect_url }}" style="color: #ffffff; text-decoration: none;">
            <table border="0" align="center" width="180" cellpadding="0" cellspacing="0" bgcolor="#37a279" style="margin-bottom:20px;">
                <tr>
                    <td height="10" style="font-size: 10px; line-height: 10px;">&nbsp;</td>
                </tr>
                <tr>
                    <td align="center" style="color: #ffffff; font-size: 14px; font-family: 'Work Sans', Calibri, sans-serif; line-height: 22px; letter-spacing: 2px;">
                        <!-- main section button -->
                        <div style="line-height: 22px;">
                            {{ __('check_it_out') }}
                        </div>
                    </td>
                </tr>
                <tr>
                    <td height="10" style="font-size: 10px; line-height: 10px;">&nbsp;</td>
                </tr>
            </table>
        </a>
    @endif
@endif
