<?php

declare(strict_types=1);

namespace Roombook\Http;

use Roombook\Http\Controller\AuthController;
use Roombook\Http\Controller\AvailabilityController;
use Roombook\Http\Controller\BookingController;
use Roombook\Http\Controller\RoomController;
use Roombook\Http\Controller\ScheduleController;
use Roombook\Http\Controller\StatisticsController;

final readonly class ControllerSet
{
    public function __construct(
        public AuthController $auth,
        public RoomController $rooms,
        public BookingController $bookings,
        public AvailabilityController $availability,
        public StatisticsController $statistics,
        public ScheduleController $schedule,
    ) {
    }
}
