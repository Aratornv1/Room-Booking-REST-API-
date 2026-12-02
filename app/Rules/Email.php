<?php

declare(strict_types=1);

namespace App\Rules;

/**
 * An email address of a new account.
 */
final class Email extends StringRule
{
    public const int MAX_LENGTH = 254;

    /**
     * Emails are stored and compared without spaces around them and in lowercase.
     */
    public static function normalize(string $value): string
    {
        return strtolower(trim($value));
    }

    public static function isValid(string $normalized): bool
    {
        return strlen($normalized) <= self::MAX_LENGTH
            && filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false;
    }

    protected function stringError(string $value): ?string
    {
        return self::isValid(self::normalize($value)) ? null : 'Must be a valid email address.';
    }
}
