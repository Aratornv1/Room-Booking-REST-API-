<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Time\TimeRange;
use App\Services\Availability\BusyTimeReaderInterface;
use Illuminate\Support\Facades\DB;

final class DatabaseBusyTimeReader implements BusyTimeReaderInterface
{
    public function busyTimes(int $roomId, TimeRange $period): array
    {
        // The range expression matches the index of the exclusion constraint.
        $rows = DB::select(
            "SELECT starts_at, ends_at FROM bookings
             WHERE room_id = :room_id AND cancelled_at IS NULL AND completed_at IS NULL
               AND payment_failed_at IS NULL
               AND tstzrange(starts_at, ends_at, '[)') && tstzrange(:period_start, :period_end, '[)')
             ORDER BY starts_at",
            [
                'room_id' => $roomId,
                'period_start' => PostgresTime::format($period->start),
                'period_end' => PostgresTime::format($period->end),
            ],
        );

        $times = [];

        foreach ($rows as $row) {
            $columns = new Row((object) $row);
            $times[] = new TimeRange(
                PostgresTime::parse($columns->string('starts_at')),
                PostgresTime::parse($columns->string('ends_at')),
            );
        }

        return $times;
    }
}
