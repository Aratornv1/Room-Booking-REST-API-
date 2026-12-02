<?php

declare(strict_types=1);

use App\Http\Session\SessionLifetime;

return [
    'driver' => 'file',
    // Laravel deletes older files. ApiSession also checks the idle and the total time.
    'lifetime' => intdiv(SessionLifetime::MAX_SECONDS, 60),
    'expire_on_close' => true,
    'encrypt' => false,
    'files' => env('SESSION_FILES') ?: storage_path('framework/sessions'),
    'lottery' => [1, 100],
    'cookie' => 'roombook_session',
    'path' => '/',
    'domain' => null,
    'secure' => true,
    'http_only' => true,
    'same_site' => 'lax',
    'partitioned' => false,
    'serialization' => 'json',
];
