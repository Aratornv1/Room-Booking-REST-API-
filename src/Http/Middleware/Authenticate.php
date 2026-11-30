<?php

declare(strict_types=1);

namespace Roombook\Http\Middleware;

use Closure;
use Roombook\Application\Session\SessionInterface;
use Roombook\Domain\User\UserRepositoryInterface;
use Roombook\Http\Exception\HttpException;
use Roombook\Http\Request;
use Roombook\Http\RequestContext;
use Roombook\Http\Response;

final readonly class Authenticate
{
    public function __construct(
        private SessionInterface $session,
        private UserRepositoryInterface $users,
        private RequestContext $context,
    ) {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function __invoke(Request $request, Closure $next): Response
    {
        $userId = $this->session->userId();

        if ($userId !== null) {
            // The user is loaded on each request, so that role changes apply at once.
            $user = $this->users->findById($userId);

            if ($user !== null) {
                $this->context->userId = $user->id;

                return $next($request->withUser($user));
            }

            $this->session->destroy();
        }

        throw new HttpException(401, 'unauthenticated', 'Authentication is required.');
    }
}
