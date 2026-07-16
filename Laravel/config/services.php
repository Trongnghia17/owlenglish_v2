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

    'ckeditor' => [
        'license_key' => env('CKEDITOR_LICENSE_KEY'),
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

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT_URI'),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
    ],

    'faster_whisper' => [
        'python' => env('FASTER_WHISPER_PYTHON', 'python'),
        'script' => env('FASTER_WHISPER_SCRIPT', 'scripts/faster_whisper_transcribe.py'),
        'model' => env('FASTER_WHISPER_MODEL', 'small.en'),
        'language' => env('FASTER_WHISPER_LANGUAGE', 'en'),
        'device' => env('FASTER_WHISPER_DEVICE', 'cpu'),
        'compute_type' => env('FASTER_WHISPER_COMPUTE_TYPE', 'int8'),
        'beam_size' => env('FASTER_WHISPER_BEAM_SIZE', 5),
        'timeout' => env('FASTER_WHISPER_TIMEOUT', 300),
        'max_audio_mb' => env('FASTER_WHISPER_MAX_AUDIO_MB', 200),
    ],


];
