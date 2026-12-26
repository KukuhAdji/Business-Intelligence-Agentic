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

    'ai' => [
        'driver' => env('AI_DRIVER', 'nvidia'),
        'base_url' => env('AI_SERVICE_URL', env('AI_BASE_URL', 'http://127.0.0.1:8001')),
        'token' => env('AI_SERVICE_TOKEN', ''),
        'timeout' => (int) env('AI_TIMEOUT', 20),
        'forecast_timeout' => (int) env('AI_FORECAST_TIMEOUT', 120),
        'webhook_secret' => env('AI_WEBHOOK_SECRET', ''),
    ],

    'nvidia' => [
        'base_url' => env('NVIDIA_BASE_URL', 'https://integrate.api.nvidia.com/v1'),
        'api_key' => env('NVIDIA_API_KEY', ''),
        'model' => env('NVIDIA_MODEL', 'nvidia/nemotron-3.5-super-vl-120b-a12b'),
        'fallback_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('NVIDIA_FALLBACK_MODELS', 'nvidia/nemotron-3.5-lightning-30b-a3b'))
        ))),
        'temperature' => (float) env('NVIDIA_TEMPERATURE', 1.0),
        'top_p' => (float) env('NVIDIA_TOP_P', 0.95),
        'max_tokens' => (int) env('NVIDIA_MAX_TOKENS', 16384),
        'context_window' => (int) env('NVIDIA_CONTEXT_WINDOW', 262144),
        'compact_threshold_pct' => (int) env('NVIDIA_COMPACT_THRESHOLD_PCT', 78),
        'enable_thinking' => filter_var(env('NVIDIA_ENABLE_THINKING', true), FILTER_VALIDATE_BOOL),
        'timeout' => (int) env('NVIDIA_TIMEOUT', 90),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

];
