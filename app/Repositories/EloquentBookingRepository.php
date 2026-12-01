<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingRepositoryInterface;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\Exception\BookingLimitReachedException;
use App\Domain\Booking\Exception\BookingOverlapException;
use App\Domain\Booking\TimeSlot;
use App\Models\BookingAttendeeModel;
use App\Models\BookingModel;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class EloquentBookingRepository implements BookingRepositoryInterface
{
    private const string EXCLUSION_VIOLATION = '23P01';

    private const string CHECK_VIOLATION = '23514';

    public function countFutureActive(int $userId, DateTimeImmutable $now): int
    {
        return BookingModel::query()
            ->holdingTime()
            ->where('user_id', $userId)
            ->where('starts_at', '>', PostgresTime::format($now))
            ->count();
    }

    public function create(
        int $roomId,
        int $ownerId,
        string $title,
        TimeSlot $slot,
        array $attendees,
        int $amountCents = 0,
        ?string $paymentKey = null,
    ): int {
        $booking = new BookingModel([
            'room_id' => $roomId,
            'user_id' => $ownerId,
            'title' => $title,
            'starts_at' => PostgresTime::format($slot->start),
            'ends_at' => PostgresTime::format($slot->end),
            'amount_cents' => $amountCents,
            'payment_key' => $paymentKey,
        ]);
        // The database sets the time of activation. A booking with an amount has none yet.
        $booking->setAttribute('activated_at', DB::raw($amountCents === 0 ? 'now()' : 'NULL'));

        try {
            $booking->save();
        } catch (QueryException $exception) {
            $isOverlap = $exception->getCode() === self::EXCLUSION_VIOLATION
                && str_contains($exception->getMessage(), 'bookings_no_overlap');

            if ($isOverlap) {
                throw new BookingOverlapException('The room is already booked.', previous: $exception);
            }

            // The application checks the limit first, so this is only a safety net.
            $isOverLimit = $exception->getCode() === self::CHECK_VIOLATION
                && str_contains($exception->getMessage(), 'bookings_future_limit');

            if ($isOverLimit) {
                throw new BookingLimitReachedException(
                    'The limit of future active bookings is reached.',
                    previous: $exception,
                );
            }

            throw $exception;
        }

        foreach ($attendees as $email) {
            BookingAttendeeModel::query()->insert(['booking_id' => $booking->id, 'email' => $email]);
        }

        return $booking->id;
    }

    public function findById(int $id): ?Booking
    {
        $model = BookingModel::query()->with(['room', 'attendees'])->find($id);

        return $model === null ? null : self::toBooking($model);
    }

    public function findPage(?int $ownerId, ?BookingStatus $status, int $limit, int $offset): array
    {
        $models = self::matching($ownerId, $status)
            ->with(['room', 'attendees'])
            ->orderByDesc('starts_at')
            ->orderBy('id')
            ->limit($limit)
            ->offset($offset)
            ->get();

        return array_values($models->map(self::toBooking(...))->all());
    }

    public function countMatching(?int $ownerId, ?BookingStatus $status): int
    {
        return self::matching($ownerId, $status)->count();
    }

    public function cancel(int $id, int $cancelledBy, DateTimeImmutable $now): bool
    {
        // One conditional update, so only one of two simultaneous cancellations succeeds.
        return BookingModel::query()
            ->active()
            ->whereKey($id)
            ->where('starts_at', '>', PostgresTime::format($now))
            ->update(['cancelled_at' => PostgresTime::format($now), 'cancelled_by' => $cancelledBy]) === 1;
    }

    /**
     * @return Builder<BookingModel>
     */
    private static function matching(?int $ownerId, ?BookingStatus $status): Builder
    {
        $query = BookingModel::query();

        if ($ownerId !== null) {
            $query->where('user_id', $ownerId);
        }

        match ($status) {
            null => null,
            BookingStatus::Pending => $query->pending(),
            BookingStatus::Active => $query->active(),
            BookingStatus::Cancelled => $query->whereNotNull('cancelled_at'),
            BookingStatus::Completed => $query->whereNotNull('completed_at'),
            BookingStatus::PaymentFailed => $query->whereNotNull('payment_failed_at'),
        };

        return $query;
    }

    private static function toBooking(BookingModel $model): Booking
    {
        return new Booking(
            $model->id,
            $model->room_id,
            $model->room->name,
            $model->user_id,
            $model->title,
            new TimeSlot(PostgresTime::parse($model->starts_at), PostgresTime::parse($model->ends_at)),
            PostgresTime::parseOptional($model->activated_at),
            PostgresTime::parseOptional($model->cancelled_at),
            PostgresTime::parseOptional($model->completed_at),
            array_values($model->attendees->map(
                static fn (BookingAttendeeModel $attendee): string => $attendee->email,
            )->all()),
            $model->amount_cents,
            $model->payment_key,
            PostgresTime::parseOptional($model->payment_failed_at),
            PostgresTime::parseOptional($model->refunded_at),
        );
    }
}
