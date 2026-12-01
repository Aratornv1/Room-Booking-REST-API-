<?php

declare(strict_types=1);

namespace App\Monitoring;

use PDOException;
use Sentry\Event;
use Sentry\ExceptionDataBag;

/**
 * The last step before an event leaves the server. It keeps only the data that is known to be
 * safe, so a new feature of the Sentry package cannot add private data without a change here.
 */
final class SentryEventScrubber
{
    /** The request ID connects an event with the entries in the local log. */
    private const array ALLOWED_TAGS = ['request_id', 'booking_id', 'artisan_command'];

    public static function scrub(Event $event): Event
    {
        $event->setRequest([]);
        $event->setUser(null);
        $event->setBreadcrumb([]);
        $event->setExtra([]);
        $event->setModules([]);
        $event->setTags(array_intersect_key($event->getTags(), array_flip(self::ALLOWED_TAGS)));

        foreach (array_keys($event->getContexts()) as $name) {
            if ($name !== 'trace') {
                $event->setContext($name, []);
            }
        }

        $message = $event->getMessage();

        if ($message !== null) {
            $event->setMessage(self::redact($message));
        }

        foreach ($event->getExceptions() as $exception) {
            self::scrubException($exception);
        }

        return $event;
    }

    private static function scrubException(ExceptionDataBag $exception): void
    {
        $value = $exception->getValue();

        // The message of a database error can have the SQL and the values of a row, such as
        // an email or a password hash. Only the error code is sent. The local log has more.
        $exception->setValue(is_a($exception->getType(), PDOException::class, true)
            ? self::databaseSummary($value)
            : self::redact($value));

        foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
            $frame->setVars([]);
        }
    }

    private static function databaseSummary(string $message): string
    {
        return preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $message, $matches) === 1
            ? 'Database error (SQLSTATE ' . $matches[1] . ')'
            : 'Database error';
    }

    private static function redact(string $message): string
    {
        $patterns = [
            '/[^\s@"\'<>()]+@[^\s@"\'<>()]+/' => '[email]',
            '/\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}/' => '[hash]',
            '/\b[a-f0-9]{32,}\b/i' => '[token]',
        ];

        return preg_replace(array_keys($patterns), array_values($patterns), $message) ?? '[removed]';
    }
}
