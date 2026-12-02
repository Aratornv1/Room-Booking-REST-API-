<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Http\RequestAttributes;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class UnhandledExceptionLogger
{
    public const string MESSAGE = 'Unhandled exception';

    public function __construct(
        private LoggerInterface $logger,
        private Request $request,
    ) {
    }

    public function log(Throwable $exception): void
    {
        $this->logger->error(self::MESSAGE, [
            'request_id' => RequestAttributes::requestId($this->request),
            'exception' => $exception::class,
            'exception_message' => SafeExceptionMessage::of($exception),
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
