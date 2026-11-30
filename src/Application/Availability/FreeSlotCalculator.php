<?php

declare(strict_types=1);

namespace Roombook\Application\Availability;

use Roombook\Domain\Booking\TimeSlot;
use Roombook\Domain\Time\TimeRange;

final class FreeSlotCalculator
{
    /**
     * Returns the parts of the window that are not busy and are long enough for a booking.
     *
     * @param list<TimeRange> $busy Ordered by start
     *
     * @return list<TimeRange>
     */
    public function calculate(TimeRange $window, array $busy): array
    {
        $free = [];
        $cursor = $window->start;

        foreach ($busy as $range) {
            if ($range->end <= $cursor || $range->start >= $window->end) {
                continue;
            }

            if ($range->start > $cursor) {
                $free[] = new TimeRange($cursor, $range->start);
            }

            $cursor = $range->end;
        }

        if ($cursor < $window->end) {
            $free[] = new TimeRange($cursor, $window->end);
        }

        return array_values(array_filter(
            $free,
            static fn (TimeRange $range): bool =>
                $range->end->getTimestamp() - $range->start->getTimestamp() >= TimeSlot::MIN_MINUTES * 60,
        ));
    }
}
