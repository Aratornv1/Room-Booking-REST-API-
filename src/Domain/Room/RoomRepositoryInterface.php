<?php

declare(strict_types=1);

namespace Roombook\Domain\Room;

interface RoomRepositoryInterface
{
    /**
     * Returns rooms ordered by name and ID.
     *
     * @return list<Room>
     */
    public function findPage(int $minCapacity, bool $includeInactive, int $limit, int $offset): array;

    public function countMatching(int $minCapacity, bool $includeInactive): int;

    public function findById(int $id): ?Room;

    /**
     * Returns the room and locks it until the end of the current transaction.
     * Only one transaction can hold this lock, and the room cannot change meanwhile.
     */
    public function findAndLock(int $id): ?Room;

    /**
     * @throws RoomNameTakenException
     */
    public function create(string $name, int $capacity, int $pricePerHourCents = 0): Room;

    /**
     * Changes only the values that are not null.
     *
     * @return Room|null Null if the room does not exist
     *
     * @throws RoomNameTakenException
     */
    public function update(
        int $id,
        ?string $name,
        ?int $capacity,
        ?bool $isActive,
        ?int $pricePerHourCents = null,
    ): ?Room;
}
