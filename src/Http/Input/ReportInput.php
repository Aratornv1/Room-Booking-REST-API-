<?php

declare(strict_types=1);

namespace Roombook\Http\Input;

use LogicException;
use Roombook\Domain\Time\TimeRange;
use Roombook\Http\Exception\HttpException;

final class ReportInput
{
    private const int MAX_PERIOD_SECONDS = 366 * 86400;

    /**
     * @param array<array-key, mixed> $query
     *
     * @return string A valid date as YYYY-MM-DD
     *
     * @throws HttpException
     */
    public static function date(array $query): string
    {
        $fields = new Fields($query, array_map(strval(...), array_keys($query)));
        $date = $fields->string('date');

        if (
            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $matches) !== 1
            || !checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
        ) {
            $fields->error('date', 'Must be a date as YYYY-MM-DD.');
        }

        $fields->validate();

        return $date;
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @throws HttpException
     */
    public static function period(array $query): TimeRange
    {
        $fields = new Fields($query, array_map(strval(...), array_keys($query)));
        $from = $fields->dateTime('from');
        $to = $fields->dateTime('to');

        if ($from !== null && $to !== null) {
            if ($to <= $from) {
                $fields->error('to', 'Must be after from.');
            } elseif ($to->getTimestamp() - $from->getTimestamp() > self::MAX_PERIOD_SECONDS) {
                $fields->error('to', 'The period can be at most 366 days.');
            }
        }

        $fields->validate();

        return new TimeRange(
            $from ?? throw new LogicException('The start is missing.'),
            $to ?? throw new LogicException('The end is missing.'),
        );
    }
}
