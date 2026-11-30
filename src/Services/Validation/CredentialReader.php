<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

/**
 * Reads the email and the password in the same way for registration and login.
 */
final class CredentialReader
{
    public const int MAX_EMAIL_LENGTH = 254;

    /** bcrypt ignores the bytes after this limit. */
    private const int MAX_PASSWORD_BYTES = 72;

    public static function email(FieldReader $fields): string
    {
        return strtolower(trim($fields->string('email')));
    }

    public static function password(FieldReader $fields): string
    {
        $password = $fields->string('password');

        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            $fields->error('password', 'Must have at most ' . self::MAX_PASSWORD_BYTES . ' bytes.');
        } elseif (str_contains($password, "\0")) {
            $fields->error('password', 'Must not contain a null character.');
        }

        return $password;
    }
}
