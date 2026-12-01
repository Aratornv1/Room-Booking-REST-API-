<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A row of the bookings table. The services work with App\Domain\Booking\Booking.
 *
 * The times have no casts: Laravel would format them without the time zone and the
 * microseconds. Write them with App\Repositories\PostgresTime.
 *
 * @property int $id
 * @property int $room_id
 * @property int $user_id
 * @property string $title
 * @property string $starts_at
 * @property string $ends_at
 * @property string $created_at
 * @property string|null $activated_at
 * @property string|null $cancelled_at
 * @property string|null $completed_at
 * @property string|null $payment_failed_at
 * @property string|null $refunded_at
 * @property int $amount_cents
 * @property string|null $payment_key
 * @property-read RoomModel $room
 * @property-read Collection<int, BookingAttendeeModel> $attendees
 */
final class BookingModel extends Model
{
    public $timestamps = false;

    protected $table = 'bookings';

    /** activated_at is not here: the insert sets it with an SQL expression. */
    protected $fillable = [
        'room_id', 'user_id', 'title', 'starts_at', 'ends_at', 'amount_cents', 'payment_key',
    ];

    /**
     * @return BelongsTo<RoomModel, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(RoomModel::class, 'room_id');
    }

    /**
     * @return HasMany<BookingAttendeeModel, $this>
     */
    public function attendees(): HasMany
    {
        return $this->hasMany(BookingAttendeeModel::class, 'booking_id')->orderBy('email');
    }

    /**
     * Active: paid or free, and neither cancelled nor completed.
     *
     * @param Builder<$this> $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('activated_at')->whereNull('cancelled_at')->whereNull('completed_at');
    }

    /**
     * Holds its time: active or pending.
     *
     * @param Builder<$this> $query
     */
    public function scopeHoldingTime(Builder $query): void
    {
        $query->whereNull('cancelled_at')->whereNull('completed_at')->whereNull('payment_failed_at');
    }

    /**
     * Waits for the result of its payment.
     *
     * @param Builder<$this> $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('activated_at')->whereNull('payment_failed_at');
    }

    /**
     * Cancelled and paid, without a confirmed refund.
     *
     * @param Builder<$this> $query
     */
    public function scopeAwaitingRefund(Builder $query): void
    {
        $query->whereNotNull('cancelled_at')->where('amount_cents', '>', 0)->whereNull('refunded_at');
    }
}
