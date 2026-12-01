<?php

declare(strict_types=1);

namespace App\Rules;

final class StrictBoolean extends FieldRule
{
    protected function error(mixed $value): ?string
    {
        return is_bool($value) ? null : 'Must be true or false.';
    }
}
