<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Domain\Booking\BookingStatus;
use Roombook\Http\AuthenticatedUser;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Booking\BookingCreationService;
use Roombook\Services\Rendering\BookingPresenter;
use Roombook\Services\Validation\CreateBookingValidator;

final readonly class CreateBookingController
{
    public function __construct(
        private BookingCreationService $bookingCreation,
        private CreateBookingValidator $createBookingValidator,
        private BookingPresenter $bookingPresenter,
    ) {
    }

    public function create(Request $request): Response
    {
        $user = AuthenticatedUser::fromRequest($request);
        $data = $this->createBookingValidator->validate($request->json(), $user->email);
        $booking = $this->bookingCreation->create($user->id, $data);

        return Response::json(
            ['data' => $this->bookingPresenter->present($booking)],
            // 202: the booking holds the time, but the payment is not confirmed yet.
            $booking->status() === BookingStatus::Pending ? 202 : 201,
            ['Location' => '/api/bookings/' . $booking->id],
        );
    }
}
