<?php

declare(strict_types=1);

namespace Roombook\Application\Room;

use Roombook\Domain\Room\Room;
use Roombook\Domain\Room\RoomNameTakenException;
use Roombook\Domain\Room\RoomNotFoundException;
use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Domain\User\Role;

final readonly class RoomService
{
    public function __construct(private RoomRepositoryInterface $rooms)
    {
    }

    /**
     * Only admins see disabled rooms.
     */
    public function list(RoomQuery $query, Role $role): RoomPage
    {
        $includeInactive = $role === Role::Admin;

        return new RoomPage(
            $this->rooms->find($query->minCapacity, $includeInactive, $query->perPage, $query->offset()),
            $this->rooms->count($query->minCapacity, $includeInactive),
        );
    }

    /**
     * @throws RoomNameTakenException
     */
    public function create(NewRoomData $data): Room
    {
        return $this->rooms->create($data->name, $data->capacity);
    }

    /**
     * Existing bookings do not change when a room is disabled or its capacity is reduced.
     *
     * @throws RoomNotFoundException
     * @throws RoomNameTakenException
     */
    public function update(int $id, RoomChanges $changes): Room
    {
        return $this->rooms->update($id, $changes->name, $changes->capacity, $changes->isActive)
            ?? throw new RoomNotFoundException('The room was not found.');
    }
}
