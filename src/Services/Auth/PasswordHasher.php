<?php

declare(strict_types=1);

namespace Roombook\Services\Auth;

use SensitiveParameter;

final class PasswordHasher
{
    /** A hash of a random value. No password matches it in practice. */
    private const string DUMMY_HASH = '$2y$12$j.cSuNytrI9QTKzDfSLor.T5YqbVk4U63NcOVsl/T/vFUNYPi3sEG';

    public function hash(#[SensitiveParameter] string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * A password is verified also without a hash (an unknown email), to make the response times similar.
     * The result is then false in practice.
     */
    public function verify(#[SensitiveParameter] string $password, ?string $hash): bool
    {
        return password_verify($password, $hash ?? self::DUMMY_HASH);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }
}
