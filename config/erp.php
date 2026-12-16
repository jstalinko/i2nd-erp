<?php

return [
    /*
    |--------------------------------------------------------------------------
    | POS & Sales Business Rules (Configurable — TODO: confirm with business)
    |--------------------------------------------------------------------------
    */
    'pos' => [
        'max_discount_percent_without_approval' => (string) env('ERP_POS_MAX_DISCOUNT_PERCENT', '10.00'),
        'allow_credit_sales' => (bool) env('ERP_POS_ALLOW_CREDIT_SALES', false),
        'default_tax_percent' => (string) env('ERP_POS_DEFAULT_TAX_PERCENT', '0.00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stock Transfer Business Rules (Configurable — Maker-Checker)
    |--------------------------------------------------------------------------
    */
    'transfer' => [
        'enforce_maker_checker' => (bool) env('ERP_TRANSFER_MAKER_CHECKER', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Service & Repair Business Rules (Configurable Warranty)
    |--------------------------------------------------------------------------
    */
    'service' => [
        'default_warranty_days' => (int) env('ERP_SERVICE_WARRANTY_DAYS', 30),
        'default_warranty_terms' => (string) env(
            'ERP_SERVICE_WARRANTY_TERMS',
            'Garansi service berlaku untuk kerusakan yang sama; tidak mencakup kerusakan fisik, cairan, atau segel rusak.'
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Used Phone Procurement Business Rules (Configurable)
    |--------------------------------------------------------------------------
    */
    'used_phone' => [
        'condition_grades' => ['LIKE_NEW', 'GOOD', 'FAIR', 'DEFECTIVE'],
        'max_price_without_approval' => (string) env('ERP_USED_PHONE_MAX_PRICE_WITHOUT_APPROVAL', '5000000.00'),
        'require_qc_before_available' => (bool) env('ERP_USED_PHONE_REQUIRE_QC', true),
    ],
];
