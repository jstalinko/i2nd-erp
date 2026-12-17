<?php

$allowedOrigins = array_values(array_filter(
    array_map(
        static fn (string $origin): string => rtrim(trim($origin), '/'),
        explode(',', (string) env('PUBLIC_API_ALLOWED_ORIGINS', 'http://localhost:3000'))
    ),
    static fn (string $origin): bool => $origin !== ''
));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Restrict cross-origin access exclusively to Public API endpoints and
    | explicitly configured website origins. Never enable credentials with
    | wildcard origins.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [
        '#^https?://([a-z0-9-]+\.)*i2nd\.store(?::\d+)?$#i',
        '#^https?://(localhost|127\.0\.0\.1)(?::\d+)?$#i',
    ],

    'allowed_headers' => ['Accept', 'Content-Type', 'Origin', 'X-Requested-With'],

    'exposed_headers' => ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'Retry-After'],

    'max_age' => 3600,

    'supports_credentials' => false,

];
