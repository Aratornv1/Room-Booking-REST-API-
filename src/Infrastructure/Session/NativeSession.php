<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Session;

use Roombook\Application\ClockInterface;
use Roombook\Application\Session\SessionInterface;
use RuntimeException;

/**
 * Native PHP sessions stored in files. A session starts only when it is needed.
 */
final class NativeSession implements SessionInterface
{
    public const string COOKIE_NAME = 'roombook_session';

    private const array COOKIE_OPTIONS = [
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ];

    public function __construct(
        private readonly string $savePath,
        private readonly ClockInterface $clock,
    ) {
    }

    public function userId(): ?int
    {
        $userId = $this->resume() ? ($_SESSION['user_id'] ?? null) : null;

        return is_int($userId) ? $userId : null;
    }

    public function csrfToken(): ?string
    {
        $token = $this->resume() ? ($_SESSION['csrf_token'] ?? null) : null;

        return is_string($token) ? $token : null;
    }

    public function issueCsrfToken(): string
    {
        $token = $this->csrfToken();

        if ($token !== null) {
            return $token;
        }

        $this->start();

        return $this->initialize();
    }

    public function logIn(int $userId): string
    {
        if (!$this->resume()) {
            $this->start();
        }

        session_regenerate_id(true);
        $token = $this->initialize();
        $_SESSION['user_id'] = $userId;

        return $token;
    }

    public function destroy(): void
    {
        if (!$this->resume()) {
            return;
        }

        $_SESSION = [];
        session_destroy();
        setcookie(self::COOKIE_NAME, '', ['expires' => 1] + self::COOKIE_OPTIONS);
        unset($_COOKIE[self::COOKIE_NAME]);
    }

    /**
     * Opens the session named by the request cookie and checks its lifetime.
     */
    private function resume(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            if ($this->cookie() === null) {
                return false;
            }

            $this->start();
        }

        $createdAt = $_SESSION['created_at'] ?? null;
        $lastSeenAt = $_SESSION['last_seen_at'] ?? null;
        $now = $this->clock->now()->getTimestamp();

        // An unknown ID gives an empty session in strict mode.
        if (!is_int($createdAt) || !is_int($lastSeenAt) || SessionLifetime::isExpired($createdAt, $lastSeenAt, $now)) {
            $_SESSION = [];

            return false;
        }

        $_SESSION['last_seen_at'] = $now;

        return true;
    }

    /**
     * Returns the session ID from the cookie if it has a valid form.
     */
    private function cookie(): ?string
    {
        $id = $_COOKIE[self::COOKIE_NAME] ?? null;

        return is_string($id) && preg_match('/^[A-Za-z0-9,-]{22,128}$/D', $id) === 1 ? $id : null;
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if ($this->cookie() === null) {
            // PHP would raise a warning for an ID with illegal characters.
            unset($_COOKIE[self::COOKIE_NAME]);
        }

        if (!is_dir($this->savePath) && !mkdir($this->savePath, 0700, true) && !is_dir($this->savePath)) {
            throw new RuntimeException('Cannot create the session directory.');
        }

        $options = [
            'name' => self::COOKIE_NAME,
            'save_path' => $this->savePath,
            'save_handler' => 'files',
            'use_strict_mode' => 1,
            'use_cookies' => 1,
            'use_only_cookies' => 1,
            // The application sends its own Cache-Control header.
            'cache_limiter' => '',
            'gc_maxlifetime' => SessionLifetime::MAX_SECONDS,
            'gc_probability' => 1,
            'gc_divisor' => 100,
        ];

        foreach (self::COOKIE_OPTIONS as $name => $value) {
            $options['cookie_' . $name] = $value;
        }

        if (!session_start($options)) {
            throw new RuntimeException('Cannot start the session.');
        }
    }

    /**
     * Replaces the session data with that of a new guest session.
     */
    private function initialize(): string
    {
        $now = $this->clock->now()->getTimestamp();
        $token = bin2hex(random_bytes(32));
        $_SESSION = ['created_at' => $now, 'last_seen_at' => $now, 'csrf_token' => $token];

        return $token;
    }
}
