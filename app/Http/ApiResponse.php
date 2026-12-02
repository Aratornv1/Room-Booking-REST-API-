<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\JsonResponse;

final class ApiResponse
{
    private const int JSON_OPTIONS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    public static function json(array $payload, int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse(
            $payload,
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'] + $headers,
            self::JSON_OPTIONS,
        );
    }

    /**
     * @param array<array-key, mixed> $details
     * @param array<string, string>   $headers
     */
    public static function error(
        int $status,
        string $code,
        string $message,
        array $details = [],
        array $headers = [],
    ): JsonResponse {
        return self::json(
            ['error' => ['code' => $code, 'message' => $message, 'details' => (object) $details]],
            $status,
            $headers,
        );
    }
}
