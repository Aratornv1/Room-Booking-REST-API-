<?php

declare(strict_types=1);

namespace Roombook\Application\Session;

interface SessionInterface
{
    /**
     * Returns the ID of the logged-in user. It does not start a new session.
     */
    public function userId(): ?int;

    /**
     * Returns the CSRF token of the current session. It does not start a new session.
     */
    public function csrfToken(): ?string;

    /**
     * Returns the CSRF token and starts a session if there is none.
     */
    public function issueCsrfToken(): string;

    /**
     * Binds the session to a user, with a new session ID and a new CSRF token.
     *
     * @return string The new CSRF token
     */
    public function logIn(int $userId): string;

    public function destroy(): void;
}
