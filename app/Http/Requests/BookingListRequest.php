<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Booking\BookingStatus;
use App\Rules\KnownBookingStatus;
use App\Services\Booking\BookingQuery;

final class BookingListRequest extends QueryApiRequest
{
    public function rules(): array
    {
        return ['status' => ['sometimes', new KnownBookingStatus()]] + self::pageRules();
    }

    public function toData(): BookingQuery
    {
        $status = $this->fieldValues()['status'] ?? null;

        return new BookingQuery(
            is_string($status) ? BookingStatus::from($status) : null,
            $this->pageNumber(),
            $this->perPage(),
        );
    }
}
