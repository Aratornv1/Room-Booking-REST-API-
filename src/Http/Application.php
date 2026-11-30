<?php

declare(strict_types=1);

namespace Roombook\Http;

use Roombook\Infrastructure\Logging\LoggerInterface;
use Throwable;

final readonly class Application
{
    public function __construct(
        private Router $router,
        private ErrorHandler $errorHandler,
        private LoggerInterface $logger,
        private RequestContext $context,
    ) {
    }

    public function handle(Request $request): Response
    {
        $requestId = bin2hex(random_bytes(16));
        $startedAt = hrtime(true);
        $this->context->userId = null;

        try {
            $response = $this->router->dispatch($request);
        } catch (Throwable $exception) {
            $response = $this->errorHandler->handle($exception, $requestId);
        }

        // The query, headers and body are not logged, because they can contain private data.
        $this->logger->info('Request handled', [
            'request_id' => $requestId,
            'method' => $request->method,
            'path' => substr($request->path, 0, 200),
            'status' => $response->status,
            'duration_ms' => intdiv(hrtime(true) - $startedAt, 1_000_000),
            'user_id' => $this->context->userId,
        ]);

        return $response->withHeaders([
            'X-Request-ID' => $requestId,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'self'",
            'Cache-Control' => 'no-store',
        ]);
    }
}
