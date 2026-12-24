<?php

/*
 | Add-ons (Settings > Add-ons): optional packages such as the Shiprocket courier add-on, installed from a zip that is
 | unlocked with its own purchase code. Ported from SnapBuy; the purchase code is checked with the WRTeam Validator using
 | this product's key (X-Product-Key: egrocer).
 */
return [
    // Master switch: false = no add-on is loaded (they stay installed).
    'enabled' => env('PLUGINS_ENABLED', true),

    // Installed add-ons live in app/Modules/<slug> (namespace App\Modules\<Studly>). Update packages of the main app
    // must not ship or delete this folder.
    'path' => app_path('Modules'),

    // WRTeam Validator: GET /api/plugins?product_slug= (catalog) and GET /plugin/{scope}/{slug} (purchase code check).
    'validator_url' => env('PLUGIN_VALIDATOR_URL', 'https://validator.wrteam.in'),
    'product_key' => env('PLUGIN_PRODUCT_KEY', 'egrocer'),
    'product_slug' => env('PLUGIN_PRODUCT_SLUG', 'egrocer'),

    // Catalog answers are cached this long (the Validator allows 300 s and answers 304 to If-None-Match).
    'catalog_ttl' => 300,

    // Purchase codes are checked again this often (scheduled `plugins:verify-licences`). Only a clear refusal by the
    // Validator switches an add-on off; an unreachable Validator never does.
    'recheck_days' => 7,

    'install' => [
        'max_zip_kb' => 102400,       // upload limit
        'max_entries' => 2000,        // files in the zip
        'max_total_bytes' => 200 * 1024 * 1024,
        'max_ratio' => 200,           // compression ratio per file (zip bombs)
        'php_dirs' => ['app'],        // PHP is accepted only under these top folders of the package
    ],

    // Shown when the Validator catalog can not be reached (and as extra details for listed add-ons).
    'catalog' => [
        'shiprocket' => [
            'slug' => 'shiprocket',
            // Name on the WRTeam Validator (purchase code check: /plugin/egrocer/emarket-shiprocket-add-on).
            'validator_slug' => env('PLUGIN_SHIPROCKET_VALIDATOR_SLUG', 'emarket-shiprocket-add-on'),
            'name' => 'Shiprocket',
            'type' => 'shipping',
            'description' => 'shiprocket_addon_description',
            'tagline' => 'shiprocket_addon_tagline',
            'highlights' => ['shiprocket_highlight_rates', 'shiprocket_highlight_booking', 'shiprocket_highlight_tracking', 'shiprocket_highlight_seller_accounts'],
            'icon' => 'fas fa-shipping-fast',
            // Where "Buy now" sends the admin while the add-on is not installed (a Validator marketplace / CodeCanyon
            // link wins when the Validator lists one).
            'buy_url' => env('PLUGIN_SHIPROCKET_BUY_URL', 'https://marketplace.wrteam.in/'),
        ],
    ],
];
