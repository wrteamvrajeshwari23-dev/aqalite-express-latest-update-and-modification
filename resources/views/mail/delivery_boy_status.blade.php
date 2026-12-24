<h1 style="line-height: 24px; margin-bottom:15px; font-size: 20px;" >{{ ucwords($subject) }}  </h1>

@if($status == \App\Models\DeliveryBoy::$statusRegistered)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $delivery_boy->name]) }}
    </p>
    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_registration_received_text') }}
    </p>
    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_registration_approval_follow_up') }}
    </p>
@endif

@if($status == \App\Models\DeliveryBoy::$statusRejected)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $delivery_boy->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_profile_not_approved_text', ['status' => $status_name, 'app_name' => $app_name]) }}
    </p>

    @if(isset($delivery_boy->remark) && $delivery_boy->remark != "")
        <p style="line-height: 24px;margin-bottom:15px;">
            <strong>{{ __('reason') }} : </strong> {{ $delivery_boy->remark }}
        </p>
    @endif

    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_resubmit_request_text') }}
    </p>
@endif

@if($status == \App\Models\DeliveryBoy::$statusBlocked)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $delivery_boy->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_account_blocked_text', ['app_name' => $app_name]) }}
    </p>

    @if(isset($delivery_boy->remark) && $delivery_boy->remark != "")
        <p style="line-height: 24px;margin-bottom:15px;">
            <strong>{{ __('reason') }} : </strong> {{ $delivery_boy->remark }}
        </p>
    @endif

    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_contact_admin_text') }}
    </p>
@endif

@if($status == \App\Models\DeliveryBoy::$statusDeactivated)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $delivery_boy->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_profile_not_approved_text', ['status' => $status_name, 'app_name' => $app_name]) }}
    </p>

    @if(isset($delivery_boy->remark) && $delivery_boy->remark != "")
        <p style="line-height: 24px;margin-bottom:15px;">
            <strong>{{ __('reason') }} : </strong> {{ $delivery_boy->remark }}
        </p>
    @endif

    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_contact_admin_however_text') }}
    </p>
@endif

@if($status == \App\Models\DeliveryBoy::$statusActive)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $delivery_boy->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_account_active_congratulations') }}
    </p>

    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_account_active_offer_help') }}
    </p>

    <h1 style="line-height: 24px; margin-bottom:15px; font-size: 20px;"> {{ __('your_profile_details') }} </h1>

    <table border="1" width="100%" cellpadding="0" cellspacing="0" bgcolor="ffffff">
        <tr>
            <td align="left"> {{ __('name') }} </td>
            <td align="left"> {{$delivery_boy->name}} </td>

            <td align="left"> {{ __('date_of_birth_lower') }} </td>
            <td align="left"> {{$delivery_boy->dob}} </td>
        </tr>
        <tr>
            <td align="left"> {{ __('email') }} </td>
            <td align="left"> {{$delivery_boy->email}} </td>

            <td align="left"> {{ __('mobile') }} </td>
            <td align="left"> {{$delivery_boy->mobile}} </td>
        </tr>
    </table>

@endif

