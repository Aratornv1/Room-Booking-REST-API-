<?php

declare(strict_types=1);

namespace Roombook\Domain\User;

enum Role: string
{
    case User = 'user';
    case Admin = 'admin';
}
