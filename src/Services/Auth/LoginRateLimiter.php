<?php

declare(strict_types=1);

namespace Roombook\Services\Auth;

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
     *
     * @throws TooManyLoginAttemptsException
     */
    public function registerAttempt(string $email, string $ip): void
    {
        $now = $this->clock->now();
        $cutoff = $now->modify('-' . self::WINDOW_SECONDS . ' seconds');
        $retryAfterSeconds = 0;

        $limits = [
            self::emailAndIpKey($email, $ip) => self::MAX_PER_EMAIL_AND_IP,
            self::hashKey('ip', $ip) => self::MAX_PER_IP,
        ];

        foreach ($limits as $keyHash => $limit) {
            $throttle = $this->throttles->recordAttempt((string) $keyHash, $now, $cutoff);

            if ($throttle->attempts > $limit) {
                $windowEnd = $throttle->windowStartedAt->getTimestamp() + self::WINDOW_SECONDS;
                $retryAfterSeconds = max($retryAfterSeconds, $windowEnd - $now->getTimestamp(), 1);
            }
        }

        if ($retryAfterSeconds > 0) {
            throw new TooManyLoginAttemptsException($retryAfterSeconds);
        }
    }

    /**
     * Resets the counter of the email and IP pair. The IP counter stays.
     */
    public function resetAfterSuccess(string $email, string $ip): void
    {
        $this->throttles->reset(self::emailAndIpKey($email, $ip));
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
