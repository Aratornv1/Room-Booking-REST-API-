<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Domain\User\UserRepositoryInterface;
use Roombook\Http\Controller\CreateBookingController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Infrastructure\Database\PdoTransactionManager;
use Roombook\Services\Booking\BookingCreationService;
use Roombook\Services\Booking\BookingPolicy;
use Roombook\Services\ClockInterface;
use Roombook\Services\Payment\PaymentGatewayInterface;
use Roombook\Services\Payment\PaymentSettlementService;
use Roombook\Services\Rendering\BookingPresenter;
use Roombook\Services\Validation\AttendeeListValidator;
use Roombook\Services\Validation\CreateBookingValidator;

final class CreateBookingControllerFactory
{
    public static function create(
        Connection $connection,
        RoomRepositoryInterface $rooms,
        UserRepositoryInterface $users,
        ClockInterface $clock,
        PaymentGatewayInterface $gateway,
        PaymentSettlementService $payments,
    ): CreateBookingController {
        return new CreateBookingController(
            new BookingCreationService(
                new PdoBookingRepository($connection),
                $rooms,
                $users,
                new PdoTransactionManager($connection),
                new BookingPolicy(),
                $clock,
                $gateway,
                $payments,
            ),
            new CreateBookingValidator(new AttendeeListValidator()),
            new BookingPresenter(),
        );
    }
}
