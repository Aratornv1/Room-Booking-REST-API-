<?php

declare(strict_types=1);

namespace App\Services\Rendering;

use DateTimeZone;
use App\Domain\Time\TimeRange;
use App\Services\Availability\Availability;

final class AvailabilityPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Availability $availability, string $date, DateTimeZone $timeZone): array
    {
        return [
            'room_id' => $availability->room->id,
            'date' => $date,
            'timezone' => $timeZone->getName(),
            'is_active' => $availability->room->isActive,
            'free_slots' => array_map(
                static fn (TimeRange $slot): array => [
                    'starts_at' => UtcTimeFormatter::format($slot->start),
                    'ends_at' => UtcTimeFormatter::format($slot->end),
                ],
                $availability->freeSlots,
            ),
        ];
    }
}
