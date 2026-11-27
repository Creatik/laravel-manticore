<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Legacy MySQL protocol keys (optional)
    |--------------------------------------------------------------------------
    |
    | Kept for config BC. The primary API uses HTTP (see "http" below).
    | Table prefix is also read from connections.default when http has none.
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
            'prefix' => env('MANTICORE_PREFIX', ''),
            'force_prefix' => (bool) env('MANTICORE_FORCE_PREFIX', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP client (primary) — JSON API, port 9308
    |--------------------------------------------------------------------------
    |
    | Used by Manticore / ManticoreDb Laravel Query and Model.
    | Named connections: Manticore::connection('name').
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
                'prefix' => env('MANTICORE_PREFIX', ''),
                'force_prefix' => (bool) env('MANTICORE_FORCE_PREFIX', false),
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
