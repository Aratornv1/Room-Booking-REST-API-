<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Time\TimeRange;
use App\Services\Statistics\RoomStatistics;
use App\Services\Statistics\StatisticsReaderInterface;
use Illuminate\Support\Facades\DB;

final class DatabaseStatisticsReader implements StatisticsReaderInterface
{
    public function roomStatistics(TimeRange $period): array
    {
        // FILTER is required: LEAST and GREATEST ignore NULL, so an empty room would count as full.
        $rows = DB::select(
            'WITH period AS (
                 SELECT CAST(:period_start AS timestamptz) AS period_start,
                        CAST(:period_end AS timestamptz) AS period_end,
                        CAST(:earliest_start AS timestamptz) AS earliest_start
             )
             SELECT r.id, r.name,
                    COUNT(b.id) AS bookings_count,
                    COALESCE(SUM(EXTRACT(EPOCH FROM
                        LEAST(b.ends_at, p.period_end) - GREATEST(b.starts_at, p.period_start)
                    )) FILTER (WHERE b.id IS NOT NULL), 0) AS booked_seconds
             FROM rooms r
             CROSS JOIN period p
             LEFT JOIN bookings b
                    ON b.room_id = r.id
                   AND b.activated_at IS NOT NULL
                   AND b.cancelled_at IS NULL
                   AND b.starts_at > p.earliest_start
                   AND b.starts_at < p.period_end
                   AND b.ends_at > p.period_start
             GROUP BY r.id, r.name
             ORDER BY r.name, r.id',
            [
                'period_start' => PostgresTime::format($period->start),
                'period_end' => PostgresTime::format($period->end),
                'earliest_start' => EarliestOverlapStart::forPeriod($period),
            ],
        );

        $statistics = [];

        foreach ($rows as $row) {
            $columns = new Row((object) $row);
            $statistics[] = new RoomStatistics(
                $columns->int('id'),
                $columns->string('name'),
                $columns->int('bookings_count'),
                round($columns->number('booked_seconds') / 3600, 2),
            );
        }

        return $statistics;
    }
}
