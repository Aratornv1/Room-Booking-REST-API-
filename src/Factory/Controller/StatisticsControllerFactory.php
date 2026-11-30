<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use Roombook\Http\Controller\StatisticsController;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoStatisticsReader;
use Roombook\Services\Rendering\RoomStatisticsPresenter;
use Roombook\Services\Statistics\StatisticsService;
use Roombook\Services\Validation\StatisticsPeriodValidator;

final class StatisticsControllerFactory
{
    public static function create(Connection $connection): StatisticsController
    {
        return new StatisticsController(
            new StatisticsService(new PdoStatisticsReader($connection)),
            new StatisticsPeriodValidator(),
            new RoomStatisticsPresenter(),
        );
    }
}
