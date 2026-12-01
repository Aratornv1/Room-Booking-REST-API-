<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use DateTimeImmutable;

/**
 * Reads the fields of a JSON object and collects all validation errors.
 * Fields that are not allowed are errors, so a client cannot set protected values.
 * A reading method records an error and returns a placeholder, so that all fields are checked.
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

    public function requiredString(string $field): string
    {
        $value = $this->data[$field] ?? null;

        if (!is_string($value)) {
            $this->addError($field, array_key_exists($field, $this->data) ? 'Must be a string.' : 'Is required.');

            return '';
        }

        return $value;
    }

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->data);
    }

    public function requiredText(string $field, int $maxLength): string
    {
        $value = trim($this->requiredString($field));
        $length = mb_strlen($value);

        if ($length < 1 || $length > $maxLength) {
            $this->addError($field, 'Must have from 1 to ' . $maxLength . ' characters.');
        } elseif (preg_match('/\p{Cc}/u', $value) === 1) {
            $this->addError($field, 'Must not contain control characters.');
        }

        return $value;
    }

    public function requiredInteger(string $field, int $min, int $max): int
    {
        $value = $this->data[$field] ?? null;

        if (is_int($value) && $value >= $min && $value <= $max) {
            return $value;
        }

        $this->addError($field, 'Must be an integer from ' . $min . ' to ' . $max . '.');

        return $min;
    }

    public function requiredBoolean(string $field): bool
    {
        $value = $this->data[$field] ?? null;

        if (is_bool($value)) {
            return $value;
        }

        $this->addError($field, 'Must be true or false.');

        return false;
    }

    public function optionalQueryInteger(string $field, int $default, int $min, int $max): int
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

        $this->addError($field, 'Must be an integer from ' . $min . ' to ' . $max . '.');

        return $default;
    }

    public function requiredDateTime(string $field): ?DateTimeImmutable
    {
        $value = $this->requiredString($field);
        $time = DateTimeParser::parse($value);

        if ($time === null) {
            $this->addError($field, sprintf(
                'Must be a date and time with a time zone in the years %d to %d, such as 2030-01-01T10:00:00+02:00.',
                DateTimeParser::MIN_YEAR,
                DateTimeParser::MAX_YEAR,
            ));
        }

        return $time;
    }

    public function pageNumber(): int
    {
        return $this->optionalQueryInteger('page', 1, 1, 1_000_000);
    }

    public function perPage(): int
    {
        return $this->optionalQueryInteger('per_page', 20, 1, 100);
    }

    /**
     * Records an error. The first error of a field is kept.
     */
    public function addError(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    /**
     * @throws ValidationException
     */
    public function throwIfInvalid(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }
}
