<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use Roombook\Domain\Room\Room;
use Roombook\Services\Room\RoomChanges;

final class RoomChangesValidator
{
    /**
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationException
     */
    public function validate(array $data): RoomChanges
    {
        if ($data === []) {
            throw new ValidationException(message: 'Send at least one of: name, capacity, is_active.');
        }

        $fields = new FieldReader($data, ['name', 'capacity', 'is_active']);

        $changes = new RoomChanges(
            $fields->has('name') ? $fields->text('name', Room::MAX_NAME_LENGTH) : null,
            $fields->has('capacity')
                ? $fields->integer('capacity', Room::MIN_CAPACITY, Room::MAX_CAPACITY)
                : null,
            $fields->has('is_active') ? $fields->boolean('is_active') : null,
        );
        $fields->validate();

        return $changes;
    }
}
