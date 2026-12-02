<?php

declare(strict_types=1);

namespace App\Services\Auth\Exception;

use App\Domain\Exception\DomainException;

final class TooManyLoginAttemptsException extends DomainException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many login attempts.');
    }
}
