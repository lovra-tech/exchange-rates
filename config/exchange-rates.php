<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Lovra Exchange Rates API base URL
    |--------------------------------------------------------------------------
    */
    'base_url' => env('LOVRA_EXCHANGE_URL', 'https://exchange.lovra-tech.com'),

    /*
    |--------------------------------------------------------------------------
    | License key (future)
    |--------------------------------------------------------------------------
    | Lovra Tech will activate centralized licensing later. Set the key here
    | once issued - the package already forwards it with every request, so
    | no code changes will be needed when licensing goes live.
    */
    'license_key' => env('LOVRA_EXCHANGE_LICENSE_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Cache TTL in seconds
    |--------------------------------------------------------------------------
    | Rates update roughly every 8 hours on the server. Caching responses
    | for a few minutes protects the shared service and makes your app faster.
    */
    'cache_ttl' => (int) env('LOVRA_EXCHANGE_CACHE_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Laravel cache store
    |--------------------------------------------------------------------------
    | null uses your default cache store. Set a store name to isolate.
    */
    'cache_store' => env('LOVRA_EXCHANGE_CACHE_STORE'),

    /*
    |--------------------------------------------------------------------------
    | HTTP timeout in seconds
    |--------------------------------------------------------------------------
    */
    'timeout' => (int) env('LOVRA_EXCHANGE_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | Currencies table name (Laravel currency management module)
    |--------------------------------------------------------------------------
    | The optional database module stores merchant-managed currencies here.
    | Change it before running the migration if your product already uses
    | a different table name.
    */
    'currencies_table' => env('LOVRA_CURRENCIES_TABLE', 'currencies'),
];
