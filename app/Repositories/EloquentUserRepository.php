<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\User\EmailTakenException;
use App\Domain\User\Role;
use App\Domain\User\User;
use App\Domain\User\UserRepositoryInterface;
use App\Models\UserModel;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

final class EloquentUserRepository implements UserRepositoryInterface
{
    public function findById(int $id): ?User
    {
        return self::toUser(UserModel::query()->find($id));
    }

    public function lockUntilTransactionEnds(int $id): void
    {
        // Unlike FOR UPDATE, this does not block the key share locks of foreign key checks.
        $locked = UserModel::query()->whereKey($id)->lock('for no key update')->value('id');

        if ($locked === null) {
            throw new RuntimeException('The user to lock does not exist.');
        }
    }

    public function findByEmail(string $email): ?User
    {
        return self::toUser(UserModel::query()->where('email', $email)->first());
    }

    public function create(string $name, string $email, string $passwordHash, Role $role): User
    {
        try {
            $model = UserModel::query()->create([
                'name' => $name,
                'email' => $email,
                'password_hash' => $passwordHash,
                'role' => $role->value,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'users_email_key')) {
                throw new EmailTakenException('The email is already registered.', previous: $exception);
            }

            throw $exception;
        }

        return new User($model->id, $name, $email, $role, $passwordHash);
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        UserModel::query()->whereKey($id)->update(['password_hash' => $passwordHash]);
    }

    private static function toUser(?UserModel $model): ?User
    {
        return $model === null ? null : new User(
            $model->id,
            $model->name,
            $model->email,
            Role::from($model->role),
            $model->password_hash,
        );
    }
}
