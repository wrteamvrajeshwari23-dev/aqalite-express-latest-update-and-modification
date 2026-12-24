<?php

return [

    'echopay' => [
        'key' => env('ECHOPAY_API_KEY'),
        'base_url' => env('ECHOPAY_BASE_URL', 'https://dev.cloud.echopay.co.uk'),
    ],

    'uber' => [
        'client_id' => env('UBER_DIRECT_CLIENT_ID'),
        'client_secret' => env('UBER_DIRECT_CLIENT_SECRET'),
        'customer_id' => env('UBER_DIRECT_CUSTOMER_ID'),
        'webhook_secret' => env('UBER_DIRECT_WEBHOOK_SECRET'),
        'country' => env('UBER_DIRECT_COUNTRY', 'GB'),
        'dial_code' => env('UBER_DIRECT_DIAL_CODE', '44'),
        'robo_courier' => env('UBER_DIRECT_ROBO_COURIER', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'stripe' => [
        'model'  => 'App\Models\User',
        'key'    => env('STRIPE_API_PUBLIC'),
        'secret' => env('STRIPE_API_SECRET'),
    ],

    // AI providers (Settings > AI Settings). A "Custom" base URL on this server's own network (a local Ollama) is
    // refused unless the server owner allows it here; the panel cannot switch it on.
    'ai' => [
        'allow_internal_base_url' => env('AI_ALLOW_INTERNAL_BASE_URL', false),
    ],

];
