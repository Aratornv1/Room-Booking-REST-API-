<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Http\ClientAddressResolver;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Session\ApiSession;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\RegistrationService;
use App\Services\Rendering\UserPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class AuthController
{
    public function __construct(
        private RegistrationService $registration,
        private AuthenticationService $authentication,
        private ApiSession $session,
        private UserPresenter $userPresenter,
        private ClientAddressResolver $clientAddresses,
    ) {
    }

    public function csrfToken(Request $request): JsonResponse
    {
        return ApiResponse::json(['data' => ['csrf_token' => $this->session->issueCsrfToken($request)]]);
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->registration->register($request->toData());

        return ApiResponse::json(['data' => $this->userPresenter->registered($user)], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $address = $this->clientAddresses->resolve(
            $request->server->getString('REMOTE_ADDR'),
            $request->headers->get('X-Forwarded-For') ?? '',
        );
        $user = $this->authentication->authenticate($request->toData(), $address);
        $token = $this->session->logIn($request, $user->id);

        return ApiResponse::json(
            ['data' => ['user' => $this->userPresenter->loggedIn($user), 'csrf_token' => $token]],
        );
    }

    public function logout(Request $request): Response
    {
        $this->session->destroy($request);

        return new Response(status: 204);
    }
}
