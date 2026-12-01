<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use PDOException;
use Roombook\Domain\Booking\Booking;
use Roombook\Domain\Booking\BookingRepositoryInterface;
use Roombook\Domain\Booking\BookingStatus;
use Roombook\Domain\Booking\Exception\BookingLimitReachedException;
use Roombook\Domain\Booking\Exception\BookingOverlapException;
use Roombook\Domain\Booking\TimeSlot;
use RuntimeException;

final readonly class PdoBookingRepository implements BookingRepositoryInterface
{
    private const string EXCLUSION_VIOLATION = '23P01';

    private const string CHECK_VIOLATION = '23514';

    private const string COLUMNS = 'b.id, b.room_id, r.name AS room_name, b.user_id, b.title,
        b.starts_at, b.ends_at, b.activated_at, b.cancelled_at, b.completed_at,
        b.amount_cents, b.payment_key, b.payment_failed_at, b.refunded_at, a.email AS attendee';

    private const string JOINS = 'JOIN rooms r ON r.id = b.room_id
        LEFT JOIN booking_attendees a ON a.booking_id = b.id';

    public function __construct(
        private Connection $connection,
        private BookingRowMapper $mapper = new BookingRowMapper(),
    ) {
    }

    public function countFutureActive(int $userId, DateTimeImmutable $now): int
    {
        $statement = $this->connection->pdo()->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE user_id = :user_id AND cancelled_at IS NULL AND completed_at IS NULL
               AND payment_failed_at IS NULL AND starts_at > :now",
        );
        $statement->execute(['user_id' => $userId, 'now' => PostgresTime::format($now)]);
        $count = $statement->fetchColumn();

        return is_int($count) ? $count : throw new RuntimeException('Unexpected booking count.');
    }

    public function create(
        int $roomId,
        int $ownerId,
        string $title,
        TimeSlot $slot,
        array $attendees,
        int $amountCents = 0,
        ?string $paymentKey = null,
    ): int {
        $pdo = $this->connection->pdo();
        $statement = $pdo->prepare(
            'INSERT INTO bookings
                 (room_id, user_id, title, starts_at, ends_at, amount_cents, payment_key, activated_at)
             VALUES (:room_id, :user_id, :title, :starts_at, :ends_at, :amount_cents, :payment_key,
                     CASE WHEN CAST(:amount_to_pay AS integer) = 0 THEN now() END)
             RETURNING id',
        );

        try {
            $statement->execute([
                'room_id' => $roomId,
                'user_id' => $ownerId,
                'title' => $title,
                'starts_at' => PostgresTime::format($slot->start),
                'ends_at' => PostgresTime::format($slot->end),
                'amount_cents' => $amountCents,
                'payment_key' => $paymentKey,
                'amount_to_pay' => $amountCents,
            ]);
        } catch (PDOException $exception) {
            $isOverlap = $exception->getCode() === self::EXCLUSION_VIOLATION
                && str_contains($exception->getMessage(), 'bookings_no_overlap');

            if ($isOverlap) {
                throw new BookingOverlapException('The room is already booked.', previous: $exception);
            }

            // The application checks the limit first, so this is only a safety net.
            $isOverLimit = $exception->getCode() === self::CHECK_VIOLATION
                && str_contains($exception->getMessage(), 'bookings_future_limit');

            if ($isOverLimit) {
                throw new BookingLimitReachedException(
                    'The limit of future active bookings is reached.',
                    previous: $exception,
                );
            }

            throw $exception;
        }

        $id = $statement->fetchColumn();

        if (!is_int($id)) {
            throw new RuntimeException('The booking was not created.');
        }

        $attendee = $pdo->prepare('INSERT INTO booking_attendees (booking_id, email) VALUES (:id, :email)');

        foreach ($attendees as $email) {
            $attendee->execute(['id' => $id, 'email' => $email]);
        }

        return $id;
    }

    public function findById(int $id): ?Booking
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM bookings b ' . self::JOINS
            . ' WHERE b.id = :id ORDER BY a.email',
        );
        $statement->execute(['id' => $id]);

        return $this->mapper->mapToBookings($statement->fetchAll())[0] ?? null;
    }

    public function findPage(?int $ownerId, ?BookingStatus $status, int $limit, int $offset): array
    {
        [$where, $parameters] = self::buildWhereClause($ownerId, $status);

        // The page is selected before the join, so that LIMIT counts bookings and not attendees.
        $statement = $this->connection->pdo()->prepare(
            'WITH page AS (
                 SELECT * FROM bookings ' . $where . '
                 ORDER BY starts_at DESC, id
                 LIMIT :limit OFFSET :offset
             )
             SELECT ' . self::COLUMNS . ' FROM page b ' . self::JOINS . '
             ORDER BY b.starts_at DESC, b.id, a.email',
        );
        $statement->execute($parameters + ['limit' => $limit, 'offset' => $offset]);

        return $this->mapper->mapToBookings($statement->fetchAll());
    }

    public function countMatching(?int $ownerId, ?BookingStatus $status): int
    {
        [$where, $parameters] = self::buildWhereClause($ownerId, $status);
        $statement = $this->connection->pdo()->prepare('SELECT COUNT(*) FROM bookings ' . $where);
        $statement->execute($parameters);
        $count = $statement->fetchColumn();

        return is_int($count) ? $count : throw new RuntimeException('Unexpected booking count.');
    }

    public function cancel(int $id, int $cancelledBy, DateTimeImmutable $now): bool
    {
        $statement = $this->connection->pdo()->prepare(
            "UPDATE bookings
             SET cancelled_at = :cancelled_at, cancelled_by = :cancelled_by
             WHERE id = :id AND activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL
               AND starts_at > :now",
        );
        $statement->execute([
            'cancelled_at' => PostgresTime::format($now),
            'cancelled_by' => $cancelledBy,
            'id' => $id,
            'now' => PostgresTime::format($now),
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Builds the condition from fixed text. Values are always parameters.
     *
     * @return array{string, array<string, int|string>}
     */
    private static function buildWhereClause(?int $ownerId, ?BookingStatus $status): array
    {
        $conditions = [];
        $parameters = [];

        if ($ownerId !== null) {
            $conditions[] = 'user_id = :owner_id';
            $parameters['owner_id'] = $ownerId;
        }

        if ($status !== null) {
            $conditions[] = self::statusCondition($status);
        }

        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions), $parameters];
    }

    private static function statusCondition(BookingStatus $status): string
    {
        return match ($status) {
            BookingStatus::Pending => 'activated_at IS NULL AND payment_failed_at IS NULL',
            BookingStatus::Active => 'activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL',
            BookingStatus::Cancelled => 'cancelled_at IS NOT NULL',
            BookingStatus::Completed => 'completed_at IS NOT NULL',
            BookingStatus::PaymentFailed => 'payment_failed_at IS NOT NULL',
        };
    }
}
