<?php

return [
    'base_url' => env('TAAGER_API_BASE_URL', 'https://merchant.api.taager.com'),
    'country' => env('TAAGER_COUNTRY', 'EGY'),
    'email' => env('TAAGER_EMAIL', 'amrsleeem1@gmail.com'),
    'taager_id' => env('TAAGER_ID', '34439'),
    'api_key' => env('TAAGER_API_KEY', ''),
    'bearer_token' => env('TAAGER_BEARER_TOKEN', ''),
    'webhook_secret' => env('TAAGER_WEBHOOK_SECRET', 'panda_taager_webhook_2026'),
    'timeout' => 25,
];
