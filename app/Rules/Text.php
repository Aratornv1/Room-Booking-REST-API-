<?php

declare(strict_types=1);

namespace App\Rules;

/**
 * A text of one line. The length does not count the spaces around it.
 */
final class Text extends StringRule
{
    public function __construct(private readonly int $maxLength)
    {
    }

    protected function stringError(string $value): ?string
    {
        $value = trim($value);
        $length = mb_strlen($value);

        if ($length < 1 || $length > $this->maxLength) {
            return 'Must have from 1 to ' . $this->maxLength . ' characters.';
        }

        return preg_match('/\p{Cc}/u', $value) === 1 ? 'Must not contain control characters.' : null;
    }
}
