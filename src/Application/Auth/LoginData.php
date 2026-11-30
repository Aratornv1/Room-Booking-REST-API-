<?php

declare(strict_types=1);

namespace Roombook\Application\Auth;

use SensitiveParameter;

final readonly class LoginData
{
    public function __construct(
        public string $email,
        #[SensitiveParameter]
        public string $password,
    ) {
    }
}
