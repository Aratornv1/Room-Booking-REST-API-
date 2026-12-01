<?php

declare(strict_types=1);

namespace Roombook\Services\Auth;

use Roombook\Domain\User\EmailTakenException;
use Roombook\Domain\User\Role;
use Roombook\Domain\User\User;
use Roombook\Domain\User\UserRepositoryInterface;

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
