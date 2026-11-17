<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccountRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\CurrencyRepository;
use App\Support\Xlsx;

/**
 * The Excel template offered on the import page, made for the user who
 * downloads it.
 *
 *   Movements   the sheet to fill: one movement per row. Required columns
 *               are marked with * and highlighted; the date column is
 *               formatted year-month-day so a saved CSV keeps it readable.
 *               Account, category, type, currency and adjustment offer the
 *               user's own names in a drop-down (other values can still be
 *               typed: a new category can be created on import).
 *   How to fill what each column takes, with an example.
 *   Lists       hidden: the drop-downs' values.
 *
 * Header names are the export's, so the importer matches every column
 * without the user mapping anything ("Date *" reads as "Date").
 */
final class ImportTemplate
{
    /** Column => [required, width]. Order of the Movements sheet. */
    public const COLUMNS = [
        'date'        => [true, 13],
        'description' => [false, 30],
        'amount'      => [true, 12],
        'account'     => [true, 20],
        'category'    => [true, 22],
        'type'        => [false, 12],
        'currency'    => [false, 10],
        'merchant'    => [false, 18],
        'tags'        => [false, 18],
        'note'        => [false, 26],
        'to_account'  => [false, 20],
        'to_amount'   => [false, 12],
        'fee'         => [false, 10],
        'adjustment'  => [false, 18],
        'excluded'    => [false, 14],
    ];
    public const ROWS = 1000;
    private const TYPES = ['expense', 'income', 'transfer', 'conversion', 'trade'];

    /** @return list<string> the Movements sheet's header row */
    public static function headers(): array
    {
        $out = [];
        foreach (self::COLUMNS as $key => [$required]) {
            $out[] = t('export.columns.' . $key, ['base' => '']) . ($required ? ' *' : '');
        }
        return $out;
    }

    public function build(int $userId): string
    {
        $accounts = array_column((new AccountRepository())->forUser($userId), 'name');
        $categories = array_values(array_unique(array_column((new CategoryRepository())->forUser($userId), 'name')));
        $currencies = array_column((new CurrencyRepository())->forUser($userId), 'code');
        $adjustments = array_keys(MovementInput::ADJUSTMENTS);

        // Hidden lists, one column each, values from row 2.
        $lists = [
            'A' => [t('import.template.list_accounts'), $accounts],
            'B' => [t('import.template.list_categories'), $categories],
            'C' => [t('export.columns.type'), self::TYPES],
            'D' => [t('export.columns.adjustment'), $adjustments],
            'E' => [t('export.columns.currency'), $currencies],
            'F' => [t('export.columns.excluded'), ['yes']],
        ];
        $listRows = [];
        $listCols = array_values($lists);
        $height = max(array_map(static fn ($l) => count($l[1]), $listCols)) + 1;
        for ($r = 0; $r < $height; $r++) {
            $listRows[] = array_map(static fn ($l) => $r === 0 ? [$l[0], Xlsx::BOLD] : ($l[1][$r - 1] ?? null), $listCols);
        }
        $source = static function (string $col) use ($lists): ?string {
            $n = count($lists[$col][1]);
            return $n === 0 ? null : 'Lists!$' . $col . '$2:$' . $col . '$' . ($n + 1);
        };

        $keys = array_keys(self::COLUMNS);
        $dropDowns = [];
        foreach (['account' => 'A', 'to_account' => 'A', 'category' => 'B', 'type' => 'C', 'adjustment' => 'D', 'currency' => 'E', 'excluded' => 'F'] as $key => $col) {
            $from = $source($col);
            if ($from !== null) {
                $dropDowns[] = ['column' => (int) array_search($key, $keys, true), 'source' => $from, 'rows' => self::ROWS];
            }
        }

        $header = [];
        foreach (self::COLUMNS as $key => [$required]) {
            $header[] = [t('export.columns.' . $key, ['base' => '']) . ($required ? ' *' : ''), $required ? Xlsx::HEAD_REQUIRED : Xlsx::HEAD];
        }

        return (new Xlsx())
            ->sheet(t('import.template.sheet'), [$header], [
                'widths'       => array_column(array_values(self::COLUMNS), 1),
                'freeze'       => true,
                'columnStyles' => [array_search('date', $keys, true) => Xlsx::DATE],
                'lists'        => $dropDowns,
            ])
            ->sheet(t('import.template.help_sheet'), $this->help(), ['widths' => [24, 22, 70, 26]])
            ->sheet('Lists', $listRows, ['widths' => [24, 24, 14, 14, 10, 10], 'hidden' => true])
            ->build();
    }

    /** @return list<list<mixed>> */
    private function help(): array
    {
        $rows = [
            [[t('import.template.title'), Xlsx::TITLE]],
            [t('import.template.step1')],
            [t('import.template.step2')],
            [t('import.template.step3')],
            [t('import.template.required_note')],
            [],
            [[t('import.template.col_column'), Xlsx::HEAD], [t('import.template.col_required'), Xlsx::HEAD],
             [t('import.template.col_what'), Xlsx::HEAD], [t('import.template.col_example'), Xlsx::HEAD]],
        ];
        foreach (self::COLUMNS as $key => [$required]) {
            $rows[] = [
                [t('export.columns.' . $key, ['base' => '']) . ($required ? ' *' : ''), Xlsx::BOLD],
                $required ? t('import.template.' . ($key === 'category' ? 'required_category' : 'yes')) : t('import.template.no'),
                [t('import.template.help.' . $key), Xlsx::WRAP],
                t('import.template.example.' . $key),
            ];
        }
        return $rows;
    }
}
