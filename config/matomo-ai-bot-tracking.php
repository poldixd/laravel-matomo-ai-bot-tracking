<?php

return [
    'enabled' => env('MATOMO_AI_BOT_TRACKING_ENABLED', false),
    'tracking_url' => env('MATOMO_TRACKING_URL'),
    'site_id' => env('MATOMO_SITE_ID'),
    'source' => env('MATOMO_AI_BOT_TRACKING_SOURCE', 'laravel'),
    'timeout' => env('MATOMO_AI_BOT_TRACKING_TIMEOUT', 2),
    'mode' => env('MATOMO_AI_BOT_TRACKING_MODE', 'sync'),
    'queue_connection' => env('MATOMO_AI_BOT_TRACKING_QUEUE_CONNECTION'),
    'queue' => env('MATOMO_AI_BOT_TRACKING_QUEUE'),
    'tries' => (int) env('MATOMO_AI_BOT_TRACKING_TRIES', 3),
    'backoff' => array_map('intval', explode(',', (string) env('MATOMO_AI_BOT_TRACKING_BACKOFF', '5,10'))),
];
