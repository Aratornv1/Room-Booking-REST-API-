<?php

declare(strict_types=1);

namespace App\Rules;

/**
 * A number in a query parameter, written with digits only.
 */
final class QueryInteger extends FieldRule
{
    public function __construct(
        private readonly int $min,
        private readonly int $max,
    ) {
    }

    protected function error(mixed $value): ?string
    {
        if (is_string($value) && preg_match('/^[0-9]{1,9}$/D', $value) === 1) {
            $number = (int) $value;

            if ($number >= $this->min && $number <= $this->max) {
                return null;
            }
        }

        return 'Must be an integer from ' . $this->min . ' to ' . $this->max . '.';
    }
}
