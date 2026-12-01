<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use Roombook\Http\Controller\ShowBookingController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Services\Booking\BookingReadService;
use Roombook\Services\Rendering\BookingPresenter;

final class ShowBookingControllerFactory
{
    public static function create(Connection $connection): ShowBookingController
    {
        return new ShowBookingController(
            new BookingReadService(new PdoBookingRepository($connection)),
            new BookingPresenter(),
        );
    }
}
