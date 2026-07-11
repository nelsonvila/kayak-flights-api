<?php

return [
    'airports' => [
        'AGP' => 'Málaga',
        'BCN' => 'Barcelona',
        'MAD' => 'Madrid',
    ],
    'scraping' => [
        'provider' => env('SCRAPING_PROVIDER', 'scrapingbee'),
        'scrapingbee' => [
            'api_key' => env('SCRAPINGBEE_API_KEY'),
            'base_url' => env('SCRAPINGBEE_BASE_URL', 'https://app.scrapingbee.com/api/v1/'),
        ],
        'timeout' => (int) env('SCRAPING_TIMEOUT_SECONDS', 30),
        'connect_timeout' => (int) env('SCRAPING_CONNECT_TIMEOUT_SECONDS', 10),
        'retry_times' => (int) env('SCRAPING_RETRY_TIMES', 2),
        'render_js' => filter_var(env('SCRAPING_RENDER_JS', true), FILTER_VALIDATE_BOOL),
        'wait' => (int) env('SCRAPING_WAIT_MS', 0),
        'wait_browser' => env('SCRAPING_WAIT_BROWSER'),
        'wait_for' => env('SCRAPING_WAIT_FOR'),
        'js_scenario' => env('SCRAPING_JS_SCENARIO'),
        'premium_proxy' => filter_var(env('SCRAPING_PREMIUM_PROXY', false), FILTER_VALIDATE_BOOL),
        'country_code' => env('SCRAPING_COUNTRY_CODE'),
    ],
    'kayak' => [
        'ucs_token' => env('KAYAK_UCS_TOKEN'),
    ],
    'cache' => [
        'ttl' => (int) env('FLIGHTS_CACHE_TTL', 3600),
        'stale_ttl' => (int) env('FLIGHTS_STALE_CACHE_TTL', 86400),
        'prefix' => env('FLIGHTS_CACHE_PREFIX', 'flights'),
        'lock_seconds' => (int) env('FLIGHTS_LOCK_SECONDS', 30),
        'lock_wait_seconds' => (int) env('FLIGHTS_LOCK_WAIT_SECONDS', 5),
    ],
];
