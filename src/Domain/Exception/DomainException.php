<?php

declare(strict_types=1);

namespace Roombook\Domain\Exception;

use RuntimeException;

/**
 * Base class of the errors that the application expects and reports to the client.
 */
abstract class DomainException extends RuntimeException
{
}
