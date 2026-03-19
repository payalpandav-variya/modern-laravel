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

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    'payliance' => [
        'production_url' => env('PAYLIANCE_PRODUCTION_API_URL', 'https://api.payliance.com'),
        'staging_url' => env('PAYLIANCE_STAGING_API_URL', 'https://staging.api.payliance.com'),
        'retry_backoff' => env('PAYLIANCE_RETRY_BACKOFF', 3600),
        'schedule_time' => env('PAYLIANCE_SCHEDULE_TIME', '19:00'),
        'schedule_timezone' => env('PAYLIANCE_SCHEDULE_TIMEZONE', 'America/New_York'),
    ],

];
