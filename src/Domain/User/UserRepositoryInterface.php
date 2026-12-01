<?php

declare(strict_types=1);

namespace Roombook\Domain\User;

interface UserRepositoryInterface
{
    public function findById(int $id): ?User;

    /**
     * Locks the user row until the end of the current transaction.
     */
    public function lockUntilTransactionEnds(int $id): void;

    public function findByEmail(string $email): ?User;

    /**
     * @throws EmailTakenException
     */
    public function create(string $name, string $email, string $passwordHash, Role $role): User;

    public function updatePasswordHash(int $id, string $passwordHash): void;
}
