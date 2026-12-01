<?php

declare(strict_types=1);

namespace App\Services\Room;

use App\Domain\Room\RoomRepositoryInterface;
use App\Domain\User\Role;

final readonly class RoomListingService
{
    public function __construct(private RoomRepositoryInterface $rooms)
    {
    }

    public function listRooms(RoomQuery $query, Role $role): RoomPage
    {
        $includeInactive = $role === Role::Admin;

        return new RoomPage(
            $this->rooms->findPage($query->minCapacity, $includeInactive, $query->perPage, $query->offset()),
            $this->rooms->countMatching($query->minCapacity, $includeInactive),
        );
    }
}
