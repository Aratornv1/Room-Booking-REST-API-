<?php

declare(strict_types=1);

namespace Roombook\Http\Input;

use LogicException;
use Roombook\Application\Booking\BookingQuery;
use Roombook\Application\Booking\NewBookingData;
use Roombook\Domain\Booking\BookingStatus;
use Roombook\Domain\Booking\Exception\InvalidTimeSlotException;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Domain\Room\Room;
use Roombook\Http\Exception\HttpException;

final class BookingInput
{
    private const int MAX_TITLE_LENGTH = 200;
    private const int MAX_EMAIL_LENGTH = 254;

    /** The largest room, minus the seat of the owner. */
    private const int MAX_ATTENDEES = Room::MAX_CAPACITY - 1;

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws HttpException
     */
    public static function create(array $data, string $ownerEmail): NewBookingData
    {
        $fields = new Fields($data, ['room_id', 'title', 'starts_at', 'ends_at', 'attendees']);

        $roomId = $fields->integer('room_id', 1, PHP_INT_MAX);
        $title = $fields->text('title', self::MAX_TITLE_LENGTH);
        $start = $fields->dateTime('starts_at');
        $end = $fields->dateTime('ends_at');
        $attendees = self::attendees($fields, $data['attendees'] ?? null, $ownerEmail);
        $slot = null;

        if ($start !== null && $end !== null) {
            try {
                $slot = new TimeSlot($start, $end);
            } catch (InvalidTimeSlotException $exception) {
                $fields->error('ends_at', $exception->getMessage());
            }
        }

        $fields->validate();
        // Without errors both times exist and form a slot.
        $slot ??= throw new LogicException('The time slot is missing.');

        return new NewBookingData($roomId, $title, $slot, $attendees);
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @throws HttpException
     */
    public static function query(array $query): BookingQuery
    {
        $fields = new Fields($query, array_map(strval(...), array_keys($query)));
        $status = null;

        if ($fields->has('status')) {
            $value = $query['status'];
            $status = is_string($value) ? BookingStatus::tryFrom($value) : null;

            if ($status === null) {
                $fields->error('status', 'Must be active, cancelled or completed.');
            }
        }

        $result = new BookingQuery($status, $fields->page(), $fields->perPage());
        $fields->validate();

        return $result;
    }

    /**
     * @return list<string>
     */
    private static function attendees(Fields $fields, mixed $value, string $ownerEmail): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > self::MAX_ATTENDEES) {
            $fields->error('attendees', 'Must be a list of at most ' . self::MAX_ATTENDEES . ' emails.');

            return [];
        }

        $emails = [];

        foreach ($value as $item) {
            $email = is_string($item) ? strtolower(trim($item)) : '';

            if (strlen($email) > self::MAX_EMAIL_LENGTH || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $fields->error('attendees', 'Every attendee must be a valid email address.');
            } elseif ($email === $ownerEmail) {
                $fields->error('attendees', 'Do not add yourself. The owner already counts as an attendee.');
            } elseif (in_array($email, $emails, true)) {
                $fields->error('attendees', 'An email is repeated.');
            } else {
                $emails[] = $email;
            }
        }

        return $emails;
    }
}
