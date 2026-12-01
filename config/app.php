<?php

declare(strict_types=1);

return [
    'name' => 'roombook',
    'env' => env('APP_ENV', 'production'),
    // Error responses never show details, but other debug output must stay off too.
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost:8000'),
    // The database and the application work in UTC. See roombook.timezone for the schedule.
    'timezone' => 'UTC',
    'locale' => 'en',
    'fallback_locale' => 'en',
    'cipher' => 'AES-256-CBC',
    // Encrypts the session cookie. Create it with "php artisan key:generate".
    'key' => env('APP_KEY'),
];
