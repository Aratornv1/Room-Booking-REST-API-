<?php

declare(strict_types=1);

namespace App\Rules;

/**
 * A JSON number without a fraction. A string such as "5" is not accepted.
 */
final class IntegerBetween extends FieldRule
{
    public function __construct(
        private readonly int $min,
        private readonly int $max,
    ) {
    }

    protected function error(mixed $value): ?string
    {
        return is_int($value) && $value >= $this->min && $value <= $this->max
            ? null
            : 'Must be an integer from ' . $this->min . ' to ' . $this->max . '.';
    }
}
