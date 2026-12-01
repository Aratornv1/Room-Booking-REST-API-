<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering;

use Roombook\Domain\Room\Room;

final class RoomPresenter
{
    /**
     * @return array{id: int, name: string, capacity: int, is_active: bool, price_per_hour_cents: int}
     */
    public function present(Room $room): array
    {
        return [
            'id' => $room->id,
            'name' => $room->name,
            'capacity' => $room->capacity,
            'is_active' => $room->isActive,
            'price_per_hour_cents' => $room->pricePerHourCents,
        ];
    }
}
