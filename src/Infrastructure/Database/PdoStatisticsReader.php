<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use Roombook\Domain\Time\TimeRange;
use Roombook\Services\Statistics\RoomStatistics;
use Roombook\Services\Statistics\StatisticsReaderInterface;
use RuntimeException;

final readonly class PdoStatisticsReader implements StatisticsReaderInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function roomStatistics(TimeRange $period): array
    {
        // FILTER is required: LEAST and GREATEST ignore NULL, so an empty room would count as full.
        $statement = $this->connection->pdo()->prepare(
            "WITH period AS (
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
             ORDER BY r.name, r.id",
        );
        $statement->execute([
            'period_start' => PostgresTime::format($period->start),
            'period_end' => PostgresTime::format($period->end),
            'earliest_start' => EarliestOverlapStart::forPeriod($period),
        ]);

        return array_values(array_map(self::mapToRoomStatistics(...), $statement->fetchAll()));
    }

    private static function mapToRoomStatistics(mixed $row): RoomStatistics
    {
        if (
            !is_array($row)
            || !is_int($row['id'])
            || !is_string($row['name'])
            || !is_int($row['bookings_count'])
            || !is_numeric($row['booked_seconds'])
        ) {
            throw new RuntimeException('Unexpected statistics row.');
        }

        return new RoomStatistics(
            $row['id'],
            $row['name'],
            $row['bookings_count'],
            round((float) $row['booked_seconds'] / 3600, 2),
        );
    }
}
