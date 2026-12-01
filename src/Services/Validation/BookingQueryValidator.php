<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

use Roombook\Domain\Booking\BookingStatus;
use Roombook\Services\Booking\BookingQuery;

final class BookingQueryValidator
{
    /**
     * @param array<array-key, mixed> $query
     *
     * @throws ValidationException
     */
    public function validate(array $query): BookingQuery
    {
        $fields = FieldReader::forQuery($query);
        $status = null;

        if ($fields->has('status')) {
            $value = $query['status'];
            $status = is_string($value) ? BookingStatus::tryFrom($value) : null;

            if ($status === null) {
                $fields->addError('status', 'Must be pending, active, cancelled, completed or payment_failed.');
            }
        }

        $result = new BookingQuery($status, $fields->pageNumber(), $fields->perPage());
        $fields->throwIfInvalid();

        return $result;
    }
}
