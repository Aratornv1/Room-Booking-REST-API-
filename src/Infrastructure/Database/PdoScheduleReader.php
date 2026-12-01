<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use Roombook\Domain\Time\TimeRange;
use Roombook\Services\Schedule\RoomSchedule;
use Roombook\Services\Schedule\ScheduleEntry;
use Roombook\Services\Schedule\ScheduleReaderInterface;
use RuntimeException;

final readonly class PdoScheduleReader implements ScheduleReaderInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function roomSchedules(TimeRange $period): array
    {
        $statement = $this->connection->pdo()->prepare(
            "SELECT r.id AS room_id, r.name AS room_name,
                    b.starts_at, b.ends_at, b.title, b.user_id, u.name AS owner_name
             FROM rooms r
             LEFT JOIN bookings b
                    ON b.room_id = r.id
                   AND b.activated_at IS NOT NULL
                   AND b.cancelled_at IS NULL
                   AND b.starts_at > :earliest_start
                   AND b.starts_at < :period_end
                   AND b.ends_at > :period_start
             LEFT JOIN users u ON u.id = b.user_id
             WHERE r.is_active OR b.id IS NOT NULL
             ORDER BY r.name, r.id, b.starts_at",
        );
        $statement->execute([
            'period_start' => PostgresTime::format($period->start),
            'period_end' => PostgresTime::format($period->end),
            'earliest_start' => EarliestOverlapStart::forPeriod($period),
        ]);

        return self::groupByRoom($statement->fetchAll());
    }

    /**
     * @param array<array-key, mixed> $rows
     *
     * @return list<RoomSchedule>
     */
    private static function groupByRoom(array $rows): array
    {
        $roomNamesById = [];
        $entriesByRoomId = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !is_int($row['room_id']) || !is_string($row['room_name'])) {
                throw new RuntimeException('Unexpected schedule row.');
            }

            $roomNamesById[$row['room_id']] = $row['room_name'];
            $entriesByRoomId[$row['room_id']] ??= [];

            // A room without bookings has one row with empty booking columns.
            if (
                is_string($row['starts_at'])
                && is_string($row['ends_at'])
                && is_string($row['title'])
                && is_int($row['user_id'])
                && is_string($row['owner_name'])
            ) {
                $entriesByRoomId[$row['room_id']][] = new ScheduleEntry(
                    new DateTimeImmutable($row['starts_at']),
                    new DateTimeImmutable($row['ends_at']),
                    $row['user_id'],
                    $row['owner_name'],
                    $row['title'],
                );
            }
        }

        $schedule = [];

        foreach ($roomNamesById as $id => $name) {
            $schedule[] = new RoomSchedule($name, $entriesByRoomId[$id]);
        }

        return $schedule;
    }
}
