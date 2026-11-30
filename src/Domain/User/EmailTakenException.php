<?php

declare(strict_types=1);

namespace Roombook\Domain\User;

use Roombook\Domain\Exception\DomainException;

final class EmailTakenException extends DomainException
{
}
