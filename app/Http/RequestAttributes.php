<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\User\User;
use Illuminate\Http\Request;
use LogicException;

/**
 * The values that the middleware stores on a request.
 */
final class RequestAttributes
{
    public const string REQUEST_ID = 'roombook.request_id';

    public const string USER = 'roombook.user';

    public static function requestId(Request $request): ?string
    {
        $requestId = $request->attributes->get(self::REQUEST_ID);

        return is_string($requestId) ? $requestId : null;
    }

    public static function optionalUser(Request $request): ?User
    {
        $user = $request->attributes->get(self::USER);

        return $user instanceof User ? $user : null;
    }

    /**
     * Returns the user of a route that has the Authenticate middleware.
     */
    public static function user(Request $request): User
    {
        return self::optionalUser($request) ?? throw new LogicException('This route needs authentication.');
    }
}
