<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering;

use DateTimeImmutable;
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
            'status' => $booking->status()->value,
            'amount_cents' => $booking->amountCents,
            'activated_at' => self::formatOptional($booking->activatedAt),
            'cancelled_at' => self::formatOptional($booking->cancelledAt),
            'completed_at' => self::formatOptional($booking->completedAt),
            'payment_failed_at' => self::formatOptional($booking->paymentFailedAt),
            'refunded_at' => self::formatOptional($booking->refundedAt),
            'starts_at' => UtcTimeFormatter::format($booking->slot->start),
            'ends_at' => UtcTimeFormatter::format($booking->slot->end),
            'room' => ['id' => $booking->roomId, 'name' => $booking->roomName],
            'owner_id' => $booking->ownerId,
            'attendees' => $booking->attendees,
        ];
    }

    private static function formatOptional(?DateTimeImmutable $time): ?string
    {
        return $time === null ? null : UtcTimeFormatter::format($time);
    }
}
