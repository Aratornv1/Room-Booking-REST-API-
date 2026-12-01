<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Room\Room;
use App\Rules\IntegerBetween;
use App\Rules\Text;
use App\Services\Room\NewRoomData;

final class CreateRoomRequest extends JsonApiRequest
{
    public function rules(): array
    {
        return [
            'name' => [new Text(Room::MAX_NAME_LENGTH)],
            'capacity' => [new IntegerBetween(Room::MIN_CAPACITY, Room::MAX_CAPACITY)],
            'price_per_hour_cents' => ['sometimes', new IntegerBetween(0, Room::MAX_PRICE_PER_HOUR_CENTS)],
        ];
    }

    public function toData(): NewRoomData
    {
        return new NewRoomData(
            trim($this->validString('name')),
            $this->validInt('capacity'),
            array_key_exists('price_per_hour_cents', $this->fieldValues())
                ? $this->validInt('price_per_hour_cents')
                : 0,
        );
    }
}
