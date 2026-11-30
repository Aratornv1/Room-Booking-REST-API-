<?php

declare(strict_types=1);

namespace Roombook\Http\Input;

use Roombook\Application\Room\NewRoomData;
use Roombook\Application\Room\RoomChanges;
use Roombook\Application\Room\RoomQuery;
use Roombook\Domain\Room\Room;
use Roombook\Http\Exception\HttpException;

final class RoomInput
{
    private const int DEFAULT_PER_PAGE = 20;
    private const int MAX_PER_PAGE = 100;
    private const int MAX_PAGE = 1_000_000;

    /**
     * Unknown query parameters are ignored.
     *
     * @param array<array-key, mixed> $query
     *
     * @throws HttpException
     */
    public static function query(array $query): RoomQuery
    {
        $fields = new Fields($query, array_map(strval(...), array_keys($query)));

        $result = new RoomQuery(
            $fields->queryInteger('min_capacity', Room::MIN_CAPACITY, Room::MIN_CAPACITY, Room::MAX_CAPACITY),
            $fields->queryInteger('page', 1, 1, self::MAX_PAGE),
            $fields->queryInteger('per_page', self::DEFAULT_PER_PAGE, 1, self::MAX_PER_PAGE),
        );
        $fields->validate();

        return $result;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws HttpException
     */
    public static function create(array $data): NewRoomData
    {
        $fields = new Fields($data, ['name', 'capacity']);

        $name = self::name($fields);
        $capacity = $fields->integer('capacity', Room::MIN_CAPACITY, Room::MAX_CAPACITY);
        $fields->validate();

        return new NewRoomData($name, $capacity);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws HttpException
     */
    public static function changes(array $data): RoomChanges
    {
        if ($data === []) {
            throw new HttpException(422, 'validation_failed', 'Send at least one of: name, capacity, is_active.');
        }

        $fields = new Fields($data, ['name', 'capacity', 'is_active']);

        $changes = new RoomChanges(
            $fields->has('name') ? self::name($fields) : null,
            $fields->has('capacity')
                ? $fields->integer('capacity', Room::MIN_CAPACITY, Room::MAX_CAPACITY)
                : null,
            $fields->has('is_active') ? $fields->boolean('is_active') : null,
        );
        $fields->validate();

        return $changes;
    }

    private static function name(Fields $fields): string
    {
        return $fields->text('name', Room::MAX_NAME_LENGTH);
    }
}
