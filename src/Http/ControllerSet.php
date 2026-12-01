<?php

declare(strict_types=1);

namespace Roombook\Http;

use Roombook\Http\Controller\AuthController;
use Roombook\Http\Controller\AvailabilityController;
use Roombook\Http\Controller\CancelBookingController;
use Roombook\Http\Controller\CreateBookingController;
use Roombook\Http\Controller\ListBookingsController;
use Roombook\Http\Controller\RoomController;
use Roombook\Http\Controller\ScheduleController;
use Roombook\Http\Controller\ShowBookingController;
use Roombook\Http\Controller\StatisticsController;

final readonly class ControllerSet
{
    public function __construct(
        public AuthController $auth,
        public RoomController $rooms,
        public CreateBookingController $createBooking,
        public ListBookingsController $listBookings,
        public ShowBookingController $showBooking,
        public CancelBookingController $cancelBooking,
        public AvailabilityController $availability,
        public StatisticsController $statistics,
        public ScheduleController $schedule,
    ) {
    }
}
