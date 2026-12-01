<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Booking\BookingStatus;
use App\Http\ApiResponse;
use App\Http\RequestAttributes;
use App\Http\Requests\BookingListRequest;
use App\Http\Requests\CreateBookingRequest;
use App\Services\Booking\BookingCancellationService;
use App\Services\Booking\BookingCreationService;
use App\Services\Booking\BookingReadService;
use App\Services\Rendering\BookingPresenter;
use App\Services\Rendering\PageMetaPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class BookingController
{
    public function __construct(
        private BookingReadService $bookingReader,
        private BookingPresenter $bookingPresenter,
        private PageMetaPresenter $pageMetaPresenter,
    ) {
    }

    public function index(BookingListRequest $request): JsonResponse
    {
        $query = $request->toData();
        $page = $this->bookingReader->listBookings(RequestAttributes::user($request), $query);

        return ApiResponse::json([
            'data' => array_map($this->bookingPresenter->present(...), $page->bookings),
            'meta' => $this->pageMetaPresenter->present($query->page, $query->perPage, $page->total),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $booking = $this->bookingReader->getBooking(RequestAttributes::user($request), (int) $id);

        return ApiResponse::json(['data' => $this->bookingPresenter->present($booking)]);
    }

    public function store(CreateBookingRequest $request, BookingCreationService $creation): JsonResponse
    {
        $booking = $creation->create(RequestAttributes::user($request)->id, $request->toData());

        return ApiResponse::json(
            ['data' => $this->bookingPresenter->present($booking)],
            // 202: the booking holds the time, but the payment is not confirmed yet.
            $booking->status() === BookingStatus::Pending ? 202 : 201,
            ['Location' => '/api/bookings/' . $booking->id],
        );
    }

    public function destroy(Request $request, string $id, BookingCancellationService $cancellation): Response
    {
        $cancellation->cancel(RequestAttributes::user($request), (int) $id);

        return new Response(status: 204);
    }
}
