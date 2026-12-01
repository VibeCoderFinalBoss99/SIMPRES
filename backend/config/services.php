<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Fonnte: pengirim WhatsApp untuk kode lupa kata sandi. Token device dari md.fonnte.com, hanya di .env.
    'fonnte' => [
        'token' => env('FONNTE_TOKEN'),
    ],

    // Firebase Cloud Messaging: file kunci akun layanan (JSON) dari Firebase Console, jangan di-upload ke repo.
    'fcm' => [
        'credentials' => env('FCM_CREDENTIALS', storage_path('app/private/firebase.json')),
    ],

];
