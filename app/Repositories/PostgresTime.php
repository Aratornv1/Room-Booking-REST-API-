<?php

declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;
use DateTimeZone;

final class PostgresTime
{
    private const string FORMAT = 'Y-m-d H:i:s.uP';

    public static function format(DateTimeImmutable $time): string
    {
        return $time->format(self::FORMAT);
    }

    public static function parse(string $time): DateTimeImmutable
    {
        return (new DateTimeImmutable($time))->setTimezone(new DateTimeZone('UTC'));
    }

    public static function parseOptional(?string $time): ?DateTimeImmutable
    {
        return $time === null ? null : self::parse($time);
    }
}
