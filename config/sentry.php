<?php

declare(strict_types=1);

use App\Monitoring\SentryEventScrubber;

/*
 * Sentry gets only errors, and no private data. The privacy settings are fixed here on
 * purpose: a variable in .env cannot turn them off.
 */
return [
    // Without a DSN nothing is sent.
    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),
    'release' => env('SENTRY_RELEASE'),
    // The default is APP_ENV.
    'environment' => env('SENTRY_ENVIRONMENT'),

    'send_default_pii' => false,
    'max_request_body_size' => 'none',
    // The default integrations add the URL, headers, cookies, body and IP address of a request.
    'default_integrations' => false,
    // The default is the host name of the machine.
    'server_name' => 'roombook',
    'before_send' => [SentryEventScrubber::class, 'scrub'],

    // A request waits while an error is sent, so an outage of Sentry must not block it for long.
    'http_connect_timeout' => 1.0,
    'http_timeout' => 2.0,

    // No traces, logs or metrics: they have URLs, queries and other data of requests.
    'traces_sample_rate' => null,
    'profiles_sample_rate' => null,
    'enable_logs' => false,
    'enable_metrics' => false,

    // Breadcrumbs would have log context, queries, cache keys and command arguments.
    'breadcrumbs' => [
        'logs' => false,
        'cache' => false,
        'livewire' => false,
        'sql_queries' => false,
        'sql_bindings' => false,
        'queue_info' => false,
        'command_info' => false,
        'http_client_requests' => false,
        'notifications' => false,
    ],

    'tracing' => [
        'default_integrations' => false,
        'sql_queries' => false,
        'sql_bindings' => false,
        'sql_origin' => false,
        'views' => false,
        'cache' => false,
        'http_client_requests' => false,
        'queue_job_transactions' => false,
        'queue_jobs' => false,
        'notifications' => false,
        'missing_routes' => false,
    ],
];
