<?php

return [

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

    'messenger' => [
        'dispatch_mode' => env('MESSENGER_DISPATCH_MODE', 'queue'),
    ],

    'telegram-bot-api' => [
        'base_url' => env('TELEGRAM_API_BASE_URL', 'https://api.telegram.org'),
        'proxy_secret' => env('TELEGRAM_PROXY_SECRET'),
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'username' => env('TELEGRAM_BOT_USERNAME'),
        'secret_token' => env('TELEGRAM_WEBHOOK_SECRET'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'team_chat_id' => env('TELEGRAM_CHAT_ID'),
        'partners_chat_id' => env('TELEGRAM_PARTNERS_CHAT_ID'),
    ],

    'bale' => [
        'enabled' => (bool) env('BALE_ENABLED', false),
        'token' => env('BALE_BOT_TOKEN'),
        'username' => env('BALE_BOT_USERNAME'),
        'webhook_secret' => env('BALE_WEBHOOK_SECRET'),
        'team_chat_id' => env('BALE_TEAM_CHAT_ID'),
        'partners_chat_id' => env('BALE_PARTNERS_CHAT_ID'),
        'mirror_cross_platform' => (bool) env('MESSENGER_MIRROR_CROSS_PLATFORM', true),
    ],

    'bank_sms' => [
        'secret' => env('BANK_SMS_WEBHOOK_SECRET'),
        'default_sender' => env('BANK_SMS_DEFAULT_SENDER', 'B.QMEHRIRAN'),
        'default_account_number' => env('BANK_SMS_DEFAULT_ACCOUNT', '301470009932893001'),
    ],

    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'model' => env('OPENROUTER_MODEL', 'google/gemma-4-26b-a4b-it:free'),
        'fallback_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('OPENROUTER_FALLBACK_MODELS', 'google/gemma-4-31b-it:free,particle-ai/particle-1:free,nvidia/nemotron-3.5-super-vl:free,nvidia/nemotron-3-ultra-550b-a55b:free,openrouter/free'))
        ))),
        'vision_model' => env('OPENROUTER_VISION_MODEL', 'google/gemma-4-26b-a4b-it:free'),
        'vision_fallback_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('OPENROUTER_VISION_FALLBACK_MODELS', 'google/gemma-4-31b-it:free'))
        ))),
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
