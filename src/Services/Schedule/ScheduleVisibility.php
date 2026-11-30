<?php

declare(strict_types=1);

namespace Roombook\Services\Schedule;

use Roombook\Domain\User\Role;
use Roombook\Domain\User\User;

final class ScheduleVisibility
{
    /**
     * Other users see only that the time is booked.
     */
    public function canSeeDetails(User $viewer, ScheduleEntry $entry): bool
    {
        return $viewer->role === Role::Admin || $viewer->id === $entry->ownerId;
    }
}
