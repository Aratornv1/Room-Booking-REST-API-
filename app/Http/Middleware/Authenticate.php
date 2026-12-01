<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\User\UserRepositoryInterface;
use App\Exceptions\ApiException;
use App\Http\RequestAttributes;
use App\Http\Session\ApiSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class Authenticate
{
    public function __construct(
        private ApiSession $session,
        private UserRepositoryInterface $users,
    ) {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $this->session->userId($request);

        if ($userId !== null) {
            // The user is loaded on each request, so that role changes apply at once.
            $user = $this->users->findById($userId);

            if ($user !== null) {
                $request->attributes->set(RequestAttributes::USER, $user);

                return $next($request);
            }

            $this->session->destroy($request);
        }

        throw new ApiException(401, 'unauthenticated', 'Authentication is required.');
    }
}
