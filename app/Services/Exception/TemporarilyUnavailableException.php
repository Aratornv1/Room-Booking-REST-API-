<?php

declare(strict_types=1);

namespace App\Services\Exception;

use App\Domain\Exception\DomainException;

final class TemporarilyUnavailableException extends DomainException
{
}
