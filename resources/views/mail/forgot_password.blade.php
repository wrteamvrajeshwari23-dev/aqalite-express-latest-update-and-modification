<!--<h1 style="line-height: 24px; margin-bottom:15px; font-size: 20px;">Forgot Password </h1>-->
<h1 style="line-height: 24px; margin-bottom:15px; font-size: 20px;">{{ ucwords(str_replace('_', ' ', $type)) }} </h1>

{{ __('hello') }},<br><br>

{{ __('mail_password_reset_request_text') }}<br>

<br>
@php
    // Built from APP_URL, not from the request Host header: a forged Host must not decide where the reset link points.
    $resetBase = rtrim((string) config('app.url'), '/');
    $resetBase = ($resetBase === '' || $resetBase === 'http://localhost') ? url('/') : $resetBase;
@endphp
<a href="{{ $resetBase . '/reset-password?token=' . $token }}">{{ __('reset_password') }}</a>

<br><br>
{{ __('mail_password_reset_ignore_text') }}
