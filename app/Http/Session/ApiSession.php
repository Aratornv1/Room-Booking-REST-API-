<?php

declare(strict_types=1);

namespace App\Http\Session;

use App\Services\ClockInterface;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use LogicException;

/**
 * The data of the API in a Laravel session. A session with this data always has CREATED_AT.
 * StartSessionWhenNeeded saves no other session.
 */
final readonly class ApiSession
{
    public const string CREATED_AT = 'created_at';

    /** Set after destroy(), so that the response deletes the cookie. */
    public const string DESTROYED = 'destroyed';

    private const string LAST_SEEN_AT = 'last_seen_at';

    private const string USER_ID = 'user_id';

    private const string CSRF_TOKEN = 'csrf_token';

    public function __construct(private ClockInterface $clock)
    {
    }

    public function userId(Request $request): ?int
    {
        $userId = $this->resume($request)?->get(self::USER_ID);

        return is_int($userId) ? $userId : null;
    }

    /**
     * Returns the CSRF token of the current session. It does not start a new session.
     */
    public function csrfToken(Request $request): ?string
    {
        $token = $this->resume($request)?->get(self::CSRF_TOKEN);

        return is_string($token) ? $token : null;
    }

    /**
     * Returns the CSRF token and starts a session of a guest if there is none.
     */
    public function issueCsrfToken(Request $request): string
    {
        return $this->csrfToken($request) ?? $this->replace($request, null);
    }

    /**
     * Binds the session to a user, with a new session ID and a new CSRF token.
     *
     * @return string The new CSRF token
     */
    public function logIn(Request $request, int $userId): string
    {
        return $this->replace($request, $userId);
    }

    public function destroy(Request $request): void
    {
        if (!$request->hasSession()) {
            return;
        }

        $session = $request->session();
        $session->invalidate();
        $session->put(self::DESTROYED, true);
    }

    /**
     * Returns the session if it has data that has not expired.
     */
    private function resume(Request $request): ?Session
    {
        if (!$request->hasSession()) {
            return null;
        }

        $session = $request->session();
        $createdAt = $session->get(self::CREATED_AT);
        $lastSeenAt = $session->get(self::LAST_SEEN_AT);
        $now = $this->clock->now()->getTimestamp();

        if (!is_int($createdAt) || !is_int($lastSeenAt) || SessionLifetime::isExpired($createdAt, $lastSeenAt, $now)) {
            return null;
        }

        $session->put(self::LAST_SEEN_AT, $now);

        return $session;
    }

    private function replace(Request $request, ?int $userId): string
    {
        if (!$request->hasSession()) {
            throw new LogicException('This route needs the session middleware.');
        }

        $session = $request->session();
        $session->flush();
        // A new ID, and the data of the old one is deleted.
        $session->migrate(true);

        $now = $this->clock->now()->getTimestamp();
        $token = bin2hex(random_bytes(32));
        $session->put([self::CREATED_AT => $now, self::LAST_SEEN_AT => $now, self::CSRF_TOKEN => $token]);

        if ($userId !== null) {
            $session->put(self::USER_ID, $userId);
        }

        return $token;
    }
}
