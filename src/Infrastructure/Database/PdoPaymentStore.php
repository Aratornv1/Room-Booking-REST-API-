<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use Roombook\Services\Payment\PaymentStoreInterface;
use Roombook\Services\Payment\UnsettledPayment;
use RuntimeException;

final readonly class PdoPaymentStore implements PaymentStoreInterface
{
    private const string PENDING = 'activated_at IS NULL AND payment_failed_at IS NULL';

    public function __construct(private Connection $connection)
    {
    }

    public function activate(int $bookingId, DateTimeImmutable $now): bool
    {
        return $this->change(
            'UPDATE bookings SET activated_at = :time WHERE id = :id AND ' . self::PENDING,
            $bookingId,
            $now,
        );
    }

    public function markFailed(int $bookingId, DateTimeImmutable $now): bool
    {
        return $this->change(
            'UPDATE bookings SET payment_failed_at = :time WHERE id = :id AND ' . self::PENDING,
            $bookingId,
            $now,
        );
    }

    public function markRefunded(int $bookingId, DateTimeImmutable $now): bool
    {
        return $this->change(
            'UPDATE bookings SET refunded_at = :time
             WHERE id = :id AND cancelled_at IS NOT NULL AND amount_cents > 0 AND refunded_at IS NULL',
            $bookingId,
            $now,
        );
    }

    public function pendingCreatedBefore(DateTimeImmutable $time): array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT id, payment_key FROM bookings
             WHERE ' . self::PENDING . ' AND created_at < :time
             ORDER BY created_at, id',
        );
        $statement->execute(['time' => PostgresTime::format($time)]);

        return self::mapToPayments($statement->fetchAll());
    }

    public function awaitingRefund(): array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT id, payment_key FROM bookings
             WHERE cancelled_at IS NOT NULL AND amount_cents > 0 AND refunded_at IS NULL
             ORDER BY id',
        );
        $statement->execute();

        return self::mapToPayments($statement->fetchAll());
    }

    private function change(string $sql, int $bookingId, DateTimeImmutable $now): bool
    {
        $statement = $this->connection->pdo()->prepare($sql);
        $statement->execute(['time' => PostgresTime::format($now), 'id' => $bookingId]);

        return $statement->rowCount() === 1;
    }

    /**
     * @param array<array-key, mixed> $rows
     *
     * @return list<UnsettledPayment>
     */
    private static function mapToPayments(array $rows): array
    {
        $payments = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !is_int($row['id']) || !is_string($row['payment_key'])) {
                throw new RuntimeException('Unexpected payment row.');
            }

            $payments[] = new UnsettledPayment($row['id'], $row['payment_key']);
        }

        return $payments;
    }
}
