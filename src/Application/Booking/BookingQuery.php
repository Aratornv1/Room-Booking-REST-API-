<?php

declare(strict_types=1);

namespace Roombook\Application\Booking;

use Roombook\Domain\Booking\BookingStatus;

final readonly class BookingQuery
{
    public function __construct(
        public ?BookingStatus $status,
        public int $page,
        public int $perPage,
    ) {
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
