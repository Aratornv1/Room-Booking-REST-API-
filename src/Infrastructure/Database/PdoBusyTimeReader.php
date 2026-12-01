<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use Roombook\Domain\Time\TimeRange;
use Roombook\Services\Availability\BusyTimeReaderInterface;
use RuntimeException;

final readonly class PdoBusyTimeReader implements BusyTimeReaderInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function busyTimes(int $roomId, TimeRange $period): array
    {
        // The range expression matches the index of the exclusion constraint.
        $statement = $this->connection->pdo()->prepare(
            "SELECT starts_at, ends_at FROM bookings
             WHERE room_id = :room_id AND cancelled_at IS NULL AND completed_at IS NULL
               AND payment_failed_at IS NULL
               AND tstzrange(starts_at, ends_at, '[)') && tstzrange(:period_start, :period_end, '[)')
             ORDER BY starts_at",
        );
        $statement->execute([
            'room_id' => $roomId,
            'period_start' => PostgresTime::format($period->start),
            'period_end' => PostgresTime::format($period->end),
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
}
