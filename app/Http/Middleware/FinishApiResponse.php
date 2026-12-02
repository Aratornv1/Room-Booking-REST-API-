<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\RequestAttributes;
use Closure;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Sentry\State\Scope;
use Symfony\Component\HttpFoundation\Response;

use function Sentry\configureScope;

/**
 * Runs around every request: gives it an ID, adds the security headers and logs it.
 * Errors are already responses here, because Laravel renders them inside the pipeline.
 */
final readonly class FinishApiResponse
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = bin2hex(random_bytes(16));
        $request->attributes->set(RequestAttributes::REQUEST_ID, $requestId);
        $startedAt = hrtime(true);
        // An event in Sentry can be found in the log by this ID.
        configureScope(static function (Scope $scope) use ($requestId): void {
            $scope->setTag('request_id', $requestId);
        });

        $response = $next($request);

        // The query, headers and body are not logged, because they can contain private data.
        $this->logger->info('Request handled', [
            'request_id' => $requestId,
            'method' => $request->getMethod(),
            'path' => substr($request->getPathInfo(), 0, 200),
            'status' => $response->getStatusCode(),
            'duration_ms' => intdiv(hrtime(true) - $startedAt, 1_000_000),
            'user_id' => RequestAttributes::optionalUser($request)?->id,
        ]);

        $response->headers->add([
            'X-Request-ID' => $requestId,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'self'",
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
