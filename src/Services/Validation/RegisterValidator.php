<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use Roombook\Services\Auth\RegisterData;
use SensitiveParameter;

final class RegisterValidator
{
    private const int MAX_NAME_LENGTH = 100;
    private const int MIN_PASSWORD_LENGTH = 10;

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationException
     */
    public function validate(#[SensitiveParameter] array $data): RegisterData
    {
        $fields = new FieldReader($data, ['name', 'email', 'password']);

        $name = $fields->text('name', self::MAX_NAME_LENGTH);

        $email = CredentialReader::email($fields);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $fields->error('email', 'Must be a valid email address.');
        }

        $password = CredentialReader::password($fields);

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $fields->error('password', 'Must have at least ' . self::MIN_PASSWORD_LENGTH . ' characters.');
        }

        $fields->validate();

        return new RegisterData($name, $email, $password);
    }
}
