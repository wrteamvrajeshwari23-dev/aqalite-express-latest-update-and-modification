<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Set by the login route as a plain httpOnly cookie and read raw by PanelTokenCookie (never by JavaScript).
        'panel_token',
        'panel_token_admin', 'panel_token_seller', 'panel_token_delivery_boy',
    ];
}
