<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Infrastructure\Session\SessionLifetime;

final class SessionLifetimeTest extends TestCase
{
    #[DataProvider('cases')]
    public function testIdleAndMaximumLifetime(int $createdAt, int $lastSeenAt, bool $expired): void
    {
        self::assertSame($expired, SessionLifetime::isExpired($createdAt, $lastSeenAt, 100_000));
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function cases(): iterable
    {
        yield 'just under the idle limit' => [98_000, 100_000 - 1799, false];
        yield 'at the idle limit' => [98_000, 100_000 - 1800, true];
        yield 'just under the maximum' => [100_000 - 28_799, 100_000, false];
        yield 'at the maximum' => [100_000 - 28_800, 100_000, true];
    }
}
