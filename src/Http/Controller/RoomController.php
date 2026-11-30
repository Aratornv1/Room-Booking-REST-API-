<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use LogicException;
use Roombook\Application\Room\RoomService;
use Roombook\Domain\Room\Room;
use Roombook\Http\Input\RoomInput;
use Roombook\Http\Request;
use Roombook\Http\Response;

final readonly class RoomController
{
    public function __construct(private RoomService $rooms)
    {
    }

    public function list(Request $request): Response
    {
        $user = $request->user ?? throw new LogicException('This route needs authentication.');
        $query = RoomInput::query($request->query);
        $page = $this->rooms->list($query, $user->role);

        return Response::json([
            'data' => array_map(self::present(...), $page->rooms),
            'meta' => ['page' => $query->page, 'per_page' => $query->perPage, 'total' => $page->total],
        ]);
    }

    public function create(Request $request): Response
    {
        $room = $this->rooms->create(RoomInput::create($request->json()));

        return Response::json(['data' => self::present($room)], 201, ['Location' => '/api/rooms/' . $room->id]);
    }

    public function update(Request $request): Response
    {
        $room = $this->rooms->update(
            (int) $request->routeParameter('id'),
            RoomInput::changes($request->json()),
        );

        return Response::json(['data' => self::present($room)]);
    }

    /**
     * @return array{id: int, name: string, capacity: int, is_active: bool}
     */
    private static function present(Room $room): array
    {
        return [
            'id' => $room->id,
            'name' => $room->name,
            'capacity' => $room->capacity,
            'is_active' => $room->isActive,
        ];
    }
}
