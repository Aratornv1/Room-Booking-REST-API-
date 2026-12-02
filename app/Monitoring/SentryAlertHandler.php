<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Exceptions\UnhandledExceptionLogger;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Sentry\Severity;
use Sentry\State\Scope;

use function Sentry\captureMessage;
use function Sentry\withScope;

/**
 * Sends the errors that are not exceptions to Sentry, such as a payment without an answer.
 * Without a DSN nothing is sent.
 */
final class SentryAlertHandler extends AbstractProcessingHandler
{
    private const array TAGS = ['request_id', 'booking_id'];

    public function __construct()
    {
        parent::__construct(Level::Error);
    }

    protected function write(LogRecord $record): void
    {
        // The exception handler already sends the exception itself.
        if ($record->message === UnhandledExceptionLogger::MESSAGE) {
            return;
        }

        withScope(static function (Scope $scope) use ($record): void {
            foreach (self::TAGS as $tag) {
                $value = $record->context[$tag] ?? null;

                if (is_int($value) || is_string($value)) {
                    $scope->setTag($tag, (string) $value);
                }
            }

            captureMessage($record->message, Severity::error());
        });
    }
}
