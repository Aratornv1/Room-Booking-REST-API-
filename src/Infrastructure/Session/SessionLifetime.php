<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Session;

final class SessionLifetime
{
    public const int IDLE_SECONDS = 1800;
    public const int MAX_SECONDS = 28800;

    public static function isExpired(int $createdAt, int $lastSeenAt, int $now): bool
    {
        return $now - $lastSeenAt >= self::IDLE_SECONDS || $now - $createdAt >= self::MAX_SECONDS;
    }
}
