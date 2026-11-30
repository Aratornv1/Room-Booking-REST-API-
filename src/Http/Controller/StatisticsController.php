<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Rendering\RoomStatisticsPresenter;
use Roombook\Services\Statistics\StatisticsService;
use Roombook\Services\Validation\StatisticsPeriodValidator;

final readonly class StatisticsController
{
    public function __construct(
        private StatisticsService $statistics,
        private StatisticsPeriodValidator $periodValidator,
        private RoomStatisticsPresenter $statisticsPresenter,
    ) {
    }

    public function show(Request $request): Response
    {
        $statistics = $this->statistics->roomStatistics($this->periodValidator->validate($request->query));

        return Response::json(['data' => array_map($this->statisticsPresenter->present(...), $statistics)]);
    }
}
