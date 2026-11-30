<?php

declare(strict_types=1);

namespace Roombook\Services\Statistics;

use Roombook\Domain\Time\TimeRange;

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
