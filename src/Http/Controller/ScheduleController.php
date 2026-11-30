<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Http\AuthenticatedUser;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Rendering\Html\SchedulePageRenderer;
use Roombook\Services\Schedule\TodayScheduleService;

final readonly class ScheduleController
{
    public function __construct(
        private TodayScheduleService $schedule,
        private SchedulePageRenderer $renderer,
    ) {
    }

    public function today(Request $request): Response
    {
        $user = AuthenticatedUser::of($request);

        return Response::html($this->renderer->render($this->schedule->today(), $user));
    }
}
