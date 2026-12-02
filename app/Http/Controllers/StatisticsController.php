<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Http\Requests\StatisticsRequest;
use App\Services\Rendering\RoomStatisticsPresenter;
use App\Services\Statistics\StatisticsService;
use Illuminate\Http\JsonResponse;

final readonly class StatisticsController
{
    public function __construct(
        private StatisticsService $statistics,
        private RoomStatisticsPresenter $statisticsPresenter,
    ) {
    }

    public function show(StatisticsRequest $request): JsonResponse
    {
        $statistics = $this->statistics->roomStatistics($request->period());

        return ApiResponse::json(['data' => array_map($this->statisticsPresenter->present(...), $statistics)]);
    }
}
