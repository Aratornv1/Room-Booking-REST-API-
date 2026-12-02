<?php

declare(strict_types=1);

namespace App\Logging;

use App\Monitoring\SentryAlertHandler;
use App\Support\ProjectPath;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Handler\FallbackGroupHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;

/**
 * Builds the "roombook" log channel. If a file cannot be written, the entry goes to the PHP
 * error log, and the request continues. A new log file gets mode 0640.
 */
final class CreateJsonLinesLogger
{
    /**
     * @param array{path: string, error_path: string} $config
     */
    public function __invoke(array $config): Logger
    {
        return new Logger('roombook', [
            self::fileHandler($config['path'], Level::Debug),
            self::fileHandler($config['error_path'], Level::Error),
            new SentryAlertHandler(),
        ]);
    }

    private static function fileHandler(string $path, Level $level): FallbackGroupHandler
    {
        $path = ProjectPath::resolve($path);
        $directory = dirname($path);

        if (!is_dir($directory)) {
            // The "@" operator keeps a failure for the fallback of the first entry.
            @mkdir($directory, 0750, true);
        }

        $file = new StreamHandler($path, $level, filePermission: 0640, useLocking: true);
        $file->setFormatter(new JsonLineFormatter());
        $fallback = new ErrorLogHandler(level: $level);
        $fallback->setFormatter(new JsonLineFormatter());

        // A record below the level must not reach the fallback handler as a "failure".
        return new FallbackGroupHandler([$file, $fallback]);
    }
}
