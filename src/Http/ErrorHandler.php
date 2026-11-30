<?php

declare(strict_types=1);

namespace Roombook\Http;

use Roombook\Domain\Exception\DomainException;
use Roombook\Http\Exception\HttpException;
use Throwable;

/**
 * Turns an exception into a safe response.
 */
final readonly class ErrorHandler
{
    public function __construct(
        private ExceptionMapper $mapper,
        private UnhandledExceptionLogger $logger,
    ) {
    }

    public function handle(Throwable $exception, string $requestId): Response
    {
        if ($exception instanceof DomainException) {
            $exception = $this->mapper->map($exception) ?? $exception;
        }

        if ($exception instanceof HttpException) {
            return Response::error(
                $exception->status,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->details,
                $exception->headers,
            );
        }

        $this->logger->log($exception, $requestId);

        return Response::error(500, 'internal_error', 'An unexpected error occurred.');
    }
}
