<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\ApiResponse;
use App\Http\RequestAttributes;
use App\Http\Requests\CreateRoomRequest;
use App\Http\Requests\RoomListRequest;
use App\Http\Requests\UpdateRoomRequest;
use App\Services\Rendering\PageMetaPresenter;
use App\Services\Rendering\RoomPresenter;
use App\Services\Room\RoomListingService;
use App\Services\Room\RoomManagementService;
use Illuminate\Http\JsonResponse;

final readonly class RoomController
{
    public function __construct(
        private RoomListingService $roomListing,
        private RoomManagementService $roomManagement,
        private RoomPresenter $roomPresenter,
        private PageMetaPresenter $pageMetaPresenter,
    ) {
    }

    public function index(RoomListRequest $request): JsonResponse
    {
        $query = $request->toData();
        $page = $this->roomListing->listRooms($query, RequestAttributes::user($request)->role);

        return ApiResponse::json([
            'data' => array_map($this->roomPresenter->present(...), $page->rooms),
            'meta' => $this->pageMetaPresenter->present($query->page, $query->perPage, $page->total),
        ]);
    }

    public function store(CreateRoomRequest $request): JsonResponse
    {
        $room = $this->roomManagement->create($request->toData());

        return ApiResponse::json(
            ['data' => $this->roomPresenter->present($room)],
            201,
            ['Location' => '/api/rooms/' . $room->id],
        );
    }

    public function update(UpdateRoomRequest $request, string $id): JsonResponse
    {
        $room = $this->roomManagement->update((int) $id, $request->toData());

        return ApiResponse::json(['data' => $this->roomPresenter->present($room)]);
    }
}
