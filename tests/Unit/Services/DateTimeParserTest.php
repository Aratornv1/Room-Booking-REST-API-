<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Services\Validation\DateTimeParser;

final class DateTimeParserTest extends TestCase
{
    #[DataProvider('acceptedValues')]
    public function testConvertsToUtc(string $value, string $expected): void
    {
        self::assertSame($expected, DateTimeParser::parse($value)?->format(DATE_ATOM));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedValues(): iterable
    {
        yield 'Z' => ['2030-01-01T10:00:00Z', '2030-01-01T10:00:00+00:00'];
        yield 'positive offset' => ['2030-01-01T01:30:00+02:00', '2029-12-31T23:30:00+00:00'];
        yield 'negative offset' => ['2030-01-01T10:00:00-05:30', '2030-01-01T15:30:00+00:00'];
        yield 'leap day' => ['2028-02-29T10:00:00Z', '2028-02-29T10:00:00+00:00'];
        yield 'first accepted year' => ['2000-01-01T00:00:00+02:00', '1999-12-31T22:00:00+00:00'];
        yield 'last accepted year' => ['2100-12-31T23:00:00-05:00', '2101-01-01T04:00:00+00:00'];
    }

    #[DataProvider('rejectedValues')]
    public function testRejectsOtherValues(string $value): void
    {
        self::assertNull(DateTimeParser::parse($value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedValues(): iterable
    {
        yield 'no time zone' => ['2030-01-01T10:00:00'];
        yield 'zone name' => ['2030-01-01T10:00:00 Europe/Kyiv'];
        yield 'offset without a colon' => ['2030-01-01T10:00:00+0200'];
        yield 'offset too large' => ['2030-01-01T10:00:00+15:00'];
        yield '30 February' => ['2030-02-30T10:00:00Z'];
        yield 'month 13' => ['2030-13-01T10:00:00Z'];
        yield 'hour 24' => ['2030-01-01T24:00:00Z'];
        yield 'seconds' => ['2030-01-01T10:00:01Z'];
        yield 'fraction' => ['2030-01-01T10:00:00.000Z'];
        yield 'space instead of T' => ['2030-01-01 10:00:00Z'];
        yield 'relative text' => ['tomorrow'];
        yield 'trailing newline' => ["2030-01-01T10:00:00Z\n"];
        yield 'year before the range' => ['1999-12-31T10:00:00Z'];
        yield 'year after the range' => ['2101-01-01T10:00:00Z'];
        yield 'year zero in UTC' => ['0001-01-01T00:00:00+02:00'];
        yield 'year 10000 in UTC' => ['9999-12-31T23:00:00-05:00'];
    }
}
