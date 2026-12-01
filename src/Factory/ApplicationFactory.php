<?php

declare(strict_types=1);

namespace Roombook\Factory;

use DateTimeZone;
use PDO;
use Roombook\Domain\User\Role;
use Roombook\Http\ApiRoutes;
use Roombook\Http\Application;
use Roombook\Http\ClientAddressResolver;
use Roombook\Http\ErrorHandler;
use Roombook\Http\ExceptionMapper;
use Roombook\Http\MiddlewareSet;
use Roombook\Http\Middleware\Authenticate;
use Roombook\Http\Middleware\HtmlUnauthorized;
use Roombook\Http\Middleware\RequireRole;
use Roombook\Http\Middleware\VerifyCsrfToken;
use Roombook\Http\RequestContext;
use Roombook\Http\RequestLogger;
use Roombook\Http\UnhandledExceptionLogger;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\ConnectionFactory;
use Roombook\Infrastructure\Database\PdoPaymentStore;
use Roombook\Infrastructure\Database\PdoUserRepository;
use Roombook\Infrastructure\Logging\FileLogger;
use Roombook\Infrastructure\Session\NativeSession;
use Roombook\Infrastructure\SystemClock;
use Roombook\Services\Payment\PaymentSettlementService;
use Roombook\Services\Rendering\Html\UnauthorizedPageRenderer;
use SensitiveParameter;

/**
 * Builds the application. The classes in this namespace are the places where the layers are connected.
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
            ($env['SESSION_PATH'] ?? '') ?: dirname(__DIR__, 2) . '/var/sessions',
            $clock,
        );
        $timeZone = new DateTimeZone(($env['APP_TIMEZONE'] ?? '') ?: 'UTC');
        $clientAddresses = ClientAddressResolver::fromList($env['TRUSTED_PROXIES'] ?? '');
        $logger = FileLogger::fromEnv($env, dirname(__DIR__, 2));
        $gateway = PaymentGatewayFactory::fromEnv($env, dirname(__DIR__, 2));
        $payments = new PaymentSettlementService($gateway, new PdoPaymentStore($connection), $clock, $logger);
        $controllers = (new ControllerFactory(
            $connection,
            $users,
            $session,
            $clock,
            $timeZone,
            $clientAddresses,
            $gateway,
            $payments,
        ))->createControllers();

        $requestContext = new RequestContext();
        $middleware = new MiddlewareSet(
            (new Authenticate($session, $users, $requestContext))(...),
            (new VerifyCsrfToken($session))(...),
            (new RequireRole(Role::Admin))(...),
            (new HtmlUnauthorized(new UnauthorizedPageRenderer()))(...),
        );

        $errorHandler = new ErrorHandler(new ExceptionMapper(), new UnhandledExceptionLogger($logger));

        return new Application(
            ApiRoutes::createRouter($controllers, $middleware),
            $errorHandler,
            new RequestLogger($logger),
            $requestContext,
        );
    }
}
