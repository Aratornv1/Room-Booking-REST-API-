<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\BookingModel;
use App\Services\Payment\PaymentStoreInterface;
use App\Services\Payment\UnsettledPayment;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

final class EloquentPaymentStore implements PaymentStoreInterface
{
    public function activate(int $bookingId, DateTimeImmutable $now): bool
    {
        return BookingModel::query()->pending()->whereKey($bookingId)
            ->update(['activated_at' => PostgresTime::format($now)]) === 1;
    }

    public function markFailed(int $bookingId, DateTimeImmutable $now): bool
    {
        return BookingModel::query()->pending()->whereKey($bookingId)
            ->update(['payment_failed_at' => PostgresTime::format($now)]) === 1;
    }

    public function markRefunded(int $bookingId, DateTimeImmutable $now): bool
    {
        return BookingModel::query()->awaitingRefund()->whereKey($bookingId)
            ->update(['refunded_at' => PostgresTime::format($now)]) === 1;
    }

    public function pendingCreatedBefore(DateTimeImmutable $time): array
    {
        return self::toPayments(
            BookingModel::query()
                ->pending()
                ->where('created_at', '<', PostgresTime::format($time))
                ->orderBy('created_at')
                ->orderBy('id'),
        );
    }

    public function awaitingRefund(): array
    {
        return self::toPayments(BookingModel::query()->awaitingRefund()->orderBy('id'));
    }

    /**
     * @param Builder<BookingModel> $query
     *
     * @return list<UnsettledPayment>
     */
    private static function toPayments(Builder $query): array
    {
        return array_values($query->get(['id', 'payment_key'])->map(
            static fn (BookingModel $booking): UnsettledPayment => new UnsettledPayment(
                $booking->id,
                $booking->payment_key ?? throw new LogicException('A paid booking has no payment key.'),
            ),
        )->all());
    }
}
