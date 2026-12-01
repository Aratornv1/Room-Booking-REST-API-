<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\DateTimeParser;

final class CalendarDate extends StringRule
{
    protected function stringError(string $value): ?string
    {
        $isDate = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $matches) === 1
            && DateTimeParser::isAcceptedDate((int) $matches[1], (int) $matches[2], (int) $matches[3]);

        return $isDate ? null : sprintf(
            'Must be a date as YYYY-MM-DD in the years %d to %d.',
            DateTimeParser::MIN_YEAR,
            DateTimeParser::MAX_YEAR,
        );
    }
}
