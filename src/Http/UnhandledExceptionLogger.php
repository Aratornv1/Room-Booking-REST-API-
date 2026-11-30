<?php

declare(strict_types=1);

namespace Roombook\Http;

use Roombook\Services\Logging\LoggerInterface;
use Throwable;

final readonly class UnhandledExceptionLogger
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function log(Throwable $exception, string $requestId): void
    {
        $this->logger->error('Unhandled exception', [
            'request_id' => $requestId,
            'exception' => $exception::class,
            'exception_message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            // Frames without arguments, so that passwords cannot reach the log.
            'trace' => array_map(
                static fn (array $frame): string => sprintf(
                    '%s:%d %s%s%s',
                    $frame['file'] ?? '[internal]',
                    $frame['line'] ?? 0,
                    $frame['class'] ?? '',
                    $frame['type'] ?? '',
                    $frame['function'],
                ),
                $exception->getTrace(),
            ),
        ]);
    }
}
