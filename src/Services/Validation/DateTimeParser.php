<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use DateTimeImmutable;
use DateTimeZone;

final class DateTimeParser
{
    /**
     * Years far outside this range break after the conversion to UTC: PHP cannot read back the
     * year 10000, and PostgreSQL rejects the year zero.
     */
    public const int MIN_YEAR = 2000;
    public const int MAX_YEAR = 2100;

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
            || !self::isAcceptedDate((int) $matches[1], (int) $matches[2], (int) $matches[3])
        ) {
            return null;
        }

        return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * Checks that the date exists and that its year is accepted.
     */
    public static function isAcceptedDate(int $year, int $month, int $day): bool
    {
        return $year >= self::MIN_YEAR && $year <= self::MAX_YEAR && checkdate($month, $day, $year);
    }
}
