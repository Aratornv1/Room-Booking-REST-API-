<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use Roombook\Domain\Room\Room;

final class AttendeeListValidator
{
    /** The largest room, minus the seat of the owner. */
    private const int MAX_ATTENDEES = Room::MAX_CAPACITY - 1;

    /**
     * @return list<string>
     */
    public function readEmails(FieldReader $fields, mixed $value, string $ownerEmail): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > self::MAX_ATTENDEES) {
            $fields->addError('attendees', 'Must be a list of at most ' . self::MAX_ATTENDEES . ' emails.');

            return [];
        }

        $emails = [];

        foreach ($value as $item) {
            $email = is_string($item) ? strtolower(trim($item)) : '';

            if (
                strlen($email) > CredentialReader::MAX_EMAIL_LENGTH
                || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            ) {
                $fields->addError('attendees', 'Every attendee must be a valid email address.');
            } elseif ($email === $ownerEmail) {
                $fields->addError('attendees', 'Do not add yourself. The owner already counts as an attendee.');
            } elseif (in_array($email, $emails, true)) {
                $fields->addError('attendees', 'An email is repeated.');
            } else {
                $emails[] = $email;
            }
        }

        return $emails;
    }
}
