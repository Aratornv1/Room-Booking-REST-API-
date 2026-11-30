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
        $fields = new FieldReader($data, ['name', 'capacity']);

        $name = $fields->text('name', Room::MAX_NAME_LENGTH);
        $capacity = $fields->integer('capacity', Room::MIN_CAPACITY, Room::MAX_CAPACITY);
        $fields->validate();

        return new NewRoomData($name, $capacity);
    }
}
