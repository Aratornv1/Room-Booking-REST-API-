<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Domain\User\EmailTakenException;
use App\Domain\User\Role;
use App\Domain\User\User;
use App\Domain\User\UserRepositoryInterface;

final readonly class RegistrationService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordHasher $passwords,
    ) {
    }

    /**
     * @param Role $role Never take it from a request of the API
     *
     * @throws EmailTakenException
     */
    public function register(RegisterData $data, Role $role = Role::User): User
    {
        // The unique constraint detects a taken email, also for simultaneous requests.
        return $this->users->create(
            $data->name,
            $data->email,
            $this->passwords->hash($data->password),
            $role,
        );
    }
}
