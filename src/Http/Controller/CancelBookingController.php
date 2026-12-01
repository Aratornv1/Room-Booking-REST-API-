<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Http\AuthenticatedUser;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Booking\BookingCancellationService;

final readonly class CancelBookingController
{
    public function __construct(private BookingCancellationService $bookingCancellation)
    {
    }

    public function cancel(Request $request): Response
    {
        $user = AuthenticatedUser::fromRequest($request);
        $this->bookingCancellation->cancel($user, (int) $request->routeParameter('id'));

        return Response::noContent();
    }
}
