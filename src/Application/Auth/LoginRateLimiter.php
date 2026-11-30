<?php

declare(strict_types=1);

namespace Roombook\Application\Auth;

use Roombook\Application\Auth\Exception\TooManyLoginAttemptsException;
use Roombook\Application\ClockInterface;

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
    public function attempt(string $email, string $ip): void
    {
        $now = $this->clock->now();
        $cutoff = $now->modify('-' . self::WINDOW_SECONDS . ' seconds');
        $retryAfter = 0;

        $limits = [
            self::emailAndIpKey($email, $ip) => self::MAX_PER_EMAIL_AND_IP,
            self::key('ip', $ip) => self::MAX_PER_IP,
        ];

        foreach ($limits as $keyHash => $limit) {
            $state = $this->throttles->hit((string) $keyHash, $now, $cutoff);

            if ($state->attempts > $limit) {
                $windowEnd = $state->windowStartedAt->getTimestamp() + self::WINDOW_SECONDS;
                $retryAfter = max($retryAfter, $windowEnd - $now->getTimestamp(), 1);
            }
        }

        if ($retryAfter > 0) {
            throw new TooManyLoginAttemptsException($retryAfter);
        }
    }

    /**
     * Resets the counter of the email and IP pair. The IP counter stays.
     */
    public function succeeded(string $email, string $ip): void
    {
        $this->throttles->delete(self::emailAndIpKey($email, $ip));
    }

    private static function emailAndIpKey(string $email, string $ip): string
    {
        return self::key('email_ip', $email, $ip);
    }

    private static function key(string ...$parts): string
    {
        return hash('sha256', implode("\0", $parts));
    }
}
