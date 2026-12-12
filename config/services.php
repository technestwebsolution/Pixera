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

    'sightradar' => [
        'api_key' => env('SIGHTRADAR_API_KEY'),
        'base_url' => rtrim((string) env('SIGHTRADAR_BASE_URL', 'https://api.sightradar.com'), '/'),
        'connect_timeout' => (int) env('SIGHTRADAR_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('SIGHTRADAR_TIMEOUT', 30),
        'test_collection' => env('SIGHTRADAR_TEST_COLLECTION'),
        'webhook_secret' => env('SIGHTRADAR_WEBHOOK_SECRET'),
    ],

    'google_drive' => [
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_DRIVE_REDIRECT_URI'),
        'picker_api_key' => env('GOOGLE_DRIVE_PICKER_API_KEY'),
        'connect_timeout' => (int) env('GOOGLE_DRIVE_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('GOOGLE_DRIVE_TIMEOUT', 30),
        'oauth_authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'oauth_exchange_url' => 'https://oauth2.googleapis.com/token',
        'oauth_userinfo_url' => 'https://openidconnect.googleapis.com/v1/userinfo',
        'oauth_revoke_url' => 'https://oauth2.googleapis.com/revoke',
        'drive_api_base' => 'https://www.googleapis.com/drive/v3',
        'drive_upload_base' => 'https://www.googleapis.com/upload/drive/v3',
    ],

];
