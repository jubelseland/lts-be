<?php

return [
    'base_url' => env('BTN_BASE_URL'),
    'institution_code' => env('BTN_INSTITUTION_CODE'),
    'oauth_id' => env('BTN_OAUTH_ID'),
    'api_key' => env('BTN_API_KEY'),
    'api_secret' => env('BTN_API_SECRET'),
    'public_key_path' => env('BTN_PUBLIC_KEY_PATH'),
    'private_key_path' => env('BTN_PRIVATE_KEY_PATH'),
    'origin' => env('BTN_ORIGIN'),
    'channel_id' => env('BTN_CHANNEL_ID'),
    'partner_service_id' => env('BTN_PARTNER_SERVICE_ID'),
    'timeout' => 15,
    'connect_timeout' => 5,
    'token_cache_safety_margin' => 30,
];
