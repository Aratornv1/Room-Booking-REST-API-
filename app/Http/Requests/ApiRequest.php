<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\ValidationException;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use RuntimeException;

/**
 * The base of the validation of the API. Access is checked by the middleware before it.
 */
abstract class ApiRequest extends FormRequest
{
    /**
     * @return array<string, list<string|ValidationRule>>
     */
    abstract public function rules(): array;

    /**
     * The values that the rules check.
     *
     * @return array<array-key, mixed>
     */
    abstract protected function fieldValues(): array;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function validationData(): array
    {
        return $this->fieldValues();
    }

    /**
     * Checks that need more than one field.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [];
    }

    /**
     * Reads a value after the validation.
     */
    protected function validString(string $field): string
    {
        $value = $this->fieldValues()[$field] ?? null;

        return is_string($value) ? $value : throw self::unvalidated($field);
    }

    protected function validInt(string $field): int
    {
        $value = $this->fieldValues()[$field] ?? null;

        return is_int($value) ? $value : throw self::unvalidated($field);
    }

    protected function failedValidation(Validator $validator): never
    {
        $details = [];

        foreach ($validator->errors()->messages() as $field => $messages) {
            $details[$field] = $messages[0] ?? 'Is invalid.';
        }

        throw new ValidationException($details);
    }

    protected static function unvalidated(string $field): RuntimeException
    {
        return new RuntimeException('The field ' . $field . ' was not validated.');
    }
}
