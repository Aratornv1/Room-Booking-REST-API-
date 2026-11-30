<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Application\Auth\AuthenticationService;
use Roombook\Application\Auth\RegistrationService;
use Roombook\Application\Session\SessionInterface;
use Roombook\Http\Input\AuthInput;
use Roombook\Http\Request;
use Roombook\Http\Response;

final readonly class AuthController
{
    public function __construct(
        private RegistrationService $registration,
        private AuthenticationService $authentication,
        private SessionInterface $session,
    ) {
    }

    public function csrfToken(Request $request): Response
    {
        return Response::json(['data' => ['csrf_token' => $this->session->issueCsrfToken()]]);
    }

    public function register(Request $request): Response
    {
        $user = $this->registration->register(AuthInput::register($request->json()));

        return Response::json(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
        ]], 201);
    }

    public function login(Request $request): Response
    {
        $user = $this->authentication->authenticate(AuthInput::login($request->json()), $request->remoteAddress);
        $token = $this->session->logIn($user->id);

        return Response::json(['data' => [
            'user' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value],
            'csrf_token' => $token,
        ]]);
    }

    public function logout(Request $request): Response
    {
        $this->session->destroy();

        return Response::noContent();
    }
}
