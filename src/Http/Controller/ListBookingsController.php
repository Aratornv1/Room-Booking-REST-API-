<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Http\AuthenticatedUser;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Booking\BookingReadService;
use Roombook\Services\Rendering\BookingPresenter;
use Roombook\Services\Rendering\PageMetaPresenter;
use Roombook\Services\Validation\BookingQueryValidator;

final readonly class ListBookingsController
{
    public function __construct(
        private BookingReadService $bookingReader,
        private BookingQueryValidator $bookingQueryValidator,
        private BookingPresenter $bookingPresenter,
        private PageMetaPresenter $pageMetaPresenter,
    ) {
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
}
