<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Room\Room;
use App\Domain\Room\RoomNameTakenException;
use App\Domain\Room\RoomRepositoryInterface;
use App\Models\RoomModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class EloquentRoomRepository implements RoomRepositoryInterface
{
    public function findPage(int $minCapacity, bool $includeInactive, int $limit, int $offset): array
    {
        $models = self::matching($minCapacity, $includeInactive)
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->offset($offset)
            ->get();

        return array_values($models->map(self::toRoom(...))->all());
    }

    public function countMatching(int $minCapacity, bool $includeInactive): int
    {
        return self::matching($minCapacity, $includeInactive)->count();
    }

    public function findById(int $id): ?Room
    {
        $model = RoomModel::query()->find($id);

        return $model === null ? null : self::toRoom($model);
    }

    public function findAndLock(int $id): ?Room
    {
        $model = RoomModel::query()->whereKey($id)->lock('for no key update')->first();

        return $model === null ? null : self::toRoom($model);
    }

    public function create(string $name, int $capacity, int $pricePerHourCents = 0): Room
    {
        $model = self::catchingTakenName(static fn (): RoomModel => RoomModel::query()->create([
            'name' => $name,
            'capacity' => $capacity,
            'price_per_hour_cents' => $pricePerHourCents,
        ]));

        // The database sets the other columns.
        return new Room($model->id, $name, $capacity, true, $pricePerHourCents);
    }

    public function update(
        int $id,
        ?string $name,
        ?int $capacity,
        ?bool $isActive,
        ?int $pricePerHourCents = null,
    ): ?Room {
        $changes = array_filter(
            [
                'name' => $name,
                'capacity' => $capacity,
                // PostgreSQL does not accept the number that Laravel sends for a boolean.
                'is_active' => $isActive === null ? null : ($isActive ? 'true' : 'false'),
                'price_per_hour_cents' => $pricePerHourCents,
            ],
            static fn (mixed $value): bool => $value !== null,
        );

        $updated = self::catchingTakenName(static fn (): int => DB::table('rooms')
            ->where('id', $id)
            ->update($changes + ['updated_at' => DB::raw('now()')]));

        return $updated === 0 ? null : $this->findById($id);
    }

    /**
     * @return Builder<RoomModel>
     */
    private static function matching(int $minCapacity, bool $includeInactive): Builder
    {
        $query = RoomModel::query()->where('capacity', '>=', $minCapacity);

        if (!$includeInactive) {
            $query->whereRaw('is_active');
        }

        return $query;
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private static function catchingTakenName(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'rooms_name_key')) {
                throw new RoomNameTakenException('The room name is already used.', previous: $exception);
            }

            throw $exception;
        }
    }

    private static function toRoom(RoomModel $model): Room
    {
        return new Room(
            $model->id,
            $model->name,
            $model->capacity,
            $model->is_active,
            $model->price_per_hour_cents,
        );
    }
}
