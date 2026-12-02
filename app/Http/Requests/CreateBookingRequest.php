<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Booking\Exception\InvalidTimeSlotException;
use App\Domain\Booking\TimeSlot;
use App\Http\RequestAttributes;
use App\Rules\AttendeeList;
use App\Rules\DateTimeWithZone;
use App\Rules\Email;
use App\Rules\IntegerBetween;
use App\Rules\Text;
use App\Services\Booking\NewBookingData;
use App\Support\DateTimeParser;
use Illuminate\Contracts\Validation\Validator;

final class CreateBookingRequest extends JsonApiRequest
{
    private const int MAX_TITLE_LENGTH = 200;

    private const int MAX_TOKEN_LENGTH = 200;

    public function rules(): array
    {
        // The owner is the logged-in user, never a value of the request.
        return [
            'room_id' => [new IntegerBetween(1, PHP_INT_MAX)],
            'title' => [new Text(self::MAX_TITLE_LENGTH)],
            'starts_at' => [new DateTimeWithZone()],
            'ends_at' => [new DateTimeWithZone()],
            'attendees' => [new AttendeeList(RequestAttributes::user($this)->email)],
            'payment_token' => ['sometimes', new Text(self::MAX_TOKEN_LENGTH)],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            try {
                $this->timeSlot();
            } catch (InvalidTimeSlotException $exception) {
                $validator->errors()->add('ends_at', $exception->getMessage());
            }
        }];
    }

    public function toData(): NewBookingData
    {
        $values = $this->fieldValues();
        $attendees = is_array($values['attendees'] ?? null) ? $values['attendees'] : [];

        return new NewBookingData(
            $this->validInt('room_id'),
            trim($this->validString('title')),
            $this->timeSlot() ?? throw self::unvalidated('starts_at'),
            array_values(array_map(
                static fn (mixed $email): string => is_string($email)
                    ? Email::normalize($email)
                    : throw self::unvalidated('attendees'),
                $attendees,
            )),
            array_key_exists('payment_token', $values) ? trim($this->validString('payment_token')) : null,
        );
    }

    /**
     * @return TimeSlot|null Null if a time is missing or invalid, which has its own error
     *
     * @throws InvalidTimeSlotException
     */
    private function timeSlot(): ?TimeSlot
    {
        $values = $this->fieldValues();
        $startsAt = $values['starts_at'] ?? null;
        $endsAt = $values['ends_at'] ?? null;
        $start = is_string($startsAt) ? DateTimeParser::parse($startsAt) : null;
        $end = is_string($endsAt) ? DateTimeParser::parse($endsAt) : null;

        return $start === null || $end === null ? null : new TimeSlot($start, $end);
    }
}
