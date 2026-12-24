<?php

/*
 * Raw .env values read by app code. app code must not call env() directly: once `php artisan config:cache` is run,
 * env() returns null outside config files. Each key mirrors env('X') exactly (null when unset), so callers keep their
 * own defaults with `config('runtime.x') ?? <default>` and behave exactly as before.
 */
return [
    'app_name' => env('APP_NAME'),
    'app_url' => env('APP_URL'),
    'demo_mode' => env('DEMO_MODE'),
    'demo_owner_email' => env('DEMO_OWNER_EMAIL'),
    'dev_mode' => env('DEV_MODE'),
    'panel_auth_debug' => env('PANEL_AUTH_DEBUG'),
    'paypal_base_url' => env('PAYPAL_BASE_URL'),
    'paypal_username' => env('PAYPAL_USERNAME'),
    'paypal_password' => env('PAYPAL_PASSWORD'),
];
