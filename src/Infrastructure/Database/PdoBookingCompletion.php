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
            "UPDATE bookings SET status = 'completed' WHERE status = 'active' AND ends_at <= :now",
        );
        $statement->execute(['now' => PostgresTime::format($now)]);

        return $statement->rowCount();
    }
}
