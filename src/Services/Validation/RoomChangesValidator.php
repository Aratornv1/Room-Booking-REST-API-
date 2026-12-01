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
            throw new ValidationException(
                message: 'Send at least one of: name, capacity, is_active, price_per_hour_cents.',
            );
        }

        $fields = new FieldReader($data, ['name', 'capacity', 'is_active', 'price_per_hour_cents']);

        $changes = new RoomChanges(
            $fields->has('name') ? $fields->requiredText('name', Room::MAX_NAME_LENGTH) : null,
            $fields->has('capacity')
                ? $fields->requiredInteger('capacity', Room::MIN_CAPACITY, Room::MAX_CAPACITY)
                : null,
            $fields->has('is_active') ? $fields->requiredBoolean('is_active') : null,
            $fields->has('price_per_hour_cents')
                ? $fields->requiredInteger('price_per_hour_cents', 0, Room::MAX_PRICE_PER_HOUR_CENTS)
                : null,
        );
        $fields->throwIfInvalid();

        return $changes;
    }
}
