<?php

declare(strict_types=1);

namespace Roombook\Application\Exception;

use Roombook\Domain\Exception\DomainException;

/**
 * A lock wait timed out, or the transaction kept conflicting with others.
 */
final class TemporarilyUnavailableException extends DomainException
{
}
