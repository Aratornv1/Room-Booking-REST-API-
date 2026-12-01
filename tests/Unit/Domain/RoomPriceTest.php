<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Domain;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Domain\Room\Room;

final class RoomPriceTest extends TestCase
{
    #[DataProvider('prices')]
    public function testThePriceFollowsTheDurationAndIsRoundedUp(int $perHour, int $minutes, int $expected): void
    {
        $start = new DateTimeImmutable('2030-01-01T10:00:00Z');
        $slot = new TimeSlot($start, $start->modify("+$minutes minutes"));

        self::assertSame($expected, (new Room(1, 'Blue', 4, true, $perHour))->priceFor($slot));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function prices(): iterable
    {
        yield 'one hour' => [1000, 60, 1000];
        yield 'quarter of an hour' => [1000, 15, 250];
        yield 'rounded up' => [100, 20, 34];
        yield 'the smallest price is not free' => [1, 15, 1];
        yield 'free room' => [0, 240, 0];
    }
}
