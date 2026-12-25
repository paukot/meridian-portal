<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Portfolio Demo Mode
    |--------------------------------------------------------------------------
    |
    | Demo mode enables one-click login to the seeded personas and the demo
    | banner. The reset time is a UTC "HH:MM" string. Visitors can also reset
    | the demo themselves, but only once per cooldown for all visitors together.
    | Demo mode never enables the /api/testing endpoints.
    |
    */

    'demo_mode' => (bool) env('APP_DEMO_MODE', false),

    'demo_reset_enabled' => (bool) env('DEMO_RESET_ENABLED', false),

    'demo_reset_at' => env('DEMO_RESET_AT', '03:30'),

    'demo_reset_cooldown_minutes' => 30,

    /*
    |--------------------------------------------------------------------------
    | Trading Currencies
    |--------------------------------------------------------------------------
    |
    | ISO 4217 codes a vendor or company may use. Amounts are stored in
    | hundredths, so only add currencies with two decimals.
    |
    */

    'currencies' => ['USD', 'EUR', 'PLN'],

    /*
    |--------------------------------------------------------------------------
    | Quote Validity
    |--------------------------------------------------------------------------
    |
    | How many days an approved quote can be turned into an order before it
    | expires.
    |
    */

    'quote_validity_days' => 7,

    /*
    |--------------------------------------------------------------------------
    | Orders
    |--------------------------------------------------------------------------
    |
    | How many minutes a direct order holds stock while it waits for the vendor,
    | how many hours a repeated request gets the first response again, and at how
    | many available units the vendor dashboard lists a product as low on stock.
    |
    */

    'reservation_minutes' => 30,

    'idempotency_hours' => 24,

    'low_stock_threshold' => 10,

    /*
    |--------------------------------------------------------------------------
    | Credit Warning
    |--------------------------------------------------------------------------
    |
    | The finance dashboard lists companies that used at least this share of
    | their credit limit, in percent.
    |
    */

    'credit_warning_percent' => 80,

    /*
    |--------------------------------------------------------------------------
    | Bulk Imports
    |--------------------------------------------------------------------------
    |
    | How many products rows one uploaded order file may have.
    |
    */

    'bulk_import_max_rows' => 5_000,

    /*
    |--------------------------------------------------------------------------
    | Document Lines
    |--------------------------------------------------------------------------
    |
    | How many lines one quote, order or shipment may have. An import with more
    | valid rows than this cannot be turned into a quote.
    |
    */

    'max_lines' => 1_000,

];
