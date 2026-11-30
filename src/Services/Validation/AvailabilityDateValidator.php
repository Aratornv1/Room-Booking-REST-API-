<?php

declare(strict_types=1);

namespace Roombook\Services\Validation;

final class AvailabilityDateValidator
{
    /**
     * @param array<array-key, mixed> $query
     *
     * @return string A valid date as YYYY-MM-DD
     *
     * @throws ValidationException
     */
    public function validate(array $query): string
    {
        $fields = FieldReader::forQuery($query);
        $date = $fields->requiredString('date');

        if (
            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $matches) !== 1
            || !checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
        ) {
            $fields->addError('date', 'Must be a date as YYYY-MM-DD.');
        }

        $fields->throwIfInvalid();

        return $date;
    }
}
