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
    private const string COLUMNS = 'id, name, capacity, is_active';

    private const string FILTER = 'capacity >= :min_capacity
        AND (is_active OR CAST(:include_inactive AS boolean))';

    public function __construct(private Connection $connection)
    {
    }

    public function find(int $minCapacity, bool $includeInactive, int $limit, int $offset): array
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM rooms WHERE ' . self::FILTER
            . ' ORDER BY name, id LIMIT :limit OFFSET :offset',
        );
        $statement->execute([
            'min_capacity' => $minCapacity,
            'include_inactive' => self::boolean($includeInactive),
            'limit' => $limit,
            'offset' => $offset,
        ]);

        return array_values(array_map(self::toRoom(...), $statement->fetchAll()));
    }

    public function count(int $minCapacity, bool $includeInactive): int
    {
        $statement = $this->connection->pdo()->prepare('SELECT COUNT(*) FROM rooms WHERE ' . self::FILTER);
        $statement->execute([
            'min_capacity' => $minCapacity,
            'include_inactive' => self::boolean($includeInactive),
        ]);
        $count = $statement->fetchColumn();

        return is_int($count) ? $count : throw new RuntimeException('Unexpected room count.');
    }

    public function findById(int $id): ?Room
    {
        return $this->selectById($id, '');
    }

    public function findAndLock(int $id): ?Room
    {
        return $this->selectById($id, ' FOR NO KEY UPDATE');
    }

    private function selectById(int $id, string $lock): ?Room
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM rooms WHERE id = :id' . $lock,
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : self::toRoom($row);
    }

    public function create(string $name, int $capacity): Room
    {
        $statement = $this->connection->pdo()->prepare(
            'INSERT INTO rooms (name, capacity) VALUES (:name, :capacity) RETURNING ' . self::COLUMNS,
        );
        $this->executeNamed($statement, ['name' => $name, 'capacity' => $capacity]);

        return self::toRoom($statement->fetch());
    }

    public function update(int $id, ?string $name, ?int $capacity, ?bool $isActive): ?Room
    {
        $statement = $this->connection->pdo()->prepare(
            'UPDATE rooms SET
                 name = COALESCE(:name, name),
                 capacity = COALESCE(CAST(:capacity AS integer), capacity),
                 is_active = COALESCE(CAST(:is_active AS boolean), is_active),
                 updated_at = now()
             WHERE id = :id
             RETURNING ' . self::COLUMNS,
        );
        $this->executeNamed($statement, [
            'name' => $name,
            'capacity' => $capacity,
            'is_active' => $isActive === null ? null : self::boolean($isActive),
            'id' => $id,
        ]);
        $row = $statement->fetch();

        return $row === false ? null : self::toRoom($row);
    }

    /**
     * Runs a statement that writes a room name.
     *
     * @param array<string, int|string|null> $parameters
     */
    private function executeNamed(PDOStatement $statement, array $parameters): void
    {
        try {
            $statement->execute($parameters);
        } catch (PDOException $exception) {
            // 23505 is a unique constraint violation.
            if ($exception->getCode() === '23505' && str_contains($exception->getMessage(), 'rooms_name_key')) {
                throw new RoomNameTakenException('The room name is already used.', previous: $exception);
            }

            throw $exception;
        }
    }

    /**
     * PDO would send false as an empty string, which PostgreSQL rejects.
     */
    private static function boolean(bool $value): string
    {
        return $value ? 'true' : 'false';
    }

    private static function toRoom(mixed $row): Room
    {
        if (
            !is_array($row)
            || !is_int($row['id'])
            || !is_string($row['name'])
            || !is_int($row['capacity'])
            || !is_bool($row['is_active'])
        ) {
            throw new RuntimeException('Unexpected room row.');
        }

        return new Room($row['id'], $row['name'], $row['capacity'], $row['is_active']);
    }
}
