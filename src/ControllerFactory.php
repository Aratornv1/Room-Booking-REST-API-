<?php

declare(strict_types=1);

namespace Roombook;

use DateTimeZone;
use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Domain\User\UserRepositoryInterface;
use Roombook\Http\ControllerSet;
use Roombook\Http\Controller\AuthController;
use Roombook\Http\Controller\AvailabilityController;
use Roombook\Http\Controller\BookingController;
use Roombook\Http\Controller\RoomController;
use Roombook\Http\Controller\ScheduleController;
use Roombook\Http\Controller\StatisticsController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Infrastructure\Database\PdoBusyTimeReader;
use Roombook\Infrastructure\Database\PdoLoginThrottleRepository;
use Roombook\Infrastructure\Database\PdoRoomRepository;
use Roombook\Infrastructure\Database\PdoScheduleReader;
use Roombook\Infrastructure\Database\PdoStatisticsReader;
use Roombook\Infrastructure\Database\PdoTransactionManager;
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
use Roombook\Services\ClockInterface;
use Roombook\Services\Rendering\AvailabilityPresenter;
use Roombook\Services\Rendering\BookingPresenter;
use Roombook\Services\Rendering\Html\SchedulePageRenderer;
use Roombook\Services\Rendering\PageMetaPresenter;
use Roombook\Services\Rendering\RoomPresenter;
use Roombook\Services\Rendering\RoomStatisticsPresenter;
use Roombook\Services\Rendering\UserPresenter;
use Roombook\Services\Room\RoomListingService;
use Roombook\Services\Room\RoomManagementService;
use Roombook\Services\Schedule\ScheduleVisibility;
use Roombook\Services\Schedule\TodayScheduleService;
use Roombook\Services\Session\SessionInterface;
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

/**
 * Builds the controllers with their services.
 */
final readonly class ControllerFactory
{
    private RoomRepositoryInterface $rooms;

    public function __construct(
        private Connection $connection,
        private UserRepositoryInterface $users,
        private SessionInterface $session,
        private ClockInterface $clock,
        private DateTimeZone $timeZone,
    ) {
        $this->rooms = new PdoRoomRepository($connection);
    }

    public function createControllers(): ControllerSet
    {
        return new ControllerSet(
            $this->authController(),
            $this->roomController(),
            $this->bookingController(),
            $this->availabilityController(),
            $this->statisticsController(),
            $this->scheduleController(),
        );
    }

    private function authController(): AuthController
    {
        $passwords = new PasswordHasher();

        return new AuthController(
            new RegistrationService($this->users, $passwords),
            new AuthenticationService(
                $this->users,
                new LoginRateLimiter(new PdoLoginThrottleRepository($this->connection), $this->clock),
                $passwords,
            ),
            $this->session,
            new RegisterValidator(),
            new LoginValidator(),
            new UserPresenter(),
        );
    }

    private function roomController(): RoomController
    {
        return new RoomController(
            new RoomListingService($this->rooms),
            new RoomManagementService($this->rooms),
            new RoomQueryValidator(),
            new CreateRoomValidator(),
            new RoomChangesValidator(),
            new RoomPresenter(),
            new PageMetaPresenter(),
        );
    }

    private function bookingController(): BookingController
    {
        $bookingRepository = new PdoBookingRepository($this->connection);
        $bookingPolicy = new BookingPolicy();
        $bookingReader = new BookingReadService($bookingRepository);

        return new BookingController(
            new BookingCreationService(
                $bookingRepository,
                $this->rooms,
                $this->users,
                new PdoTransactionManager($this->connection),
                $bookingPolicy,
                $this->clock,
            ),
            $bookingReader,
            new BookingCancellationService($bookingReader, $bookingRepository, $bookingPolicy, $this->clock),
            new CreateBookingValidator(new AttendeeListValidator()),
            new BookingQueryValidator(),
            new BookingPresenter(),
            new PageMetaPresenter(),
        );
    }

    private function availabilityController(): AvailabilityController
    {
        return new AvailabilityController(
            new AvailabilityService(
                $this->rooms,
                new PdoBusyTimeReader($this->connection),
                new FreeSlotCalculator(),
                $this->clock,
                $this->timeZone,
            ),
            new AvailabilityDateValidator(),
            new AvailabilityPresenter(),
            $this->timeZone,
        );
    }

    private function statisticsController(): StatisticsController
    {
        return new StatisticsController(
            new StatisticsService(new PdoStatisticsReader($this->connection)),
            new StatisticsPeriodValidator(),
            new RoomStatisticsPresenter(),
        );
    }

    private function scheduleController(): ScheduleController
    {
        return new ScheduleController(
            new TodayScheduleService(new PdoScheduleReader($this->connection), $this->clock, $this->timeZone),
            new SchedulePageRenderer(new ScheduleVisibility()),
        );
    }
}
