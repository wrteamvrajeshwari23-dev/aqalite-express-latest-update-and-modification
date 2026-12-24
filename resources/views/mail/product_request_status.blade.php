@extends('layouts.mail')

@section('content')
@php
    $app_name = \App\Models\Setting::get_value('app_name');
    $currency = \App\Models\Setting::get_value('currency') ?? '$';
    $support_email = \App\Models\Setting::get_value('support_email');
    $support_number = \App\Models\Setting::get_value('support_number');
@endphp

@if(isset($customer) && isset($productRequest))
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_dear_name_comma', ['name' => $customer->name]) }}
    </p>

    <p style="line-height: 24px; margin-bottom: 15px;">
        {!! __('mail_product_request_status_text', ['id' => e($productRequest->id), 'status' => '<strong>' . e(ucfirst($productRequest->status)) . '</strong>']) !!}
    </p>

    @if($productRequest->status === 'accepted' && $productRequest->product)
        <p style="line-height: 24px; margin-bottom: 15px;">
            🎉 {{ __('mail_product_request_accepted_text') }}
        </p>
        <p style="line-height: 24px; margin-bottom: 15px;">
            <strong>{{ __('product_name') }}:</strong> {{ $productRequest->product->name }}<br>
            @if($productRequest->product->seller)
                <strong>{{ __('added_by') }}:</strong> {{ $productRequest->product->seller->name }}
            @endif
        </p>
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_product_request_find_in_store') }}
        </p>
    @elseif($productRequest->status === 'rejected')
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_product_request_rejected_text') }}
        </p>
        @if($productRequest->admin_notes)
            <p style="line-height: 24px; margin-bottom: 15px;">
                <strong>{{ __('reason') }}:</strong> {{ $productRequest->admin_notes }}
            </p>
        @endif
        <p style="line-height: 24px; margin-bottom: 15px;">
            {{ __('mail_product_request_submit_another') }}
        </p>
    @endif

    <div style="background-color: #f8f9fa; padding: 20px; border-radius: 5px; margin: 20px 0;">
        <h3 style="color: #333; margin-bottom: 15px;">{{ __('product_request_details') }}</h3>
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('request_id') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">#{{ $productRequest->id }}</td>
            </tr>
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('status') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">{{ ucfirst($productRequest->status) }}</td>
            </tr>
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('submitted') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">{{ $productRequest->created_at->format('M d, Y H:i') }}</td>
            </tr>
            @if($productRequest->product)
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('product_name') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">{{ $productRequest->product->name }}</td>
            </tr>
            @endif
            @if($productRequest->admin_notes)
            <tr>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;"><strong>{{ __('admin_notes') }}:</strong></td>
                <td style="padding: 8px; border-bottom: 1px solid #ddd;">{{ $productRequest->admin_notes }}</td>
            </tr>
            @endif
        </table>
    </div>

    @if($productRequest->description)
        <div style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;">
            <h3 style="color: #333; margin-bottom: 10px;">{{ __('your_description') }}:</h3>
            <p style="line-height: 24px; margin-bottom: 0; font-style: italic;">
                "{{ $productRequest->description }}"
            </p>
        </div>
    @endif

    <p style="line-height: 24px; margin-bottom: 15px;">
        {{ __('mail_product_request_thank_you') }}
    </p>

@else
    <p style="line-height: 24px; margin-bottom:15px;">
        {{ __('mail_product_request_error') }}
    </p>
@endif
@endsection
