<?php

declare(strict_types=1);

namespace Roombook\Http\Middleware;

use Closure;
use Roombook\Domain\User\Role;
use Roombook\Http\Exception\HttpException;
use Roombook\Http\Request;
use Roombook\Http\Response;

/**
 * Must run after the Authenticate middleware.
 */
final readonly class RequireRole
{
    public function __construct(private Role $role)
    {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function __invoke(Request $request, Closure $next): Response
    {
        if ($request->user?->role !== $this->role) {
            throw new HttpException(403, 'forbidden', 'You do not have permission for this action.');
        }

        return $next($request);
    }
}
