
<h1 style="line-height: 24px; margin-bottom:15px; font-size: 20px;" >{{ ucwords($subject) }}  </h1>

@if($status == \App\Models\Seller::$statusRegistered)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $seller->name]) }}
    </p>
    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_registration_received_text') }}
    </p>
    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_registration_approval_follow_up') }}
    </p>
@endif

@if($status == \App\Models\Seller::$statusRejected)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $seller->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_profile_not_approved_text', ['status' => $status_name, 'app_name' => $app_name]) }}
    </p>

    @if(isset($seller->remark) && $seller->remark != "")
        <p style="line-height: 24px;margin-bottom:15px;">
            <strong>{{ __('reason') }} : </strong> {{ $seller->remark }}
        </p>
    @endif

    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_resubmit_request_text') }}
    </p>
@endif

@if($status == \App\Models\Seller::$statusBlocked)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $seller->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_account_blocked_text', ['app_name' => $app_name]) }}
    </p>

    @if(isset($seller->remark) && $seller->remark != "")
        <p style="line-height: 24px;margin-bottom:15px;">
            <strong>{{ __('reason') }} : </strong> {{ $seller->remark }}
        </p>
    @endif

    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_contact_admin_text') }}
    </p>
@endif

@if($status == \App\Models\Seller::$statusDeactivated)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $seller->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_profile_not_approved_text', ['status' => $status_name, 'app_name' => $app_name]) }}
    </p>

    @if(isset($seller->remark) && $seller->remark != "")
        <p style="line-height: 24px;margin-bottom:15px;">
            <strong>{{ __('reason') }} : </strong> {{ $seller->remark }}
        </p>
    @endif

    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_contact_admin_however_text') }}
    </p>
@endif

@if($status == \App\Models\Seller::$statusActive)
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_comma_name', ['name' => $seller->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_account_active_congratulations') }}
    </p>

    <p style="line-height: 24px;margin-bottom:15px;">
        {{ __('mail_account_active_offer_help') }}
    </p>

    <h1 style="line-height: 24px; margin-bottom:15px; font-size: 20px;"> {{ __('store_information') }} </h1>

    <table border="1" width="100%" cellpadding="0" cellspacing="0" bgcolor="ffffff">
        <tr>
            <td align="left"> {{ __('store_name') }} </td>
            <td align="left"> {{$seller->store_name}} </td>

            <td align="left"> {{ __('name') }} </td>
            <td align="left"> {{$seller->name}} </td>
        </tr>
        <tr>
            <td align="left"> {{ __('email') }} </td>
            <td align="left"> {{$seller->email}} </td>

            <td align="left"> {{ __('mobile') }} </td>
            <td align="left"> {{$seller->mobile}} </td>
        </tr>
    </table>

@endif
