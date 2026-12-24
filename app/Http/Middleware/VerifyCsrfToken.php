<?php

namespace App\Http\Middleware;

// Laravel 13 renamed the CSRF middleware; VerifyCsrfToken is only a deprecated alias of this class.
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'webhook/razorpay',
        'webhook/stripe',
        'midtrans/callback',
        'phonepe/callback',
        'cashfree/callback',
        'paytabs/callback',
        'paytabs/redirect',
        'dpo/callback',
        'dpo/redirect',
        'webhook/uber',
        'plugin/*',
    ];
}
