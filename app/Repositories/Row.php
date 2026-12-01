<?php

declare(strict_types=1);

namespace App\Repositories;

use RuntimeException;

/**
 * Reads the columns of a row of a raw query with their expected types.
 */
final readonly class Row
{
    /** @var array<mixed> */
    private array $columns;

    public function __construct(object $row)
    {
        $this->columns = get_object_vars($row);
    }

    public function int(string $column): int
    {
        $value = $this->columns[$column] ?? null;

        return is_int($value) ? $value : throw self::unexpected($column);
    }

    public function string(string $column): string
    {
        return $this->optionalString($column) ?? throw self::unexpected($column);
    }

    public function optionalString(string $column): ?string
    {
        $value = $this->columns[$column] ?? null;

        return $value === null || is_string($value) ? $value : throw self::unexpected($column);
    }

    public function number(string $column): float
    {
        $value = $this->columns[$column] ?? null;

        return is_numeric($value) ? (float) $value : throw self::unexpected($column);
    }

    private static function unexpected(string $column): RuntimeException
    {
        return new RuntimeException('Unexpected value in the column ' . $column . '.');
    }
}
