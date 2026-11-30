<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering;

use Roombook\Domain\User\User;

/**
 * Lists the shown fields explicitly, so that the password hash cannot appear in a response.
 */
final class UserPresenter
{
    /**
     * @return array{id: int, name: string, email: string, role: string}
     */
    public function registered(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role->value];
    }

    /**
     * @return array{id: int, name: string, role: string}
     */
    public function loggedIn(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value];
    }
}
