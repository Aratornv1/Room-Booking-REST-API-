<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use PDO;
use Roombook\Infrastructure\Config\DatabaseConfig;

final class ConnectionFactory
{
    public static function create(DatabaseConfig $config): PDO
    {
        $pdo = new PDO(
            sprintf('pgsql:host=%s;port=%d;dbname=%s', $config->host, $config->port, $config->name),
            $config->user,
            $config->password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );

        $pdo->exec("SET TIME ZONE 'UTC'");

        return $pdo;
    }
}
