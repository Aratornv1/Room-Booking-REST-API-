<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Http\Session\ApiSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Add this middleware to every route that changes data.
 *
 * The CSRF middleware of Laravel is not used: it accepts a request without a token if the
 * browser says that it comes from the same origin.
 */
final readonly class VerifyCsrfToken
{
    public const string HEADER = 'X-CSRF-Token';

    public function __construct(private ApiSession $session)
    {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = $this->session->csrfToken($request);
        $given = $request->headers->get(self::HEADER);

        if ($expected === null || $given === null || !hash_equals($expected, $given)) {
            throw new ApiException(403, 'csrf_token_invalid', 'The CSRF token is missing or invalid.');
        }

        return $next($request);
    }
}
