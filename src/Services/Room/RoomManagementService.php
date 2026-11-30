<?php

declare(strict_types=1);

namespace Roombook\Services\Room;

use Roombook\Domain\Room\Room;
use Roombook\Domain\Room\RoomNameTakenException;
use Roombook\Domain\Room\RoomNotFoundException;
use Roombook\Domain\Room\RoomRepositoryInterface;

final readonly class RoomManagementService
{
    public function __construct(private RoomRepositoryInterface $rooms)
    {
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
