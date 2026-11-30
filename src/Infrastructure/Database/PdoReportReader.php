<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use Roombook\Application\Availability\BusyTimeReaderInterface;
use Roombook\Application\Schedule\RoomSchedule;
use Roombook\Application\Schedule\ScheduleEntry;
use Roombook\Application\Schedule\ScheduleReaderInterface;
use Roombook\Application\Statistics\RoomStatistics;
use Roombook\Application\Statistics\StatisticsReaderInterface;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Domain\Time\TimeRange;
use RuntimeException;

/**
 * Read-only queries for availability, statistics and the schedule.
 */
final readonly class PdoReportReader implements
    BusyTimeReaderInterface,
    StatisticsReaderInterface,
    ScheduleReaderInterface
{
    private const string TIME_FORMAT = 'Y-m-d H:i:s.uP';

    public function __construct(private Connection $connection)
    {
    }

    public function busyTimes(int $roomId, TimeRange $period): array
    {
        // The range expression matches the index of the exclusion constraint.
        $statement = $this->connection->pdo()->prepare(
            "SELECT starts_at, ends_at FROM bookings
             WHERE room_id = :room_id AND status = 'active'
               AND tstzrange(starts_at, ends_at, '[)') && tstzrange(:period_start, :period_end, '[)')
             ORDER BY starts_at",
        );
        $statement->execute([
            'room_id' => $roomId,
            'period_start' => $period->start->format(self::TIME_FORMAT),
            'period_end' => $period->end->format(self::TIME_FORMAT),
        ]);

        $times = [];

        foreach ($statement->fetchAll() as $row) {
            if (!is_array($row) || !is_string($row['starts_at']) || !is_string($row['ends_at'])) {
                throw new RuntimeException('Unexpected booking row.');
            }

            $times[] = new TimeRange(new DateTimeImmutable($row['starts_at']), new DateTimeImmutable($row['ends_at']));
        }

        return $times;
    }

    public function rooms(TimeRange $period): array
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
                   AND b.status IN ('active', 'completed')
                   AND b.starts_at > p.earliest_start
                   AND b.starts_at < p.period_end
                   AND b.ends_at > p.period_start
             GROUP BY r.id, r.name
             ORDER BY r.name, r.id",
        );
        $statement->execute([
            'period_start' => $period->start->format(self::TIME_FORMAT),
            'period_end' => $period->end->format(self::TIME_FORMAT),
            'earliest_start' => self::earliestStart($period),
        ]);

        $result = [];

        foreach ($statement->fetchAll() as $row) {
            if (
                !is_array($row)
                || !is_int($row['id'])
                || !is_string($row['name'])
                || !is_int($row['bookings_count'])
                || !is_numeric($row['booked_seconds'])
            ) {
                throw new RuntimeException('Unexpected statistics row.');
            }

            $result[] = new RoomStatistics(
                $row['id'],
                $row['name'],
                $row['bookings_count'],
                round((float) $row['booked_seconds'] / 3600, 2),
            );
        }

        return $result;
    }

    public function schedule(TimeRange $period): array
    {
        $statement = $this->connection->pdo()->prepare(
            "SELECT r.id AS room_id, r.name AS room_name,
                    b.starts_at, b.ends_at, b.title, b.user_id, u.name AS owner_name
             FROM rooms r
             LEFT JOIN bookings b
                    ON b.room_id = r.id
                   AND b.status <> 'cancelled'
                   AND b.starts_at > :earliest_start
                   AND b.starts_at < :period_end
                   AND b.ends_at > :period_start
             LEFT JOIN users u ON u.id = b.user_id
             WHERE r.is_active OR b.id IS NOT NULL
             ORDER BY r.name, r.id, b.starts_at",
        );
        $statement->execute([
            'period_start' => $period->start->format(self::TIME_FORMAT),
            'period_end' => $period->end->format(self::TIME_FORMAT),
            'earliest_start' => self::earliestStart($period),
        ]);

        $names = [];
        $entries = [];

        foreach ($statement->fetchAll() as $row) {
            if (!is_array($row) || !is_int($row['room_id']) || !is_string($row['room_name'])) {
                throw new RuntimeException('Unexpected schedule row.');
            }

            $names[$row['room_id']] = $row['room_name'];
            $entries[$row['room_id']] ??= [];

            // A room without bookings has one row with empty booking columns.
            if (
                is_string($row['starts_at'])
                && is_string($row['ends_at'])
                && is_string($row['title'])
                && is_int($row['user_id'])
                && is_string($row['owner_name'])
            ) {
                $entries[$row['room_id']][] = new ScheduleEntry(
                    new DateTimeImmutable($row['starts_at']),
                    new DateTimeImmutable($row['ends_at']),
                    $row['user_id'],
                    $row['owner_name'],
                    $row['title'],
                );
            }
        }

        $schedule = [];

        foreach ($names as $id => $name) {
            $schedule[] = new RoomSchedule($name, $entries[$id]);
        }

        return $schedule;
    }

    /**
     * A booking that overlaps the period cannot start earlier than the longest booking before it.
     * The database enforces that length. This bound lets the index on starts_at skip old rows.
     */
    private static function earliestStart(TimeRange $period): string
    {
        return $period->start->modify('-' . TimeSlot::MAX_MINUTES . ' minutes')->format(self::TIME_FORMAT);
    }
}
