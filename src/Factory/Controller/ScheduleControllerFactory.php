<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use DateTimeZone;
use Roombook\Http\Controller\ScheduleController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoScheduleReader;
use Roombook\Services\ClockInterface;
use Roombook\Services\Rendering\Html\SchedulePageRenderer;
use Roombook\Services\Schedule\ScheduleVisibility;
use Roombook\Services\Schedule\TodayScheduleService;

final class ScheduleControllerFactory
{
    public static function create(
        Connection $connection,
        ClockInterface $clock,
        DateTimeZone $timeZone,
    ): ScheduleController {
        return new ScheduleController(
            new TodayScheduleService(new PdoScheduleReader($connection), $clock, $timeZone),
            new SchedulePageRenderer(new ScheduleVisibility()),
        );
    }
}
