<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Services;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Domain\Booking\Booking;
use Roombook\Services\Booking\BookingPolicy;
use Roombook\Domain\Booking\BookingStatus;
use Roombook\Domain\Booking\Exception\BookingInPastException;
use Roombook\Domain\Booking\Exception\BookingLimitReachedException;
use Roombook\Domain\Booking\Exception\BookingTooFarAheadException;
use Roombook\Domain\Booking\Exception\RoomCapacityExceededException;
use Roombook\Domain\Booking\Exception\RoomDisabledException;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Domain\Exception\DomainException;
use Roombook\Domain\Room\Room;

final class BookingPolicyTest extends TestCase
{
    public function testAllowsAFullRoomAndTheThirdBooking(): void
    {
        // The owner and 3 guests fill a room for 4.
        (new BookingPolicy())->assertCanBook(self::room(), self::slot(), 3, 2, self::before());

        $this->expectNotToPerformAssertions();
    }

    public function testAllowsABookingThatStartsExactlyAtTheHorizon(): void
    {
        // 90 days before the start of the slot.
        $now = new DateTimeImmutable('2029-10-03T10:00:00Z');

        (new BookingPolicy())->assertCanBook(self::room(), self::slot(), 0, 0, $now);

        $this->expectNotToPerformAssertions();
    }

    /**
     * @param class-string<DomainException> $expected
     */
    #[DataProvider('brokenRules')]
    public function testRejectsABookingThatBreaksARule(
        string $expected,
        bool $active,
        int $guests,
        int $futureBookings,
        string $now,
    ): void {
        $this->expectException($expected);

        (new BookingPolicy())->assertCanBook(
            self::room($active),
            self::slot(),
            $guests,
            $futureBookings,
            new DateTimeImmutable($now),
        );
    }

    /**
     * @return iterable<string, array{class-string<DomainException>, bool, int, int, string}>
     */
    public static function brokenRules(): iterable
    {
        $before = '2030-01-01T09:00:00Z';

        yield 'starts now' => [BookingInPastException::class, true, 0, 0, '2030-01-01T10:00:00Z'];
        yield 'already started' => [BookingInPastException::class, true, 0, 0, '2030-01-01T10:30:00Z'];
        yield 'one minute beyond the horizon' => [
            BookingTooFarAheadException::class,
            true,
            0,
            0,
            '2029-10-03T09:59:00Z',
        ];
        yield 'disabled room' => [RoomDisabledException::class, false, 0, 0, $before];
        yield 'owner makes the room too full' => [RoomCapacityExceededException::class, true, 4, 0, $before];
        yield 'fourth booking' => [BookingLimitReachedException::class, true, 0, 3, $before];
    }

    public function testOnlyAnActiveBookingThatHasNotStartedCanBeCancelled(): void
    {
        $policy = new BookingPolicy();
        $slot = self::slot();

        self::assertTrue($policy->canCancel(BookingStatus::Active, $slot, self::before()));
        self::assertFalse($policy->canCancel(BookingStatus::Active, $slot, $slot->start));
        self::assertFalse($policy->canCancel(BookingStatus::Cancelled, $slot, self::before()));
        self::assertFalse($policy->canCancel(BookingStatus::Completed, $slot, self::before()));
    }

    #[DataProvider('statusTimes')]
    public function testTheStatusFollowsFromTheTimes(
        bool $isActivated,
        bool $isCancelled,
        bool $isCompleted,
        bool $isNotPaid,
        BookingStatus $expected,
    ): void {
        $time = self::before();
        $booking = new Booking(
            1,
            1,
            'Blue',
            1,
            'Planning',
            self::slot(),
            $isActivated ? $time : null,
            $isCancelled ? $time : null,
            $isCompleted ? $time : null,
            [],
            paymentFailedAt: $isNotPaid ? $time : null,
        );

        self::assertSame($expected, $booking->status());
    }

    /**
     * @return iterable<string, array{bool, bool, bool, bool, BookingStatus}>
     */
    public static function statusTimes(): iterable
    {
        yield 'waits for a payment' => [false, false, false, false, BookingStatus::Pending];
        yield 'activated' => [true, false, false, false, BookingStatus::Active];
        yield 'cancelled' => [true, true, false, false, BookingStatus::Cancelled];
        yield 'completed' => [true, false, true, false, BookingStatus::Completed];
        yield 'not paid' => [false, false, false, true, BookingStatus::PaymentFailed];
    }

    private static function room(bool $active = true): Room
    {
        return new Room(1, 'Blue', 4, $active);
    }

    private static function slot(): TimeSlot
    {
        return new TimeSlot(
            new DateTimeImmutable('2030-01-01T10:00:00Z'),
            new DateTimeImmutable('2030-01-01T11:00:00Z'),
        );
    }

    private static function before(): DateTimeImmutable
    {
        return new DateTimeImmutable('2030-01-01T09:59:00Z');
    }
}
