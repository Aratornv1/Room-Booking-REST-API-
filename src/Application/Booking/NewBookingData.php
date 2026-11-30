<?php

declare(strict_types=1);

namespace Roombook\Application\Booking;

use Roombook\Domain\Booking\TimeSlot;

/**
 * Validated data of a new booking. It has no owner: the owner is the logged-in user.
 */
final readonly class NewBookingData
{
    /**
     * @param list<string> $attendees Unique lowercase emails of the guests
     */
    public function __construct(
        public int $roomId,
        public string $title,
        public TimeSlot $slot,
        public array $attendees,
    ) {
    }
}
