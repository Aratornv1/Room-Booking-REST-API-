<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Http\AuthenticatedUser;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Booking\BookingCancellationService;
use Roombook\Services\Booking\BookingCreationService;
use Roombook\Services\Booking\BookingReadService;
use Roombook\Services\Rendering\BookingPresenter;
use Roombook\Services\Rendering\PageMetaPresenter;
use Roombook\Services\Validation\BookingQueryValidator;
use Roombook\Services\Validation\CreateBookingValidator;

final readonly class BookingController
{
    public function __construct(
        private BookingCreationService $bookingCreation,
        private BookingReadService $bookingReader,
        private BookingCancellationService $bookingCancellation,
        private CreateBookingValidator $createBookingValidator,
        private BookingQueryValidator $bookingQueryValidator,
        private BookingPresenter $bookingPresenter,
        private PageMetaPresenter $pageMetaPresenter,
    ) {
    }

    public function create(Request $request): Response
    {
        $user = AuthenticatedUser::fromRequest($request);
        $data = $this->createBookingValidator->validate($request->json(), $user->email);
        $booking = $this->bookingCreation->create($user->id, $data);

        return Response::json(
            ['data' => $this->bookingPresenter->present($booking)],
            201,
            ['Location' => '/api/bookings/' . $booking->id],
        );
    }

    public function list(Request $request): Response
    {
        $query = $this->bookingQueryValidator->validate($request->query);
        $page = $this->bookingReader->listBookings(AuthenticatedUser::fromRequest($request), $query);

        return Response::json([
            'data' => array_map($this->bookingPresenter->present(...), $page->bookings),
            'meta' => $this->pageMetaPresenter->present($query->page, $query->perPage, $page->total),
        ]);
    }

    public function show(Request $request): Response
    {
        $user = AuthenticatedUser::fromRequest($request);
        $booking = $this->bookingReader->getBooking($user, self::bookingId($request));

        return Response::json(['data' => $this->bookingPresenter->present($booking)]);
    }

    public function cancel(Request $request): Response
    {
        $this->bookingCancellation->cancel(AuthenticatedUser::fromRequest($request), self::bookingId($request));

        return Response::noContent();
    }

    private static function bookingId(Request $request): int
    {
        return (int) $request->routeParameter('id');
    }
}
