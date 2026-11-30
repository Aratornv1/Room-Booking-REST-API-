<?php

declare(strict_types=1);

namespace Roombook\Http;

use Roombook\Services\Logging\LoggerInterface;

/**
 * Writes one entry for each request.
 */
final readonly class RequestLogger
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function log(Request $request, Response $response, string $requestId, int $durationMs, ?int $userId): void
    {
        // The query, headers and body are not logged, because they can contain private data.
        $this->logger->info('Request handled', [
            'request_id' => $requestId,
            'method' => $request->method,
            'path' => substr($request->path, 0, 200),
            'status' => $response->status,
            'duration_ms' => $durationMs,
            'user_id' => $userId,
        ]);
    }
}
