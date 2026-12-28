<?php

return [
    'batch_guests' => env('VIEWER_BATCH_GUESTS', false),
    'shared_store' => env('VIEWER_SHARED_CACHE', 'database'),
    'report_queue' => env('REPORT_QUEUE', 'background'),
    'reports' => env('REPORTING_URL') ? 'reporting' : null,
    'reader' => env('ANALYTICS_READER_URL') ? 'analytics_reader' : null,
    'share_url' => env('BONITA_SHARE_URL'),
    'early_access' => env('BONITA_EARLY_ACCESS', true),
    'launch_bonus' => 100,
    'unlock_price' => 10,
    'country_header' => env('VIEWER_TRUSTED_COUNTRY_HEADER'),
];
