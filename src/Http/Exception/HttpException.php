<?php

declare(strict_types=1);

namespace Roombook\Http\Exception;

use RuntimeException;

/**
 * An error that is safe to show to the client.
 */
final class HttpException extends RuntimeException
{
    /**
     * @param array<array-key, mixed> $details
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
