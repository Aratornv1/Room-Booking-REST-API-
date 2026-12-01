<?php

declare(strict_types=1);

use App\Exceptions\ApiExceptionHandling;
use App\Http\Middleware\FinishApiResponse;
use App\Http\Middleware\RejectTrailingSlash;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\TrustProxies;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // The routes name their full paths, because /schedule is outside /api.
        api: __DIR__ . '/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__ . '/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The last call comes first: FinishApiResponse wraps every other step.
        $middleware->prepend(RejectTrailingSlash::class);
        $middleware->prepend(FinishApiResponse::class);
        $middleware->remove([
            // The API takes exactly the values that a client sends: spaces can be a part
            // of a password, and an empty string is not the same as null.
            TrimStrings::class,
            ConvertEmptyStringsToNull::class,
            // No other origin may call the API.
            HandleCors::class,
            // ClientAddressResolver reads the forwarding headers.
            TrustProxies::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sentry comes first: the next callback stops the ones after it.
        Integration::handles($exceptions);
        ApiExceptionHandling::register($exceptions);
    })
    ->create();
