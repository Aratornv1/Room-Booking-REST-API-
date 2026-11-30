<?php

declare(strict_types=1);

namespace Roombook\Services\Schedule;

use DateTimeImmutable;

final readonly class ScheduleEntry
{
    public function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public int $ownerId,
        public string $ownerName,
        public string $title,
    ) {
    }
}
