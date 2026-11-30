<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering\Html;

/**
 * The page frame and the escaping used by all HTML pages.
 */
final class HtmlDocument
{
    /**
     * @param string $content HTML in which every value that is not fixed text is already escaped
     */
    public static function wrap(string $title, string $content): string
    {
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . self::escape($title) . '</title></head><body>' . $content . '</body></html>';
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
