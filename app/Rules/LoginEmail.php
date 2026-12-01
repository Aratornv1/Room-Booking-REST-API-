<?php

declare(strict_types=1);

namespace App\Rules;

/**
 * Login does not repeat the registration rules. It only rejects values that cannot be used.
 */
final class LoginEmail extends StringRule
{
    protected function stringError(string $value): ?string
    {
        $email = Email::normalize($value);
        $isUsable = $email !== ''
            && strlen($email) <= Email::MAX_LENGTH
            && preg_match('/^[^\p{Cc}]*$/Du', $email) === 1;

        return $isUsable ? null : 'Must be a valid email address.';
    }
}
