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
        private AvailabilityDateValidator $validator,
        private AvailabilityPresenter $presenter,
        private DateTimeZone $timeZone,
    ) {
    }

    public function show(Request $request): Response
    {
        $date = $this->validator->validate($request->query);
        $availability = $this->availability->forDay((int) $request->routeParameter('id'), $date);

        return Response::json(['data' => $this->presenter->present($availability, $date, $this->timeZone)]);
    }
}
