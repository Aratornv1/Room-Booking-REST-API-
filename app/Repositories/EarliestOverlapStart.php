<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Booking\TimeSlot;
use App\Domain\Time\TimeRange;

final class EarliestOverlapStart
{
    /**
     * A booking that overlaps the period cannot start earlier than the longest booking before it.
     * The database enforces that length. This bound lets the index on starts_at skip old rows.
     */
    public static function forPeriod(TimeRange $period): string
    {
        return PostgresTime::format($period->start->modify('-' . TimeSlot::MAX_MINUTES . ' minutes'));
    }
}
