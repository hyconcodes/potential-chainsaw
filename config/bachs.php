<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Bachs.io
    |--------------------------------------------------------------------------
    |
    | Card and bank-transfer payments for coin plans. The fake gateway is used
    | in tests and local development so no real money moves.
    |
    */

    'base_url' => env('BACHS_BASE_URL', 'https://sandbox-api.bachs.io'),

    'api_key' => env('BACHS_API_KEY'),

    'webhook_secret' => env('BACHS_WEBHOOK_SECRET'),

    'webhook_tolerance' => (int) env('BACHS_WEBHOOK_TOLERANCE', 300),

    'currency' => env('BACHS_CURRENCY', 'NGN'),

    'timeout' => (int) env('BACHS_TIMEOUT', 15),

    'fake' => (bool) env('BACHS_FAKE', false),

];
