<?php

declare(strict_types=1);

namespace Roombook\Http;

use LogicException;
use Roombook\Domain\User\User;

final class AuthenticatedUser
{
    /**
     * Returns the user of a route that has the Authenticate middleware.
     */
    public static function fromRequest(Request $request): User
    {
        return $request->user ?? throw new LogicException('This route needs authentication.');
    }
}
