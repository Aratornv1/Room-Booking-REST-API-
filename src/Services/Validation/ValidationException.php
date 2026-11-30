<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use Roombook\Domain\Exception\DomainException;

/**
 * The input is invalid. The message and the details are safe to show to the client.
 */
final class ValidationException extends DomainException
{
    /**
     * @param array<array-key, string> $details Messages indexed by field name
     */
    public function __construct(
        public readonly array $details = [],
        string $message = 'The request data is invalid.',
    ) {
        parent::__construct($message);
    }
}
