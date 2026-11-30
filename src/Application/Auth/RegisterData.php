<?php

declare(strict_types=1);

namespace Roombook\Application\Auth;

use SensitiveParameter;

/**
 * Validated registration data. It has no role, so a client cannot choose one.
 */
final readonly class RegisterData
{
    public function __construct(
        public string $name,
        public string $email,
        #[SensitiveParameter]
        public string $password,
    ) {
    }
}
