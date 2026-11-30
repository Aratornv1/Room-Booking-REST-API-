<?php

declare(strict_types=1);

namespace Roombook\Http;

use Roombook\Application\Auth\Exception\InvalidCredentialsException;
use Roombook\Application\Auth\Exception\TooManyLoginAttemptsException;
use Roombook\Application\Exception\TemporarilyUnavailableException;
use Roombook\Domain\Booking\Exception\BookingInPastException;
use Roombook\Domain\Booking\Exception\BookingLimitReachedException;
use Roombook\Domain\Booking\Exception\BookingNotCancellableException;
use Roombook\Domain\Booking\Exception\BookingNotFoundException;
use Roombook\Domain\Booking\Exception\BookingOverlapException;
use Roombook\Domain\Booking\Exception\RoomCapacityExceededException;
use Roombook\Domain\Booking\Exception\RoomDisabledException;
use Roombook\Domain\Exception\DomainException;
use Roombook\Domain\Room\RoomNameTakenException;
use Roombook\Domain\Room\RoomNotFoundException;
use Roombook\Domain\User\EmailTakenException;
use Roombook\Http\Exception\HttpException;
use Roombook\Infrastructure\Logging\LoggerInterface;
use Throwable;

final readonly class ErrorHandler
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function handle(Throwable $exception, string $requestId): Response
    {
        if ($exception instanceof DomainException) {
            $exception = self::toHttpException($exception) ?? $exception;
        }

        if ($exception instanceof HttpException) {
            return Response::error(
                $exception->status,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->details,
                $exception->headers,
            );
        }

        $this->logger->error('Unhandled exception', [
            'request_id' => $requestId,
            'exception' => $exception::class,
            'exception_message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            // Frames without arguments, so that passwords cannot reach the log.
            'trace' => array_map(
                static fn (array $frame): string => sprintf(
                    '%s:%d %s%s%s',
                    $frame['file'] ?? '[internal]',
                    $frame['line'] ?? 0,
                    $frame['class'] ?? '',
                    $frame['type'] ?? '',
                    $frame['function'],
                ),
                $exception->getTrace(),
            ),
        ]);

        return Response::error(500, 'internal_error', 'An unexpected error occurred.');
    }

    /**
     * The only place that maps domain errors to HTTP. An unmapped error is an unexpected one.
     */
    private static function toHttpException(DomainException $exception): ?HttpException
    {
        return match (true) {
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
