<?php

declare(strict_types=1);

namespace Roombook;

use DateTimeZone;
use PDO;
use Roombook\Application\Availability\AvailabilityService;
use Roombook\Application\Availability\FreeSlotCalculator;
use Roombook\Application\Auth\AuthenticationService;
use Roombook\Application\Auth\LoginRateLimiter;
use Roombook\Application\Auth\RegistrationService;
use Roombook\Application\Booking\BookingService;
use Roombook\Application\Room\RoomService;
use Roombook\Domain\Booking\BookingPolicy;
use Roombook\Domain\User\Role;
use Roombook\Http\Application;
use Roombook\Http\Controller\AuthController;
use Roombook\Http\Controller\BookingController;
use Roombook\Http\Controller\ReportController;
use Roombook\Http\Controller\ScheduleController;
use Roombook\Http\Controller\RoomController;
use Roombook\Http\ErrorHandler;
use Roombook\Http\Middleware\Authenticate;
use Roombook\Http\Middleware\HtmlUnauthorized;
use Roombook\Http\Middleware\RequireRole;
use Roombook\Http\Middleware\VerifyCsrfToken;
use Roombook\Http\RequestContext;
use Roombook\Http\Router;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\ConnectionFactory;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Infrastructure\Database\PdoLoginThrottleRepository;
use Roombook\Infrastructure\Database\PdoReportReader;
use Roombook\Infrastructure\Database\PdoRoomRepository;
use Roombook\Infrastructure\Database\PdoTransactionManager;
use Roombook\Infrastructure\Database\PdoUserRepository;
use Roombook\Infrastructure\Logging\FileLogger;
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

        $roomRepository = new PdoRoomRepository($connection);
        $rooms = new RoomController(new RoomService($roomRepository));
        $bookings = new BookingController(new BookingService(
            new PdoBookingRepository($connection),
            $roomRepository,
            $users,
            new PdoTransactionManager($connection),
            new BookingPolicy(),
            $clock,
        ));

        $timeZone = new DateTimeZone(($env['APP_TIMEZONE'] ?? '') ?: 'UTC');
        $reader = new PdoReportReader($connection);
        $reports = new ReportController(
            new AvailabilityService($roomRepository, $reader, new FreeSlotCalculator(), $clock, $timeZone),
            $reader,
            $timeZone,
        );
        $schedule = new ScheduleController($reader, $clock, $timeZone);

        // Every route that changes data needs the CSRF middleware, after authentication.
        $context = new RequestContext();
        $logger = FileLogger::fromEnv($env, dirname(__DIR__));
        $authenticate = (new Authenticate($session, $users, $context))(...);
        $csrf = (new VerifyCsrfToken($session))(...);
        $admin = (new RequireRole(Role::Admin))(...);
        $htmlUnauthorized = (new HtmlUnauthorized())(...);

        $router = new Router();
        $router->add('GET', '/api/csrf-token', $auth->csrfToken(...));
        $router->add('POST', '/api/register', $auth->register(...), [$csrf]);
        $router->add('POST', '/api/login', $auth->login(...), [$csrf]);
        $router->add('POST', '/api/logout', $auth->logout(...), [$authenticate, $csrf]);
        $router->add('GET', '/api/rooms', $rooms->list(...), [$authenticate]);
        $router->add('POST', '/api/rooms', $rooms->create(...), [$authenticate, $csrf, $admin]);
        $router->add('PATCH', '/api/rooms/{id}', $rooms->update(...), [$authenticate, $csrf, $admin]);
        $router->add('GET', '/api/bookings', $bookings->list(...), [$authenticate]);
        $router->add('POST', '/api/bookings', $bookings->create(...), [$authenticate, $csrf]);
        $router->add('GET', '/api/bookings/{id}', $bookings->show(...), [$authenticate]);
        $router->add('DELETE', '/api/bookings/{id}', $bookings->cancel(...), [$authenticate, $csrf]);

        $router->add('GET', '/api/rooms/{id}/availability', $reports->availability(...), [$authenticate]);
        $router->add('GET', '/api/stats/rooms', $reports->roomStatistics(...), [$authenticate, $admin]);
        $router->add('GET', '/schedule', $schedule->today(...), [$htmlUnauthorized, $authenticate]);

        return new Application($router, new ErrorHandler($logger), $logger, $context);
    }
}
