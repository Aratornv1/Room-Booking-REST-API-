<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use Roombook\Domain\User\UserRepositoryInterface;
use Roombook\Http\ClientAddressResolver;
use Roombook\Http\Controller\AuthController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoLoginThrottleRepository;
use Roombook\Services\Auth\AuthenticationService;
use Roombook\Services\Auth\LoginRateLimiter;
use Roombook\Services\Auth\PasswordHasher;
use Roombook\Services\Auth\RegistrationService;
use Roombook\Services\ClockInterface;
use Roombook\Services\Rendering\UserPresenter;
use Roombook\Services\Session\SessionInterface;
use Roombook\Services\Validation\LoginValidator;
use Roombook\Services\Validation\RegisterValidator;

final class AuthControllerFactory
{
    public static function create(
        Connection $connection,
        UserRepositoryInterface $users,
        SessionInterface $session,
        ClockInterface $clock,
        ClientAddressResolver $clientAddresses,
    ): AuthController {
        $passwords = new PasswordHasher();

        return new AuthController(
            new RegistrationService($users, $passwords),
            new AuthenticationService(
                $users,
                new LoginRateLimiter(new PdoLoginThrottleRepository($connection), $clock),
                $passwords,
            ),
            $session,
            new RegisterValidator(),
            new LoginValidator(),
            new UserPresenter(),
            $clientAddresses,
        );
    }
}
