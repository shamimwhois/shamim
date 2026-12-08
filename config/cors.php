<?php

declare(strict_types=1);

$defaultOrigins = implode(',', [
    (string) env('APP_URL', 'http://localhost:8000'),
    'https://shamimstack.com',
    'https://www.shamimstack.com',
]);

$configuredOrigins = array_values(array_unique(array_filter(
    array_map(
        static fn (string $origin): string => rtrim(trim($origin), '/'),
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', $defaultOrigins)),
    ),
    static fn (string $origin): bool => $origin !== '' && $origin !== '*',
)));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Strictly enforces explicit trusted origins — never combines wildcard '*'
    | with supports_credentials => true.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $configuredOrigins !== [] ? $configuredOrigins : ['http://localhost:8000'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'Origin',
        'X-Requested-With',
        'X-CSRF-TOKEN',
        'X-XSRF-TOKEN',
        'X-Assistant-Token',
        'X-Telegram-Init-Data',
    ],

    'exposed_headers' => [],

    'max_age' => 600,

    'supports_credentials' => true,

];
