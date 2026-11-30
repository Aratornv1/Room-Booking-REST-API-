<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering\Html;

final class UnauthorizedPageRenderer
{
    public function render(): string
    {
        return HtmlDocument::wrap('Log in required', '<h1>Log in required</h1><p>Log in to see the schedule.</p>');
    }
}
