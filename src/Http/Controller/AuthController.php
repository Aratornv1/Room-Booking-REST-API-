<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Http\ClientAddressResolver;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Auth\AuthenticationService;
use Roombook\Services\Auth\RegistrationService;
use Roombook\Services\Rendering\UserPresenter;
use Roombook\Services\Session\SessionInterface;
use Roombook\Services\Validation\LoginValidator;
use Roombook\Services\Validation\RegisterValidator;

final readonly class AuthController
{
    public function __construct(
        private RegistrationService $registration,
        private AuthenticationService $authentication,
        private SessionInterface $session,
        private RegisterValidator $registerValidator,
        private LoginValidator $loginValidator,
        private UserPresenter $userPresenter,
        private ClientAddressResolver $clientAddresses,
    ) {
    }

    public function csrfToken(Request $request): Response
    {
        return Response::json(['data' => ['csrf_token' => $this->session->issueCsrfToken()]]);
    }

    public function register(Request $request): Response
    {
        $user = $this->registration->register($this->registerValidator->validate($request->json()));

        return Response::json(['data' => $this->userPresenter->registered($user)], 201);
    }

    public function login(Request $request): Response
    {
        $data = $this->loginValidator->validate($request->json());
        $user = $this->authentication->authenticate($data, $this->clientAddresses->resolve($request));
        $token = $this->session->logIn($user->id);

        return Response::json(['data' => ['user' => $this->userPresenter->loggedIn($user), 'csrf_token' => $token]]);
    }

    public function logout(Request $request): Response
    {
        $this->session->destroy();

        return Response::noContent();
    }
}
