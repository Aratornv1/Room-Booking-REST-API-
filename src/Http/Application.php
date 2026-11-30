<?php

declare(strict_types=1);

namespace Roombook\Http;

use Throwable;

/**
 * Processes one request: gives it an ID, runs the route and turns errors into responses.
 */
final readonly class Application
{
    public function __construct(
        private Router $router,
        private ErrorHandler $errorHandler,
        private RequestLogger $requestLogger,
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

        $durationMs = intdiv(hrtime(true) - $startedAt, 1_000_000);
        $this->requestLogger->log($request, $response, $requestId, $durationMs, $this->context->userId);

        return SecurityHeaders::apply($response->withHeaders(['X-Request-ID' => $requestId]));
    }
}
