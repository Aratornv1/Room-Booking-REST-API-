<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Http\AuthenticatedUser;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Booking\BookingReadService;
use Roombook\Services\Rendering\BookingPresenter;

final readonly class ShowBookingController
{
    public function __construct(
        private BookingReadService $bookingReader,
        private BookingPresenter $bookingPresenter,
    ) {
    }

    public function show(Request $request): Response
    {
        $user = AuthenticatedUser::fromRequest($request);
        $booking = $this->bookingReader->getBooking($user, (int) $request->routeParameter('id'));

        return Response::json(['data' => $this->bookingPresenter->present($booking)]);
    }
}
