<?php

declare(strict_types=1);

namespace Roombook\Http;

/**
 * Facts about the current request that are known only while it is processed. Used for logging.
 */
final class RequestContext
{
    public ?int $userId = null;
}
