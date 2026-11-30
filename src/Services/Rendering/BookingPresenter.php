<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering;

use Roombook\Domain\Booking\Booking;

final class BookingPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'title' => $booking->title,
            'status' => $booking->status->value,
            'starts_at' => UtcTimeFormatter::format($booking->slot->start),
            'ends_at' => UtcTimeFormatter::format($booking->slot->end),
            'room' => ['id' => $booking->roomId, 'name' => $booking->roomName],
            'owner_id' => $booking->ownerId,
            'attendees' => $booking->attendees,
        ];
    }
}
