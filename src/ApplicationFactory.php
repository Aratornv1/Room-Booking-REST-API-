<?php

declare(strict_types=1);

namespace Roombook;

use DateTimeZone;
use PDO;
use Roombook\Domain\User\Role;
use Roombook\Http\Application;
use Roombook\Http\Controller\AuthController;
use Roombook\Http\Controller\AvailabilityController;
use Roombook\Http\Controller\BookingController;
use Roombook\Http\Controller\RoomController;
use Roombook\Http\Controller\ScheduleController;
use Roombook\Http\Controller\StatisticsController;
use Roombook\Http\ErrorHandler;
use Roombook\Http\ExceptionMapper;
use Roombook\Http\Middleware\Authenticate;
use Roombook\Http\Middleware\HtmlUnauthorized;
use Roombook\Http\Middleware\RequireRole;
use Roombook\Http\Middleware\VerifyCsrfToken;
use Roombook\Http\RequestContext;
use Roombook\Http\RequestLogger;
use Roombook\Http\Router;
use Roombook\Http\UnhandledExceptionLogger;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\ConnectionFactory;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Infrastructure\Database\PdoBusyTimeReader;
use Roombook\Infrastructure\Database\PdoLoginThrottleRepository;
use Roombook\Infrastructure\Database\PdoRoomRepository;
use Roombook\Infrastructure\Database\PdoScheduleReader;
use Roombook\Infrastructure\Database\PdoStatisticsReader;
use Roombook\Infrastructure\Database\PdoTransactionManager;
use Roombook\Infrastructure\Database\PdoUserRepository;
use Roombook\Infrastructure\Logging\FileLogger;
use Roombook\Infrastructure\Session\NativeSession;
use Roombook\Infrastructure\SystemClock;
use Roombook\Services\Auth\AuthenticationService;
use Roombook\Services\Auth\LoginRateLimiter;
use Roombook\Services\Auth\PasswordHasher;
use Roombook\Services\Auth\RegistrationService;
use Roombook\Services\Availability\AvailabilityService;
use Roombook\Services\Availability\FreeSlotCalculator;
use Roombook\Services\Booking\BookingCancellationService;
use Roombook\Services\Booking\BookingCreationService;
use Roombook\Services\Booking\BookingPolicy;
use Roombook\Services\Booking\BookingReadService;
use Roombook\Services\Rendering\AvailabilityPresenter;
use Roombook\Services\Rendering\BookingPresenter;
use Roombook\Services\Rendering\Html\SchedulePageRenderer;
use Roombook\Services\Rendering\Html\UnauthorizedPageRenderer;
use Roombook\Services\Rendering\PageMetaPresenter;
use Roombook\Services\Rendering\RoomPresenter;
use Roombook\Services\Rendering\RoomStatisticsPresenter;
use Roombook\Services\Rendering\UserPresenter;
use Roombook\Services\Room\RoomListingService;
use Roombook\Services\Room\RoomManagementService;
use Roombook\Services\Schedule\ScheduleVisibility;
use Roombook\Services\Schedule\TodayScheduleService;
use Roombook\Services\Statistics\StatisticsService;
use Roombook\Services\Validation\AttendeeListValidator;
use Roombook\Services\Validation\AvailabilityDateValidator;
use Roombook\Services\Validation\BookingQueryValidator;
use Roombook\Services\Validation\CreateBookingValidator;
use Roombook\Services\Validation\CreateRoomValidator;
use Roombook\Services\Validation\LoginValidator;
use Roombook\Services\Validation\RegisterValidator;
use Roombook\Services\Validation\RoomChangesValidator;
use Roombook\Services\Validation\RoomQueryValidator;
use Roombook\Services\Validation\StatisticsPeriodValidator;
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
        $timeZone = new DateTimeZone(($env['APP_TIMEZONE'] ?? '') ?: 'UTC');
        $pageMeta = new PageMetaPresenter();

        $passwords = new PasswordHasher();
        $auth = new AuthController(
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
        );

        $roomRepository = new PdoRoomRepository($connection);
        $rooms = new RoomController(
            new RoomListingService($roomRepository),
            new RoomManagementService($roomRepository),
            new RoomQueryValidator(),
            new CreateRoomValidator(),
            new RoomChangesValidator(),
            new RoomPresenter(),
            $pageMeta,
        );

        $bookingRepository = new PdoBookingRepository($connection);
        $bookingPolicy = new BookingPolicy();
        $bookingReader = new BookingReadService($bookingRepository);
        $bookings = new BookingController(
            new BookingCreationService(
                $bookingRepository,
                $roomRepository,
                $users,
                new PdoTransactionManager($connection),
                $bookingPolicy,
                $clock,
            ),
            $bookingReader,
            new BookingCancellationService($bookingReader, $bookingRepository, $bookingPolicy, $clock),
            new CreateBookingValidator(new AttendeeListValidator()),
            new BookingQueryValidator(),
            new BookingPresenter(),
            $pageMeta,
        );

        $availability = new AvailabilityController(
            new AvailabilityService(
                $roomRepository,
                new PdoBusyTimeReader($connection),
                new FreeSlotCalculator(),
                $clock,
                $timeZone,
            ),
            new AvailabilityDateValidator(),
            new AvailabilityPresenter(),
            $timeZone,
        );
        $statistics = new StatisticsController(
            new StatisticsService(new PdoStatisticsReader($connection)),
            new StatisticsPeriodValidator(),
            new RoomStatisticsPresenter(),
        );
        $schedule = new ScheduleController(
            new TodayScheduleService(new PdoScheduleReader($connection), $clock, $timeZone),
            new SchedulePageRenderer(new ScheduleVisibility()),
        );

        // Every route that changes data needs the CSRF middleware, after authentication.
        $context = new RequestContext();
        $logger = FileLogger::fromEnv($env, dirname(__DIR__));
        $authenticate = (new Authenticate($session, $users, $context))(...);
        $csrf = (new VerifyCsrfToken($session))(...);
        $admin = (new RequireRole(Role::Admin))(...);
        $htmlUnauthorized = (new HtmlUnauthorized(new UnauthorizedPageRenderer()))(...);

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

        $router->add('GET', '/api/rooms/{id}/availability', $availability->show(...), [$authenticate]);
        $router->add('GET', '/api/stats/rooms', $statistics->rooms(...), [$authenticate, $admin]);
        $router->add('GET', '/schedule', $schedule->today(...), [$htmlUnauthorized, $authenticate]);

        $errorHandler = new ErrorHandler(new ExceptionMapper(), new UnhandledExceptionLogger($logger));

        return new Application($router, $errorHandler, new RequestLogger($logger), $context);
    }
}
