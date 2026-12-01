<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Domain\Exception\DomainException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Configuration\Exceptions;
use Throwable;

/**
 * Decides which errors are logged and how every error looks in a response.
 */
final class ApiExceptionHandling
{
    public static function register(Exceptions $exceptions): void
    {
        // Expected refusals such as a taken time are answers, not errors of the application.
        $exceptions->dontReport(ApiException::class);
        // A request that waited too long for its session gets 503, as for a busy database.
        $exceptions->dontReport(LockTimeoutException::class);
        $exceptions->dontReportWhen(
            static fn (Throwable $exception): bool => $exception instanceof DomainException
                && (new ExceptionMapper())->map($exception) !== null,
        );
        // stop() keeps the default log entry of Laravel away: it has the arguments of the
        // SQL query and of the stack frames.
        $exceptions->report(static function (Throwable $exception): void {
            app(UnhandledExceptionLogger::class)->log($exception);
        })->stop();
        $exceptions->render(
            static fn (Throwable $exception) => app(ApiExceptionRenderer::class)->render($exception),
        );
    }
}
