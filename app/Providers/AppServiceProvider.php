<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Booking\BookingRepositoryInterface;
use App\Domain\Room\RoomRepositoryInterface;
use App\Domain\User\UserRepositoryInterface;
use App\Http\ClientAddressResolver;
use App\Http\Controllers\AvailabilityController;
use App\Http\Middleware\StartSessionWhenNeeded;
use App\Payment\PaymentGatewayFactory;
use App\Repositories\DatabaseBusyTimeReader;
use App\Repositories\DatabaseLoginThrottleRepository;
use App\Repositories\DatabaseScheduleReader;
use App\Repositories\DatabaseStatisticsReader;
use App\Repositories\DatabaseTransactionManager;
use App\Repositories\EloquentBookingCompletion;
use App\Repositories\EloquentBookingRepository;
use App\Repositories\EloquentPaymentStore;
use App\Repositories\EloquentRoomRepository;
use App\Repositories\EloquentUserRepository;
use App\Services\Auth\LoginThrottleRepositoryInterface;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BusyTimeReaderInterface;
use App\Services\Booking\BookingCompletionInterface;
use App\Services\ClockInterface;
use App\Services\Payment\PaymentGatewayInterface;
use App\Services\Payment\PaymentStoreInterface;
use App\Services\Schedule\ScheduleReaderInterface;
use App\Services\Schedule\TodayScheduleService;
use App\Services\Statistics\StatisticsReaderInterface;
use App\Services\TransactionManagerInterface;
use App\Support\ProjectPath;
use App\Support\SystemClock;
use DateTimeZone;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DatabaseManager;
use Illuminate\Session\SessionManager;
use Illuminate\Support\ServiceProvider;
use Sentry\State\Scope;

use function Sentry\configureScope;

/**
 * The places where the layers are connected.
 */
final class AppServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        ClockInterface::class => SystemClock::class,
        UserRepositoryInterface::class => EloquentUserRepository::class,
        RoomRepositoryInterface::class => EloquentRoomRepository::class,
        BookingRepositoryInterface::class => EloquentBookingRepository::class,
        BookingCompletionInterface::class => EloquentBookingCompletion::class,
        PaymentStoreInterface::class => EloquentPaymentStore::class,
        LoginThrottleRepositoryInterface::class => DatabaseLoginThrottleRepository::class,
        BusyTimeReaderInterface::class => DatabaseBusyTimeReader::class,
        ScheduleReaderInterface::class => DatabaseScheduleReader::class,
        StatisticsReaderInterface::class => DatabaseStatisticsReader::class,
    ];

    public function boot(Dispatcher $events): void
    {
        // The Sentry package removes its own "command" tag before a failure is reported.
        $events->listen(CommandStarting::class, static function (CommandStarting $event): void {
            configureScope(static function (Scope $scope) use ($event): void {
                $scope->setTag('artisan_command', (string) $event->command);
            });
        });
    }

    public function register(): void
    {
        // The lock of a session needs the cache, as in the provider of Laravel.
        $this->app->singleton(
            StartSessionWhenNeeded::class,
            static fn (Application $app): StartSessionWhenNeeded => new StartSessionWhenNeeded(
                $app->make(SessionManager::class),
                static fn (): CacheFactory => $app->make(CacheFactory::class),
            ),
        );
        $this->app->bind(
            TransactionManagerInterface::class,
            static fn (Application $app): DatabaseTransactionManager => new DatabaseTransactionManager(
                $app->make(DatabaseManager::class)->connection(),
            ),
        );
        $this->app->singleton(
            PaymentGatewayInterface::class,
            static fn (Application $app): PaymentGatewayInterface => PaymentGatewayFactory::create(
                (string) $app->environment(),
                ProjectPath::resolve($app->make(Config::class)->string('roombook.payment_ledger_path')),
            ),
        );
        $this->app->singleton(
            ClientAddressResolver::class,
            static fn (Application $app): ClientAddressResolver => ClientAddressResolver::fromList(
                $app->make(Config::class)->string('roombook.trusted_proxies'),
            ),
        );
        $this->app->when([AvailabilityService::class, AvailabilityController::class, TodayScheduleService::class])
            ->needs(DateTimeZone::class)
            ->give(static fn (Application $app): DateTimeZone => new DateTimeZone(
                $app->make(Config::class)->string('roombook.timezone'),
            ));
    }
}
