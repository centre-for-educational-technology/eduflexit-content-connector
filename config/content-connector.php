<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content sources
    |--------------------------------------------------------------------------
    |
    | Repositories searched by ContentSearch, in this order. A source with a
    | `url` uses the HTTP search API described in docs/content-source-api.md;
    | a source with an empty url is skipped. A source with a `class` is
    | resolved from the container and must implement
    | EduFlexit\ContentConnector\Contracts\ContentSource.
    |
    */

    'sources' => [
        'vara' => [
            'url' => env('CONTENT_CONNECTOR_VARA_URL'),
            'username' => env('CONTENT_CONNECTOR_VARA_USERNAME'),
            'password' => env('CONTENT_CONNECTOR_VARA_PASSWORD'),
            'timeout' => 10,
        ],
        'sisuloome' => [
            'url' => env('CONTENT_CONNECTOR_SISULOOME_URL'),
            'username' => env('CONTENT_CONNECTOR_SISULOOME_USERNAME'),
            'password' => env('CONTENT_CONNECTOR_SISULOOME_PASSWORD'),
            'timeout' => 10,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Statement store
    |--------------------------------------------------------------------------
    |
    | Class implementing EduFlexit\ContentConnector\Contracts\StatementStore.
    | Required when the statement endpoint is enabled.
    |
    */

    'statement_store' => env('CONTENT_CONNECTOR_STATEMENT_STORE'),

    'statements' => [
        'max_bytes' => 65536,
        'max_context_keys' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | Off by default. When enabled:
    |   GET  /{prefix}/search?q=...  search all sources
    |   POST /{prefix}/statements    receive an xAPI statement from the browser
    |
    */

    'routes' => [
        'enabled' => env('CONTENT_CONNECTOR_ROUTES', false),
        'prefix' => 'content-connector',
        'search_middleware' => ['web', 'auth', 'throttle:60,1'],
        'statement_middleware' => ['web', 'auth', 'throttle:240,1'],
    ],

];
