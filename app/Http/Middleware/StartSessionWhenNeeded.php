<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Session\ApiSession;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The session middleware of Laravel with three differences:
 *
 * - A session starts only for a request with a cookie of this application, or with the
 *   parameter "create". So other requests cannot fill the disk with session files.
 * - Requests of one session always run one after another. Without that, a slow request
 *   could save the old data again after a logout.
 * - Only a session with the data of the API is saved and gets a cookie.
 *
 * It must run after EncryptCookies, which empties every cookie that it cannot decrypt.
 */
final class StartSessionWhenNeeded extends StartSession
{
    /** The route may start a new session. */
    public const string CREATE = 'create';

    /**
     * @param \Illuminate\Http\Request $request
     * @param Closure(Request): Response $next
     */
    public function handle($request, Closure $next, ?string $mode = null): mixed
    {
        // The object reads the ID from the cookie. It does not touch the storage yet.
        $session = $this->getSession($request);
        $hasCookie = is_string($request->cookies->get($session->getName()));

        if ($mode !== self::CREATE && !$hasCookie) {
            return $next($request);
        }

        return $this->handleRequestWhileBlocking($request, $session, $next);
    }

    protected function addCookieToResponse(Response $response, Session $session): void
    {
        if ($session->has(ApiSession::CREATED_AT)) {
            parent::addCookieToResponse($response, $session);
        } elseif ($session->has(ApiSession::DESTROYED)) {
            $response->headers->setCookie(new Cookie($session->getName(), '', 1, '/', null, true, true));
        }
    }

    /**
     * @param \Illuminate\Http\Request $request
     */
    protected function saveSession($request): void
    {
        if ($request->session()->has(ApiSession::CREATED_AT)) {
            parent::saveSession($request);
        }
    }

    /**
     * An API has no previous page to go back to.
     *
     * @param \Illuminate\Contracts\Session\Session $session
     */
    protected function storeCurrentUrl(Request $request, $session): void
    {
    }
}
