<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\JsonBody;
use Illuminate\Contracts\Validation\Validator;

/**
 * Validates a JSON object. A field without rules is an error, so a client cannot set
 * protected values.
 */
abstract class JsonApiRequest extends ApiRequest
{
    /** @var array<array-key, mixed>|null */
    private ?array $body = null;

    public function after(): array
    {
        return [function (Validator $validator): void {
            $allowed = array_keys($this->rules());

            foreach (array_keys($this->fieldValues()) as $field) {
                if (!in_array((string) $field, $allowed, true)) {
                    $validator->errors()->add((string) $field, 'This field is not allowed.');
                }
            }
        }];
    }

    protected function fieldValues(): array
    {
        return $this->body ??= JsonBody::read($this);
    }
}
