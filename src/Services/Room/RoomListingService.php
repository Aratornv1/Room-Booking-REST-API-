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
}
