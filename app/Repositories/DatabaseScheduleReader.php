<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Time\TimeRange;
use App\Services\Schedule\RoomSchedule;
use App\Services\Schedule\ScheduleEntry;
use App\Services\Schedule\ScheduleReaderInterface;
use Illuminate\Support\Facades\DB;

final class DatabaseScheduleReader implements ScheduleReaderInterface
{
    public function roomSchedules(TimeRange $period): array
    {
        $rows = DB::select(
            'SELECT r.id AS room_id, r.name AS room_name,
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
             ORDER BY r.name, r.id, b.starts_at',
            [
                'period_start' => PostgresTime::format($period->start),
                'period_end' => PostgresTime::format($period->end),
                'earliest_start' => EarliestOverlapStart::forPeriod($period),
            ],
        );

        $roomNamesById = [];
        $entriesByRoomId = [];

        foreach ($rows as $row) {
            $columns = new Row((object) $row);
            $roomId = $columns->int('room_id');
            $roomNamesById[$roomId] = $columns->string('room_name');
            $entriesByRoomId[$roomId] ??= [];

            // A room without bookings has one row with empty booking columns.
            $startsAt = $columns->optionalString('starts_at');

            if ($startsAt !== null) {
                $entriesByRoomId[$roomId][] = new ScheduleEntry(
                    PostgresTime::parse($startsAt),
                    PostgresTime::parse($columns->string('ends_at')),
                    $columns->int('user_id'),
                    $columns->string('owner_name'),
                    $columns->string('title'),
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
