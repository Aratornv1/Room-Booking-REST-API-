<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

final class SafeExceptionMessage
{
    /**
     * The message of a Laravel query error has the SQL with all its values, such as password
     * hashes and payment keys. The message of the database error itself is used instead.
     * Only its first line is kept: the next lines can have the values of a row.
     */
    public static function of(Throwable $exception): string
    {
        if ($exception instanceof QueryException) {
            $exception = $exception->getPrevious();

            if ($exception === null) {
                return 'The database query failed.';
            }
        }

        $message = $exception->getMessage();

        return $exception instanceof PDOException ? trim(explode("\n", $message, 2)[0]) : $message;
    }
}
