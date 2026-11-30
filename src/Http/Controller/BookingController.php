<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use LogicException;
use Roombook\Application\Booking\BookingService;
use Roombook\Domain\Booking\Booking;
use Roombook\Domain\User\User;
use Roombook\Http\Input\BookingInput;
use Roombook\Http\Request;
use Roombook\Http\Response;

final readonly class BookingController
{
    public function __construct(private BookingService $bookings)
    {
    }

    public function create(Request $request): Response
    {
        $user = self::user($request);
        $booking = $this->bookings->create($user->id, BookingInput::create($request->json(), $user->email));

        return Response::json(
            ['data' => self::present($booking)],
            201,
            ['Location' => '/api/bookings/' . $booking->id],
        );
    }

    public function list(Request $request): Response
    {
        $query = BookingInput::query($request->query);
        $page = $this->bookings->list(self::user($request), $query);

        return Response::json([
            'data' => array_map(self::present(...), $page->bookings),
            'meta' => ['page' => $query->page, 'per_page' => $query->perPage, 'total' => $page->total],
        ]);
    }

    public function show(Request $request): Response
    {
        $booking = $this->bookings->get(self::user($request), (int) $request->routeParameter('id'));

        return Response::json(['data' => self::present($booking)]);
    }

    public function cancel(Request $request): Response
    {
        $this->bookings->cancel(self::user($request), (int) $request->routeParameter('id'));

        return Response::noContent();
    }

    private static function user(Request $request): User
    {
        return $request->user ?? throw new LogicException('This route needs authentication.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'title' => $booking->title,
            'status' => $booking->status->value,
            'starts_at' => $booking->slot->start->format('Y-m-d\TH:i:s\Z'),
            'ends_at' => $booking->slot->end->format('Y-m-d\TH:i:s\Z'),
            'room' => ['id' => $booking->roomId, 'name' => $booking->roomName],
            'owner_id' => $booking->ownerId,
            'attendees' => $booking->attendees,
        ];
    }
}
