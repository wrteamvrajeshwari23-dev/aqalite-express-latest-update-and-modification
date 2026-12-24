@php
    $app_name = \App\Models\Setting::get_value('app_name');
    $currency = \App\Models\Setting::get_value('currency') ?? '$';
    $support_email = \App\Models\Setting::get_value('support_email');
    $support_number = \App\Models\Setting::get_value('support_number');
@endphp

@if(isset($customer) && isset($returnRequest))
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_name_comma', ['name' => $customer->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {!! __('mail_return_request_status_text', ['id' => e($returnRequest->id), 'order_id' => e($returnRequest->order_id), 'status' => '<strong>' . e($status_name) . '</strong>']) !!}
    </p>

    @if($returnRequest->status == \App\Models\ReturnStatusList::$rApproved)
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_return_approved_text', ['app_name' => $app_name]) }}
        </p>
    @elseif($returnRequest->status == \App\Models\ReturnStatusList::$rRejected)
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_return_rejected_text') }}
        </p>
    @elseif($returnRequest->status == \App\Models\ReturnStatusList::$rDeliveryBoyAssigned)
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_return_delivery_boy_assigned_text') }}
        </p>
    @elseif($returnRequest->status == \App\Models\ReturnStatusList::$rOutForPickup)
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_return_out_for_pickup_text') }}
        </p>
    @elseif($returnRequest->status == \App\Models\ReturnStatusList::$rReceivedFromCustomer)
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_return_received_text') }}
        </p>
    @elseif($returnRequest->status == \App\Models\ReturnStatusList::$rCancelled)
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_return_cancelled_text') }}
        </p>
    @elseif($returnRequest->status == \App\Models\ReturnStatusList::$rReturnToSeller)
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_return_sent_to_seller_text') }}
        </p>
    @endif

    <div style="background-color: #f8f9fa; padding: 20px; border-radius: 5px; margin: 20px 0;">
        <h3 style="color: #333; margin-bottom: 15px;">{{ __('return_request_details') }}</h3>
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('return_request_id') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">#{{ $returnRequest->id }}</td>
            </tr>
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('order_id') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">#{{ $returnRequest->order_id }}</td>
            </tr>
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('status') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">{{ $status_name }}</td>
            </tr>
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('request_date') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">{{ $returnRequest->created_at->format('M d, Y H:i') }}</td>
            </tr>
            @if($returnRequest->remarks)
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('remarks') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">{{ $returnRequest->remarks }}</td>
            </tr>
            @endif
        </table>
    </div>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_thank_you_for_choosing', ['app_name' => $app_name]) }}
    </p>

    <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee;">
        <p style="font-size: 12px; color: #666; margin-bottom: 5px;">
            <strong>{{ __('support_information') }}:</strong>
        </p>
        @if($support_email)
        <p style="font-size: 12px; color: #666; margin-bottom: 5px;">
            {{ __('email') }}: {{ $support_email }}
        </p>
        @endif
        @if($support_number)
        <p style="font-size: 12px; color: #666; margin-bottom: 5px;">
            {{ __('phone') }}: {{ $support_number }}
        </p>
        @endif
    </div>

@else
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_return_request_error') }}
    </p>
@endif
