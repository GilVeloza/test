<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dialogflow Configuration
    |--------------------------------------------------------------------------
    */

    'project_id' => env('DIALOGFLOW_PROJECT_ID'),

    'credentials_path' => env('DIALOGFLOW_CREDENTIALS_PATH'),

    'language_code' => env('DIALOGFLOW_LANGUAGE_CODE', 'en'),

    /*
    |--------------------------------------------------------------------------
    | Default Property ID for Chatbot
    |--------------------------------------------------------------------------
    |
    | The default property ID used when the chatbot queries availability.
    |
    */

    'default_property_id' => env('MEWS_DEFAULT_SERVICE_ID', 'bd26d8db-86da-4f96-9efc-e5a4654a4a94'),

];
