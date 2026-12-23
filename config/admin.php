<?php

return [
    'demo' => [
        'enabled' => filter_var(env('DEMO_ADMIN_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'email' => env('DEMO_ADMIN_EMAIL', ''),
        'password' => env('DEMO_ADMIN_PASSWORD', ''),
    ],
    'redis' => [
        'enabled' => filter_var(env('REDIS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'cache_store' => env('ADMIN_REDIS_CACHE_STORE', 'redis'),
        'dashboard_cache_ttl_seconds' => max(1, (int) env('DASHBOARD_CACHE_TTL_SECONDS', 60)),
        'dashboard_lock_seconds' => max(1, (int) env('DASHBOARD_CACHE_LOCK_SECONDS', 10)),
        'dashboard_lock_wait_seconds' => max(1, (int) env('DASHBOARD_CACHE_LOCK_WAIT_SECONDS', 3)),
    ],
    'rate_limit' => [
        'login_max_attempts' => max(1, (int) env('LOGIN_RATE_LIMIT_MAX_ATTEMPTS', 5)),
        'login_decay_seconds' => max(1, (int) env('LOGIN_RATE_LIMIT_DECAY_SECONDS', 60)),
    ],
];
