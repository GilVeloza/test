<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mews Connector API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for connecting to the Mews Connector API.
    | Demo environment: https://api.mews-demo.com
    | Production environment: https://api.mews.com
    |
    */

    'api_url' => env('MEWS_API_URL', 'https://api.mews-demo.com'),

    'client_token' => env('MEWS_CLIENT_TOKEN'),

    'access_token' => env('MEWS_ACCESS_TOKEN'),

    'client_name' => env('MEWS_CLIENT_NAME', 'HiJiffy Mews Integration 1.0.0'),

    'default_service_id' => env('MEWS_DEFAULT_SERVICE_ID', 'bd26d8db-86da-4f96-9efc-e5a4654a4a94'),

    /*
    |--------------------------------------------------------------------------
    | Request Timeout
    |--------------------------------------------------------------------------
    |
    | The maximum number of seconds to wait for a response from the Mews API.
    |
    */

    'timeout' => env('MEWS_TIMEOUT', 30),

    'retry_times' => env('MEWS_RETRY_TIMES', 3),

    'retry_sleep' => env('MEWS_RETRY_SLEEP', 500),

];
