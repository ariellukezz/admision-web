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
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'cepreuna' => [
        'base_url' => env('CEPREUNA_API_URL', 'https://sistemas.cepreuna.edu.pe/api/v1'),
        'token' => env('CEPREUNA_API_TOKEN'),
    ],

    'fingerlog' => [
        'base_url' => env('FINGERLOG_API_URL', 'https://biometrico.unap.edu.pe/biometrico/huellas/v2/biometria'),
        'token' => env('FINGERLOG_API_TOKEN'),
    ],

    'photos' => [
        'base_url' => env('PHOTO_API_URL', env('VITE_PHOTO_API_URL', 'https://biometrico.unap.edu.pe/biometrico/fotos-api')),
        'token' => env('FOTOS_API_TOKEN'),
    ],
];
