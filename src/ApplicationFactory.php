<?php

declare(strict_types=1);

namespace Roombook;

use Roombook\Http\Application;
use Roombook\Http\ErrorHandler;
use Roombook\Http\Router;
use Roombook\Infrastructure\Logging\ErrorLogLogger;

/**
 * Builds the application. All objects are wired here.
 */
final class ApplicationFactory
{
    public static function create(): Application
    {
        $router = new Router();

        // Routes are registered here as the endpoints are implemented.

        return new Application($router, new ErrorHandler(new ErrorLogLogger()));
    }
}
