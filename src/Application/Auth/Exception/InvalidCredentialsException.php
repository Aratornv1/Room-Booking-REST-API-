<?php

declare(strict_types=1);

namespace Roombook\Application\Auth\Exception;

use Roombook\Domain\Exception\DomainException;

final class InvalidCredentialsException extends DomainException
{
}
