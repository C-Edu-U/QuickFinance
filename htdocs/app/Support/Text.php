<?php

declare(strict_types=1);

namespace App\Support;

/** Text input helpers that do not depend on mbstring (not guaranteed on the host). */
final class Text
{
    /** Trimmed, inner whitespace collapsed, control characters removed. */
    public static function clean(mixed $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', '', (string) $value) ?? '';
        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    /** Length in characters, not bytes. */
    public static function length(string $value): int
    {
        return (int) preg_match_all('/./us', $value);
    }
}
