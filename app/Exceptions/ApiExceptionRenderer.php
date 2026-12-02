<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Domain\Exception\DomainException;
use App\Http\ApiResponse;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final readonly class ApiExceptionRenderer
{
    public function __construct(private ExceptionMapper $mapper)
    {
    }

    public function render(Throwable $exception): JsonResponse
    {
        $error = $this->toApiException($exception);

        return ApiResponse::error(
            $error->status,
            $error->errorCode,
            $error->getMessage(),
            $error->details,
            $error->headers,
        );
    }

    private function toApiException(Throwable $exception): ApiException
    {
        if ($exception instanceof DomainException) {
            return $this->mapper->map($exception) ?? self::internalError();
        }

        return match (true) {
            $exception instanceof ApiException => $exception,
            $exception instanceof NotFoundHttpException => new ApiException(
                404,
                'route_not_found',
                'The route was not found.',
            ),
            $exception instanceof MethodNotAllowedHttpException => new ApiException(
                405,
                'method_not_allowed',
                'The method is not allowed for this route.',
                headers: ['Allow' => self::header($exception, 'Allow')],
            ),
            $exception instanceof PostTooLargeException => new ApiException(
                413,
                'payload_too_large',
                'The request body is too large.',
            ),
            // Another request of the same session did not finish in time.
            $exception instanceof LockTimeoutException => new ApiException(
                503,
                'temporarily_unavailable',
                'The server is busy. Try again.',
                headers: ['Retry-After' => '1'],
            ),
            $exception instanceof HttpExceptionInterface => new ApiException(
                $exception->getStatusCode(),
                'http_error',
                'The request cannot be handled.',
            ),
            default => self::internalError(),
        };
    }

    private static function header(HttpExceptionInterface $exception, string $name): string
    {
        $value = $exception->getHeaders()[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    private static function internalError(): ApiException
    {
        return new ApiException(500, 'internal_error', 'An unexpected error occurred.');
    }
}
