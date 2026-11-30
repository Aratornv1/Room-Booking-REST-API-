<?php

declare(strict_types=1);

namespace Roombook\Services\Room;

use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Domain\User\Role;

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
