<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use Roombook\Services\Auth\LoginData;
use SensitiveParameter;

/**
 * Login does not repeat the registration rules. It only rejects values that cannot be used.
 */
final class LoginValidator
{
    /**
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationException
     */
    public function validate(#[SensitiveParameter] array $data): LoginData
    {
        $fields = new FieldReader($data, ['email', 'password']);

        $email = CredentialReader::email($fields);

        if (
            $email === ''
            || strlen($email) > CredentialReader::MAX_EMAIL_LENGTH
            || preg_match('/^[^\p{Cc}]*$/Du', $email) !== 1
        ) {
            $fields->addError('email', 'Must be a valid email address.');
        }

        $password = CredentialReader::password($fields);

        if ($password === '') {
            $fields->addError('password', 'Is required.');
        }

        $fields->throwIfInvalid();

        return new LoginData($email, $password);
    }
}
