<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use Roombook\Domain\Room\Room;
use Roombook\Services\Room\RoomQuery;

final class RoomQueryValidator
{
    /**
     * @param array<array-key, mixed> $query
     *
     * @throws ValidationException
     */
    public function validate(array $query): RoomQuery
    {
        $fields = FieldReader::forQuery($query);

        $result = new RoomQuery(
            $fields->optionalQueryInteger('min_capacity', Room::MIN_CAPACITY, Room::MIN_CAPACITY, Room::MAX_CAPACITY),
            $fields->pageNumber(),
            $fields->perPage(),
        );
        $fields->throwIfInvalid();

        return $result;
    }
}
