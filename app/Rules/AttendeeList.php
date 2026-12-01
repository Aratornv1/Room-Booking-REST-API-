<?php

declare(strict_types=1);

namespace App\Rules;

use App\Domain\Room\Room;

/**
 * The emails of the guests. The owner is not a part of the list.
 */
final class AttendeeList extends FieldRule
{
    /** The largest room, minus the seat of the owner. */
    private const int MAX_ATTENDEES = Room::MAX_CAPACITY - 1;

    public function __construct(private readonly string $ownerEmail)
    {
    }

    protected function error(mixed $value): ?string
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > self::MAX_ATTENDEES) {
            return 'Must be a list of at most ' . self::MAX_ATTENDEES . ' emails.';
        }

        $emails = [];

        foreach ($value as $item) {
            $email = is_string($item) ? Email::normalize($item) : '';

            if (!Email::isValid($email)) {
                return 'Every attendee must be a valid email address.';
            }

            if ($email === $this->ownerEmail) {
                return 'Do not add yourself. The owner already counts as an attendee.';
            }

            if (isset($emails[$email])) {
                return 'An email is repeated.';
            }

            $emails[$email] = true;
        }

        return null;
    }
}
