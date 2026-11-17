<?php

declare(strict_types=1);

namespace App\Support;

/**
 * CSV lines as spreadsheets expect them: comma separated, CRLF line ends,
 * a cell quoted only when it holds a comma, quote or line break.
 */
final class Csv
{
    /** UTF-8 byte order mark: tells Excel the file is UTF-8. */
    public const BOM = "\xEF\xBB\xBF";

    /** @param list<string|int|float|null> $cells */
    public static function line(array $cells): string
    {
        $out = [];
        foreach ($cells as $cell) {
            $cell = (string) $cell;
            if (strpbrk($cell, ",\"\r\n") !== false) {
                $cell = '"' . str_replace('"', '""', $cell) . '"';
            }
            $out[] = $cell;
        }
        return implode(',', $out) . "\r\n";
    }

    /**
     * Text a person typed, made safe to open in a spreadsheet: a cell that
     * starts like a formula (= + - @) gets a leading apostrophe, so it is
     * shown as text instead of being run. Reading the file back removes it.
     */
    public static function text(?string $value): string
    {
        $value = (string) $value;
        return $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false ? "'" . $value : $value;
    }

    /** Undoes text(): the apostrophe in front of a formula-like value. */
    public static function untext(string $value): string
    {
        return strlen($value) > 1 && $value[0] === "'" && strpbrk($value[1], "=+-@\t\r") !== false ? substr($value, 1) : $value;
    }
}
