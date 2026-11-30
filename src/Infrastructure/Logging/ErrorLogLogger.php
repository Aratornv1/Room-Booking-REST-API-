<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Logging;

/**
 * Writes JSON lines to the PHP error log.
 */
final class ErrorLogLogger implements LoggerInterface
{
    public function error(string $message, array $context = []): void
    {
        $entry = ['time' => gmdate('Y-m-d\TH:i:s\Z'), 'level' => 'error', 'message' => $message] + $context;

        $line = json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        error_log($line === false ? $message : $line);
    }
}
