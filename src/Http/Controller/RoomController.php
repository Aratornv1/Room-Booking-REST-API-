<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use Roombook\Http\AuthenticatedUser;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Services\Rendering\PageMetaPresenter;
use Roombook\Services\Rendering\RoomPresenter;
use Roombook\Services\Room\RoomListingService;
use Roombook\Services\Room\RoomManagementService;
use Roombook\Services\Validation\CreateRoomValidator;
use Roombook\Services\Validation\RoomChangesValidator;
use Roombook\Services\Validation\RoomQueryValidator;

final readonly class RoomController
{
    public function __construct(
        private RoomListingService $roomListing,
        private RoomManagementService $roomManagement,
        private RoomQueryValidator $roomQueryValidator,
        private CreateRoomValidator $createRoomValidator,
        private RoomChangesValidator $roomChangesValidator,
        private RoomPresenter $roomPresenter,
        private PageMetaPresenter $pageMetaPresenter,
    ) {
    }

    public function list(Request $request): Response
    {
        $user = AuthenticatedUser::fromRequest($request);
        $query = $this->roomQueryValidator->validate($request->query);
        $page = $this->roomListing->listRooms($query, $user->role);

        return Response::json([
            'data' => array_map($this->roomPresenter->present(...), $page->rooms),
            'meta' => $this->pageMetaPresenter->present($query->page, $query->perPage, $page->total),
        ]);
    }

    public function create(Request $request): Response
    {
        $room = $this->roomManagement->create($this->createRoomValidator->validate($request->json()));

        return Response::json(
            ['data' => $this->roomPresenter->present($room)],
            201,
            ['Location' => '/api/rooms/' . $room->id],
        );
    }

    public function update(Request $request): Response
    {
        $room = $this->roomManagement->update(
            (int) $request->routeParameter('id'),
            $this->roomChangesValidator->validate($request->json()),
        );

        return Response::json(['data' => $this->roomPresenter->present($room)]);
    }
}
