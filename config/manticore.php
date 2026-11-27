<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Query builder connection (ManticoreQL / MySQL protocol, port 9306)
    |--------------------------------------------------------------------------
    |
    | Used by ManticoreDb (built-in query builder in src/QueryBuilder/).
    |
    */
    'defaultConnection' => env('MANTICORE_CONNECTION', 'default'),

    'connections' => [
        'default' => [
            'host' => env('MANTICORE_HOST', env('MANTICORE_MYSQL_HOST', '127.0.0.1')),
            'port' => (int) env('MANTICORE_PORT', env('MANTICORE_MYSQL_PORT', 9306)),
            'username' => env('MANTICORE_USER'),
            'password' => env('MANTICORE_PASS'),
            'timeout' => (int) env('MANTICORE_TIMEOUT', 5),
            'prefix' => '',
            'force_prefix' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP client connection (HTTP JSON API, port 9308)
    |--------------------------------------------------------------------------
    |
    | Used by Manticore (manticoresoftware/manticoresearch-php).
    | Named connections are supported: Manticore::connection('name').
    |
    */
    'http' => [
        'default' => env('MANTICORE_HTTP_CONNECTION', 'default'),

        'connections' => [
            'default' => [
                'host' => env('MANTICORE_HTTP_HOST', '127.0.0.1'),
                'port' => (int) env('MANTICORE_HTTP_PORT', 9308),
                'timeout' => (int) env('MANTICORE_HTTP_TIMEOUT', 10),
                'connect_timeout' => (int) env('MANTICORE_HTTP_CONNECT_TIMEOUT', 10),
                'username' => env('MANTICORE_HTTP_USER'),
                'password' => env('MANTICORE_HTTP_PASS'),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | When enabled, the application logger is passed to both clients.
    |
    */
    'logging' => (bool) env('MANTICORE_LOGGING', false),
];
