<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Room\Room;
use App\Exceptions\ValidationException;
use App\Rules\IntegerBetween;
use App\Rules\StrictBoolean;
use App\Rules\Text;
use App\Services\Room\RoomChanges;

final class UpdateRoomRequest extends JsonApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', new Text(Room::MAX_NAME_LENGTH)],
            'capacity' => ['sometimes', new IntegerBetween(Room::MIN_CAPACITY, Room::MAX_CAPACITY)],
            'is_active' => ['sometimes', new StrictBoolean()],
            'price_per_hour_cents' => ['sometimes', new IntegerBetween(0, Room::MAX_PRICE_PER_HOUR_CENTS)],
        ];
    }

    public function toData(): RoomChanges
    {
        $values = $this->fieldValues();
        $isActive = $values['is_active'] ?? null;

        return new RoomChanges(
            array_key_exists('name', $values) ? trim($this->validString('name')) : null,
            array_key_exists('capacity', $values) ? $this->validInt('capacity') : null,
            is_bool($isActive) ? $isActive : null,
            array_key_exists('price_per_hour_cents', $values) ? $this->validInt('price_per_hour_cents') : null,
        );
    }

    protected function prepareForValidation(): void
    {
        if ($this->fieldValues() === []) {
            throw new ValidationException(
                message: 'Send at least one of: name, capacity, is_active, price_per_hour_cents.',
            );
        }
    }
}
