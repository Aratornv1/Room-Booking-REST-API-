<?php

declare(strict_types=1);

namespace Roombook\Http\Input;

use Roombook\Application\Auth\LoginData;
use Roombook\Application\Auth\RegisterData;
use Roombook\Http\Exception\HttpException;
use SensitiveParameter;

final class AuthInput
{
    private const int MAX_NAME_LENGTH = 100;
    private const int MAX_EMAIL_LENGTH = 254;
    private const int MIN_PASSWORD_LENGTH = 10;

    /** bcrypt ignores the bytes after this limit. */
    private const int MAX_PASSWORD_BYTES = 72;

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws HttpException
     */
    public static function register(#[SensitiveParameter] array $data): RegisterData
    {
        $fields = new Fields($data, ['name', 'email', 'password']);

        $name = trim($fields->string('name'));
        $length = mb_strlen($name);

        if ($length < 1 || $length > self::MAX_NAME_LENGTH) {
            $fields->error('name', 'Must have from 1 to ' . self::MAX_NAME_LENGTH . ' characters.');
        } elseif (preg_match('/\p{Cc}/u', $name) === 1) {
            $fields->error('name', 'Must not contain control characters.');
        }

        $email = self::email($fields);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $fields->error('email', 'Must be a valid email address.');
        }

        $password = self::password($fields);

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $fields->error('password', 'Must have at least ' . self::MIN_PASSWORD_LENGTH . ' characters.');
        }

        $fields->validate();

        return new RegisterData($name, $email, $password);
    }

    /**
     * Login does not repeat the registration rules. It only rejects values that cannot be used.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws HttpException
     */
    public static function login(#[SensitiveParameter] array $data): LoginData
    {
        $fields = new Fields($data, ['email', 'password']);

        $email = self::email($fields);

        if ($email === '' || strlen($email) > self::MAX_EMAIL_LENGTH || preg_match('/^[^\p{Cc}]*$/Du', $email) !== 1) {
            $fields->error('email', 'Must be a valid email address.');
        }

        $password = self::password($fields);

        if ($password === '') {
            $fields->error('password', 'Is required.');
        }

        $fields->validate();

        return new LoginData($email, $password);
    }

    private static function email(Fields $fields): string
    {
        return strtolower(trim($fields->string('email')));
    }

    private static function password(Fields $fields): string
    {
        $password = $fields->string('password');

        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            $fields->error('password', 'Must have at most ' . self::MAX_PASSWORD_BYTES . ' bytes.');
        } elseif (str_contains($password, "\0")) {
            $fields->error('password', 'Must not contain a null character.');
        }

        return $password;
    }
}
