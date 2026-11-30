<?php

declare(strict_types=1);

namespace Roombook\Http\Input;

use Roombook\Http\Exception\HttpException;

/**
 * Reads the fields of a JSON object and collects all validation errors.
 * Fields that are not allowed are errors, so a client cannot set protected values.
 */
final class Fields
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

    /**
     * Records an error. The first error of a field is kept.
     */
    public function error(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    /**
     * @throws HttpException
     */
    public function validate(): void
    {
        if ($this->errors !== []) {
            throw new HttpException(422, 'validation_failed', 'The request data is invalid.', $this->errors);
        }
    }
}
