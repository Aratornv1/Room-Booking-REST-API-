<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Room\Room;
use App\Rules\QueryInteger;
use App\Services\Room\RoomQuery;

final class RoomListRequest extends QueryApiRequest
{
    public function rules(): array
    {
        return [
            'min_capacity' => ['sometimes', new QueryInteger(Room::MIN_CAPACITY, Room::MAX_CAPACITY)],
        ] + self::pageRules();
    }

    public function toData(): RoomQuery
    {
        return new RoomQuery(
            $this->queryInt('min_capacity', Room::MIN_CAPACITY),
            $this->pageNumber(),
            $this->perPage(),
        );
    }
}
