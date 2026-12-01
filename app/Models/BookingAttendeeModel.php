<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A guest of a booking. The table has no ID column, so rows are only inserted and read.
 *
 * @property int $booking_id
 * @property string $email
 */
final class BookingAttendeeModel extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'booking_attendees';

    protected $primaryKey = 'booking_id';

    protected $fillable = ['booking_id', 'email'];
}
