<?php

declare(strict_types=1);

namespace Roombook\Services\Auth;

use DateTimeImmutable;
use Roombook\Services\Auth\Exception\TooManyLoginAttemptsException;
use Roombook\Services\ClockInterface;

/**
 * Fixed windows: per pair of email and IP address, and per IP address.
 */
final readonly class LoginRateLimiter
{
    public const int WINDOW_SECONDS = 900;
    public const int MAX_PER_EMAIL_AND_IP = 5;
    public const int MAX_PER_IP = 20;

    public function __construct(
        private LoginThrottleRepositoryInterface $throttles,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Counts an attempt. Call it before the password check, so that parallel requests are counted.
     * The IP address is checked first. A blocked address cannot add a counter for each new email.
     *
     * @throws TooManyLoginAttemptsException
     */
    public function registerAttempt(string $email, string $ip): void
    {
        $now = $this->clock->now();

        $this->countAttempt(self::hashKey('ip', $ip), self::MAX_PER_IP, $now);
        $this->countAttempt(self::emailAndIpKey($email, $ip), self::MAX_PER_EMAIL_AND_IP, $now);
    }

    /**
     * Resets the counter of the email and IP pair. The IP counter stays.
     */
    public function resetAfterSuccess(string $email, string $ip): void
    {
        $this->throttles->reset(self::emailAndIpKey($email, $ip));
    }

    /**
     * Deletes the counters whose window has ended. They have no effect on the limits.
     *
     * @return int The number of deleted counters
     */
    public function deleteExpired(): int
    {
        return $this->throttles->deleteExpired(self::cutoff($this->clock->now()));
    }

    /**
     * @throws TooManyLoginAttemptsException
     */
    private function countAttempt(string $keyHash, int $limit, DateTimeImmutable $now): void
    {
        $throttle = $this->throttles->recordAttempt($keyHash, $now, self::cutoff($now));

        if ($throttle->attempts > $limit) {
            $windowEnd = $throttle->windowStartedAt->getTimestamp() + self::WINDOW_SECONDS;

            throw new TooManyLoginAttemptsException(max($windowEnd - $now->getTimestamp(), 1));
        }
    }

    /**
     * A window that started at or before this time has ended.
     */
    private static function cutoff(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('-' . self::WINDOW_SECONDS . ' seconds');
    }

    private static function emailAndIpKey(string $email, string $ip): string
    {
        return self::hashKey('email_ip', $email, $ip);
    }

    private static function hashKey(string ...$parts): string
    {
        return hash('sha256', implode("\0", $parts));
    }
}
