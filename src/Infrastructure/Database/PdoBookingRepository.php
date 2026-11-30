<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use PDOException;
use Roombook\Application\Booking\BookingCompletionInterface;
use Roombook\Domain\Booking\Booking;
use Roombook\Domain\Booking\BookingRepositoryInterface;
use Roombook\Domain\Booking\BookingStatus;
use Roombook\Domain\Booking\Exception\BookingOverlapException;
use Roombook\Domain\Booking\TimeSlot;
use RuntimeException;

final readonly class PdoBookingRepository implements BookingRepositoryInterface, BookingCompletionInterface
{
    private const string TIME_FORMAT = 'Y-m-d H:i:s.uP';

    private const string COLUMNS = 'b.id, b.room_id, r.name AS room_name, b.user_id, b.title,
        b.starts_at, b.ends_at, b.status, a.email AS attendee';

    private const string JOINS = 'JOIN rooms r ON r.id = b.room_id
        LEFT JOIN booking_attendees a ON a.booking_id = b.id';

    public function __construct(private Connection $connection)
    {
    }

    public function countFuture(int $userId, DateTimeImmutable $now): int
    {
        $statement = $this->connection->pdo()->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE user_id = :user_id AND status = 'active' AND starts_at > :now",
        );
        $statement->execute(['user_id' => $userId, 'now' => $now->format(self::TIME_FORMAT)]);
        $count = $statement->fetchColumn();

        return is_int($count) ? $count : throw new RuntimeException('Unexpected booking count.');
    }

    public function create(int $roomId, int $ownerId, string $title, TimeSlot $slot, array $attendees): int
    {
        $pdo = $this->connection->pdo();
        $statement = $pdo->prepare(
            'INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at)
             VALUES (:room_id, :user_id, :title, :starts_at, :ends_at)
             RETURNING id',
        );

        try {
            $statement->execute([
                'room_id' => $roomId,
                'user_id' => $ownerId,
                'title' => $title,
                'starts_at' => $slot->start->format(self::TIME_FORMAT),
                'ends_at' => $slot->end->format(self::TIME_FORMAT),
            ]);
        } catch (PDOException $exception) {
            // 23P01 is an exclusion constraint violation.
            if ($exception->getCode() === '23P01' && str_contains($exception->getMessage(), 'bookings_no_overlap')) {
                throw new BookingOverlapException('The room is already booked.', previous: $exception);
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

        return self::toBookings($statement->fetchAll())[0] ?? null;
    }

    public function find(?int $ownerId, ?BookingStatus $status, int $limit, int $offset): array
    {
        [$where, $parameters] = self::filter($ownerId, $status);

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

        return self::toBookings($statement->fetchAll());
    }

    public function count(?int $ownerId, ?BookingStatus $status): int
    {
        [$where, $parameters] = self::filter($ownerId, $status);
        $statement = $this->connection->pdo()->prepare('SELECT COUNT(*) FROM bookings ' . $where);
        $statement->execute($parameters);
        $count = $statement->fetchColumn();

        return is_int($count) ? $count : throw new RuntimeException('Unexpected booking count.');
    }

    public function cancel(int $id, int $cancelledBy, DateTimeImmutable $now): bool
    {
        $statement = $this->connection->pdo()->prepare(
            "UPDATE bookings
             SET status = 'cancelled', cancelled_at = :cancelled_at, cancelled_by = :cancelled_by
             WHERE id = :id AND status = 'active' AND starts_at > :now",
        );
        $statement->execute([
            'cancelled_at' => $now->format(self::TIME_FORMAT),
            'cancelled_by' => $cancelledBy,
            'id' => $id,
            'now' => $now->format(self::TIME_FORMAT),
        ]);

        return $statement->rowCount() === 1;
    }

    public function completeFinished(DateTimeImmutable $now): int
    {
        $statement = $this->connection->pdo()->prepare(
            "UPDATE bookings SET status = 'completed' WHERE status = 'active' AND ends_at <= :now",
        );
        $statement->execute(['now' => $now->format(self::TIME_FORMAT)]);

        return $statement->rowCount();
    }

    /**
     * Builds the condition from fixed text. Values are always parameters.
     *
     * @return array{string, array<string, int|string>}
     */
    private static function filter(?int $ownerId, ?BookingStatus $status): array
    {
        $conditions = [];
        $parameters = [];

        if ($ownerId !== null) {
            $conditions[] = 'user_id = :owner_id';
            $parameters['owner_id'] = $ownerId;
        }

        if ($status !== null) {
            $conditions[] = 'status = :status';
            $parameters['status'] = $status->value;
        }

        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions), $parameters];
    }

    /**
     * Groups the joined rows, one per attendee, into bookings. The row order is kept.
     *
     * @param array<array-key, mixed> $rows
     *
     * @return list<Booking>
     */
    private static function toBookings(array $rows): array
    {
        $first = [];
        $attendees = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !is_int($row['id'])) {
                throw new RuntimeException('Unexpected booking row.');
            }

            $first[$row['id']] ??= $row;
            $attendees[$row['id']] ??= [];

            if (is_string($row['attendee'])) {
                $attendees[$row['id']][] = $row['attendee'];
            }
        }

        $bookings = [];

        foreach ($first as $id => $row) {
            if (
                !is_int($row['room_id'])
                || !is_string($row['room_name'])
                || !is_int($row['user_id'])
                || !is_string($row['title'])
                || !is_string($row['starts_at'])
                || !is_string($row['ends_at'])
                || !is_string($row['status'])
            ) {
                throw new RuntimeException('Unexpected booking row.');
            }

            $bookings[] = new Booking(
                $id,
                $row['room_id'],
                $row['room_name'],
                $row['user_id'],
                $row['title'],
                new TimeSlot(new DateTimeImmutable($row['starts_at']), new DateTimeImmutable($row['ends_at'])),
                BookingStatus::from($row['status']),
                $attendees[$id],
            );
        }

        return $bookings;
    }
}
