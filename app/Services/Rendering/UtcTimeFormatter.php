<?php

declare(strict_types=1);

namespace App\Services\Rendering;

use DateTimeImmutable;

final class UtcTimeFormatter
{
    /**
     * The time must already be in UTC.
     */
    public static function format(DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d\TH:i:s\Z');
    }
}
