<?php

declare(strict_types=1);

namespace Roombook;

use PDO;
use Roombook\Application\Auth\AuthenticationService;
use Roombook\Application\Auth\LoginRateLimiter;
use Roombook\Application\Auth\RegistrationService;
use Roombook\Application\Room\RoomService;
use Roombook\Domain\User\Role;
use Roombook\Http\Application;
use Roombook\Http\Controller\AuthController;
use Roombook\Http\Controller\RoomController;
use Roombook\Http\ErrorHandler;
use Roombook\Http\Middleware\Authenticate;
use Roombook\Http\Middleware\RequireRole;
use Roombook\Http\Middleware\VerifyCsrfToken;
use Roombook\Http\Router;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\ConnectionFactory;
use Roombook\Infrastructure\Database\PdoLoginThrottleRepository;
use Roombook\Infrastructure\Database\PdoRoomRepository;
use Roombook\Infrastructure\Database\PdoUserRepository;
use Roombook\Infrastructure\Logging\ErrorLogLogger;
use Roombook\Infrastructure\Session\NativeSession;
use Roombook\Infrastructure\SystemClock;
use SensitiveParameter;

/**
 * Builds the application. All objects are wired here.
 */
final class ApplicationFactory
{
    /**
     * @param array<string, string> $env
     */
    public static function create(#[SensitiveParameter] array $env): Application
    {
        $clock = new SystemClock();
        $connection = new Connection(
            static fn (): PDO => ConnectionFactory::create(DatabaseConfig::fromEnv($env)),
        );
        $users = new PdoUserRepository($connection);
        $session = new NativeSession(
            ($env['SESSION_PATH'] ?? '') ?: dirname(__DIR__) . '/var/sessions',
            $clock,
        );

        $auth = new AuthController(
            new RegistrationService($users),
            new AuthenticationService(
                $users,
                new LoginRateLimiter(new PdoLoginThrottleRepository($connection), $clock),
            ),
            $session,
        );

        $rooms = new RoomController(new RoomService(new PdoRoomRepository($connection)));

        // Every route that changes data needs the CSRF middleware, after authentication.
        $authenticate = (new Authenticate($session, $users))(...);
        $csrf = (new VerifyCsrfToken($session))(...);
        $admin = (new RequireRole(Role::Admin))(...);

        $router = new Router();
        $router->add('GET', '/api/csrf-token', $auth->csrfToken(...));
        $router->add('POST', '/api/register', $auth->register(...), [$csrf]);
        $router->add('POST', '/api/login', $auth->login(...), [$csrf]);
        $router->add('POST', '/api/logout', $auth->logout(...), [$authenticate, $csrf]);
        $router->add('GET', '/api/rooms', $rooms->list(...), [$authenticate]);
        $router->add('POST', '/api/rooms', $rooms->create(...), [$authenticate, $csrf, $admin]);
        $router->add('PATCH', '/api/rooms/{id}', $rooms->update(...), [$authenticate, $csrf, $admin]);

        return new Application($router, new ErrorHandler(new ErrorLogLogger()));
    }
}
