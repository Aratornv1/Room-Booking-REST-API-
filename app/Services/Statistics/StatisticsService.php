<?php

declare(strict_types=1);

namespace App\Services\Statistics;

use App\Domain\Time\TimeRange;

final readonly class StatisticsService
{
    public function __construct(private StatisticsReaderInterface $reader)
    {
    }

    /**
     * @return list<RoomStatistics>
     */
    public function roomStatistics(TimeRange $period): array
    {
        return $this->reader->roomStatistics($period);
    }
}
