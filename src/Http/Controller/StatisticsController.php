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
        private StatisticsPeriodValidator $validator,
        private RoomStatisticsPresenter $presenter,
    ) {
    }

    public function rooms(Request $request): Response
    {
        $statistics = $this->statistics->rooms($this->validator->validate($request->query));

        return Response::json(['data' => array_map($this->presenter->present(...), $statistics)]);
    }
}
