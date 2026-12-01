<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A small Excel workbook writer: text and number cells, a fixed set of
 * styles, column widths, a frozen first row, drop-down lists and hidden
 * sheets. Enough for a template; no formulas, no dependencies.
 *
 *   $x = new Xlsx();
 *   $x->sheet('Movements', [['Date *', 'Amount *']], ['widths' => [14, 12], 'freeze' => true]);
 *   $bytes = $x->build();
 */
final class Xlsx
{
    /** Style ids (cellXfs order in styles()). */
    public const PLAIN = 0;
    public const HEAD_REQUIRED = 1;
    public const HEAD = 2;
    public const DATE = 3;
    public const BOLD = 4;
    public const WRAP = 5;
    public const TITLE = 6;

    /** @var list<array{name: string, rows: list<list<string|int|float|array{0: string|int|float, 1: int}|null>>, opts: array<string, mixed>}> */
    private array $sheets = [];

    /**
     * @param list<list<string|int|float|array{0: string|int|float, 1: int}|null>> $rows  a cell is a value, or [value, style]
     * @param array{widths?: list<float>, freeze?: bool, hidden?: bool, columnStyles?: array<int, int>,
     *              lists?: list<array{column: int, source: string, rows: int}>} $opts
     *        lists: drop-downs on a column (0-based) from row 2 to rows+1, source like "Lists!$A$2:$A$9"
     */
    public function sheet(string $name, array $rows, array $opts = []): self
    {
        $this->sheets[] = ['name' => $name, 'rows' => $rows, 'opts' => $opts];
        return $this;
    }

    public function build(): string
    {
        $zip = new Zip();
        $sheetTypes = '';
        $workbookSheets = '';
        $rels = '';
        foreach ($this->sheets as $i => $sheet) {
            $n = $i + 1;
            $zip->add("xl/worksheets/sheet{$n}.xml", $this->worksheet($sheet['rows'], $sheet['opts'], $i === 0));
            $sheetTypes .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $state = !empty($sheet['opts']['hidden']) ? ' state="hidden"' : '';
            $workbookSheets .= '<sheet name="' . self::x($sheet['name']) . '" sheetId="' . $n . '"' . $state . ' r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $stylesId = count($this->sheets) + 1;
        $rels .= '<Relationship Id="rId' . $stylesId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->add('[Content_Types].xml', $xml
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $sheetTypes . '</Types>');
        $zip->add('_rels/.rels', $xml
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->add('xl/workbook.xml', $xml
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView activeTab="0"/></bookViews>'
            . '<sheets>' . $workbookSheets . '</sheets></workbook>');
        $zip->add('xl/_rels/workbook.xml.rels', $xml
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        $zip->add('xl/styles.xml', $xml . self::styles());
        return $zip->build();
    }

    /** "A", "B", … "Z", "AA" for a 0-based column. */
    public static function column(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + ($index - 1) % 26) . $name;
        }
        return $name;
    }

    /**
     * @param list<list<mixed>> $rows
     * @param array<string, mixed> $opts
     */
    private function worksheet(array $rows, array $opts, bool $selected): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView' . ($selected ? ' tabSelected="1"' : '') . ' workbookViewId="0">';
        if (!empty($opts['freeze'])) {
            $out .= '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/>';
        }
        $out .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';

        $widths = $opts['widths'] ?? [];
        $columnStyles = $opts['columnStyles'] ?? [];
        if ($widths !== [] || $columnStyles !== []) {
            $out .= '<cols>';
            $count = max(count($widths), $columnStyles === [] ? 0 : max(array_keys($columnStyles)) + 1);
            for ($c = 0; $c < $count; $c++) {
                $style = isset($columnStyles[$c]) ? ' style="' . $columnStyles[$c] . '"' : '';
                $out .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . ($widths[$c] ?? 12) . '" customWidth="1"' . $style . '/>';
            }
            $out .= '</cols>';
        }

        $out .= '<sheetData>';
        foreach ($rows as $r => $cells) {
            $out .= '<row r="' . ($r + 1) . '">';
            foreach ($cells as $c => $cell) {
                if ($cell === null) {
                    continue;
                }
                [$value, $style] = is_array($cell) ? $cell : [$cell, self::PLAIN];
                $ref = self::column($c) . ($r + 1);
                $s = $style !== self::PLAIN ? ' s="' . $style . '"' : '';
                if (is_int($value) || is_float($value)) {
                    $out .= '<c r="' . $ref . '"' . $s . '><v>' . $value . '</v></c>';
                } else {
                    $out .= '<c r="' . $ref . '"' . $s . ' t="inlineStr"><is><t xml:space="preserve">' . self::x((string) $value) . '</t></is></c>';
                }
            }
            $out .= '</row>';
        }
        $out .= '</sheetData>';

        $lists = $opts['lists'] ?? [];
        if ($lists !== []) {
            $out .= '<dataValidations count="' . count($lists) . '">';
            foreach ($lists as $list) {
                $col = self::column($list['column']);
                // No error message: the list helps, but a new name can still be typed.
                $out .= '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="0" sqref="'
                    . $col . '2:' . $col . ($list['rows'] + 1) . '"><formula1>' . self::x($list['source']) . '</formula1></dataValidation>';
            }
            $out .= '</dataValidations>';
        }
        return $out . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>';
    }

    private static function styles(): string
    {
        return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy\-mm\-dd"/></numFmts>'
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFBE3B5"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEDEBE6"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FF9A968C"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function x(string $value): string
    {
        // XML 1.0 has no place for most control characters.
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value);
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
