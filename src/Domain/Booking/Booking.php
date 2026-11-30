<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking;

final readonly class Booking
{
    /**
     * @param list<string> $attendees Emails of the guests, without the owner
     */
    public function __construct(
        public int $id,
        public int $roomId,
        public string $roomName,
        public int $ownerId,
        public string $title,
        public TimeSlot $slot,
        public BookingStatus $status,
        public array $attendees,
    ) {
    }
}
