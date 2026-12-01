<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\BookingModel;
use App\Services\Booking\BookingCompletionInterface;
use DateTimeImmutable;

final class EloquentBookingCompletion implements BookingCompletionInterface
{
    public function completeFinished(DateTimeImmutable $now): int
    {
        return BookingModel::query()
            ->active()
            ->where('ends_at', '<=', PostgresTime::format($now))
            ->update(['completed_at' => PostgresTime::format($now)]);
    }
}
