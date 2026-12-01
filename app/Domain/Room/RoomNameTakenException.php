<?php

declare(strict_types=1);

namespace App\Domain\Room;

use App\Domain\Exception\DomainException;

final class RoomNameTakenException extends DomainException
{
}
