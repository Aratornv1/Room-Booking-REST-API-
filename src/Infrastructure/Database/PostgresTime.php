<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;

final class PostgresTime
{
    private const string FORMAT = 'Y-m-d H:i:s.uP';

    /**
     * Formats a time for a timestamptz parameter, with microseconds and the offset.
     */
    public static function format(DateTimeImmutable $time): string
    {
        return $time->format(self::FORMAT);
    }
}
