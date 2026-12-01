<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use PDOException;
use PDOStatement;
use Roombook\Domain\Room\Room;
use Roombook\Domain\Room\RoomNameTakenException;
use Roombook\Domain\Room\RoomRepositoryInterface;
use RuntimeException;

final readonly class PdoRoomRepository implements RoomRepositoryInterface
{
    private const string COLUMNS = 'id, name, capacity, is_active, price_per_hour_cents';
    private const string UNIQUE_VIOLATION = '23505';

    private const string FILTER = 'capacity >= :min_capacity
        AND (is_active OR CAST(:include_inactive AS boolean))';

    public function __construct(private Connection $connection)
    {
    }

    public function findPage(int $minCapacity, bool $includeInactive, int $limit, int $offset): array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM rooms WHERE ' . self::FILTER
            . ' ORDER BY name, id LIMIT :limit OFFSET :offset',
        );
        $statement->execute([
            'min_capacity' => $minCapacity,
            'include_inactive' => self::toPostgresBoolean($includeInactive),
            'limit' => $limit,
            'offset' => $offset,
        ]);

        return array_values(array_map(self::mapToRoom(...), $statement->fetchAll()));
    }

    public function countMatching(int $minCapacity, bool $includeInactive): int
    {
        $statement = $this->connection->pdo()->prepare('SELECT COUNT(*) FROM rooms WHERE ' . self::FILTER);
        $statement->execute([
            'min_capacity' => $minCapacity,
            'include_inactive' => self::toPostgresBoolean($includeInactive),
        ]);
        $count = $statement->fetchColumn();

        return is_int($count) ? $count : throw new RuntimeException('Unexpected room count.');
    }

    public function findById(int $id): ?Room
    {
        return $this->selectRoom($id, '');
    }

    public function findAndLock(int $id): ?Room
    {
        return $this->selectRoom($id, ' FOR NO KEY UPDATE');
    }

    private function selectRoom(int $id, string $lock): ?Room
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM rooms WHERE id = :id' . $lock,
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : self::mapToRoom($row);
    }

    public function create(string $name, int $capacity, int $pricePerHourCents = 0): Room
    {
        $statement = $this->connection->pdo()->prepare(
            'INSERT INTO rooms (name, capacity, price_per_hour_cents) VALUES (:name, :capacity, :price)
             RETURNING ' . self::COLUMNS,
        );
        $this->executeCatchingTakenName(
            $statement,
            ['name' => $name, 'capacity' => $capacity, 'price' => $pricePerHourCents],
        );

        return self::mapToRoom($statement->fetch());
    }

    public function update(
        int $id,
        ?string $name,
        ?int $capacity,
        ?bool $isActive,
        ?int $pricePerHourCents = null,
    ): ?Room {
        $statement = $this->connection->pdo()->prepare(
            'UPDATE rooms SET
                 name = COALESCE(:name, name),
                 capacity = COALESCE(CAST(:capacity AS integer), capacity),
                 is_active = COALESCE(CAST(:is_active AS boolean), is_active),
                 price_per_hour_cents = COALESCE(CAST(:price AS integer), price_per_hour_cents),
                 updated_at = now()
             WHERE id = :id
             RETURNING ' . self::COLUMNS,
        );
        $this->executeCatchingTakenName($statement, [
            'name' => $name,
            'capacity' => $capacity,
            'is_active' => $isActive === null ? null : self::toPostgresBoolean($isActive),
            'price' => $pricePerHourCents,
            'id' => $id,
        ]);
        $row = $statement->fetch();

        return $row === false ? null : self::mapToRoom($row);
    }

    /**
     * @param array<string, int|string|null> $parameters
     */
    private function executeCatchingTakenName(PDOStatement $statement, array $parameters): void
    {
        try {
            $statement->execute($parameters);
        } catch (PDOException $exception) {
            $isTakenName = $exception->getCode() === self::UNIQUE_VIOLATION
                && str_contains($exception->getMessage(), 'rooms_name_key');

            if ($isTakenName) {
                throw new RoomNameTakenException('The room name is already used.', previous: $exception);
            }

            throw $exception;
        }
    }

    /**
     * PDO would send false as an empty string, which PostgreSQL rejects.
     */
    private static function toPostgresBoolean(bool $value): string
    {
        return $value ? 'true' : 'false';
    }

    private static function mapToRoom(mixed $row): Room
    {
        if (
            !is_array($row)
            || !is_int($row['id'])
            || !is_string($row['name'])
            || !is_int($row['capacity'])
            || !is_bool($row['is_active'])
            || !is_int($row['price_per_hour_cents'])
        ) {
            throw new RuntimeException('Unexpected room row.');
        }

        return new Room(
            $row['id'],
            $row['name'],
            $row['capacity'],
            $row['is_active'],
            $row['price_per_hour_cents'],
        );
    }
}
