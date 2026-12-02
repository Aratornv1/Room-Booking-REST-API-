<?php

declare(strict_types=1);

namespace App\Services\Auth\Exception;

use App\Domain\Exception\DomainException;

final class InvalidCredentialsException extends DomainException
{
}
