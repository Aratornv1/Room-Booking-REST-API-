<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\RequestAttributes;
use App\Services\Rendering\Html\SchedulePageRenderer;
use App\Services\Schedule\TodayScheduleService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class ScheduleController
{
    public function __construct(
        private TodayScheduleService $todaySchedule,
        private SchedulePageRenderer $renderer,
    ) {
    }

    public function today(Request $request): Response
    {
        $page = $this->renderer->render(
            $this->todaySchedule->buildTodaySchedule(),
            RequestAttributes::user($request),
        );

        return new Response($page, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }
}
