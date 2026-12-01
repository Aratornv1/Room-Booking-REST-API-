<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use Roombook\Domain\Booking\TimeSlot;
use SensitiveParameter;

/**
 * Validated data of a new booking. It has no owner: the owner is the logged-in user.
 */
final readonly class NewBookingData
{
    /**
     * @param list<string> $attendees    Unique lowercase emails of the guests
     * @param string|null  $paymentToken Stands for the card; needed only for a paid room
     */
    public function __construct(
        public int $roomId,
        public string $title,
        public TimeSlot $slot,
        public array $attendees,
        #[SensitiveParameter]
        public ?string $paymentToken = null,
    ) {
    }
}
