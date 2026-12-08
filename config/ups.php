<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | Every connection is one application registered on developer.ups.com
    | (client id and secret, OAuth client credentials) together with the
    | six-character UPS account (shipper) number that pays for shipments.
    | "sandbox" switches to the Customer Integration Environment
    | (wwwcie.ups.com) instead of onlinetools.ups.com.
    |
    | Use Ups::connection('name') for another account and Ups::using([...])
    | for credentials stored at runtime, for example per tenant. Options
    | outside "connections" are shared and can be overridden per connection.
    |
    */

    'default' => env('UPS_CONNECTION', 'default'),

    'connections' => [

        'default' => [
            'client_id' => env('UPS_CLIENT_ID'),
            'client_secret' => env('UPS_CLIENT_SECRET'),
            'account_number' => env('UPS_ACCOUNT_NUMBER'),
            'sandbox' => env('UPS_SANDBOX', false),

            // Default shipper printed on labels and used for pickups.
            'shipper' => [
                'name' => env('UPS_SHIPPER_NAME'),
                'attention_name' => env('UPS_SHIPPER_CONTACT'),
                'phone' => env('UPS_SHIPPER_PHONE'),
                'email' => env('UPS_SHIPPER_EMAIL'),
                'address' => env('UPS_SHIPPER_ADDRESS'),
                'city' => env('UPS_SHIPPER_CITY'),
                'postal_code' => env('UPS_SHIPPER_POSTAL_CODE'),
                'country_code' => env('UPS_SHIPPER_COUNTRY', 'PL'),
                'state_code' => env('UPS_SHIPPER_STATE'),
                'tax_id' => env('UPS_SHIPPER_TAX_ID'),
            ],
        ],

        // 'second-account' => [
        //     'client_id' => env('UPS_SECOND_CLIENT_ID'),
        //     'client_secret' => env('UPS_SECOND_CLIENT_SECRET'),
        //     'account_number' => env('UPS_SECOND_ACCOUNT_NUMBER'),
        // ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Shipments
    |--------------------------------------------------------------------------
    |
    | "units": metric (KGS, CM) or imperial (LBS, IN) for weights and
    | dimensions. "label_format": GIF, ZPL, EPL or SPL; PDF labels are
    | available through Ups::recoverLabel(). "locale" is used by tracking
    | and the locator; "timezone" reads scan times that carry no offset.
    |
    */

    'units' => env('UPS_UNITS', 'metric'),

    'label_format' => env('UPS_LABEL_FORMAT', 'GIF'),

    'locale' => env('UPS_LOCALE', 'en_US'),

    'timezone' => env('UPS_TIMEZONE', 'UTC'),

    /*
    |--------------------------------------------------------------------------
    | Transport
    |--------------------------------------------------------------------------
    |
    | Read-only calls (tracking, rating, address validation, locator, label
    | recovery) and token requests are retried on connection errors, HTTP
    | 429 and 5xx with an exponential delay: "attempts" is the total number
    | of tries (1 disables retrying), "sleep" the first delay in
    | milliseconds. Shipments, voids, pickups and paperless uploads are
    | never retried. Tokens are cached in the given cache store until
    | shortly before they expire. "transaction_source" is sent in the
    | transactionSrc header.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'timeout' => (int) env('UPS_TIMEOUT', 30),

    'retry' => [
        'attempts' => (int) env('UPS_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('UPS_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('UPS_LOG_CHANNEL'),
    ],

    'transaction_source' => env('UPS_TRANSACTION_SOURCE', 'beziworld-laravel-ups'),

    'cache' => [
        'store' => env('UPS_CACHE_STORE'),
        'prefix' => 'ups',
    ],

    /*
    |--------------------------------------------------------------------------
    | Status tracking
    |--------------------------------------------------------------------------
    |
    | "php artisan ups:track" tracks the given numbers, or the numbers
    | returned by the resolver when none are given, and dispatches
    | ShipmentStatusChanged when a status differs from the last one seen.
    | The resolver is an invokable class resolved from the container that
    | returns an iterable of tracking numbers, for example the packages of
    | undelivered orders. The last status of every number is kept in the
    | given cache store for "ttl" seconds (30 days by default).
    |
    */

    'tracking' => [
        'resolver' => env('UPS_TRACKING_RESOLVER'),
        'cache_store' => env('UPS_TRACKING_CACHE_STORE'),
        'ttl' => (int) env('UPS_TRACKING_TTL', 60 * 60 * 24 * 30),
    ],

    // API versions; override when UPS publishes a newer release.
    'versions' => [
        'ship' => 'v2409',
        'void' => 'v2409',
        'label_recovery' => 'v1',
        'rating' => 'v2409',
        'tracking' => 'v1',
        'address_validation' => 'v2',
        'locator' => 'v3',
        'pickup' => 'v2409',
        'paperless' => 'v2',
    ],

];
