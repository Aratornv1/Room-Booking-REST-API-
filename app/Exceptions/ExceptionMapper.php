<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Domain\Booking\Exception\BookingInPastException;
use App\Domain\Booking\Exception\BookingLimitReachedException;
use App\Domain\Booking\Exception\BookingNotCancellableException;
use App\Domain\Booking\Exception\BookingNotFoundException;
use App\Domain\Booking\Exception\BookingOverlapException;
use App\Domain\Booking\Exception\BookingTooFarAheadException;
use App\Domain\Booking\Exception\PaymentDeclinedException;
use App\Domain\Booking\Exception\PaymentTokenRequiredException;
use App\Domain\Booking\Exception\PaymentUnavailableException;
use App\Domain\Booking\Exception\RoomCapacityExceededException;
use App\Domain\Booking\Exception\RoomDisabledException;
use App\Domain\Exception\DomainException;
use App\Domain\Room\RoomNameTakenException;
use App\Domain\Room\RoomNotFoundException;
use App\Domain\User\EmailTakenException;
use App\Services\Auth\Exception\InvalidCredentialsException;
use App\Services\Auth\Exception\TooManyLoginAttemptsException;
use App\Services\Booking\BookingPolicy;
use App\Services\Exception\TemporarilyUnavailableException;

final class ExceptionMapper
{
    /**
     * @return ApiException|null Null for an error without a mapping, which is an unexpected one
     */
    public function map(DomainException $exception): ?ApiException
    {
        return match (true) {
            $exception instanceof ValidationException => new ApiException(
                422,
                'validation_failed',
                $exception->getMessage(),
                $exception->details,
            ),
            $exception instanceof EmailTakenException => new ApiException(
                409,
                'email_taken',
                'The email is already registered.',
            ),
            $exception instanceof InvalidCredentialsException => new ApiException(
                401,
                'invalid_credentials',
                'The email or password is wrong.',
            ),
            $exception instanceof TooManyLoginAttemptsException => new ApiException(
                429,
                'too_many_login_attempts',
                'Too many login attempts. Try again later.',
                headers: ['Retry-After' => (string) $exception->retryAfterSeconds],
            ),
            $exception instanceof RoomNotFoundException => new ApiException(
                404,
                'room_not_found',
                'The room was not found.',
            ),
            $exception instanceof RoomNameTakenException => new ApiException(
                409,
                'room_name_taken',
                'The room name is already used.',
            ),
            $exception instanceof BookingNotFoundException => new ApiException(
                404,
                'booking_not_found',
                'The booking was not found.',
            ),
            $exception instanceof BookingOverlapException => new ApiException(
                409,
                'booking_overlap',
                'The room is already booked for this time.',
            ),
            $exception instanceof BookingLimitReachedException => new ApiException(
                409,
                'booking_limit_reached',
                'You already have 3 future active bookings.',
            ),
            $exception instanceof RoomDisabledException => new ApiException(
                409,
                'room_disabled',
                'The room does not accept bookings.',
            ),
            $exception instanceof BookingNotCancellableException => new ApiException(
                409,
                'booking_not_cancellable',
                'Only an active booking that has not started can be cancelled.',
            ),
            $exception instanceof RoomCapacityExceededException => new ApiException(
                422,
                'room_capacity_exceeded',
                'There are more attendees than the room capacity, including the owner.',
            ),
            $exception instanceof BookingInPastException => new ApiException(
                422,
                'validation_failed',
                'The request data is invalid.',
                ['starts_at' => 'Must be in the future.'],
            ),
            $exception instanceof BookingTooFarAheadException => new ApiException(
                422,
                'validation_failed',
                'The request data is invalid.',
                ['starts_at' => 'Must be at most ' . BookingPolicy::MAX_DAYS_AHEAD . ' days from now.'],
            ),
            $exception instanceof PaymentDeclinedException => new ApiException(
                402,
                'payment_declined',
                'The payment was declined. The time is not booked.',
                ['booking_id' => (string) $exception->bookingId],
            ),
            $exception instanceof PaymentTokenRequiredException => new ApiException(
                422,
                'validation_failed',
                'The request data is invalid.',
                ['payment_token' => 'Is required for a paid room.'],
            ),
            $exception instanceof PaymentUnavailableException => new ApiException(
                503,
                'payment_unavailable',
                'Paid rooms cannot be booked now.',
            ),
            $exception instanceof TemporarilyUnavailableException => new ApiException(
                503,
                'temporarily_unavailable',
                'The server is busy. Try again.',
                headers: ['Retry-After' => '1'],
            ),
            default => null,
        };
    }
}
