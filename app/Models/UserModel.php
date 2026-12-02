<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of the users table. The services work with App\Domain\User\User.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $role
 * @property string $password_hash
 */
final class UserModel extends Model
{
    public $timestamps = false;

    protected $table = 'users';

    protected $fillable = ['name', 'email', 'password_hash', 'role'];

    protected $hidden = ['password_hash'];
}
