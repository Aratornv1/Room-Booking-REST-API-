<?php

declare(strict_types=1);

namespace Roombook\Http;

final class SecurityHeaders
{
    /**
     * Adds the headers that every response has.
     */
    public static function apply(Response $response): Response
    {
        return $response->withHeaders([
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'self'",
            'Cache-Control' => 'no-store',
        ]);
    }
}
