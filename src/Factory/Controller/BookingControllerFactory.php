<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Domain\User\UserRepositoryInterface;
use Roombook\Http\Controller\BookingController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Infrastructure\Database\PdoTransactionManager;
use Roombook\Services\Booking\BookingCancellationService;
use Roombook\Services\Booking\BookingCreationService;
use Roombook\Services\Booking\BookingPolicy;
use Roombook\Services\Booking\BookingReadService;
use Roombook\Services\ClockInterface;
use Roombook\Services\Rendering\BookingPresenter;
use Roombook\Services\Rendering\PageMetaPresenter;
use Roombook\Services\Validation\AttendeeListValidator;
use Roombook\Services\Validation\BookingQueryValidator;
use Roombook\Services\Validation\CreateBookingValidator;

final class BookingControllerFactory
{
    public static function create(
        Connection $connection,
        RoomRepositoryInterface $rooms,
        UserRepositoryInterface $users,
        ClockInterface $clock,
    ): BookingController {
        $bookingRepository = new PdoBookingRepository($connection);
        $bookingPolicy = new BookingPolicy();
        $bookingReader = new BookingReadService($bookingRepository);

        return new BookingController(
            new BookingCreationService(
                $bookingRepository,
                $rooms,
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
            new PageMetaPresenter(),
        );
    }
}
