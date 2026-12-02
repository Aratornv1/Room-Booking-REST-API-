<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\Email;
use App\Rules\LoginEmail;
use App\Rules\Password;
use App\Services\Auth\LoginData;

final class LoginRequest extends JsonApiRequest
{
    public function rules(): array
    {
        return [
            'email' => [new LoginEmail()],
            'password' => [Password::forLogin()],
        ];
    }

    public function toData(): LoginData
    {
        return new LoginData(Email::normalize($this->validString('email')), $this->validString('password'));
    }
}
