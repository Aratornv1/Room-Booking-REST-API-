<?php

declare(strict_types=1);

namespace App\Rules;

/**
 * A rule for a value that must be a string.
 */
abstract class StringRule extends FieldRule
{
    abstract protected function stringError(string $value): ?string;

    final protected function error(mixed $value): ?string
    {
        return is_string($value) ? $this->stringError($value) : 'Must be a string.';
    }

    protected function reportsMissingValue(): bool
    {
        return true;
    }
}
