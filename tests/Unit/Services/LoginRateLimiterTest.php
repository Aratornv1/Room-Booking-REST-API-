<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Services;

use ArrayObject;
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

    /** @var ArrayObject<string, ThrottleState> */
    private ArrayObject $states;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2030-01-01T10:00:00Z');

        $clock = self::createStub(ClockInterface::class);
        $clock->method('now')->willReturnCallback(fn (): DateTimeImmutable => $this->now);

        /** @var ArrayObject<string, ThrottleState> $states */
        $states = new ArrayObject();
        $this->states = $states;

        $this->limiter = new LoginRateLimiter(new class ($states) implements LoginThrottleRepositoryInterface {
            /**
             * @param ArrayObject<string, ThrottleState> $states
             */
            public function __construct(private readonly ArrayObject $states)
            {
            }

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

            public function deleteExpired(DateTimeImmutable $cutoff): int
            {
                $expired = array_filter(
                    $this->states->getArrayCopy(),
                    static fn (ThrottleState $state): bool => $state->windowStartedAt <= $cutoff,
                );

                foreach (array_keys($expired) as $keyHash) {
                    unset($this->states[$keyHash]);
                }

                return count($expired);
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

    public function testABlockedAddressAddsNoNewCounters(): void
    {
        for ($number = 1; $number <= 20; $number++) {
            $this->limiter->registerAttempt("user$number@example.com", '10.0.0.1');
        }

        // One counter per email and one for the address.
        self::assertCount(21, $this->states);

        for ($number = 21; $number <= 30; $number++) {
            try {
                $this->limiter->registerAttempt("user$number@example.com", '10.0.0.1');
                self::fail('An exception was expected.');
            } catch (TooManyLoginAttemptsException) {
                // Expected.
            }
        }

        self::assertCount(21, $this->states);
    }

    public function testDeletesOnlyTheCountersWhoseWindowHasEnded(): void
    {
        $this->limiter->registerAttempt('a@example.com', '10.0.0.1');
        $this->now = $this->now->modify('+1 second');
        $this->limiter->registerAttempt('b@example.com', '10.0.0.2');
        // The first window ends now, the second one a second later.
        $this->now = $this->now->modify('+899 seconds');

        self::assertSame(2, $this->limiter->deleteExpired());
        self::assertCount(2, $this->states);
    }

    private function attempts(int $count): void
    {
        for ($number = 0; $number < $count; $number++) {
            $this->limiter->registerAttempt('a@example.com', '10.0.0.1');
        }
    }
}
