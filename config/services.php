<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'pwa' => [
        'url' => env('PWA_URL', 'https://dev-app-lts.jubelse.com'),
    ],

    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'google_translate' => [
        'key' => env('GOOGLE_TRANSLATE_API_KEY'),
        'async' => env('GOOGLE_TRANSLATE_ASYNC', true),
        'cache_ttl' => (int) env('GOOGLE_TRANSLATE_CACHE_TTL', 86400),
    ],

    'firebase' => [
        'enabled' => filter_var(env('FIREBASE_ENABLED', env('VITE_FIREBASE_ENABLED', false)), FILTER_VALIDATE_BOOL),
        'project_id' => env('FIREBASE_PROJECT_ID', env('VITE_FIREBASE_PROJECT_ID')),
        'push_max_age_minutes' => (int) env('FIREBASE_PUSH_MAX_AGE_MINUTES', 60),
        'credentials' => env('FIREBASE_CREDENTIALS', env('GOOGLE_APPLICATION_CREDENTIALS')),
        'web' => [
            'enabled' => filter_var(env('VITE_FIREBASE_ENABLED', env('FIREBASE_WEB_ENABLED', false)), FILTER_VALIDATE_BOOL),
            'api_key' => env('VITE_FIREBASE_API_KEY', env('FIREBASE_WEB_API_KEY')),
            'auth_domain' => env('VITE_FIREBASE_AUTH_DOMAIN', env('FIREBASE_WEB_AUTH_DOMAIN')),
            'project_id' => env('VITE_FIREBASE_PROJECT_ID', env('FIREBASE_WEB_PROJECT_ID', env('FIREBASE_PROJECT_ID'))),
            'storage_bucket' => env('VITE_FIREBASE_STORAGE_BUCKET', env('FIREBASE_WEB_STORAGE_BUCKET')),
            'messaging_sender_id' => env('VITE_FIREBASE_MESSAGING_SENDER_ID', env('FIREBASE_WEB_MESSAGING_SENDER_ID')),
            'app_id' => env('VITE_FIREBASE_APP_ID', env('FIREBASE_WEB_APP_ID')),
            'vapid_key' => env('VITE_FIREBASE_VAPID_KEY', env('FIREBASE_WEB_VAPID_KEY')),
        ],
    ],

];
