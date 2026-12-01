<?php

declare(strict_types=1);

namespace App\Rules;

final class Password extends StringRule
{
    /** The minimum for a new password. */
    public const int MIN_LENGTH = 10;

    /** bcrypt ignores the bytes after this limit. */
    private const int MAX_BYTES = 72;

    private function __construct(private readonly bool $isNew)
    {
    }

    public static function forNewAccount(): self
    {
        return new self(true);
    }

    public static function forLogin(): self
    {
        return new self(false);
    }

    protected function stringError(string $value): ?string
    {
        if (strlen($value) > self::MAX_BYTES) {
            return 'Must have at most ' . self::MAX_BYTES . ' bytes.';
        }

        if (str_contains($value, "\0")) {
            return 'Must not contain a null character.';
        }

        if ($this->isNew) {
            return mb_strlen($value) < self::MIN_LENGTH
                ? 'Must have at least ' . self::MIN_LENGTH . ' characters.'
                : null;
        }

        return $value === '' ? 'Is required.' : null;
    }
}
