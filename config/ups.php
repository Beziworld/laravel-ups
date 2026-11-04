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
    | Read-only calls are retried "retries" times on connection errors and
    | HTTP 5xx, waiting "retry_delay" milliseconds; shipments, voids,
    | pickups and paperless uploads are never retried. Tokens are cached in
    | the given cache store until shortly before they expire.
    | "transaction_source" is sent in the transactionSrc header.
    |
    */

    'timeout' => (int) env('UPS_TIMEOUT', 30),

    'retries' => (int) env('UPS_RETRIES', 2),

    'retry_delay' => (int) env('UPS_RETRY_DELAY', 500),

    'transaction_source' => env('UPS_TRANSACTION_SOURCE', 'beziworld-laravel-ups'),

    'cache' => [
        'store' => env('UPS_CACHE_STORE'),
        'prefix' => 'ups',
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
