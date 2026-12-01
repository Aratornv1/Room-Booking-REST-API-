<?php

declare(strict_types=1);

namespace Roombook\Http;

use Roombook\Domain\Booking\Exception\BookingInPastException;
use Roombook\Domain\Booking\Exception\BookingLimitReachedException;
use Roombook\Domain\Booking\Exception\BookingNotCancellableException;
use Roombook\Domain\Booking\Exception\BookingNotFoundException;
use Roombook\Domain\Booking\Exception\BookingOverlapException;
use Roombook\Domain\Booking\Exception\BookingTooFarAheadException;
use Roombook\Domain\Booking\Exception\PaymentDeclinedException;
use Roombook\Domain\Booking\Exception\PaymentTokenRequiredException;
use Roombook\Domain\Booking\Exception\PaymentUnavailableException;
use Roombook\Domain\Booking\Exception\RoomCapacityExceededException;
use Roombook\Domain\Booking\Exception\RoomDisabledException;
use Roombook\Domain\Exception\DomainException;
use Roombook\Domain\Room\RoomNameTakenException;
use Roombook\Domain\Room\RoomNotFoundException;
use Roombook\Domain\User\EmailTakenException;
use Roombook\Http\Exception\HttpException;
use Roombook\Services\Auth\Exception\InvalidCredentialsException;
use Roombook\Services\Auth\Exception\TooManyLoginAttemptsException;
use Roombook\Services\Booking\BookingPolicy;
use Roombook\Services\Exception\TemporarilyUnavailableException;
use Roombook\Services\Validation\ValidationException;

final class ExceptionMapper
{
    /**
     * @return HttpException|null Null for an error without a mapping, which is an unexpected one
     */
    public function map(DomainException $exception): ?HttpException
    {
        return match (true) {
            $exception instanceof ValidationException => new HttpException(
                422,
                'validation_failed',
                $exception->getMessage(),
                $exception->details,
            ),
            $exception instanceof EmailTakenException => new HttpException(
                409,
                'email_taken',
                'The email is already registered.',
            ),
            $exception instanceof InvalidCredentialsException => new HttpException(
                401,
                'invalid_credentials',
                'The email or password is wrong.',
            ),
            $exception instanceof TooManyLoginAttemptsException => new HttpException(
                429,
                'too_many_login_attempts',
                'Too many login attempts. Try again later.',
                headers: ['Retry-After' => (string) $exception->retryAfterSeconds],
            ),
            $exception instanceof RoomNotFoundException => new HttpException(
                404,
                'room_not_found',
                'The room was not found.',
            ),
            $exception instanceof RoomNameTakenException => new HttpException(
                409,
                'room_name_taken',
                'The room name is already used.',
            ),
            $exception instanceof BookingNotFoundException => new HttpException(
                404,
                'booking_not_found',
                'The booking was not found.',
            ),
            $exception instanceof BookingOverlapException => new HttpException(
                409,
                'booking_overlap',
                'The room is already booked for this time.',
            ),
            $exception instanceof BookingLimitReachedException => new HttpException(
                409,
                'booking_limit_reached',
                'You already have 3 future active bookings.',
            ),
            $exception instanceof RoomDisabledException => new HttpException(
                409,
                'room_disabled',
                'The room does not accept bookings.',
            ),
            $exception instanceof BookingNotCancellableException => new HttpException(
                409,
                'booking_not_cancellable',
                'Only an active booking that has not started can be cancelled.',
            ),
            $exception instanceof RoomCapacityExceededException => new HttpException(
                422,
                'room_capacity_exceeded',
                'There are more attendees than the room capacity, including the owner.',
            ),
            $exception instanceof BookingInPastException => new HttpException(
                422,
                'validation_failed',
                'The request data is invalid.',
                ['starts_at' => 'Must be in the future.'],
            ),
            $exception instanceof BookingTooFarAheadException => new HttpException(
                422,
                'validation_failed',
                'The request data is invalid.',
                ['starts_at' => 'Must be at most ' . BookingPolicy::MAX_DAYS_AHEAD . ' days from now.'],
            ),
            $exception instanceof PaymentDeclinedException => new HttpException(
                402,
                'payment_declined',
                'The payment was declined. The time is not booked.',
                ['booking_id' => (string) $exception->bookingId],
            ),
            $exception instanceof PaymentTokenRequiredException => new HttpException(
                422,
                'validation_failed',
                'The request data is invalid.',
                ['payment_token' => 'Is required for a paid room.'],
            ),
            $exception instanceof PaymentUnavailableException => new HttpException(
                503,
                'payment_unavailable',
                'Paid rooms cannot be booked now.',
            ),
            $exception instanceof TemporarilyUnavailableException => new HttpException(
                503,
                'temporarily_unavailable',
                'The server is busy. Try again.',
                headers: ['Retry-After' => '1'],
            ),
            default => null,
        };
    }
}
