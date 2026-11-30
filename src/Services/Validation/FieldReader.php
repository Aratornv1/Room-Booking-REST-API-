<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use DateTimeImmutable;

/**
 * Reads the fields of a JSON object and collects all validation errors.
 * Fields that are not allowed are errors, so a client cannot set protected values.
 */
final class FieldReader
{
    /** @var array<array-key, string> */
    private array $errors = [];

    /**
     * @param array<array-key, mixed> $data
     * @param list<string>            $allowed
     */
    public function __construct(
        private readonly array $data,
        array $allowed,
    ) {
        foreach (array_keys($data) as $field) {
            if (!in_array((string) $field, $allowed, true)) {
                $this->errors[$field] = 'This field is not allowed.';
            }
        }
    }

    /**
     * Reads query parameters. Unknown ones are ignored, so every given name is allowed.
     *
     * @param array<array-key, mixed> $query
     */
    public static function forQuery(array $query): self
    {
        return new self($query, array_map(strval(...), array_keys($query)));
    }

    /**
     * Returns the value of a required string field, or an empty string after recording an error.
     */
    public function string(string $field): string
    {
        $value = $this->data[$field] ?? null;

        if (!is_string($value)) {
            $this->error($field, array_key_exists($field, $this->data) ? 'Must be a string.' : 'Is required.');

            return '';
        }

        return $value;
    }

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->data);
    }

    /**
     * Returns a required, trimmed single-line text of at least 1 character.
     */
    public function text(string $field, int $maxLength): string
    {
        $value = trim($this->string($field));
        $length = mb_strlen($value);

        if ($length < 1 || $length > $maxLength) {
            $this->error($field, 'Must have from 1 to ' . $maxLength . ' characters.');
        } elseif (preg_match('/\p{Cc}/u', $value) === 1) {
            $this->error($field, 'Must not contain control characters.');
        }

        return $value;
    }

    /**
     * Returns a required JSON integer. Returns the minimum after recording an error.
     */
    public function integer(string $field, int $min, int $max): int
    {
        $value = $this->data[$field] ?? null;

        if (is_int($value) && $value >= $min && $value <= $max) {
            return $value;
        }

        $this->error($field, 'Must be an integer from ' . $min . ' to ' . $max . '.');

        return $min;
    }

    /**
     * Returns a required JSON boolean. Returns false after recording an error.
     */
    public function boolean(string $field): bool
    {
        $value = $this->data[$field] ?? null;

        if (is_bool($value)) {
            return $value;
        }

        $this->error($field, 'Must be true or false.');

        return false;
    }

    /**
     * Returns an optional integer from a query string, where all values are text.
     */
    public function queryInteger(string $field, int $default, int $min, int $max): int
    {
        if (!$this->has($field)) {
            return $default;
        }

        $value = $this->data[$field];

        if (is_string($value) && preg_match('/^[0-9]{1,9}$/D', $value) === 1) {
            $number = (int) $value;

            if ($number >= $min && $number <= $max) {
                return $number;
            }
        }

        $this->error($field, 'Must be an integer from ' . $min . ' to ' . $max . '.');

        return $default;
    }

    /**
     * Returns a required date-time with a time zone, in UTC, or null after recording an error.
     */
    public function dateTime(string $field): ?DateTimeImmutable
    {
        $value = $this->string($field);
        $time = DateTimeParser::parse($value);

        if ($time === null) {
            $this->error($field, 'Must be a date and time with a time zone, such as 2030-01-01T10:00:00+02:00.');
        }

        return $time;
    }

    public function page(): int
    {
        return $this->queryInteger('page', 1, 1, 1_000_000);
    }

    public function perPage(): int
    {
        return $this->queryInteger('per_page', 20, 1, 100);
    }

    /**
     * Records an error. The first error of a field is kept.
     */
    public function error(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    /**
     * @throws ValidationException
     */
    public function validate(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }
}
