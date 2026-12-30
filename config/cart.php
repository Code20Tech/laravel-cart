<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Driver
    |--------------------------------------------------------------------------
    | Supported: "session", "cookie", "database"
    |
    | - session:  Server-side session storage (default). Best for web apps.
    | - cookie:   Encrypted cookie storage. Works for guests and SPAs.
    | - database: Persistent storage. Best for authenticated users and
    |             cross-device cart recovery.
    */
    'driver' => env('CART_DRIVER', 'session'),

    /*
    |--------------------------------------------------------------------------
    | Cookie Driver Settings
    |--------------------------------------------------------------------------
    */
    'cookie' => [
        'name' => env('CART_COOKIE_NAME', 'code20_shopping_cart'),
        'lifetime' => env('CART_COOKIE_LIFETIME', 60 * 24 * 30), // 30 days
        'path' => '/',
        'domain' => null,
        'secure' => env('CART_COOKIE_SECURE', false),
        'http_only' => true,
        'same_site' => 'lax',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Driver Settings
    |--------------------------------------------------------------------------
    */
    'database' => [
        'connection' => env('CART_DB_CONNECTION'),
        'carts_table' => 'carts',
        'items_table' => 'cart_items',
    ],

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    */
    'currency' => env('CART_CURRENCY', 'ZAR'),

    /*
    |--------------------------------------------------------------------------
    | Remember Me
    |--------------------------------------------------------------------------
    | When enabled, authenticated users' carts are automatically restored
    | from the database when their session expires but they remain logged
    | in via the "remember me" cookie.
    */
    'remember_me' => env('CART_REMEMBER_ME', true),

    /*
    |--------------------------------------------------------------------------
    | Price Snapshot
    |--------------------------------------------------------------------------
    | When enabled, the cart item stores the product name and price at the
    | moment it was added. This is critical for accurate reporting.
    */
    'snapshot_prices' => true,
];