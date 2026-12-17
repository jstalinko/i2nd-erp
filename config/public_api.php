<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public Company Scope
    |--------------------------------------------------------------------------
    |
    | Optional company code served by the Public API. When null, the first
    | active company in the ERP database is resolved.
    |
    */
    'company_code' => env('PUBLIC_API_COMPANY_CODE'),

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting (Requests per Minute per Client IP)
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'general' => (int) env('PUBLIC_API_RATE_LIMIT', 120),
        'search' => (int) env('PUBLIC_API_SEARCH_RATE_LIMIT', 60),
        'availability' => (int) env('PUBLIC_API_AVAILABILITY_RATE_LIMIT', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Inventory Visibility & Stock Status Rules
    |--------------------------------------------------------------------------
    |
    | Locked decisions:
    | - Only sellable active warehouses (STORE, MAIN) are counted.
    | - Exact numeric stock counts are NOT exposed publicly; only availability
    |   status labels (available, low_stock, out_of_stock) are returned.
    |
    */
    'inventory' => [
        'sellable_warehouse_types' => array_values(array_filter(
            array_map(
                static fn (string $type): string => strtoupper(trim($type)),
                explode(',', (string) env('PUBLIC_API_SELLABLE_WAREHOUSE_TYPES', 'STORE,MAIN'))
            )
        )),
        'expose_exact_stock_count' => (bool) env('PUBLIC_API_EXPOSE_EXACT_STOCK', false),
        'default_low_stock_threshold' => (int) env('PUBLIC_API_LOW_STOCK_THRESHOLD', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Pricing Policy
    |--------------------------------------------------------------------------
    */
    'pricing' => [
        'show_public_price' => (bool) env('PUBLIC_API_SHOW_PRICE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pagination Limits
    |--------------------------------------------------------------------------
    */
    'pagination' => [
        'default_per_page' => 20,
        'max_per_page' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Cache-Control TTLs (seconds)
    |--------------------------------------------------------------------------
    */
    'cache_ttl' => [
        'health' => 0,
        'public_config' => 300,
        'branches' => 300,
        'taxonomy' => 300,
        'products' => 30,
        'search' => 30,
        'availability' => 10,
    ],

];
