<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use LogicException;
use Roombook\Domain\Booking\Exception\InvalidTimeSlotException;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Services\Booking\NewBookingData;

final readonly class CreateBookingValidator
{
    private const int MAX_TITLE_LENGTH = 200;
    private const int MAX_TOKEN_LENGTH = 200;

    public function __construct(private AttendeeListValidator $attendeeList)
    {
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationException
     */
    public function validate(array $data, string $ownerEmail): NewBookingData
    {
        $fields = new FieldReader(
            $data,
            ['room_id', 'title', 'starts_at', 'ends_at', 'attendees', 'payment_token'],
        );

        $roomId = $fields->requiredInteger('room_id', 1, PHP_INT_MAX);
        $title = $fields->requiredText('title', self::MAX_TITLE_LENGTH);
        $start = $fields->requiredDateTime('starts_at');
        $end = $fields->requiredDateTime('ends_at');
        $attendees = $this->attendeeList->readEmails($fields, $data['attendees'] ?? null, $ownerEmail);
        $paymentToken = $fields->has('payment_token')
            ? $fields->requiredText('payment_token', self::MAX_TOKEN_LENGTH)
            : null;
        $slot = null;

        if ($start !== null && $end !== null) {
            try {
                $slot = new TimeSlot($start, $end);
            } catch (InvalidTimeSlotException $exception) {
                $fields->addError('ends_at', $exception->getMessage());
            }
        }

        $fields->throwIfInvalid();
        // Without errors both times exist and form a slot.
        $slot ??= throw new LogicException('The time slot is missing.');

        return new NewBookingData($roomId, $title, $slot, $attendees, $paymentToken);
    }
}
