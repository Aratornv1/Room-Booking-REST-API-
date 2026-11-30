<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use DateTimeImmutable;
use DateTimeZone;

final class DateTimeParser
{
    /** RFC 3339 with a time zone, zero seconds and no fraction. */
    private const string PATTERN =
        '/^(\d{4})-(\d{2})-(\d{2})T(?:[01]\d|2[0-3]):[0-5]\d:00(?:Z|[+-](?:0\d|1[0-4]):[0-5]\d)$/D';

    /**
     * Returns the time in UTC, or null if the value is not accepted.
     * PHP would move an impossible date such as 30 February into March, so it is checked first.
     */
    public static function parse(string $value): ?DateTimeImmutable
    {
        if (
            preg_match(self::PATTERN, $value, $matches) !== 1
            || !checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
        ) {
            return null;
        }

        return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
    }
}
