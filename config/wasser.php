<?php

return [
    // Public canonical origin used in canonical tags, sitemap and JSON-LD.
    'site_url' => rtrim(env('WASSER_SITE_URL', 'https://wasser.market'), '/'),
    'gtag_id' => env('WASSER_GTAG_ID', 'G-XYC4SQT8L5'),
    // Bump to bust browser caches of /assets/*.css and *.js.
    'asset_version' => env('WASSER_ASSET_VERSION', '20261218-laravel1'),

    // Receives installer requests and new installer registrations.
    'admin_email' => env('WASSER_ADMIN_EMAIL'),

    // Data requests to manufacturers (wasser:outreach). Nothing is sent while disabled.
    'outreach' => [
        'enabled' => (bool) env('WASSER_OUTREACH_ENABLED', false),
        'auto_send' => (bool) env('WASSER_OUTREACH_AUTO_SEND', false), // false: drafts wait for approval in the admin
        'mailer' => env('WASSER_OUTREACH_MAILER', 'outreach'),
        'from' => env('WASSER_OUTREACH_FROM'),
        'sender_name' => env('WASSER_OUTREACH_SENDER', 'Redaktion WASSER.MARKET'),
        'per_day' => (int) env('WASSER_OUTREACH_PER_DAY', 20),
        'reminder_days' => (int) env('WASSER_OUTREACH_REMINDER_DAYS', 10),
    ],

    // HMAC credentials for the Python import agent (POST /api/imports/products).
    'import_api' => [
        'key' => env('WASSER_IMPORT_API_KEY'),
        'secret' => env('WASSER_IMPORT_API_SECRET'),
        'max_clock_skew' => (int) env('WASSER_IMPORT_API_MAX_SKEW', 300),
        // published: agent cards go live at once; review: they wait in the admin panel.
        'default_status' => env('WASSER_IMPORT_DEFAULT_STATUS', 'review'),
    ],
];
