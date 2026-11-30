<?php

declare(strict_types=1);

namespace Roombook\Factory\Controller;

use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Http\Controller\RoomController;
use Roombook\Services\Rendering\PageMetaPresenter;
use Roombook\Services\Rendering\RoomPresenter;
use Roombook\Services\Room\RoomListingService;
use Roombook\Services\Room\RoomManagementService;
use Roombook\Services\Validation\CreateRoomValidator;
use Roombook\Services\Validation\RoomChangesValidator;
use Roombook\Services\Validation\RoomQueryValidator;

final class RoomControllerFactory
{
    public static function create(RoomRepositoryInterface $rooms): RoomController
    {
        return new RoomController(
            new RoomListingService($rooms),
            new RoomManagementService($rooms),
            new RoomQueryValidator(),
            new CreateRoomValidator(),
            new RoomChangesValidator(),
            new RoomPresenter(),
            new PageMetaPresenter(),
        );
    }
}
