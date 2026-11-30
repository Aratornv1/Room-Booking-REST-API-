<?php

declare(strict_types=1);

namespace Roombook\Domain\User;

final readonly class User
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public Role $role,
        public string $passwordHash,
    ) {
    }
}
