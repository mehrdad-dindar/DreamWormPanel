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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'telegram-bot-api' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'username' => env('TELEGRAM_BOT_USERNAME'),
        'secret_token' => env('TELEGRAM_WEBHOOK_SECRET'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'team_chat_id' => env('TELEGRAM_CHAT_ID'),
        'partners_chat_id' => env('TELEGRAM_PARTNERS_CHAT_ID'),
    ],

    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'model' => env('OPENROUTER_MODEL', 'google/gemini-2.0-flash-001'),
        'timeout' => (int) env('OPENROUTER_TIMEOUT', 25),
        'site_url' => env('APP_URL', 'https://dreamworm.ir'),
        'app_name' => env('APP_NAME', 'DreamWorm ERP'),
    ],

    'woocommerce' => [
        'base_url' => env('WC_BASE_URL', 'https://dreamworm.ir/wp-json/wc/v3'),
        'consumer_key' => env('WC_CONSUMER_KEY'),
        'consumer_secret' => env('WC_CONSUMER_SECRET'),
        'webhook_secret' => env('WC_WEBHOOK_SECRET'),
    ],

    'n8n' => [
        'telegram_webhook_url' => env('N8N_TELEGRAM_WEBHOOK_URL'),
        'username' => env('N8N_WEBHOOK_USER'),
        'password' => env('N8N_WEBHOOK_PASSWORD'),
    ],

    'github' => [
        'token' => env('GITHUB_TOKEN'),
    ],
];
