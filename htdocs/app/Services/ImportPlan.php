<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\AccountRepository;
use App\Repositories\CategoryRepository;
use App\Support\Csv;
use App\Support\Decimal;
use App\Support\Text;
use DateTimeImmutable;

/**
 * Reads an uploaded file with its settings: each row becomes the fields of
 * a movement (as the movement dialog sends them) or a reason it cannot.
 *
 * Row statuses:
 *   ready      will be imported
 *   duplicate  the ledger already has a movement on that day, in that
 *              account, of that amount, with that description (counted:
 *              two equal rows against one existing movement leave one)
 *   skip       its account or category was set to "leave out"
 *   error      something to fix in the file or the mapping
 *
 * Nothing is written here. The Ledger validates every movement again when
 * it is saved, so this check only has to be right, not complete.
 */
final class ImportPlan
{
    private const TYPES = [
        'expense'    => ['expense', 'expenses', 'gasto', 'gastos', 'egreso', 'egresos', 'despesa', 'despesas', 'debit', 'debito', 'out', 'spending', 'withdrawal', 'retiro', 'pago', 'payment', 'compra', 'purchase', 'cargo'],
        'income'     => ['income', 'ingreso', 'ingresos', 'receita', 'receitas', 'credit', 'credito', 'in', 'deposit', 'deposito', 'abono'],
        'transfer'   => ['transfer', 'transfers', 'transferencia', 'transferencias', 'traspaso', 'move'],
        'conversion' => ['conversion', 'conversions', 'conversao', 'cambio', 'exchange', 'fx', 'convert'],
        'trade'      => ['trade', 'crypto', 'cripto', 'trading'],
    ];
    private const ADJUSTMENTS = [
        'fee'      => ['fee', 'comision', 'commission', 'taxa'],
        'charge'   => ['charge', 'interest paid', 'interes pagado', 'intereses pagados'],
        'cashback' => ['cashback', 'cash back', 'reintegro'],
        'interest' => ['interest', 'interest earned', 'intereses', 'interes ganado', 'rendimiento'],
        'refund'   => ['refund', 'reembolso', 'devolucion', 'estorno'],
        'rounding' => ['rounding', 'balance adjustment', 'ajuste de saldo', 'ajuste', 'redondeo'],
    ];
    private const YES = ['yes', 'y', 'true', '1', 'x', 'si', 'sim', 'excluded', 'excluido'];

    /** @var array<string, mixed> */
    public readonly array $settings;
    /** Resolved formats: what "auto" became. */
    public readonly string $dateFormat;
    public readonly bool $dateAmbiguous;
    public readonly string $decimal;

    /** @var array<int, array<string, mixed>> active accounts by id */
    private array $accounts = [];
    /** @var array<string, int> account name key → id */
    private array $accountKeys = [];
    /** @var array<int, array<string, mixed>> active categories by id */
    private array $categories = [];
    /** @var array<string, int> "kind|name key" → id */
    private array $categoryKeys = [];
    /** @var array<string, list<int>> field → column indexes */
    private array $fields = [];
    private bool $header;

    /**
     * @param list<list<string>> $rows  the file, header row included
     * @param array<string, mixed> $settings
     */
    public function __construct(private int $userId, private array $rows, array $settings, private ?int $importId = null)
    {
        foreach ((new AccountRepository())->forUser($userId) as $a) {
            $this->accounts[(int) $a['id']] = $a;
            $this->accountKeys[ImportMapping::key((string) $a['name'])] ??= (int) $a['id'];
        }
        foreach ((new CategoryRepository())->forUser($userId) as $c) {
            $this->categories[(int) $c['id']] = $c;
            $this->categoryKeys[$c['kind'] . '|' . ImportMapping::key((string) $c['name'])] ??= (int) $c['id'];
        }
        $this->header = (bool) $settings['header'];
        foreach ($settings['columns'] as $i => $field) {
            if ($field !== '') {
                $this->fields[$field][] = (int) $i;
            }
        }

        [$this->dateFormat, $this->dateAmbiguous] = $settings['date_format'] === 'auto'
            ? $this->detectDateFormat() : [(string) $settings['date_format'], false];
        $this->decimal = $settings['decimal'] === 'auto' ? $this->detectDecimal() : (string) $settings['decimal'];
        $this->settings = $settings;
    }

    /** @return list<int> indexes of the rows that are movements (the header left out) */
    public function dataRows(): array
    {
        $start = $this->settings['header'] ? 1 : 0;
        return $start >= count($this->rows) ? [] : range($start, count($this->rows) - 1);
    }

    /** Row number as a spreadsheet shows it (first row = 1). */
    public static function line(int $index): int
    {
        return $index + 1;
    }

    /** Field names that are mapped to at least one column. */
    public function has(string $field): bool
    {
        return isset($this->fields[$field]);
    }

    /**
     * Every row's outcome, duplicates marked.
     *
     * @return list<array{index: int, status: string, message: string, input: ?array<string, mixed>, view: array<string, string>}>
     */
    public function build(): array
    {
        $results = [];
        foreach ($this->dataRows() as $i) {
            $results[] = $this->convert($i);
        }
        $this->markDuplicates($results);
        return $results;
    }

    /**
     * Names found in the account columns and in the category column (per
     * kind), how many rows use each, and what they are matched to.
     *
     * @param list<array<string, mixed>> $results  from build()
     * @return array{accounts: list<array<string, mixed>>, categories: list<array<string, mixed>>}
     */
    public function names(array $results): array
    {
        $accounts = [];
        $categories = [];
        foreach ($results as $r) {
            foreach (['account', 'to_account'] as $field) {
                $name = $r['view'][$field] ?? '';
                if ($name !== '') {
                    $key = ImportMapping::key($name);
                    $accounts[$key] ??= ['key' => $key, 'name' => $name, 'rows' => 0, 'value' => $this->accountChoice($key)];
                    $accounts[$key]['rows']++;
                }
            }
            if (isset($r['view']['category_key'])) {
                $key = $r['view']['category_key'];
                $categories[$key] ??= ['key' => $key, 'kind' => $r['view']['kind'], 'name' => $r['view']['category'], 'rows' => 0, 'value' => $this->categoryChoice($key)];
                $categories[$key]['rows']++;
            }
        }
        $byRows = static fn ($a, $b) => [$b['rows'], $a['name']] <=> [$a['rows'], $b['name']];
        uasort($accounts, $byRows);
        uasort($categories, static fn ($a, $b) => [$a['kind'], $b['rows'], $a['name']] <=> [$b['kind'], $a['rows'], $b['name']]);
        return ['accounts' => array_values($accounts), 'categories' => array_values($categories)];
    }

    /** The account a name goes to: the user's choice, else the account of that name, else 0 (-1: leave out). */
    public function accountChoice(string $key): int
    {
        if (isset($this->settings['accounts'][$key])) {
            return (int) $this->settings['accounts'][$key];
        }
        return $this->accountKeys[$key] ?? 0;
    }

    /** @return int|string the category a "kind|name" goes to: the user's choice, else the same name, else create it */
    public function categoryChoice(string $key): int|string
    {
        if (isset($this->settings['categories'][$key])) {
            return $this->settings['categories'][$key];
        }
        if (isset($this->categoryKeys[$key])) {
            return $this->categoryKeys[$key];
        }
        return str_ends_with($key, '|') ? 0 : 'new';
    }

    /**
     * One row: the movement's fields, or why not.
     *
     * @return array{index: int, status: string, message: string, input: ?array<string, mixed>, view: array<string, string>}
     */
    public function convert(int $index): array
    {
        $row = $this->rows[$index] ?? [];
        $view = [
            'date' => $this->text($row, 'date'), 'type' => '', 'account' => $this->text($row, 'account'),
            'to_account' => $this->text($row, 'to_account'), 'amount' => '', 'currency' => '',
            'category' => $this->text($row, 'category'), 'description' => $this->text($row, 'description', ' · '),
        ];

        // Date
        $date = self::parseDate($view['date'], $this->dateFormat);
        if ($date === null) {
            return self::failed($index, $view, $view['date'] === '' ? t('import.row.no_date') : t('import.row.date', ['value' => $view['date']]));
        }
        $view['date'] = $date;

        // Type and amount
        $type = null;
        $typeText = $this->text($row, 'type');
        if ($typeText !== '') {
            $type = self::lookup($typeText, self::TYPES);
            if ($type === null) {
                return self::failed($index, $view, t('import.row.type', ['value' => $typeText]));
            }
        }
        [$amount, $amountError] = $this->amount($row);
        if ($amount === null) {
            return self::failed($index, $view, $amountError);
        }
        if ($type === null && $view['to_account'] === '') {
            $type = Decimal::isNegative($amount) ? 'expense' : 'income';
        }
        $amount = ltrim($amount, '-');

        // Known before the accounts, so the names step lists the category even when the account is not matched yet.
        if ($type === 'expense' || $type === 'income') {
            $view['kind'] = $type;
            $view['amount'] = ($type === 'expense' ? '-' : '') . $amount;
            $rounding = self::lookup($this->text($row, 'adjustment'), self::ADJUSTMENTS) === 'rounding';
            if (!($rounding && $view['category'] === '') && $view['to_account'] === '') {
                $view['category_key'] = $type . '|' . ImportMapping::key(Csv::untext($view['category']));
            }
        }

        // Accounts
        $account = $this->account($view['account'], true);
        if (is_string($account)) {
            return $account === '' ? self::failed($index, $view, t('import.row.left_out'), 'skip') : self::failed($index, $view, $account);
        }
        $view['currency'] = (string) $account['currency_code'];
        $view['decimals'] = (string) $account['decimals'];
        $currency = strtoupper($this->text($row, 'currency'));
        if ($currency !== '' && $currency !== $account['currency_code']) {
            return self::failed($index, $view, t('import.row.currency', ['code' => $currency, 'account' => $account['name'], 'account_code' => $account['currency_code']]));
        }
        if (Decimal::scale($amount) > (int) $account['decimals']) {
            return self::failed($index, $view, t('import.row.decimals', ['value' => $amount, 'code' => $account['currency_code'], 'decimals' => (int) $account['decimals']]));
        }
        $view['account'] = (string) $account['name'];

        $input = [
            'occurred_on'        => $date,
            'description'        => Csv::untext($view['description']),
            'tags'               => implode(',', preg_split('/[,;|]/', Csv::untext($this->text($row, 'tags', ','))) ?: []),
            'exclude_from_stats' => in_array(ImportMapping::key($this->text($row, 'excluded')), self::YES, true),
        ];
        if (Text::length(Text::clean($input['description'])) > MovementInput::DESCRIPTION_MAX) {
            return self::failed($index, $view, t('import.row.too_long', ['field' => t('export.columns.description'), 'max' => MovementInput::DESCRIPTION_MAX]));
        }

        $paired = $view['to_account'] !== '' || in_array($type, MovementInput::PAIRED, true);
        if ($paired) {
            if ($view['to_account'] === '') {
                return self::failed($index, $view, t('import.row.no_to_account'));
            }
            if ($type !== null && !in_array($type, MovementInput::PAIRED, true)) {
                return self::failed($index, $view, t('import.row.to_account_single'));
            }
            $to = $this->account($view['to_account'], false);
            if (is_string($to)) {
                return $to === '' ? self::failed($index, $view, t('import.row.left_out'), 'skip') : self::failed($index, $view, $to);
            }
            $view['to_account'] = (string) $to['name'];
            $toCurrency = strtoupper($this->text($row, 'to_currency'));
            if ($toCurrency !== '' && $toCurrency !== $to['currency_code']) {
                return self::failed($index, $view, t('import.row.currency', ['code' => $toCurrency, 'account' => $to['name'], 'account_code' => $to['currency_code']]));
            }
            $type ??= $to['currency_code'] === $account['currency_code'] ? 'transfer' : 'conversion';

            $toAmountText = $this->text($row, 'to_amount');
            $toAmount = $toAmountText === '' ? ($type === 'transfer' ? $amount : null) : $this->number($toAmountText);
            if ($toAmount === null) {
                return self::failed($index, $view, $toAmountText === '' ? t('import.row.no_to_amount') : t('import.row.amount', ['value' => $toAmountText]));
            }
            $feeText = $this->text($row, 'fee');
            $fee = $feeText === '' ? '' : $this->number($feeText);
            if ($fee === null) {
                return self::failed($index, $view, t('import.row.amount', ['value' => $feeText]));
            }
            $input += [
                'type' => $type, 'from_account_id' => (int) $account['id'], 'to_account_id' => (int) $to['id'],
                'amount' => $amount, 'to_amount' => ltrim($toAmount, '-'), 'fee' => ltrim($fee, '-'),
            ];
            $view['amount'] = '-' . $amount;
        } else {
            if ($this->text($row, 'fee') !== '' && !Decimal::isZero($this->number($this->text($row, 'fee')) ?? '0')) {
                return self::failed($index, $view, t('import.row.fee_single'));
            }
            $adjustmentText = $this->text($row, 'adjustment');
            $adjustment = $adjustmentText === '' || ImportMapping::key($adjustmentText) === 'none' ? '' : self::lookup($adjustmentText, self::ADJUSTMENTS);
            if ($adjustment === null) {
                return self::failed($index, $view, t('import.row.adjustment', ['value' => $adjustmentText]));
            }
            $view['kind'] = $type;
            $categoryId = null;
            if (!($adjustment === 'rounding' && $view['category'] === '')) {
                $key = $type . '|' . ImportMapping::key(Csv::untext($view['category']));
                $view['category_key'] = $key;
                $choice = $this->categoryChoice($key);
                if ($choice === -1) {
                    return self::failed($index, $view, t('import.row.left_out'), 'skip');
                }
                if ($choice === 0 || ($choice !== 'new' && !isset($this->categories[(int) $choice]))) {
                    return self::failed($index, $view, $view['category'] === '' ? t('import.row.no_category', ['kind' => t('movements.types.' . $type)]) : t('import.row.category', ['name' => $view['category']]));
                }
                if ($choice !== 'new') {
                    $categoryId = (int) $choice;
                    $view['category'] = (string) $this->categories[$categoryId]['name'];
                }
            }
            $input += [
                'type' => $type, 'account_id' => (int) $account['id'], 'amount' => $amount, 'category_id' => $categoryId,
                'adjustment' => $adjustment, 'merchant' => Csv::untext($this->text($row, 'merchant')),
                'note' => Csv::untext($this->text($row, 'note', "\n")),
            ];
            if (Text::length(Text::clean($input['merchant'])) > MovementInput::MERCHANT_MAX) {
                return self::failed($index, $view, t('import.row.too_long', ['field' => t('export.columns.merchant'), 'max' => MovementInput::MERCHANT_MAX]));
            }
            $view['amount'] = ($type === 'expense' ? '-' : '') . $amount;
        }
        $view['type'] = (string) $input['type'];

        return ['index' => $index, 'status' => 'ready', 'message' => '', 'input' => $input, 'view' => $view];
    }

    /**
     * A row that is not imported, with what was read of it so far.
     *
     * @param array<string, string> $view
     * @return array{index: int, status: string, message: string, input: null, view: array<string, string>}
     */
    private static function failed(int $index, array $view, string $message, string $status = 'error'): array
    {
        return ['index' => $index, 'status' => $status, 'message' => $message, 'input' => null, 'view' => $view];
    }

    /**
     * Rows the ledger already has: same day, account, signed amount and
     * description. Each existing movement cancels one row of the file.
     *
     * @param list<array<string, mixed>> $results
     */
    private function markDuplicates(array &$results): void
    {
        $dates = array_filter(array_map(static fn ($r) => $r['status'] === 'ready' ? $r['input']['occurred_on'] : null, $results));
        if ($dates === []) {
            return;
        }
        $sql = "SELECT o.occurred_on, m.account_id, m.amount, o.description
                  FROM operations o JOIN entries m ON m.operation_id = o.id AND m.role = 'main'
                 WHERE o.user_id = ? AND o.occurred_on BETWEEN ? AND ?";
        $params = [$this->userId, min($dates), max($dates)];
        if ($this->importId !== null) {
            $sql .= ' AND (o.import_id IS NULL OR o.import_id <> ?)';
            $params[] = $this->importId;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        $existing = [];
        foreach ($stmt->fetchAll() as $o) {
            $key = self::duplicateKey((string) $o['occurred_on'], (int) $o['account_id'], (string) $o['amount'], (string) $o['description']);
            $existing[$key] = ($existing[$key] ?? 0) + 1;
        }
        foreach ($results as &$r) {
            if ($r['status'] !== 'ready') {
                continue;
            }
            $in = $r['input'];
            $signed = $in['type'] === 'income' ? $in['amount'] : '-' . $in['amount'];
            $key = self::duplicateKey($in['occurred_on'], (int) ($in['account_id'] ?? $in['from_account_id']), $signed, (string) $in['description']);
            if (($existing[$key] ?? 0) > 0) {
                $existing[$key]--;
                $r['status'] = 'duplicate';
                $r['message'] = t('import.row.duplicate');
            }
        }
    }

    private static function duplicateKey(string $date, int $accountId, string $amount, string $description): string
    {
        $amount = Decimal::normalize($amount) ?? $amount;
        if (str_contains($amount, '.')) {
            $amount = rtrim(rtrim($amount, '0'), '.');
        }
        return $date . '|' . $accountId . '|' . $amount . '|' . ImportMapping::key(Text::clean($description));
    }

    /**
     * The row's account: by name, or the default when the column is empty.
     * A string means no account: '' to leave the row out, else the reason.
     *
     * @return array<string, mixed>|string
     */
    private function account(string $name, bool $useDefault): array|string
    {
        if ($name === '') {
            $id = $useDefault ? (int) $this->settings['account'] : 0;
            return $this->accounts[$id] ?? t('import.row.no_account');
        }
        $id = $this->accountChoice(ImportMapping::key($name));
        if ($id === -1) {
            return '';
        }
        return $this->accounts[$id] ?? t('import.row.account', ['name' => $name]);
    }

    /**
     * The row's amount, signed (negative: money out), from the amount column
     * or from separate money out and money in columns.
     *
     * @param list<string> $row
     * @return array{0: ?string, 1: string}
     */
    private function amount(array $row): array
    {
        if ($this->has('amount')) {
            $text = $this->text($row, 'amount');
            if ($text === '') {
                return [null, t('import.row.no_amount')];
            }
            $value = $this->number($text);
            if ($value === null) {
                return [null, t('import.row.amount', ['value' => $text])];
            }
            $value = match ($this->settings['sign']) {
                'inverted' => Decimal::negate($value),
                'expense'  => '-' . ltrim($value, '-'),
                'income'   => ltrim($value, '-'),
                default    => $value,
            };
        } else {
            $out = $this->text($row, 'out');
            $in = $this->text($row, 'in');
            $outValue = $out === '' ? '0' : $this->number($out);
            $inValue = $in === '' ? '0' : $this->number($in);
            if ($outValue === null || $inValue === null) {
                return [null, t('import.row.amount', ['value' => $outValue === null ? $out : $in])];
            }
            if (!Decimal::isZero($outValue) && !Decimal::isZero($inValue)) {
                return [null, t('import.row.both')];
            }
            $value = Decimal::isZero($outValue) ? ltrim($inValue, '-') : '-' . ltrim($outValue, '-');
        }
        if (Decimal::isZero($value)) {
            return [null, t('import.row.zero')];
        }
        return [$value, ''];
    }

    /** A number as written in the file ("$1,234.50", "1.234,50 €", "(12)", "12-") → machine string, or null. */
    public function number(string $text): ?string
    {
        $text = Csv::untext(trim($text));
        $negative = false;
        if (preg_match('/^\((.*)\)$/', $text, $m)) {
            [$negative, $text] = [true, $m[1]];
        }
        $text = (string) preg_replace('/[^\d.,+\-]/u', '', $text);
        if (str_ends_with($text, '-')) {
            [$negative, $text] = [!$negative, rtrim($text, '-')];
        }
        if (str_starts_with($text, '-')) {
            $negative = !$negative;
        }
        $text = ltrim($text, '+-');
        $text = str_replace($this->decimal === '.' ? ',' : '.', '', $text);
        $text = str_replace(',', '.', $text);
        if (!preg_match('/^(\d+(\.\d*)?|\.\d+)$/', $text)) {
            return null;
        }
        $value = Decimal::normalize($text);
        return $value === null ? null : ($negative && !Decimal::isZero($value) ? '-' . $value : $value);
    }

    /** "2025-03-01", "01/03/2025", "3.1.25", with or without a time → Y-m-d in the given order, or null. */
    public static function parseDate(string $text, string $format): ?string
    {
        $text = trim(Csv::untext($text));
        $date = preg_split('/[ T]/', $text)[0] ?? '';
        if (!preg_match('/^(\d{1,4})[-\/.](\d{1,2})[-\/.](\d{1,4})$/', $date, $m)) {
            return null;
        }
        [, $a, $b, $c] = $m;
        [$y, $mo, $d] = match ($format) {
            'ymd'   => [$a, $b, $c],
            'mdy'   => [$c, $a, $b],
            default => [$c, $b, $a],
        };
        if (strlen($y) === 2) {
            $y = ((int) $y < 70 ? '20' : '19') . $y;
        }
        if (strlen($y) !== 4 || strlen($d) > 2 || !checkdate((int) $mo, (int) $d, (int) $y)) {
            return null;
        }
        $ymd = sprintf('%04d-%02d-%02d', (int) $y, (int) $mo, (int) $d);
        return $ymd >= '1970-01-01' && $ymd <= (new DateTimeImmutable('+10 years'))->format('Y-m-d') ? $ymd : null;
    }

    public static function looksLikeDate(string $text): bool
    {
        foreach (['ymd', 'dmy', 'mdy'] as $f) {
            if (self::parseDate($text, $f) !== null) {
                return true;
            }
        }
        return false;
    }

    /**
     * The order that reads every date in the date column; day first when
     * both day-first and month-first do (then the user is told to check).
     *
     * @return array{0: string, 1: bool}
     */
    private function detectDateFormat(): array
    {
        $values = $this->columnValues('date');
        if ($values === []) {
            return ['dmy', false];
        }
        $fits = [];
        foreach (['ymd', 'dmy', 'mdy'] as $f) {
            $fits[$f] = count(array_filter($values, static fn ($v) => self::parseDate($v, $f) !== null));
        }
        $best = max($fits);
        if ($fits['ymd'] === $best) {
            return ['ymd', false];
        }
        if ($fits['dmy'] === $best) {
            return ['dmy', $fits['mdy'] === $best];
        }
        return ['mdy', false];
    }

    /** Comma when more amounts are written with a decimal comma than with a decimal point. */
    private function detectDecimal(): string
    {
        $comma = 0;
        $point = 0;
        foreach (['amount', 'out', 'in', 'to_amount', 'fee'] as $field) {
            foreach ($this->columnValues($field) as $v) {
                if (preg_match('/\d,\d{1,2}\D*$|\d,\d{4,}\D*$|\.\d{3},\d/', $v)) {
                    $comma++;
                } elseif (preg_match('/\d\.\d{1,2}\D*$|\d\.\d{4,}\D*$|,\d{3}\.\d/', $v)) {
                    $point++;
                }
            }
        }
        return $comma > $point ? ',' : '.';
    }

    /** @return list<string> non-empty values of a field's columns, header left out */
    private function columnValues(string $field): array
    {
        $values = [];
        foreach ($this->fields[$field] ?? [] as $i) {
            foreach ($this->rows as $n => $row) {
                if (($n > 0 || !$this->header) && ($row[$i] ?? '') !== '') {
                    $values[] = $row[$i];
                }
            }
        }
        return $values;
    }

    /** A field's text: the first non-empty of its columns, or all of them joined. */
    private function text(array $row, string $field, ?string $join = null): string
    {
        $parts = [];
        foreach ($this->fields[$field] ?? [] as $i) {
            $value = trim((string) ($row[$i] ?? ''));
            if ($value !== '') {
                if ($join === null) {
                    return $value;
                }
                $parts[] = $value;
            }
        }
        return implode($join ?? '', $parts);
    }

    /** @param array<string, list<string>> $table */
    private static function lookup(string $text, array $table): ?string
    {
        $key = ImportMapping::key(Csv::untext($text));
        foreach ($table as $value => $names) {
            if ($key === $value || in_array($key, $names, true)) {
                return $value;
            }
        }
        return null;
    }
}
