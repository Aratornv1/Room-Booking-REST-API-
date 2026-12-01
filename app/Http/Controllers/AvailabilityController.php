<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Http\Requests\AvailabilityRequest;
use App\Services\Availability\AvailabilityService;
use App\Services\Rendering\AvailabilityPresenter;
use DateTimeZone;
use Illuminate\Http\JsonResponse;

final readonly class AvailabilityController
{
    public function __construct(
        private AvailabilityService $availability,
        private AvailabilityPresenter $availabilityPresenter,
        private DateTimeZone $timeZone,
    ) {
    }

    public function show(AvailabilityRequest $request, string $id): JsonResponse
    {
        $date = $request->day();
        $availability = $this->availability->freeSlotsForDay((int) $id, $date);

        return ApiResponse::json(
            ['data' => $this->availabilityPresenter->present($availability, $date, $this->timeZone)],
        );
    }
}
