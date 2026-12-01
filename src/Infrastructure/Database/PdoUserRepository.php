<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use PDOException;
use Roombook\Domain\User\EmailTakenException;
use Roombook\Domain\User\Role;
use Roombook\Domain\User\User;
use Roombook\Domain\User\UserRepositoryInterface;
use RuntimeException;

final readonly class PdoUserRepository implements UserRepositoryInterface
{
    private const string COLUMNS = 'id, name, email, role, password_hash';
    private const string UNIQUE_VIOLATION = '23505';

    public function __construct(private Connection $connection)
    {
    }

    public function findById(int $id): ?User
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE id = :id',
        );
        $statement->execute(['id' => $id]);

        return self::mapToUser($statement->fetch());
    }

    public function lockUntilTransactionEnds(int $id): void
    {
        // Unlike FOR UPDATE, this does not block the key share locks of foreign key checks.
        $statement = $this->connection->pdo()->prepare('SELECT id FROM users WHERE id = :id FOR NO KEY UPDATE');
        $statement->execute(['id' => $id]);

        if ($statement->fetchColumn() === false) {
            throw new RuntimeException('The user to lock does not exist.');
        }
    }

    public function findByEmail(string $email): ?User
    {
        $statement = $this->connection->pdo()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE email = :email',
        );
        $statement->execute(['email' => $email]);

        return self::mapToUser($statement->fetch());
    }

    public function create(string $name, string $email, string $passwordHash, Role $role): User
    {
        $statement = $this->connection->pdo()->prepare(
            'INSERT INTO users (name, email, password_hash, role)
             VALUES (:name, :email, :password_hash, :role)
             RETURNING ' . self::COLUMNS,
        );

        try {
            $statement->execute([
                'name' => $name,
                'email' => $email,
                'password_hash' => $passwordHash,
                'role' => $role->value,
            ]);
        } catch (PDOException $exception) {
            $isTakenEmail = $exception->getCode() === self::UNIQUE_VIOLATION
                && str_contains($exception->getMessage(), 'users_email_key');

            if ($isTakenEmail) {
                throw new EmailTakenException('The email is already registered.', previous: $exception);
            }

            throw $exception;
        }

        return self::mapToUser($statement->fetch()) ?? throw new RuntimeException('The user was not created.');
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->connection->pdo()
            ->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id')
            ->execute(['password_hash' => $passwordHash, 'id' => $id]);
    }

    private static function mapToUser(mixed $row): ?User
    {
        if ($row === false) {
            return null;
        }

        if (
            !is_array($row)
            || !is_int($row['id'])
            || !is_string($row['name'])
            || !is_string($row['email'])
            || !is_string($row['role'])
            || !is_string($row['password_hash'])
        ) {
            throw new RuntimeException('Unexpected user row.');
        }

        return new User(
            $row['id'],
            $row['name'],
            $row['email'],
            Role::from($row['role']),
            $row['password_hash'],
        );
    }
}
