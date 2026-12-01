<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking;

use DateTimeImmutable;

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
        public DateTimeImmutable $activatedAt,
        public ?DateTimeImmutable $cancelledAt,
        public ?DateTimeImmutable $completedAt,
        public array $attendees,
    ) {
    }

    /**
     * The status is not stored. It follows from the times of the changes.
     */
    public function status(): BookingStatus
    {
        return match (true) {
            $this->cancelledAt !== null => BookingStatus::Cancelled,
            $this->completedAt !== null => BookingStatus::Completed,
            default => BookingStatus::Active,
        };
    }
}
