<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use Roombook\Domain\Room\Room;
use Roombook\Services\Room\NewRoomData;

final class CreateRoomValidator
{
    /**
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationException
     */
    public function validate(array $data): NewRoomData
    {
        $fields = new FieldReader($data, ['name', 'capacity', 'price_per_hour_cents']);

        $name = $fields->requiredText('name', Room::MAX_NAME_LENGTH);
        $capacity = $fields->requiredInteger('capacity', Room::MIN_CAPACITY, Room::MAX_CAPACITY);
        $price = $fields->has('price_per_hour_cents')
            ? $fields->requiredInteger('price_per_hour_cents', 0, Room::MAX_PRICE_PER_HOUR_CENTS)
            : 0;
        $fields->throwIfInvalid();

        return new NewRoomData($name, $capacity, $price);
    }
}
