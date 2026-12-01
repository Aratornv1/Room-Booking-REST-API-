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
        public ?DateTimeImmutable $activatedAt,
        public ?DateTimeImmutable $cancelledAt,
        public ?DateTimeImmutable $completedAt,
        public array $attendees,
        public int $amountCents = 0,
        public ?string $paymentKey = null,
        public ?DateTimeImmutable $paymentFailedAt = null,
        public ?DateTimeImmutable $refundedAt = null,
    ) {
    }

    /**
     * The status is not stored. It follows from the times of the changes.
     */
    public function status(): BookingStatus
    {
        return match (true) {
            $this->paymentFailedAt !== null => BookingStatus::PaymentFailed,
            $this->cancelledAt !== null => BookingStatus::Cancelled,
            $this->completedAt !== null => BookingStatus::Completed,
            $this->activatedAt === null => BookingStatus::Pending,
            default => BookingStatus::Active,
        };
    }
}
