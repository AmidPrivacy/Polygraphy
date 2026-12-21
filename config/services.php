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

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-4-5-20251001'),
        'layout_model' => env('ANTHROPIC_LAYOUT_MODEL', 'claude-sonnet-5-5'), // For high-quality design
        'effort' => env('ANTHROPIC_EFFORT', ''),
        'version' => env('ANTHROPIC_VERSION', '2023-06-01'),
        'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 4000),
        'timeout' => (float) env('ANTHROPIC_TIMEOUT', 90),
        // USD per 1M tokens, for ai_generation_logs.estimated_cost_usd.
        'pricing' => [
            'input' => (float) env('ANTHROPIC_PRICE_INPUT', 4.00),
            'output' => (float) env('ANTHROPIC_PRICE_OUTPUT', 20.00),
            'cache_read' => (float) env('ANTHROPIC_PRICE_CACHE_READ', 0.20),
            'cache_write' => (float) env('ANTHROPIC_PRICE_CACHE_WRITE', 5.00),
        ],
    ],

    'mock' => [
        'design' => env('MOCK_DESIGN', 'html_design_1'),
    ],

];
