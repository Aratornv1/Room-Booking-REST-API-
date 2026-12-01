<?php

declare(strict_types=1);

namespace Roombook\Services\Room;

use Roombook\Domain\Room\Room;
use Roombook\Domain\Room\RoomNameTakenException;
use Roombook\Domain\Room\RoomNotFoundException;
use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Services\Exception\TemporarilyUnavailableException;
use Roombook\Services\TransactionManagerInterface;

final readonly class RoomManagementService
{
    public function __construct(
        private RoomRepositoryInterface $rooms,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    /**
     * @throws RoomNameTakenException
     */
    public function create(NewRoomData $data): Room
    {
        return $this->rooms->create($data->name, $data->capacity, $data->pricePerHourCents);
    }

    /**
     * Existing bookings do not change when a room is disabled, its capacity is reduced or its
     * price changes.
     * The update waits for bookings of the room that are being created. The transaction
     * limits this wait.
     *
     * @throws RoomNotFoundException
     * @throws RoomNameTakenException
     * @throws TemporarilyUnavailableException
     */
    public function update(int $id, RoomChanges $changes): Room
    {
        return $this->transactionManager->runInTransaction(
            fn (): Room => $this->rooms->update(
                $id,
                $changes->name,
                $changes->capacity,
                $changes->isActive,
                $changes->pricePerHourCents,
            ) ?? throw new RoomNotFoundException('The room was not found.'),
        );
    }
}
