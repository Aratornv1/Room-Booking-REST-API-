<?php

declare(strict_types=1);

namespace App\Logging;

use DateTimeZone;
use Monolog\Formatter\FormatterInterface;
use Monolog\LogRecord;

/**
 * One JSON object per line: time, level, message and then the context.
 */
final class JsonLineFormatter implements FormatterInterface
{
    public function format(LogRecord $record): string
    {
        $entry = [
            'time' => $record->datetime->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'level' => strtolower($record->level->name),
            'message' => $record->message,
        ] + $record->context;
        $line = json_encode(
            $entry,
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );

        return ($line === false ? $record->message : $line) . "\n";
    }

    /**
     * @param array<LogRecord> $records
     */
    public function formatBatch(array $records): string
    {
        return implode('', array_map($this->format(...), $records));
    }
}
