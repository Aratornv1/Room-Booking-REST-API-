<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The base of the rules of the API. The rules of Laravel accept other types, such as "5" for
 * a number, and skip empty strings. These rules check every value that a client sends.
 */
abstract class FieldRule implements ValidationRule, DataAwareRule
{
    /** Laravel runs the rule also for a missing or empty value. */
    public bool $implicit = true;

    /** @var array<array-key, mixed> */
    private array $data = [];

    /**
     * Returns the message for the first problem of the value, or null if it has none.
     */
    abstract protected function error(mixed $value): ?string;

    final public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // A missing text is "required". Other rules name the expected value instead.
        $error = !array_key_exists($attribute, $this->data) && $this->reportsMissingValue()
            ? 'Is required.'
            : $this->error($value);

        if ($error !== null) {
            $fail($error);
        }
    }

    /**
     * @param array<array-key, mixed> $data
     */
    final public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    protected function reportsMissingValue(): bool
    {
        return false;
    }
}
