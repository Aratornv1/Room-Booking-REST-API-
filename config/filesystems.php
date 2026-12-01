<?php

declare(strict_types=1);

return [
    'default' => 'local',

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // The API has no files. The default of Laravel adds routes under /storage.
            'serve' => false,
            'throw' => true,
        ],
    ],
];
