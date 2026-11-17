<?php

declare(strict_types=1);

namespace App\Services;

/**
 * What each column of an uploaded file holds, and how its values are
 * written: the import's settings.
 *
 * guess() fills them in from the file: a header row is recognised in
 * English, Spanish or Portuguese (and the app's own export), otherwise the
 * columns are guessed from their values. normalize() checks what the user
 * chose on the mapping form. Formats left on "auto" are decided by
 * ImportPlan from the values of the mapped columns.
 *
 * Settings:
 *   columns      field per column ('' = not imported)
 *   header       the first row holds names, not a movement
 *   date_format  auto | ymd | dmy | mdy
 *   decimal      auto | . | ,
 *   sign         one amount column: signed (money out is negative), inverted,
 *                every row an expense, or every row an income
 *   account      account for rows without an account column or value (0: none)
 *   accounts     name key → account id (0: not chosen, -1: leave those rows out)
 *   categories   "kind|name key" → category id, 'new' (create it), 0, or -1
 *   duplicates   skip | import
 */
final class ImportMapping
{
    public const FIELDS = [
        'date', 'type', 'account', 'amount', 'out', 'in', 'currency', 'to_account', 'to_amount', 'to_currency', 'fee',
        'category', 'description', 'merchant', 'tags', 'note', 'adjustment', 'excluded',
    ];
    public const DATE_FORMATS = ['auto', 'ymd', 'dmy', 'mdy'];
    public const DECIMALS = ['auto', '.', ','];
    public const SIGNS = ['signed', 'inverted', 'expense', 'income'];

    /** Header names (as key()) → field. Export labels are added from the language file. */
    private const SYNONYMS = [
        'date' => ['date', 'fecha', 'data', 'day', 'dia', 'transaction date', 'booking date', 'posted', 'fecha de la operacion'],
        'type' => ['type', 'tipo', 'kind', 'transaction type', 'movimiento', 'tipo de movimiento'],
        'account' => ['account', 'cuenta', 'conta', 'wallet', 'billetera', 'carteira', 'from account', 'source', 'origen', 'cuenta origen', 'banco', 'bank'],
        'amount' => ['amount', 'importe', 'monto', 'valor', 'cantidad', 'quantia', 'total', 'sum', 'suma'],
        'out' => ['out', 'money out', 'expense', 'expenses', 'gasto', 'gastos', 'egreso', 'egresos', 'despesa', 'despesas', 'debit', 'debito', 'withdrawal', 'outflow', 'salida', 'saida', 'cargo', 'cargos'],
        'in' => ['in', 'money in', 'income', 'ingreso', 'ingresos', 'receita', 'receitas', 'credit', 'credito', 'deposit', 'deposito', 'inflow', 'entrada', 'abono', 'abonos'],
        'currency' => ['currency', 'moneda', 'divisa', 'moeda', 'ccy', 'cur'],
        'to_account' => ['to account', 'destination', 'destino', 'cuenta destino', 'conta destino', 'to'],
        'to_amount' => ['to amount', 'amount received', 'received', 'recibido', 'importe destino', 'monto destino', 'valor destino'],
        'to_currency' => ['to currency', 'moneda destino', 'moeda destino'],
        'fee' => ['fee', 'fees', 'comision', 'comisiones', 'commission', 'taxa', 'tarifa'],
        'category' => ['category', 'categoria', 'categorias', 'rubro', 'subcategory', 'subcategoria'],
        'description' => ['description', 'descripcion', 'descricao', 'concepto', 'detalle', 'detail', 'details', 'memo', 'concept', 'name', 'nombre', 'glosa', 'referencia', 'reference'],
        'merchant' => ['merchant', 'comercio', 'payee', 'store', 'tienda', 'beneficiario', 'loja', 'establecimiento', 'vendor'],
        'tags' => ['tags', 'tag', 'etiquetas', 'etiqueta', 'labels', 'label'],
        'note' => ['note', 'notes', 'nota', 'notas', 'comment', 'comments', 'comentario', 'comentarios', 'observaciones', 'observacion'],
        'adjustment' => ['adjustment', 'ajuste'],
        'excluded' => ['excluded from statistics', 'excluded', 'exclude', 'excluir'],
    ];

    /**
     * Settings guessed from the file.
     *
     * @param list<list<string>> $rows
     * @return array<string, mixed>
     */
    public static function guess(array $rows): array
    {
        $width = count($rows[0]);
        $byName = array_map([self::class, 'fieldFor'], $rows[0]);
        $header = array_filter($byName, static fn ($f) => $f !== null) !== []
            || (!self::hasDigits($rows[0]) && isset($rows[1]) && self::hasDigits($rows[1]));

        $columns = array_fill(0, $width, '');
        if ($header) {
            $taken = [];
            foreach ($byName as $i => $field) {
                if ($field !== null && $field !== '' && !isset($taken[$field])) {
                    $columns[$i] = $field;
                    $taken[$field] = true;
                }
            }
        } else {
            $columns = self::guessFromValues($rows);
        }

        return [
            'columns'     => $columns,
            'header'      => $header,
            'date_format' => 'auto',
            'decimal'     => 'auto',
            'sign'        => 'signed',
            'account'     => 0,
            'accounts'    => [],
            'categories'  => [],
            'duplicates'  => 'skip',
        ];
    }

    /**
     * The mapping form's answer, checked. Name maps are only replaced when
     * the form sends them (the columns step does not).
     *
     * @param array<string, mixed> $in
     * @param array<string, mixed> $current
     * @param list<int> $accountIds  the user's active accounts
     * @param list<int> $categoryIds the user's active categories
     * @return array<string, mixed>
     */
    public static function normalize(array $in, array $current, int $width, array $accountIds, array $categoryIds): array
    {
        $s = $current;
        if (isset($in['columns']) && is_array($in['columns'])) {
            $columns = array_fill(0, $width, '');
            foreach (array_slice(array_values($in['columns']), 0, $width) as $i => $field) {
                $columns[$i] = in_array($field, self::FIELDS, true) ? (string) $field : '';
            }
            $s['columns'] = $columns;
        }
        if (array_key_exists('header', $in)) {
            $s['header'] = filter_var($in['header'], FILTER_VALIDATE_BOOL);
        }
        foreach (['date_format' => self::DATE_FORMATS, 'decimal' => self::DECIMALS, 'sign' => self::SIGNS, 'duplicates' => ['skip', 'import']] as $key => $allowed) {
            if (isset($in[$key]) && in_array((string) $in[$key], $allowed, true)) {
                $s[$key] = (string) $in[$key];
            }
        }
        if (array_key_exists('account', $in)) {
            $id = (int) $in['account'];
            $s['account'] = in_array($id, $accountIds, true) ? $id : 0;
        }
        if (isset($in['accounts']) && is_array($in['accounts'])) {
            foreach ($in['accounts'] as $key => $id) {
                $id = (int) $id;
                $s['accounts'][(string) $key] = $id === -1 || in_array($id, $accountIds, true) ? $id : 0;
            }
        }
        if (isset($in['categories']) && is_array($in['categories'])) {
            foreach ($in['categories'] as $key => $id) {
                $s['categories'][(string) $key] = $id === 'new' ? 'new' : ((int) $id === -1 || in_array((int) $id, $categoryIds, true) ? (int) $id : 0);
            }
        }
        return $s;
    }

    /**
     * A name as compared across the file and the app: lower case, without
     * accents, single spaces. "Café  Central" and "cafe central" match.
     */
    public static function key(string $value): string
    {
        $value = strtr($value, [
            'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'Ñ' => 'n', 'ñ' => 'n', 'Ç' => 'c', 'ç' => 'c',
        ]);
        return trim((string) preg_replace('/\s+/u', ' ', strtolower($value)));
    }

    /** The field a header name stands for; '' for a column to leave out (a converted value), null if unknown. */
    private static function fieldFor(string $name): ?string
    {
        $key = trim(self::key($name), " :*#");
        if ($key === '') {
            return null;
        }
        if (str_starts_with($key, 'value in ') || str_starts_with($key, 'valor en ')) {
            return '';
        }
        foreach (MovementExport::COLUMNS as $column) {
            if ($column !== 'value' && $key === self::key(t('export.columns.' . $column))) {
                return $column === 'excluded' ? 'excluded' : $column;
            }
        }
        foreach (self::SYNONYMS as $field => $names) {
            if (in_array($key, $names, true)) {
                return $field;
            }
        }
        return null;
    }

    /**
     * No header: the first column whose values are all dates is the date, the
     * first all-numbers column the amount, the one with the longest text the
     * description.
     *
     * @param list<list<string>> $rows
     * @return list<string>
     */
    private static function guessFromValues(array $rows): array
    {
        $width = count($rows[0]);
        $columns = array_fill(0, $width, '');
        $sample = array_slice($rows, 0, 50);
        $longest = -1;
        $longestAt = null;
        for ($i = 0; $i < $width; $i++) {
            $values = array_values(array_filter(array_column($sample, $i), static fn ($v) => $v !== ''));
            if ($values === []) {
                continue;
            }
            $dates = array_filter($values, static fn ($v) => ImportPlan::looksLikeDate($v));
            $numbers = array_filter($values, static fn ($v) => preg_match('/^[(\-+]?[^\d\s]{0,4}\s?[\d.,\' ]*\d[)\-]?\s?[^\d\s]{0,4}$/u', $v) === 1);
            if (count($dates) === count($values) && !in_array('date', $columns, true)) {
                $columns[$i] = 'date';
            } elseif (count($numbers) === count($values) && !in_array('amount', $columns, true)) {
                $columns[$i] = 'amount';
            } else {
                $length = array_sum(array_map('strlen', $values));
                if ($length > $longest) {
                    [$longest, $longestAt] = [$length, $i];
                }
            }
        }
        if ($longestAt !== null) {
            $columns[$longestAt] = 'description';
        }
        return $columns;
    }

    /** @param list<string> $row */
    private static function hasDigits(array $row): bool
    {
        foreach ($row as $cell) {
            if (preg_match('/\d/', $cell)) {
                return true;
            }
        }
        return false;
    }
}
