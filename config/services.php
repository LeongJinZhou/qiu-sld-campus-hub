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

    // QIU Directory Hub: this app's secret link (https://<hub>/feed/qk_...). Server only; never sent to browsers.
    'directory' => [
        'link' => env('DIRECTORY_LINK'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Server-side only: receipt reading and drafting run in queued jobs.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
    ],

    // Toxic-comment classifier (Hugging Face Inference API). Without a token only the word filter applies.
    'huggingface' => [
        'token' => env('HF_TOKEN'),
        'toxicity_url' => env('HF_TOXICITY_URL', 'https://router.huggingface.co/hf-inference/models/martin-ha/toxic-comment-model'),
        'toxicity_threshold' => (float) env('HF_TOXICITY_THRESHOLD', 0.8),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('APP_URL').'/auth/google/callback',
        'hosted_domain' => env('GOOGLE_HOSTED_DOMAIN', 'qiu.edu.my'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
