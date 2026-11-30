<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Config;

use RuntimeException;

final class Env
{
    /**
     * Reads variables from a file, if it exists. Real environment variables take precedence.
     *
     * @return array<string, string>
     */
    public static function load(string $path): array
    {
        $fromFile = [];

        if (is_file($path)) {
            $contents = file_get_contents($path);

            if ($contents === false) {
                throw new RuntimeException('Cannot read the environment file: ' . $path);
            }

            $fromFile = self::parse($contents);
        }

        return array_merge($fromFile, getenv());
    }

    /**
     * Supports KEY=VALUE lines, full-line comments and optional quotes around a value.
     * Inline comments are not supported, so a value may contain "#".
     *
     * @return array<string, string>
     */
    public static function parse(string $contents): array
    {
        $values = [];

        foreach (explode("\n", $contents) as $number => $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $matches) !== 1) {
                // The line itself is not shown, because it may contain a secret.
                throw new RuntimeException('Invalid environment file line ' . ($number + 1) . '.');
            }

            $value = $matches[2];

            if (preg_match('/^(["\'])(.*)\1$/', $value, $quoted) === 1) {
                $value = $quoted[2];
            }

            $values[$matches[1]] = $value;
        }

        return $values;
    }
}
