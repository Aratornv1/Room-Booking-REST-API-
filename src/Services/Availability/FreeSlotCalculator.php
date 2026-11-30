<?php

declare(strict_types=1);

namespace Roombook\Services\Availability;

use Roombook\Domain\Booking\TimeSlot;
use Roombook\Domain\Time\TimeRange;

final class FreeSlotCalculator
{
    /**
     * @param list<TimeRange> $busy Ordered by start
     *
     * @return list<TimeRange>
     */
    public function calculate(TimeRange $window, array $busy): array
    {
        $freeRanges = [];
        $freeFrom = $window->start;

        foreach ($busy as $busyRange) {
            if ($busyRange->end <= $freeFrom || $busyRange->start >= $window->end) {
                continue;
            }

            if ($busyRange->start > $freeFrom) {
                $freeRanges[] = new TimeRange($freeFrom, $busyRange->start);
            }

            $freeFrom = $busyRange->end;
        }

        if ($freeFrom < $window->end) {
            $freeRanges[] = new TimeRange($freeFrom, $window->end);
        }

        return array_values(array_filter(
            $freeRanges,
            static fn (TimeRange $range): bool =>
                $range->end->getTimestamp() - $range->start->getTimestamp() >= TimeSlot::MIN_MINUTES * 60,
        ));
    }
}
