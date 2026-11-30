<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Services;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Roombook\Services\Auth\Exception\TooManyLoginAttemptsException;
use Roombook\Services\Auth\LoginRateLimiter;
use Roombook\Services\Auth\LoginThrottleRepositoryInterface;
use Roombook\Services\Auth\ThrottleState;
use Roombook\Services\ClockInterface;

final class LoginRateLimiterTest extends TestCase
{
    private DateTimeImmutable $now;

    private LoginRateLimiter $limiter;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2030-01-01T10:00:00Z');

        $clock = self::createStub(ClockInterface::class);
        $clock->method('now')->willReturnCallback(fn (): DateTimeImmutable => $this->now);

        $this->limiter = new LoginRateLimiter(new class () implements LoginThrottleRepositoryInterface {
            /** @var array<string, ThrottleState> */
            private array $states = [];

            public function recordAttempt(
                string $keyHash,
                DateTimeImmutable $now,
                DateTimeImmutable $cutoff,
            ): ThrottleState {
                $throttle = $this->states[$keyHash] ?? null;

                return $this->states[$keyHash] = $throttle === null || $throttle->windowStartedAt <= $cutoff
                    ? new ThrottleState(1, $now)
                    : new ThrottleState($throttle->attempts + 1, $throttle->windowStartedAt);
            }

            public function reset(string $keyHash): void
            {
                unset($this->states[$keyHash]);
            }
        }, $clock);
    }

    public function testTheSixthAttemptForOneEmailAndAddressIsBlocked(): void
    {
        $this->attempts(5);
        $this->now = $this->now->modify('+100 seconds');

        try {
            $this->limiter->registerAttempt('a@example.com', '10.0.0.1');
            self::fail('An exception was expected.');
        } catch (TooManyLoginAttemptsException $exception) {
            self::assertSame(800, $exception->retryAfterSeconds);
        }
    }

    public function testOtherEmailsAndAddressesHaveTheirOwnCounters(): void
    {
        $this->attempts(5);

        $this->limiter->registerAttempt('b@example.com', '10.0.0.1');
        $this->limiter->registerAttempt('a@example.com', '10.0.0.2');

        $this->expectNotToPerformAssertions();
    }

    public function testTheWindowEndsAfterFifteenMinutes(): void
    {
        $this->attempts(5);
        $this->now = $this->now->modify('+900 seconds');

        $this->limiter->registerAttempt('a@example.com', '10.0.0.1');

        $this->expectNotToPerformAssertions();
    }

    public function testOneSecondBeforeTheEndTheWindowStillCounts(): void
    {
        $this->attempts(5);
        $this->now = $this->now->modify('+899 seconds');

        $this->expectException(TooManyLoginAttemptsException::class);

        $this->limiter->registerAttempt('a@example.com', '10.0.0.1');
    }

    public function testSuccessResetsTheEmailAndAddressCounter(): void
    {
        $this->attempts(5);
        $this->limiter->resetAfterSuccess('a@example.com', '10.0.0.1');

        $this->attempts(5);

        $this->expectNotToPerformAssertions();
    }

    public function testTheTwentyFirstAttemptFromOneAddressIsBlocked(): void
    {
        for ($number = 1; $number <= 20; $number++) {
            $this->limiter->registerAttempt("user$number@example.com", '10.0.0.1');
            $this->limiter->resetAfterSuccess("user$number@example.com", '10.0.0.1');
        }

        $this->expectException(TooManyLoginAttemptsException::class);

        $this->limiter->registerAttempt('another@example.com', '10.0.0.1');
    }

    private function attempts(int $count): void
    {
        for ($number = 0; $number < $count; $number++) {
            $this->limiter->registerAttempt('a@example.com', '10.0.0.1');
        }
    }
}
