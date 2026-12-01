<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use Roombook\Http\Controller\ListBookingsController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Services\Booking\BookingReadService;
use Roombook\Services\Rendering\BookingPresenter;
use Roombook\Services\Rendering\PageMetaPresenter;
use Roombook\Services\Validation\BookingQueryValidator;

final class ListBookingsControllerFactory
{
    public static function create(Connection $connection): ListBookingsController
    {
        return new ListBookingsController(
            new BookingReadService(new PdoBookingRepository($connection)),
            new BookingQueryValidator(),
            new BookingPresenter(),
            new PageMetaPresenter(),
        );
    }
}
