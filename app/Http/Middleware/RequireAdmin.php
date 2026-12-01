<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\User\Role;
use App\Exceptions\ApiException;
use App\Http\RequestAttributes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Must run after the Authenticate middleware.
 */
final class RequireAdmin
{
    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (RequestAttributes::optionalUser($request)?->role !== Role::Admin) {
            throw new ApiException(403, 'forbidden', 'You do not have permission for this action.');
        }

        return $next($request);
    }
}
