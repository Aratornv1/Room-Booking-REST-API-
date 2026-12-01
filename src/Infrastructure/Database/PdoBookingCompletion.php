<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use Roombook\Services\Booking\BookingCompletionInterface;

final readonly class PdoBookingCompletion implements BookingCompletionInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function completeFinished(DateTimeImmutable $now): int
    {
        $statement = $this->connection->pdo()->prepare(
            'UPDATE bookings SET completed_at = :completed_at
             WHERE activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL
               AND ends_at <= :now',
        );
        $statement->execute([
            'completed_at' => PostgresTime::format($now),
            'now' => PostgresTime::format($now),
        ]);

        return $statement->rowCount();
    }
}
