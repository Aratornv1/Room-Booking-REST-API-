<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Domain;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Domain\Booking\Exception\InvalidTimeSlotException;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Domain\Time\TimeRange;

final class TimeSlotTest extends TestCase
{
    #[DataProvider('validTimes')]
    public function testAcceptsTheDurationBoundaries(string $start, string $end): void
    {
        self::slot($start, $end);

        $this->expectNotToPerformAssertions();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validTimes(): iterable
    {
        yield '15 minutes' => ['2030-01-01T10:00:00Z', '2030-01-01T10:15:00Z'];
        yield '4 hours' => ['2030-01-01T10:00:00Z', '2030-01-01T14:00:00Z'];
        yield 'across midnight' => ['2030-01-01T23:00:00Z', '2030-01-02T01:00:00Z'];
        yield 'different offsets' => ['2030-01-01T12:00:00+02:00', '2030-01-01T11:00:00+00:00'];
    }

    #[DataProvider('invalidTimes')]
    public function testCannotBeCreatedInAnInvalidState(string $start, string $end): void
    {
        $this->expectException(InvalidTimeSlotException::class);

        self::slot($start, $end);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidTimes(): iterable
    {
        yield '14 minutes' => ['2030-01-01T10:00:00Z', '2030-01-01T10:14:00Z'];
        yield '241 minutes' => ['2030-01-01T10:00:00Z', '2030-01-01T14:01:00Z'];
        yield 'zero length' => ['2030-01-01T10:00:00Z', '2030-01-01T10:00:00Z'];
        yield 'end before start' => ['2030-01-01T11:00:00Z', '2030-01-01T10:00:00Z'];
        yield 'seconds' => ['2030-01-01T10:00:30Z', '2030-01-01T11:00:30Z'];
        yield 'fraction' => ['2030-01-01T10:00:00.5Z', '2030-01-01T11:00:00Z'];
        // Equal local times, but 5 hours apart because of the offsets.
        yield 'too long with offsets' => ['2030-01-01T10:00:00+03:00', '2030-01-01T10:00:00-02:00'];
    }

    public function testStoresTimesInUtc(): void
    {
        $slot = self::slot('2030-01-01T12:00:00+02:00', '2030-01-01T13:00:00+02:00');

        self::assertSame('2030-01-01T10:00:00+00:00', $slot->start->format(DATE_ATOM));
        self::assertSame('2030-01-01T11:00:00+00:00', $slot->end->format(DATE_ATOM));
    }

    public function testAdjacentSlotsDoNotOverlap(): void
    {
        $first = self::slot('2030-01-01T10:00:00Z', '2030-01-01T11:00:00Z');
        $next = self::slot('2030-01-01T11:00:00Z', '2030-01-01T12:00:00Z');
        $crossing = self::slot('2030-01-01T10:59:00Z', '2030-01-01T11:30:00Z');

        self::assertFalse($first->overlaps($next));
        self::assertFalse($next->overlaps($first));
        self::assertTrue($first->overlaps($crossing));
        self::assertTrue($crossing->overlaps($first));
    }

    public function testATimeRangeNeedsAPositiveLength(): void
    {
        $time = new DateTimeImmutable('2030-01-01T10:00:00Z');

        $this->expectException(InvalidArgumentException::class);

        new TimeRange($time, $time);
    }

    private static function slot(string $start, string $end): TimeSlot
    {
        return new TimeSlot(new DateTimeImmutable($start), new DateTimeImmutable($end));
    }
}
