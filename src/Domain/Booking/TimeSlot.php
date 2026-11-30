<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking;

use DateTimeImmutable;
use DateTimeZone;
use Roombook\Domain\Booking\Exception\InvalidTimeSlotException;

/**
 * The time of a booking: a half-open interval [start, end) in UTC.
 * An instance is always valid. Whether it lies in the future depends on the current time,
 * so BookingPolicy checks that.
 */
final readonly class TimeSlot
{
    public const int MIN_MINUTES = 15;
    public const int MAX_MINUTES = 240;

    public DateTimeImmutable $start;

    public DateTimeImmutable $end;

    /**
     * @throws InvalidTimeSlotException
     */
    public function __construct(DateTimeImmutable $start, DateTimeImmutable $end)
    {
        if ($start->format('s.u') !== '00.000000' || $end->format('s.u') !== '00.000000') {
            throw new InvalidTimeSlotException('Times must be whole minutes.');
        }

        $seconds = $end->getTimestamp() - $start->getTimestamp();

        if ($seconds <= 0) {
            throw new InvalidTimeSlotException('The end must be after the start.');
        }

        if ($seconds < self::MIN_MINUTES * 60 || $seconds > self::MAX_MINUTES * 60) {
            throw new InvalidTimeSlotException('A booking must last from 15 minutes to 4 hours.');
        }

        $utc = new DateTimeZone('UTC');
        $this->start = $start->setTimezone($utc);
        $this->end = $end->setTimezone($utc);
    }

    public function overlaps(self $other): bool
    {
        return $this->start < $other->end && $other->start < $this->end;
    }
}
