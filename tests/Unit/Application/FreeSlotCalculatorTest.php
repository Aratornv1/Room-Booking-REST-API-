<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Application\Availability\FreeSlotCalculator;
use Roombook\Application\CalendarDay;
use Roombook\Domain\Time\TimeRange;

final class FreeSlotCalculatorTest extends TestCase
{
    /**
     * @param list<array{string, string}> $busy
     * @param list<string>                $expected
     */
    #[DataProvider('cases')]
    public function testFindsTheFreeTime(array $busy, array $expected): void
    {
        $free = (new FreeSlotCalculator())->calculate(
            self::range('08:00', '12:00'),
            array_map(static fn (array $times): TimeRange => self::range(...$times), $busy),
        );

        self::assertSame($expected, array_map(
            static fn (TimeRange $range): string => $range->start->format('H:i') . '-' . $range->end->format('H:i'),
            $free,
        ));
    }

    /**
     * @return iterable<string, array{list<array{string, string}>, list<string>}>
     */
    public static function cases(): iterable
    {
        yield 'no bookings' => [[], ['08:00-12:00']];
        yield 'one in the middle' => [[['09:00', '10:00']], ['08:00-09:00', '10:00-12:00']];
        yield 'adjacent bookings' => [[['09:00', '10:00'], ['10:00', '11:00']], ['08:00-09:00', '11:00-12:00']];
        yield 'fully booked' => [[['08:00', '12:00']], []];
        yield 'crosses both edges' => [[['07:00', '08:30'], ['11:30', '13:00']], ['08:30-11:30']];
        yield 'outside the window' => [[['06:00', '07:00'], ['13:00', '14:00']], ['08:00-12:00']];
        yield 'gap of 14 minutes' => [[['08:14', '12:00']], []];
        yield 'gap of 15 minutes' => [[['08:15', '12:00']], ['08:00-08:15']];
    }

    #[DataProvider('days')]
    public function testADayFollowsTheClockChanges(string $date, int $hours): void
    {
        $day = CalendarDay::range($date, new DateTimeZone('Europe/Kyiv'));

        self::assertSame($hours * 3600, $day->end->getTimestamp() - $day->start->getTimestamp());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function days(): iterable
    {
        yield 'normal day' => ['2030-01-15', 24];
        yield 'clocks go forward' => ['2030-03-31', 23];
        yield 'clocks go back' => ['2030-10-27', 25];
    }

    private static function range(string $start, string $end): TimeRange
    {
        return new TimeRange(
            new DateTimeImmutable('2030-01-01T' . $start . ':00Z'),
            new DateTimeImmutable('2030-01-01T' . $end . ':00Z'),
        );
    }
}
