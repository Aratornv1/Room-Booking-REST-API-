<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Application;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Roombook\Application\Auth\Exception\TooManyLoginAttemptsException;
use Roombook\Application\Auth\LoginRateLimiter;
use Roombook\Application\Auth\LoginThrottleRepositoryInterface;
use Roombook\Application\Auth\ThrottleState;
use Roombook\Application\ClockInterface;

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

            public function hit(string $keyHash, DateTimeImmutable $now, DateTimeImmutable $cutoff): ThrottleState
            {
                $state = $this->states[$keyHash] ?? null;

                return $this->states[$keyHash] = $state === null || $state->windowStartedAt <= $cutoff
                    ? new ThrottleState(1, $now)
                    : new ThrottleState($state->attempts + 1, $state->windowStartedAt);
            }

            public function delete(string $keyHash): void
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
            $this->limiter->attempt('a@example.com', '10.0.0.1');
            self::fail('An exception was expected.');
        } catch (TooManyLoginAttemptsException $exception) {
            self::assertSame(800, $exception->retryAfterSeconds);
        }
    }

    public function testOtherEmailsAndAddressesHaveTheirOwnCounters(): void
    {
        $this->attempts(5);

        $this->limiter->attempt('b@example.com', '10.0.0.1');
        $this->limiter->attempt('a@example.com', '10.0.0.2');

        $this->expectNotToPerformAssertions();
    }

    public function testTheWindowEndsAfterFifteenMinutes(): void
    {
        $this->attempts(5);
        $this->now = $this->now->modify('+900 seconds');

        $this->limiter->attempt('a@example.com', '10.0.0.1');

        $this->expectNotToPerformAssertions();
    }

    public function testOneSecondBeforeTheEndTheWindowStillCounts(): void
    {
        $this->attempts(5);
        $this->now = $this->now->modify('+899 seconds');

        $this->expectException(TooManyLoginAttemptsException::class);

        $this->limiter->attempt('a@example.com', '10.0.0.1');
    }

    public function testSuccessResetsTheEmailAndAddressCounter(): void
    {
        $this->attempts(5);
        $this->limiter->succeeded('a@example.com', '10.0.0.1');

        $this->attempts(5);

        $this->expectNotToPerformAssertions();
    }

    public function testTheTwentyFirstAttemptFromOneAddressIsBlocked(): void
    {
        for ($number = 1; $number <= 20; $number++) {
            $this->limiter->attempt("user$number@example.com", '10.0.0.1');
            $this->limiter->succeeded("user$number@example.com", '10.0.0.1');
        }

        $this->expectException(TooManyLoginAttemptsException::class);

        $this->limiter->attempt('another@example.com', '10.0.0.1');
    }

    private function attempts(int $count): void
    {
        for ($number = 0; $number < $count; $number++) {
            $this->limiter->attempt('a@example.com', '10.0.0.1');
        }
    }
}
