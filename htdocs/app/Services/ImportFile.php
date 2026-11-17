<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Turns an uploaded CSV file into rows of cells.
 *
 * Accepts what spreadsheets write: UTF-8 with or without a byte order mark,
 * or Windows-1252 (older Excel); commas, semicolons, tabs or pipes between
 * cells, whichever splits the first lines most consistently; quoted cells
 * with line breaks inside. Blank rows are dropped, trailing empty cells
 * trimmed. Limits keep a request within the host's time and memory.
 */
final class ImportFile
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_ROWS = 20000;
    public const MAX_COLUMNS = 40;
    public const CELL_MAX = 2000;
    private const DELIMITERS = [',', ';', "\t", '|'];

    /**
     * @param array<string, mixed>|null $upload  one entry of $_FILES
     * @return array{0: ?list<list<string>>, 1: ?string} rows, or an error message
     */
    public static function fromUpload(?array $upload): array
    {
        if ($upload === null || !isset($upload['error']) || is_array($upload['error'])) {
            return [null, t('import.errors.no_file')];
        }
        $error = (int) $upload['error'];
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($upload['size'] ?? 0) > self::MAX_BYTES) {
            return [null, t('import.errors.too_big', ['mb' => self::MAX_BYTES / 1024 / 1024])];
        }
        if ($error === UPLOAD_ERR_NO_FILE) {
            return [null, t('import.errors.no_file')];
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            return [null, t('import.errors.upload')];
        }
        $bytes = file_get_contents((string) $upload['tmp_name']);
        return $bytes === false ? [null, t('import.errors.upload')] : self::parse($bytes);
    }

    /** @return array{0: ?list<list<string>>, 1: ?string} */
    public static function parse(string $bytes): array
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            return [null, t('import.errors.too_big', ['mb' => self::MAX_BYTES / 1024 / 1024])];
        }
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        } elseif (str_starts_with($bytes, "\xFF\xFE") || str_starts_with($bytes, "\xFE\xFF")) {
            $bytes = self::fromUtf16($bytes);
        }
        if (str_contains($bytes, "\0")) {
            return [null, t('import.errors.not_csv')];
        }
        if (!preg_match('//u', $bytes)) {
            $bytes = self::fromWindows1252($bytes);
        }

        $delimiter = self::delimiter($bytes);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        $rows = [];
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $cells = array_map(static fn ($c): string => self::cell((string) $c), $cells);
            while ($cells !== [] && end($cells) === '') {
                array_pop($cells);
            }
            if ($cells === []) {
                continue;
            }
            if (count($cells) > self::MAX_COLUMNS) {
                fclose($stream);
                return [null, t('import.errors.too_wide', ['max' => self::MAX_COLUMNS])];
            }
            $rows[] = $cells;
            if (count($rows) > self::MAX_ROWS + 1) {
                fclose($stream);
                return [null, t('import.errors.too_long', ['max' => number_format(self::MAX_ROWS)])];
            }
        }
        fclose($stream);

        if (count($rows) < 1 || max(array_map('count', $rows)) < 2) {
            return [null, t('import.errors.not_csv')];
        }
        // Every row as wide as the widest, so columns line up.
        $width = max(array_map('count', $rows));
        foreach ($rows as &$row) {
            $row = array_pad($row, $width, '');
        }
        return [$rows, null];
    }

    /** The separator that splits the first records into the same, largest number of cells (quotes respected). */
    private static function delimiter(string $bytes): string
    {
        $sample = substr($bytes, 0, 20000);
        $best = ',';
        $bestScore = 0;
        foreach (self::DELIMITERS as $d) {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, $sample);
            rewind($stream);
            $counts = [];
            while (count($counts) < 11 && ($cells = fgetcsv($stream, null, $d, '"', '')) !== false) {
                if ($cells !== [null]) {
                    $counts[] = count($cells);
                }
            }
            fclose($stream);
            if (strlen($bytes) > strlen($sample) || count($counts) > 10) {
                array_pop($counts);   // the last record may be cut short by the sample
            }
            if ($counts === [] || min($counts) < 2) {
                continue;
            }
            // Consistent across records first, then more columns.
            $score = (count(array_unique($counts)) === 1 ? 1000 : 0) + min($counts);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$d, $score];
            }
        }
        return $best;
    }

    private static function cell(string $value): string
    {
        $value = trim(str_replace("\r\n", "\n", $value), " \t\n\r\0\x0B\u{A0}");
        if (strlen($value) > self::CELL_MAX) {
            $value = function_exists('mb_strcut') ? mb_strcut($value, 0, self::CELL_MAX, 'UTF-8')
                : (string) preg_replace('/[\xC0-\xFF][\x80-\xBF]*$/', '', substr($value, 0, self::CELL_MAX));
        }
        return $value;
    }

    private static function fromWindows1252(string $bytes): string
    {
        if (function_exists('mb_convert_encoding')) {
            return (string) mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }
        $converted = function_exists('iconv') ? iconv('Windows-1252', 'UTF-8//IGNORE', $bytes) : false;
        return $converted !== false ? $converted : (string) preg_replace('/[\x80-\xFF]/', '?', $bytes);
    }

    private static function fromUtf16(string $bytes): string
    {
        $from = str_starts_with($bytes, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE';
        $converted = function_exists('mb_convert_encoding') ? mb_convert_encoding(substr($bytes, 2), 'UTF-8', $from) : false;
        return is_string($converted) ? $converted : $bytes;
    }
}
