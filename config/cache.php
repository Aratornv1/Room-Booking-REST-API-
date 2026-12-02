<?php

declare(strict_types=1);

// Used for the session locks and the locks of the scheduled tasks.
return [
    'default' => 'file',
    'stores' => [
        'file' => [
            'driver' => 'file',
            'path' => env('CACHE_PATH') ?: storage_path('framework/cache/data'),
            'lock_path' => env('CACHE_PATH') ?: storage_path('framework/cache/data'),
        ],
    ],
    'prefix' => 'roombook-cache-',
];
