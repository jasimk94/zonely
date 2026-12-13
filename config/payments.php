<?php

/*
| Payment gateways. Endpoint paths are configuration, not code: confirm the current bKash
| Tokenized Checkout API version, credentials and callback requirements with bKash during
| merchant onboarding, then set them via environment variables.
*/
return [
    'default' => env('PAYMENT_GATEWAY', 'bkash'),

    'gateways' => [
        'bkash' => [
            'driver' => env('BKASH_DRIVER', 'fake'), // bkash | fake (local/sandbox simulator)
            'base_url' => env('BKASH_BASE_URL', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'),
            'app_key' => env('BKASH_APP_KEY'),
            'app_secret' => env('BKASH_APP_SECRET'),
            'username' => env('BKASH_USERNAME'),
            'password' => env('BKASH_PASSWORD'),
            'timeout' => 30,
            // tokenized = Tokenized Checkout (bKash hosted page, bkashURL redirect)
            // checkout  = Checkout (bKash popup via checkout.js on our page)
            'product' => env('BKASH_PRODUCT', 'tokenized'),
            'script_urls' => [
                'sandbox' => env('BKASH_SCRIPT_URL_SANDBOX', 'https://scripts.sandbox.bka.sh/versions/1.2.0-beta/checkout/bKash-checkout-sandbox.js'),
                'live' => env('BKASH_SCRIPT_URL_LIVE', 'https://scripts.pay.bka.sh/versions/1.2.0-beta/checkout/bKash-checkout.js'),
            ],
            'paths' => [
                'grant' => env('BKASH_PATH_GRANT', '/tokenized/checkout/token/grant'),
                'refresh' => env('BKASH_PATH_REFRESH', '/tokenized/checkout/token/refresh'),
                'create' => env('BKASH_PATH_CREATE', '/tokenized/checkout/create'),
                'execute' => env('BKASH_PATH_EXECUTE', '/tokenized/checkout/execute'),
                'status' => env('BKASH_PATH_STATUS', '/tokenized/checkout/payment/status'),
                'refund' => env('BKASH_PATH_REFUND', '/tokenized/checkout/payment/refund'),
            ],
        ],
    ],
];
