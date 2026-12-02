<?php

declare(strict_types=1);

namespace App\Services\Schedule;

use App\Domain\User\Role;
use App\Domain\User\User;

final class ScheduleVisibility
{
    public function canSeeDetails(User $viewer, ScheduleEntry $entry): bool
    {
        return $viewer->role === Role::Admin || $viewer->id === $entry->ownerId;
    }
}
