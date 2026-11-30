<?php

declare(strict_types=1);

namespace Roombook\Application\Auth\Exception;

use Roombook\Domain\Exception\DomainException;

final class TooManyLoginAttemptsException extends DomainException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many login attempts.');
    }
}
