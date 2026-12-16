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

    'api_shaffof_credentials' =>[
        "login" => env('BANK_USERNAME', 'dev@gasn'),
        "password" => env('BANK_PASSWORD', 'EkN`9?@{3v0j'),
        "token" => 'Basic ' . base64_encode(env('BANK_USERNAME', 'dev@gasn') . ':' . env('BANK_PASSWORD', 'EkN`9?@{3v0j')),
    ],

    'oneId' => [
        'id' => env('ONE_ID_CLIENT_ID'),
        'secret' => env('ONE_ID_CLIENT_SECRET'),
        'redirect' => env('ONE_ID_URL'),
    ],

    "passport" => [
        "url" => 'https://api.shaffofqurilish.uz/api/v1/get-egov-token',
        "login" => env('BANK_USERNAME', 'dev@gasn'),
        "password" => env('BANK_PASSWORD', 'EkN`9?@{3v0j'),
    ],

    'turar_joy_sync' => [
        'url' => env('TURAR_JOY_SYNC_URL', 'https://back-turarjoy.kommunal.uz/api/gasn/sync'),
        'login' => env('TURAR_JOY_SYNC_LOGIN'),
        'password' => env('TURAR_JOY_SYNC_PASSWORD'),
        'telegram_bot_token' => env('TURAR_JOY_SYNC_TELEGRAM_BOT_TOKEN'),
        'telegram_channel_id' => env('TURAR_JOY_SYNC_TELEGRAM_CHANNEL_ID'),
    ],

    // GASN uylar (apartments:sync-gasn) va BSK (companies:sync-gasn) ro'yxatlari.
    // API 100 so'rov/daqiqa limitga ega; 429 ni HTTP 200 + body "code":429 bilan qaytaradi.
    'turar_joy_list' => [
        'url' => env('TURAR_JOY_LIST_URL', 'https://back-turarjoy.kommunal.uz/api/gasn/list'),
        'bsk_url' => env('TURAR_JOY_BSK_LIST_URL', 'https://back-turarjoy.kommunal.uz/api/gasn/bsk-list'),
        'login' => env('TURAR_JOY_LIST_LOGIN'),
        'password' => env('TURAR_JOY_LIST_PASSWORD'),
        'timeout' => (int) env('TURAR_JOY_LIST_TIMEOUT', 60),
        'rate_limit_wait' => (int) env('TURAR_JOY_LIST_RATE_LIMIT_WAIT', 61),
    ],

    'egov' => [
        'get_token' => [
            'url' => env('EGOV_GET_TOKEN_URL'),
            'user_name' => env('EGOV_USERNAME'),
            'password' => env('EGOV_PASSWORD'),
            'token' => env('EGOV_TOKEN'),
        ],
        // Ishdan bo'shatilganlik haqidagi notification shu userga yoziladi
        'dismissal_notify_user_id' => (int) env('EGOV_DISMISSAL_NOTIFY_USER_ID', 485),
        'get_user_info' => [
            'current_work_place_user_url' => env('EGOV_CURRENT_WORK_URL'),
            'history_work_place_user_url' => env('EGOV_HISTORY_WORK_URL')
        ]
    ],
    'shaffof_id' => [
        'main_url' => env('SHAFFOF_ID_MAIN_URL'),
        'client_id' => env('SHAFFOF_ID_CLIENT_ID'),
        'client_secret' => env('SHAFFOF_ID_CLIENT_SECRET'),
        'redirect_uri' => env('SHAFFOF_ID_REDIRECT_URI'),
    ],

    'court_integration' => [
        'main_url' => env('COURT_INTEGRATION_MAIN_URL'),
        'dev_url' => env('COURT_INTEGRATION_DEV_URL'),
    ],

    // Suv nazorat: hududlar kesimida avariyalar soni (api.shq.uz)
    'suv_nazorat' => [
        'url' => env('SUV_NAZORAT_URL', 'https://api.shq.uz/gw/suvsoz_uyjoyinspeksiya'),
        'username' => env('SUV_NAZORAT_USERNAME'),
        'password' => env('SUV_NAZORAT_PASSWORD'),
        'timeout' => (int) env('SUV_NAZORAT_TIMEOUT', 30),
    ],
];
