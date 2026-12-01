<?php

declare(strict_types=1);

use App\Logging\CreateJsonLinesLogger;

// A relative path starts at the project root, because cron can run in another directory.
$logPath = env('LOG_PATH');
$logPath = is_string($logPath) && $logPath !== '' ? $logPath : 'storage/logs/app.log';

return [
    'default' => 'roombook',
    'channels' => [
        // JSON lines: every entry in one file, and the errors also in a file of their own.
        'roombook' => [
            'driver' => 'custom',
            'via' => CreateJsonLinesLogger::class,
            'path' => $logPath,
            'error_path' => env('ERROR_LOG_PATH') ?: dirname($logPath) . '/error.log',
        ],
        // Laravel uses it only if the channel above cannot be created.
        'emergency' => [
            'path' => storage_path('logs/emergency.log'),
        ],
    ],
];
