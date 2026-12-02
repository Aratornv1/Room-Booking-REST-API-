<?php

declare(strict_types=1);

namespace App\Domain\User;

use App\Domain\Exception\DomainException;

final class EmailTakenException extends DomainException
{
}
