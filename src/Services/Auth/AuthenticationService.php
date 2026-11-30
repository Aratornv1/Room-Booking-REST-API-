<?php

declare(strict_types=1);

namespace Roombook\Services\Auth;

use Roombook\Services\Auth\Exception\InvalidCredentialsException;
use Roombook\Services\Auth\Exception\TooManyLoginAttemptsException;
use Roombook\Domain\User\User;
use Roombook\Domain\User\UserRepositoryInterface;

final readonly class AuthenticationService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private LoginRateLimiter $rateLimiter,
        private PasswordHasher $passwords,
    ) {
    }

    /**
     * @throws InvalidCredentialsException
     * @throws TooManyLoginAttemptsException
     */
    public function authenticate(LoginData $data, string $ip): User
    {
        $this->rateLimiter->registerAttempt($data->email, $ip);

        $user = $this->users->findByEmail($data->email);

        $passwordMatches = $this->passwords->verify($data->password, $user?->passwordHash);

        if ($user === null || !$passwordMatches) {
            throw new InvalidCredentialsException('Invalid credentials.');
        }

        if ($this->passwords->needsRehash($user->passwordHash)) {
            $this->users->updatePasswordHash($user->id, $this->passwords->hash($data->password));
        }

        $this->rateLimiter->resetAfterSuccess($data->email, $ip);

        return $user;
    }
}
