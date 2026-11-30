<?php

declare(strict_types=1);

namespace Roombook\Http;

use Throwable;

final readonly class Application
{
    public function __construct(
        private Router $router,
        private ErrorHandler $errorHandler,
    ) {
    }

    public function handle(Request $request): Response
    {
        $requestId = bin2hex(random_bytes(16));

        try {
            $response = $this->router->dispatch($request);
        } catch (Throwable $exception) {
            $response = $this->errorHandler->handle($exception, $requestId);
        }

        return $response->withHeaders([
            'X-Request-ID' => $requestId,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'self'",
            'Cache-Control' => 'no-store',
        ]);
    }
}
