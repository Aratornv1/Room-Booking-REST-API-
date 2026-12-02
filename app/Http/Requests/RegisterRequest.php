<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\Email;
use App\Rules\Password;
use App\Rules\Text;
use App\Services\Auth\RegisterData;
use SensitiveParameter;

final class RegisterRequest extends JsonApiRequest
{
    private const int MAX_NAME_LENGTH = 100;

    /**
     * The admin:create command checks new accounts with the same rules.
     *
     * @return array<string, list<string|Text|Email|Password>>
     */
    public static function fieldRules(): array
    {
        return [
            'name' => [new Text(self::MAX_NAME_LENGTH)],
            'email' => [new Email()],
            'password' => [Password::forNewAccount()],
        ];
    }

    public static function dataFrom(string $name, string $email, #[SensitiveParameter] string $password): RegisterData
    {
        // The data has no role, so a client cannot choose one.
        return new RegisterData(trim($name), Email::normalize($email), $password);
    }

    public function rules(): array
    {
        return self::fieldRules();
    }

    public function toData(): RegisterData
    {
        return self::dataFrom(
            $this->validString('name'),
            $this->validString('email'),
            $this->validString('password'),
        );
    }
}
