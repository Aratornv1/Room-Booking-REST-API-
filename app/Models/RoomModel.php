<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of the rooms table. The services work with App\Domain\Room\Room.
 *
 * @property int $id
 * @property string $name
 * @property int $capacity
 * @property bool $is_active
 * @property int $price_per_hour_cents
 */
final class RoomModel extends Model
{
    public $timestamps = false;

    protected $table = 'rooms';

    protected $fillable = ['name', 'capacity', 'is_active', 'price_per_hour_cents'];
}
