<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Logging;

use Roombook\Services\Logging\LoggerInterface;

/**
 * Appends JSON lines to a file. The directory gets mode 0750 and the file 0640 when created.
 * If the file cannot be written, the entry goes to the PHP error log, and the request continues.
 */
final readonly class FileLogger implements LoggerInterface
{
    public function __construct(private string $path)
    {
    }

    /**
     * Uses LOG_PATH. A relative path starts at the project root, because cron runs in another directory.
     *
     * @param array<string, string> $env
     */
    public static function fromEnv(array $env, string $projectRoot): self
    {
        $path = ($env['LOG_PATH'] ?? '') ?: 'var/log/app.log';

        return new self(str_starts_with($path, '/') ? $path : $projectRoot . '/' . $path);
    }

    public function info(string $message, array $context = []): void
    {
        $this->writeEntry('info', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->writeEntry('error', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function writeEntry(string $level, string $message, array $context): void
    {
        $entry = ['time' => gmdate('Y-m-d\TH:i:s\Z'), 'level' => $level, 'message' => $message] + $context;
        $line = json_encode(
            $entry,
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );
        $line = $line === false ? $message : $line;

        if (!$this->appendLine($line . "\n")) {
            error_log($line);
        }
    }

    /**
     * The "@" operator keeps a failed file operation from becoming an exception.
     */
    private function appendLine(string $line): bool
    {
        $directory = dirname($this->path);

        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            return false;
        }

        $isNew = !is_file($this->path);

        if (@file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) === false) {
            return false;
        }

        if ($isNew) {
            @chmod($this->path, 0640);
        }

        return true;
    }
}
