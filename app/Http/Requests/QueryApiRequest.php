<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\QueryInteger;

/**
 * Validates query parameters. Unknown ones are ignored.
 */
abstract class QueryApiRequest extends ApiRequest
{
    private const int DEFAULT_PER_PAGE = 20;

    protected function fieldValues(): array
    {
        return $this->query->all();
    }

    /**
     * @return array<string, list<string|QueryInteger>>
     */
    protected static function pageRules(): array
    {
        return [
            'page' => ['sometimes', new QueryInteger(1, 1_000_000)],
            'per_page' => ['sometimes', new QueryInteger(1, 100)],
        ];
    }

    protected function pageNumber(): int
    {
        return $this->queryInt('page', 1);
    }

    protected function perPage(): int
    {
        return $this->queryInt('per_page', self::DEFAULT_PER_PAGE);
    }

    protected function queryInt(string $field, int $default): int
    {
        $value = $this->fieldValues()[$field] ?? null;

        return is_string($value) ? (int) $value : $default;
    }
}
