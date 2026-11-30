<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Logging;

/**
 * Never put passwords, tokens or session IDs into a message or its context.
 */
interface LoggerInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void;

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void;
}
