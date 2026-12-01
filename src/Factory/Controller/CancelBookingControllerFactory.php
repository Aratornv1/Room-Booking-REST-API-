<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use Roombook\Http\Controller\CancelBookingController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Services\Booking\BookingCancellationService;
use Roombook\Services\Booking\BookingPolicy;
use Roombook\Services\Booking\BookingReadService;
use Roombook\Services\ClockInterface;
use Roombook\Services\Payment\PaymentSettlementService;

final class CancelBookingControllerFactory
{
    public static function create(
        Connection $connection,
        ClockInterface $clock,
        PaymentSettlementService $payments,
    ): CancelBookingController {
        $bookings = new PdoBookingRepository($connection);

        return new CancelBookingController(
            new BookingCancellationService(
                new BookingReadService($bookings),
                $bookings,
                new BookingPolicy(),
                $clock,
                $payments,
            ),
        );
    }
}
