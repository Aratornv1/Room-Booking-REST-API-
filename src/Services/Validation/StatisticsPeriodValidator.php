<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use LogicException;
use Roombook\Domain\Time\TimeRange;

final class StatisticsPeriodValidator
{
    private const int MAX_PERIOD_SECONDS = 366 * 86400;

    /**
     * @param array<array-key, mixed> $query
     *
     * @throws ValidationException
     */
    public function validate(array $query): TimeRange
    {
        $fields = FieldReader::forQuery($query);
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
