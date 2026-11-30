<?php

declare(strict_types=1);

namespace Roombook\Application\Auth;

use Roombook\Application\Auth\Exception\InvalidCredentialsException;
use Roombook\Application\Auth\Exception\TooManyLoginAttemptsException;
use Roombook\Domain\User\User;
use Roombook\Domain\User\UserRepositoryInterface;

final readonly class AuthenticationService
{
    /** A hash of a random value. No password matches it in practice. */
    private const string DUMMY_HASH = '$2y$12$j.cSuNytrI9QTKzDfSLor.T5YqbVk4U63NcOVsl/T/vFUNYPi3sEG';

    public function __construct(
        private UserRepositoryInterface $users,
        private LoginRateLimiter $rateLimiter,
    ) {
    }

    /**
     * @throws InvalidCredentialsException
     * @throws TooManyLoginAttemptsException
     */
    public function authenticate(LoginData $data, string $ip): User
    {
        $this->rateLimiter->attempt($data->email, $ip);

        $user = $this->users->findByEmail($data->email);

        // A password is verified also for an unknown email, to make the response times similar.
        $valid = password_verify($data->password, $user === null ? self::DUMMY_HASH : $user->passwordHash);

        if ($user === null || !$valid) {
            throw new InvalidCredentialsException('Invalid credentials.');
        }

        if (password_needs_rehash($user->passwordHash, PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($user->id, password_hash($data->password, PASSWORD_DEFAULT));
        }

        $this->rateLimiter->succeeded($data->email, $ip);

        return $user;
    }
}
