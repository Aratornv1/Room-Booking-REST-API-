<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use DateTimeZone;
use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Http\Controller\AvailabilityController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoBusyTimeReader;
use Roombook\Services\Availability\AvailabilityService;
use Roombook\Services\Availability\FreeSlotCalculator;
use Roombook\Services\ClockInterface;
use Roombook\Services\Rendering\AvailabilityPresenter;
use Roombook\Services\Validation\AvailabilityDateValidator;

final class AvailabilityControllerFactory
{
    public static function create(
        Connection $connection,
        RoomRepositoryInterface $rooms,
        ClockInterface $clock,
        DateTimeZone $timeZone,
    ): AvailabilityController {
        return new AvailabilityController(
            new AvailabilityService(
                $rooms,
                new PdoBusyTimeReader($connection),
                new FreeSlotCalculator(),
                $clock,
                $timeZone,
            ),
            new AvailabilityDateValidator(),
            new AvailabilityPresenter(),
            $timeZone,
        );
    }
}
