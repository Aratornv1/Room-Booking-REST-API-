<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use RuntimeException;

final readonly class ApiResponse
{
    /**
     * @param array<string, list<string>> $headers Values indexed by lowercase name
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function json(): array
    {
        $value = json_decode($this->body, true, 64, JSON_THROW_ON_ERROR);

        return is_array($value) ? $value : throw new RuntimeException('Not a JSON object: ' . $this->body);
    }

    /**
     * Returns a string value of the JSON body, for example at "error", "code".
     */
    public function string(string ...$path): string
    {
        $value = json_decode($this->body, true, 64, JSON_THROW_ON_ERROR);

        foreach ($path as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }

        if (!is_string($value)) {
            throw new RuntimeException('No string at ' . implode('.', $path) . ' in: ' . $this->body);
        }

        return $value;
    }
}
