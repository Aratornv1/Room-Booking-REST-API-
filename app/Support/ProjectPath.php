<?php

declare(strict_types=1);

namespace App\Support;

final class ProjectPath
{
    /**
     * A relative path starts at the project root. An absolute one starts with "/", "\" or,
     * on Windows, with a drive letter.
     */
    public static function resolve(string $path): string
    {
        return preg_match('~^([/\\\\]|[A-Za-z]:)~', $path) === 1 ? $path : base_path($path);
    }
}
