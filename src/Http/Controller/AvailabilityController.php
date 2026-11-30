<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use DateTimeZone;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Availability\AvailabilityService;
use Roombook\Services\Rendering\AvailabilityPresenter;
use Roombook\Services\Validation\AvailabilityDateValidator;

final readonly class AvailabilityController
{
    public function __construct(
        private AvailabilityService $availability,
        private AvailabilityDateValidator $dateValidator,
        private AvailabilityPresenter $availabilityPresenter,
        private DateTimeZone $timeZone,
    ) {
    }

    public function show(Request $request): Response
    {
        $date = $this->dateValidator->validate($request->query);
        $availability = $this->availability->freeSlotsForDay((int) $request->routeParameter('id'), $date);

        return Response::json(['data' => $this->availabilityPresenter->present($availability, $date, $this->timeZone)]);
    }
}
