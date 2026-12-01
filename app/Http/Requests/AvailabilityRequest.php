<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\CalendarDate;

final class AvailabilityRequest extends QueryApiRequest
{
    public function rules(): array
    {
        return ['date' => [new CalendarDate()]];
    }

    /**
     * @return string A valid date as YYYY-MM-DD
     */
    public function day(): string
    {
        return $this->validString('date');
    }
}
