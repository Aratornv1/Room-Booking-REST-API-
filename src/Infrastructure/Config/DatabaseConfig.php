<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Config;

use RuntimeException;
use SensitiveParameter;

final readonly class DatabaseConfig
{
    public function __construct(
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        #[SensitiveParameter]
        public string $password,
    ) {
    }

    /**
     * @param array<string, string> $env
     */
    public static function fromEnv(#[SensitiveParameter] array $env): self
    {
        foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $key) {
            if (($env[$key] ?? '') === '') {
                throw new RuntimeException('The environment variable ' . $key . ' is not set.');
            }
        }

        // These characters could add extra parameters to the connection string.
        foreach (['DB_HOST', 'DB_NAME'] as $key) {
            if (preg_match('/[;\s]/', $env[$key]) === 1) {
                throw new RuntimeException('The environment variable ' . $key . ' is invalid.');
            }
        }

        $port = filter_var($env['DB_PORT'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);

        if ($port === false) {
            throw new RuntimeException('The environment variable DB_PORT is invalid.');
        }

        return new self($env['DB_HOST'], $port, $env['DB_NAME'], $env['DB_USER'], $env['DB_PASSWORD']);
    }
}
