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
        private RoomListingService $listing,
        private RoomManagementService $management,
        private RoomQueryValidator $queryValidator,
        private CreateRoomValidator $createValidator,
        private RoomChangesValidator $changesValidator,
        private RoomPresenter $presenter,
        private PageMetaPresenter $meta,
    ) {
    }

    public function list(Request $request): Response
    {
        $user = AuthenticatedUser::of($request);
        $query = $this->queryValidator->validate($request->query);
        $page = $this->listing->list($query, $user->role);

        return Response::json([
            'data' => array_map($this->presenter->present(...), $page->rooms),
            'meta' => $this->meta->present($query->page, $query->perPage, $page->total),
        ]);
    }

    public function create(Request $request): Response
    {
        $room = $this->management->create($this->createValidator->validate($request->json()));

        return Response::json(
            ['data' => $this->presenter->present($room)],
            201,
            ['Location' => '/api/rooms/' . $room->id],
        );
    }

    public function update(Request $request): Response
    {
        $room = $this->management->update(
            (int) $request->routeParameter('id'),
            $this->changesValidator->validate($request->json()),
        );

        return Response::json(['data' => $this->presenter->present($room)]);
    }
}
