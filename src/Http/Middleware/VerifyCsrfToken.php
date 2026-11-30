<?php

declare(strict_types=1);

namespace Roombook\Http\Middleware;

use Closure;
use Roombook\Application\Session\SessionInterface;
use Roombook\Http\Exception\HttpException;
use Roombook\Http\Request;
use Roombook\Http\Response;

/**
 * Add this middleware to every route that changes data.
 */
final readonly class VerifyCsrfToken
{
    public const string HEADER = 'X-CSRF-Token';

    public function __construct(private SessionInterface $session)
    {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function __invoke(Request $request, Closure $next): Response
    {
        $expected = $this->session->csrfToken();
        $given = $request->header(self::HEADER);

        if ($expected === null || $given === null || !hash_equals($expected, $given)) {
            throw new HttpException(403, 'csrf_token_invalid', 'The CSRF token is missing or invalid.');
        }

        return $next($request);
    }
}
