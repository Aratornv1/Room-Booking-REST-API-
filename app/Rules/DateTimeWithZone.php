<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\DateTimeParser;

final class DateTimeWithZone extends StringRule
{
    protected function stringError(string $value): ?string
    {
        return DateTimeParser::parse($value) !== null ? null : sprintf(
            'Must be a date and time with a time zone in the years %d to %d, such as 2030-01-01T10:00:00+02:00.',
            DateTimeParser::MIN_YEAR,
            DateTimeParser::MAX_YEAR,
        );
    }
}
