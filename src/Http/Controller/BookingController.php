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
        private BookingCreationService $creation,
        private BookingReadService $reader,
        private BookingCancellationService $cancellation,
        private CreateBookingValidator $createValidator,
        private BookingQueryValidator $queryValidator,
        private BookingPresenter $presenter,
        private PageMetaPresenter $meta,
    ) {
    }

    public function create(Request $request): Response
    {
        $user = AuthenticatedUser::of($request);
        $data = $this->createValidator->validate($request->json(), $user->email);
        $booking = $this->creation->create($user->id, $data);

        return Response::json(
            ['data' => $this->presenter->present($booking)],
            201,
            ['Location' => '/api/bookings/' . $booking->id],
        );
    }

    public function list(Request $request): Response
    {
        $query = $this->queryValidator->validate($request->query);
        $page = $this->reader->list(AuthenticatedUser::of($request), $query);

        return Response::json([
            'data' => array_map($this->presenter->present(...), $page->bookings),
            'meta' => $this->meta->present($query->page, $query->perPage, $page->total),
        ]);
    }

    public function show(Request $request): Response
    {
        $booking = $this->reader->get(AuthenticatedUser::of($request), (int) $request->routeParameter('id'));

        return Response::json(['data' => $this->presenter->present($booking)]);
    }

    public function cancel(Request $request): Response
    {
        $this->cancellation->cancel(AuthenticatedUser::of($request), (int) $request->routeParameter('id'));

        return Response::noContent();
    }
}
